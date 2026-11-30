<?php

use App\Models\PayRecord;
use App\Models\Permission;
use App\Models\User;
use App\Support\Access;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

function grantRunPayroll(User $user): User
{
    $permId = Permission::where('slug', 'run_payroll')->value('id');
    DB::table('permission_user')->updateOrInsert(
        ['user_id' => $user->id, 'permission_id' => $permId],
        ['granted' => 1]
    );
    Access::forget($user->id);

    return $user;
}

function apiPaymentPayload(string $paycheckId = 'api-pc-1', string $awId = '9002001'): array
{
    return [
        'paycheck_id' => $paycheckId,
        'payroll_employee_id' => $awId,
        'employee_name' => 'Doe, Jane',
        'pay_period_start' => '2025-08-01',
        'pay_period_end' => '2025-08-31',
        'pay_date' => '2025-09-12',
        'hours' => 40,
        'rate' => 16,
        'gross' => 640,
        'net' => 520,
        'payment_method' => 'Direct Deposit',
        'check_number' => null,
        'earnings_detail' => 'Regular 40h x 16.0',
    ];
}

test('unauthenticated payroll import api is rejected', function () {
    $this->postJson(route('api.payroll.import'), [
        'preview' => true,
        'payments' => [apiPaymentPayload()],
    ])->assertUnauthorized();
});

test('user without run_payroll cannot import via api', function () {
    $org = $this->createOrganization();
    $staff = $this->createUser(User::ROLE_STAFF, ['organization_id' => $org->id]);
    Sanctum::actingAs($staff);

    $this->postJson(route('api.payroll.import'), [
        'preview' => true,
        'payments' => [apiPaymentPayload()],
    ])->assertForbidden();
});

test('api preview does not write pay records', function () {
    $org = $this->createOrganization();
    $this->createEmployee($org->id, [
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'aw_employee_id' => '9002001',
    ]);
    $admin = grantRunPayroll($this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]));
    Sanctum::actingAs($admin);

    $before = PayRecord::withoutGlobalScopes()->count();

    $this->postJson(route('api.payroll.import'), [
        'preview' => true,
        'payments' => [apiPaymentPayload()],
    ])
        ->assertOk()
        ->assertJsonPath('preview', true)
        ->assertJsonPath('format', 'api')
        ->assertJsonPath('added', 1)
        ->assertJsonPath('problems', []);

    expect(PayRecord::withoutGlobalScopes()->count())->toBe($before);
});

test('api import creates paid external pay record without inventing taxes', function () {
    $org = $this->createOrganization();
    $emp = $this->createEmployee($org->id, [
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'aw_employee_id' => '9002001',
    ]);
    $admin = grantRunPayroll($this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]));
    Sanctum::actingAs($admin);

    $this->postJson(route('api.payroll.import'), [
        'preview' => false,
        'payments' => [apiPaymentPayload('api-pc-persist')],
    ])
        ->assertOk()
        ->assertJsonPath('added', 1);

    $row = PayRecord::withoutGlobalScopes()->where('external_paycheck_id', 'api-pc-persist')->first();
    expect($row)->not->toBeNull()
        ->and($row->employee_id)->toBe($emp->id)
        ->and($row->status)->toBe(PayRecord::STATUS_PAID)
        ->and($row->adjustment_reason)->toBe(\App\Services\Payroll\PayrollImportService::HISTORY_API)
        ->and($row->pay_method)->toBe(PayRecord::PAY_METHOD_DIRECT_DEPOSIT)
        ->and((float) $row->gross)->toBe(640.0)
        ->and((float) $row->net)->toBe(520.0)
        ->and($row->employee_tax)->toBeNull()
        ->and($row->employer_tax)->toBeNull()
        ->and(optional($row->pay_period_start)->toDateString())->toBe('2025-08-01')
        ->and(optional($row->pay_period_end)->toDateString())->toBe('2025-08-31');
});

test('api import is idempotent on paycheck_id', function () {
    $org = $this->createOrganization();
    $this->createEmployee($org->id, [
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'aw_employee_id' => '9002001',
    ]);
    $admin = grantRunPayroll($this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]));
    Sanctum::actingAs($admin);

    $payload = ['preview' => false, 'payments' => [apiPaymentPayload('api-pc-dupe')]];

    $this->postJson(route('api.payroll.import'), $payload)->assertOk()->assertJsonPath('added', 1);
    $this->postJson(route('api.payroll.import'), $payload)->assertOk()->assertJsonPath('skipped', 1)->assertJsonPath('added', 0);
});

test('api unmatched employee goes to problems and is not imported', function () {
    $org = $this->createOrganization();
    $admin = grantRunPayroll($this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]));
    Sanctum::actingAs($admin);

    $this->postJson(route('api.payroll.import'), [
        'preview' => false,
        'payments' => [apiPaymentPayload('api-pc-miss', 'no-such-aw')],
    ])
        ->assertOk()
        ->assertJsonPath('added', 0)
        ->assertJsonCount(1, 'problems');

    expect(PayRecord::withoutGlobalScopes()->where('external_paycheck_id', 'api-pc-miss')->exists())->toBeFalse();
});

test('api file import accepts paystubs csv with preview', function () {
    $org = $this->createOrganization();
    $this->createEmployee($org->id, [
        'first_name' => 'Reem',
        'last_name' => 'Abdelrahim',
        'aw_employee_id' => '9001001',
    ]);
    $this->createEmployee($org->id, [
        'first_name' => 'Unique',
        'last_name' => 'Caregiver',
    ]);
    $admin = grantRunPayroll($this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]));
    Sanctum::actingAs($admin);

    $file = new UploadedFile(
        base_path('tests/Fixtures/payroll/paystubs_sample.csv'),
        'paystubs.csv',
        'text/csv',
        null,
        true
    );

    $this->post(route('api.payroll.import.file'), [
        'preview' => '1',
        'file' => $file,
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('preview', true)
        ->assertJsonPath('format', 'paystubs')
        ->assertJsonPath('added', 5);

    expect(PayRecord::withoutGlobalScopes()->where('organization_id', $org->id)->count())->toBe(0);
});

test('api attaches a single stub pdf by paycheck_id', function () {
    $org = $this->createOrganization();
    $this->createEmployee($org->id, [
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'aw_employee_id' => '9002001',
    ]);
    $admin = grantRunPayroll($this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]));
    Sanctum::actingAs($admin);

    $this->postJson(route('api.payroll.import'), [
        'preview' => false,
        'payments' => [apiPaymentPayload('api-stub-single')],
    ])->assertOk()->assertJsonPath('added', 1);

    $pdf = UploadedFile::fake()->create('jane-stub.pdf', 40, 'application/pdf');

    $this->post(route('api.payroll.import.stub'), [
        'paycheck_id' => 'api-stub-single',
        'file' => $pdf,
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('attached', 1)
        ->assertJsonPath('paycheck_id', 'api-stub-single');

    $row = PayRecord::withoutGlobalScopes()->where('external_paycheck_id', 'api-stub-single')->first();
    expect($row->stub_path)->not->toBeNull()
        ->and(is_file(storage_path('app/'.$row->stub_path)))->toBeTrue();
});

test('api attaches multiple stub pdfs by paycheck_ids map', function () {
    $org = $this->createOrganization();
    $this->createEmployee($org->id, [
        'first_name' => 'Jane',
        'last_name' => 'Doe',
        'aw_employee_id' => '9002001',
    ]);
    $admin = grantRunPayroll($this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]));
    Sanctum::actingAs($admin);

    $this->postJson(route('api.payroll.import'), [
        'preview' => false,
        'payments' => [
            apiPaymentPayload('api-stub-a'),
            array_merge(apiPaymentPayload('api-stub-b'), [
                'pay_period_start' => '2025-07-01',
                'pay_period_end' => '2025-07-31',
                'pay_date' => '2025-08-12',
            ]),
        ],
    ])->assertOk()->assertJsonPath('added', 2);

    $this->post(route('api.payroll.import.stubs'), [
        'files' => [
            UploadedFile::fake()->create('a.pdf', 20, 'application/pdf'),
            UploadedFile::fake()->create('b.pdf', 20, 'application/pdf'),
        ],
        'paycheck_ids' => ['api-stub-a', 'api-stub-b'],
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('mode', 'paycheck_id')
        ->assertJsonPath('attached', 2)
        ->assertJsonCount(0, 'unmatched');

    expect(PayRecord::withoutGlobalScopes()->where('external_paycheck_id', 'api-stub-a')->value('stub_path'))->not->toBeNull()
        ->and(PayRecord::withoutGlobalScopes()->where('external_paycheck_id', 'api-stub-b')->value('stub_path'))->not->toBeNull();
});

test('api stub library stores single and multiple pdfs', function () {
    $org = $this->createOrganization();
    $admin = grantRunPayroll($this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]));
    Sanctum::actingAs($admin);

    $rel = 'DOE, JANE__9002001/2025-09-12_single.pdf';

    $this->post(route('api.payroll.import.stub-library'), [
        'relative_path' => $rel,
        'file' => UploadedFile::fake()->create('single.pdf', 15, 'application/pdf'),
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('stored_count', 1)
        ->assertJsonPath('stored.0.csv_pdf_path', 'data\\paystubs\\DOE, JANE__9002001\\2025-09-12_single.pdf');

    $dest = storage_path('app/payroll-imports/paystubs/'.str_replace('/', DIRECTORY_SEPARATOR, $rel));
    expect(is_file($dest))->toBeTrue();

    $this->post(route('api.payroll.import.stub-library'), [
        'files' => [
            UploadedFile::fake()->create('m1.pdf', 10, 'application/pdf'),
            UploadedFile::fake()->create('m2.pdf', 10, 'application/pdf'),
        ],
        'relative_paths' => [
            'DOE, JANE__9002001/m1.pdf',
            'ABDELRAHIM, REEM__9001001/m2.pdf',
        ],
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('stored_count', 2)
        ->assertJsonPath('failed_count', 0);

    expect(is_file(storage_path('app/payroll-imports/paystubs/DOE, JANE__9002001/m1.pdf')))->toBeTrue()
        ->and(is_file(storage_path('app/payroll-imports/paystubs/ABDELRAHIM, REEM__9001001/m2.pdf')))->toBeTrue();
});

test('api stub attach returns 404 when paycheck is unknown', function () {
    $org = $this->createOrganization();
    $admin = grantRunPayroll($this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]));
    Sanctum::actingAs($admin);

    $this->post(route('api.payroll.import.stub'), [
        'paycheck_id' => 'does-not-exist',
        'file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
    ], ['Accept' => 'application/json'])
        ->assertNotFound();
});
