<?php

use App\Models\BillingClaimAudit;
use App\Models\PaymentMatchReview;
use App\Models\Permission;
use App\Models\SigmaStatement;
use App\Models\User;
use App\Support\Access;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('local');
});

function grantEditBillingClaims(User $user): User
{
    $permId = Permission::where('slug', 'edit_billing_claims_audit')->value('id');
    DB::table('permission_user')->updateOrInsert(
        ['user_id' => $user->id, 'permission_id' => $permId],
        ['granted' => 1]
    );
    Access::forget($user->id);

    return $user;
}

function actingBillingAdmin(): array
{
    $org = test()->createOrganization();
    $admin = grantEditBillingClaims(test()->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]));
    Sanctum::actingAs($admin);

    return [$org, $admin];
}

function seedMatchedDhsClaim(int $orgId): BillingClaimAudit
{
    $client = test()->createClient($orgId, [
        'first_name' => 'Nidhal',
        'last_name' => 'Al Iedani',
    ]);

    return billingClaimAuditRecord($orgId, $client->id, [
        'program_type' => BillingClaimAudit::PROGRAM_DHS,
        'invoice_number' => 'ASHA04728994-01',
        'claim_number' => 'HH-ASHA04728994-01',
        'total_amount' => 1596.38,
        'billing_status' => BillingClaimAudit::BILLING_SUBMITTED,
        'claim_status' => BillingClaimAudit::STATUS_AWAITING_PAYMENT,
        'billing_period' => '2026-08-01',
        'period_start' => '2026-08-01',
        'period_end' => '2026-08-31',
    ]);
}

test('unauthenticated sigma import api is rejected', function () {
    $this->postJson(route('api.billing.sigma.import.lines'), [
        'lines' => [['client' => 'Test', 'amount' => 10, 'claim' => 'X-1']],
    ])->assertUnauthorized();
});

test('user without edit_billing_claims_audit cannot import sigma via api', function () {
    $org = $this->createOrganization();
    $staff = $this->createUser(User::ROLE_STAFF, ['organization_id' => $org->id]);
    Sanctum::actingAs($staff);

    $this->postJson(route('api.billing.sigma.import.lines'), [
        'lines' => [['client' => 'Test', 'amount' => 10, 'claim' => 'X-1']],
    ])->assertForbidden();
});

test('api file import posts matched sigma remittance lines from real sample csv', function () {
    [$org] = actingBillingAdmin();
    seedMatchedDhsClaim($org->id);

    $file = new UploadedFile(
        base_path('tests/Fixtures/sigma/eft_sample.csv'),
        '2026-09-29_9246838803_7931.36.csv',
        'text/csv',
        null,
        true
    );

    $this->post(route('api.billing.sigma.import'), ['file' => $file], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('source', 'sigma')
        ->assertJsonPath('mode', 'CSV')
        ->assertJsonPath('parsed', 8)
        ->assertJsonPath('posted', 1)
        ->assertJsonPath('review', 7)
        ->assertJsonPath('document_id', 'EFT 491 260001035963');

    $claim = BillingClaimAudit::withoutGlobalScopes()->where('invoice_number', 'ASHA04728994-01')->first();
    expect((float) $claim->paid_amount)->toBe(1596.38)
        ->and($claim->billing_status)->toBe(BillingClaimAudit::BILLING_PAID)
        ->and($claim->payer_reference)->toBe('EFT 491 260001035963');

    expect(PaymentMatchReview::withoutGlobalScopes()->where('organization_id', $org->id)->count())->toBe(7);
});

test('api lines import accepts sigma field names and posts payment', function () {
    [$org] = actingBillingAdmin();
    $client = $this->createClient($org->id, ['first_name' => 'Susan', 'last_name' => 'Keshavarzi']);
    billingClaimAuditRecord($org->id, $client->id, [
        'program_type' => BillingClaimAudit::PROGRAM_DHS,
        'invoice_number' => 'ASHA04689928-01',
        'total_amount' => 1041.03,
        'billing_status' => BillingClaimAudit::BILLING_PENDING_PAYMENT,
        'claim_status' => BillingClaimAudit::STATUS_AWAITING_PAYMENT,
        'billing_period' => '2026-07-01',
    ]);

    $this->postJson(route('api.billing.sigma.import.lines'), [
        'lines' => [[
            'client_name' => 'SUSAN KESHAVARZI',
            'invoice_number' => 'ASHA04689928-01',
            'line_amount' => 1041.03,
            'document_id' => 'EFT 491 260000967484',
            'check_eft_date' => '9/3/2026',
            'svc_start' => '7/1/2026',
            'svc_end' => '7/31/2026',
        ]],
    ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('posted', 1)
        ->assertJsonPath('review', 0)
        ->assertJsonPath('document_id', 'EFT 491 260000967484');

    $claim = BillingClaimAudit::withoutGlobalScopes()->where('invoice_number', 'ASHA04689928-01')->first();
    expect((float) $claim->paid_amount)->toBe(1041.03)
        ->and($claim->payer_reference)->toBe('EFT 491 260000967484');
});

test('api statement upload stores pdf without posting payments', function () {
    [$org] = actingBillingAdmin();
    $beforeClaims = BillingClaimAudit::withoutGlobalScopes()->where('organization_id', $org->id)->count();

    $pdf = new UploadedFile(
        base_path('tests/Fixtures/sigma/eft_statement_sample.pdf'),
        '2026-09-04_9016772973_1734.26.pdf',
        'application/pdf',
        null,
        true
    );

    $this->post(route('api.billing.sigma.statement'), [
        'file' => $pdf,
        'document_id' => 'EFT 491 260000967484',
        'check_eft_no' => '202609016772973',
        'check_eft_date' => '2026-09-03',
        'check_eft_amount' => 1734.26,
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('statement.document_id', 'EFT 491 260000967484')
        ->assertJsonPath('statement.check_eft_no', '202609016772973')
        ->assertJsonPath('statement.check_eft_amount', 1734.26)
        ->assertJsonPath('statement.original_name', '2026-09-04_9016772973_1734.26.pdf');

    expect(SigmaStatement::query()->where('organization_id', $org->id)->count())->toBe(1)
        ->and(BillingClaimAudit::withoutGlobalScopes()->where('organization_id', $org->id)->count())->toBe($beforeClaims);

    $statement = SigmaStatement::query()->first();
    Storage::disk('local')->assertExists($statement->path);
});

test('api statement upload fills metadata from sigma filename when fields omitted', function () {
    actingBillingAdmin();

    $pdf = new UploadedFile(
        base_path('tests/Fixtures/sigma/eft_statement_sample.pdf'),
        '2026-09-04_9016772973_1734.26.pdf',
        'application/pdf',
        null,
        true
    );

    $this->post(route('api.billing.sigma.statement'), [
        'file' => $pdf,
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('statement.check_eft_no', '9016772973')
        ->assertJsonPath('statement.check_eft_amount', 1734.26)
        ->assertJsonPath('statement.check_eft_date', '2026-09-04');
});

test('csv import with attached statement stores pdf linked to eft document id', function () {
    [$org] = actingBillingAdmin();
    seedMatchedDhsClaim($org->id);

    $csv = new UploadedFile(
        base_path('tests/Fixtures/sigma/eft_sample.csv'),
        'eft_sample.csv',
        'text/csv',
        null,
        true
    );
    $pdf = new UploadedFile(
        base_path('tests/Fixtures/sigma/eft_statement_sample.pdf'),
        '2026-09-04_9016772973_1734.26.pdf',
        'application/pdf',
        null,
        true
    );

    $this->post(route('api.billing.sigma.import'), [
        'file' => $csv,
        'statement' => $pdf,
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('posted', 1)
        ->assertJsonPath('statement.document_id', 'EFT 491 260001035963');

    $statement = SigmaStatement::query()->where('organization_id', $org->id)->first();
    expect($statement)->not->toBeNull()
        ->and($statement->document_id)->toBe('EFT 491 260001035963')
        ->and($statement->source)->toBe('import');
});

test('list and download sigma statements', function () {
    [$org] = actingBillingAdmin();

    $pdf = new UploadedFile(
        base_path('tests/Fixtures/sigma/eft_statement_sample.pdf'),
        '2026-09-04_9016772973_1734.26.pdf',
        'application/pdf',
        null,
        true
    );

    $create = $this->post(route('api.billing.sigma.statement'), [
        'file' => $pdf,
        'document_id' => 'EFT 491 260000967484',
    ], ['Accept' => 'application/json'])->assertCreated();

    $id = $create->json('statement.id');

    $this->getJson(route('api.billing.sigma.statements.index'))
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $id);

    $this->get(route('api.billing.sigma.statements.download', $id))
        ->assertOk()
        ->assertHeader('content-disposition');
});

test('statement download is scoped to organization', function () {
    [$orgA] = actingBillingAdmin();

    $pdf = new UploadedFile(
        base_path('tests/Fixtures/sigma/eft_statement_sample.pdf'),
        'statement.pdf',
        'application/pdf',
        null,
        true
    );
    $id = $this->post(route('api.billing.sigma.statement'), ['file' => $pdf], ['Accept' => 'application/json'])
        ->json('statement.id');

    $orgB = $this->createOrganization();
    $adminB = grantEditBillingClaims($this->createUser(User::ROLE_ADMIN, ['organization_id' => $orgB->id]));
    Sanctum::actingAs($adminB);

    $this->getJson(route('api.billing.sigma.statements.download', $id))
        ->assertNotFound();

    expect(SigmaStatement::query()->where('organization_id', $orgA->id)->whereKey($id)->exists())->toBeTrue();
});

test('reject non-pdf on statement endpoint and pdf-only on payment import', function () {
    actingBillingAdmin();

    $csv = new UploadedFile(
        base_path('tests/Fixtures/sigma/eft_sample.csv'),
        'eft_sample.csv',
        'text/csv',
        null,
        true
    );

    $this->post(route('api.billing.sigma.statement'), [
        'file' => $csv,
    ], ['Accept' => 'application/json'])->assertStatus(422);

    $pdf = new UploadedFile(
        base_path('tests/Fixtures/sigma/eft_statement_sample.pdf'),
        'advice.pdf',
        'application/pdf',
        null,
        true
    );

    $this->post(route('api.billing.sigma.import'), [
        'file' => $pdf,
    ], ['Accept' => 'application/json'])->assertStatus(422);
});

test('agent route aliases for sigma import and statement exist', function () {
    expect(route('api.agent.billing.sigma.import'))->toContain('/api/agent/v1/billing/sigma/import')
        ->and(route('api.agent.billing.sigma.statement'))->toContain('/api/agent/v1/billing/sigma/statement');
});
