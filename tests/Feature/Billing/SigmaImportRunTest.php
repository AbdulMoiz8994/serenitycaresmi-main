<?php

use App\Jobs\ProcessSigmaImportRunJob;
use App\Models\BillingClaimAudit;
use App\Models\SigmaImportRun;
use App\Models\User;
use App\Services\SigmaBulkImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

function sigmaImportCsvUpload(): UploadedFile
{
    return new UploadedFile(
        base_path('tests/Fixtures/sigma/eft_sample.csv'),
        '2026-09-29_eft_sample.csv',
        'text/csv',
        null,
        true
    );
}

function actingSigmaBoardAdmin(): array
{
    $org = test()->createOrganization();
    $admin = test()->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

    return [$org, $admin];
}

test('start queues a sigma import run and returns progress payload', function () {
    Queue::fake();
    [$org, $admin] = actingSigmaBoardAdmin();

    $res = $this->actingAsWithTwoFactor($admin)
        ->post(route('billing-board.sigma-import.start'), [
            'file' => sigmaImportCsvUpload(),
        ], ['Accept' => 'application/json']);

    $res->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonStructure(['run_id', 'progress', 'progress_url', 'stop_url']);

    $runId = (int) $res->json('run_id');
    expect($runId)->toBeGreaterThan(0)
        ->and($res->json('progress.lines_total'))->toBe(8)
        ->and($res->json('progress.status'))->toBe(SigmaImportRun::STATUS_QUEUED);

    $run = SigmaImportRun::query()->findOrFail($runId);
    expect($run->organization_id)->toBe($org->id)
        ->and($run->lines_total)->toBe(8)
        ->and($run->summary['lines'] ?? [])->toHaveCount(8);

    Queue::assertPushed(ProcessSigmaImportRunJob::class, fn ($job) => $job->runId === $runId);
});

test('sync start processes fixture csv to completed with posted and review counts', function () {
    [$org, $admin] = actingSigmaBoardAdmin();
    $client = $this->createClient($org->id, ['first_name' => 'Nidhal', 'last_name' => 'Al Iedani']);
    billingClaimAuditRecord($org->id, $client->id, [
        'program_type' => BillingClaimAudit::PROGRAM_DHS,
        'invoice_number' => 'ASHA04728994-01',
        'total_amount' => 1596.38,
        'billing_status' => BillingClaimAudit::BILLING_SUBMITTED,
        'claim_status' => BillingClaimAudit::STATUS_AWAITING_PAYMENT,
        'billing_period' => '2026-08-01',
    ]);

    $res = $this->actingAsWithTwoFactor($admin)
        ->post(route('billing-board.sigma-import.start'), [
            'file' => sigmaImportCsvUpload(),
        ], ['Accept' => 'application/json']);

    $res->assertOk()->assertJsonPath('ok', true);

    $run = SigmaImportRun::query()->findOrFail((int) $res->json('run_id'));
    expect($run->status)->toBe(SigmaImportRun::STATUS_COMPLETED)
        ->and($run->posted)->toBe(1)
        ->and($run->review)->toBe(7)
        ->and((float) $run->posted_amount)->toEqualWithDelta(1596.38, 0.01)
        ->and($run->progress_percent)->toBe(100)
        ->and($run->progressPayload()['done'])->toBeTrue();

    $progress = $this->actingAsWithTwoFactor($admin)
        ->getJson(route('billing-board.sigma-import.progress', $run));

    $progress->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('progress.status', SigmaImportRun::STATUS_COMPLETED)
        ->assertJsonPath('progress.posted', 1)
        ->assertJsonPath('progress.review', 7);
});

test('stop soft-cancels then force marks cancelled', function () {
    Queue::fake();
    [$org, $admin] = actingSigmaBoardAdmin();

    $start = $this->actingAsWithTwoFactor($admin)
        ->post(route('billing-board.sigma-import.start'), [
            'file' => sigmaImportCsvUpload(),
        ], ['Accept' => 'application/json'])
        ->assertOk();

    $run = SigmaImportRun::query()->findOrFail((int) $start->json('run_id'));
    $run->forceFill([
        'status' => SigmaImportRun::STATUS_RUNNING,
        'progress_stage' => 'matching',
        'progress_message' => 'Matching…',
    ])->save();

    $soft = $this->actingAsWithTwoFactor($admin)
        ->post(route('billing-board.sigma-import.stop', $run), [], ['Accept' => 'application/json']);

    $soft->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('forced', false)
        ->assertJsonPath('progress.cancel_requested', true)
        ->assertJsonPath('progress.done', false);

    $run->refresh();
    expect($run->status)->toBe(SigmaImportRun::STATUS_RUNNING)
        ->and($run->cancel_requested_at)->not->toBeNull();

    $force = $this->actingAsWithTwoFactor($admin)
        ->post(route('billing-board.sigma-import.stop', $run), [
            'force' => '1',
        ], ['Accept' => 'application/json']);

    $force->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('forced', true)
        ->assertJsonPath('progress.status', SigmaImportRun::STATUS_CANCELLED)
        ->assertJsonPath('progress.done', true);

    expect($run->fresh()->status)->toBe(SigmaImportRun::STATUS_CANCELLED);
});

test('second stop without force also force-cancels when already stopping', function () {
    Queue::fake();
    [, $admin] = actingSigmaBoardAdmin();

    $start = $this->actingAsWithTwoFactor($admin)
        ->post(route('billing-board.sigma-import.start'), [
            'file' => sigmaImportCsvUpload(),
        ], ['Accept' => 'application/json'])
        ->assertOk();

    $run = SigmaImportRun::query()->findOrFail((int) $start->json('run_id'));
    $run->forceFill([
        'status' => SigmaImportRun::STATUS_RUNNING,
        'cancel_requested_at' => now(),
    ])->save();

    $this->actingAsWithTwoFactor($admin)
        ->post(route('billing-board.sigma-import.stop', $run), [], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('forced', true)
        ->assertJsonPath('progress.status', SigmaImportRun::STATUS_CANCELLED);
});

test('org staff cannot read another orgs import run', function () {
    $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
    $this->withoutMiddleware(\App\Http\Middleware\AreaAccess::class);

    $orgA = $this->createOrganization();
    $orgB = $this->createOrganization();
    $adminB = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $orgB->id]);

    $role = \App\Models\Role::where('name', User::ROLE_ADMIN)->first();
    $permId = \App\Models\Permission::where('slug', 'edit_billing_claims_audit')->value('id');
    $role->permissions()->syncWithoutDetaching([$permId]);
    \App\Support\Access::forget($adminB->id);

    $run = SigmaImportRun::create([
        'organization_id' => $orgA->id,
        'status' => SigmaImportRun::STATUS_COMPLETED,
        'progress_percent' => 100,
        'lines_total' => 1,
        'summary' => [],
    ]);

    $this->actingAsWithTwoFactor($adminB->fresh())
        ->getJson(route('billing-board.sigma-import.progress', $run))
        ->assertNotFound();
});
