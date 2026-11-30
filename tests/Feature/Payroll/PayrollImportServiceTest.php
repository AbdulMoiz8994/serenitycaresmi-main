<?php

use App\Models\PayRecord;
use App\Models\Permission;
use App\Models\User;
use App\Services\Payroll\PayrollImportService;
use App\Support\Access;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => $this->seed(RolesAndPermissionsSeeder::class));

function grantHistoryImportPerms(User $user): User
{
    $ids = Permission::whereIn('slug', ['view_payroll', 'run_payroll'])->pluck('id');
    $now = now();
    foreach ($ids as $id) {
        DB::table('permission_user')->updateOrInsert(
            ['user_id' => $user->id, 'permission_id' => $id],
            ['granted' => 1, 'created_at' => $now, 'updated_at' => $now]
        );
    }
    Access::forget($user->id);

    return $user->fresh();
}

function paystubsFixturePath(): string
{
    return base_path('tests/Fixtures/payroll/paystubs_sample.csv');
}

function paystubsUpload(): UploadedFile
{
    return new UploadedFile(paystubsFixturePath(), 'paystubs.csv', 'text/csv', null, true);
}

test('preview paystubs does not write pay records', function () {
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
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);

    $before = PayRecord::withoutGlobalScopes()->count();
    $res = app(PayrollImportService::class)->importFromUploadedFile(paystubsUpload(), $org->id, $admin, true);

    expect($res['format'])->toBe('paystubs')
        ->and($res['added'])->toBe(5)
        ->and($res['multi_month'])->toBe(1)
        ->and(count($res['problems']))->toBeGreaterThanOrEqual(1)
        ->and(PayRecord::withoutGlobalScopes()->count())->toBe($before);
});

test('import paystubs creates paid external records with paycheck id and pay method', function () {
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
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);

    $res = app(PayrollImportService::class)->importFromUploadedFile(paystubsUpload(), $org->id, $admin, false);

    expect($res['added'])->toBe(5)
        ->and($res['skipped'])->toBe(0);

    $check = PayRecord::withoutGlobalScopes()->where('external_paycheck_id', 'pc-reem-001')->first();
    expect($check)->not->toBeNull()
        ->and($check->status)->toBe(PayRecord::STATUS_PAID)
        ->and($check->record_type)->toBe(PayRecord::RECORD_EXTERNAL)
        ->and((float) $check->gross)->toBe(920.64)
        ->and((float) $check->net)->toBe(772.35)
        ->and($check->pay_method)->toBe(PayRecord::PAY_METHOD_CHECK)
        ->and($check->check_number)->toBe('60046')
        ->and($check->employee_tax)->toBeNull()
        ->and($check->employer_tax)->toBeNull()
        ->and($check->period_key)->toBe('2025-08')
        ->and(optional($check->pay_period_start)->toDateString())->toBe('2025-08-01')
        ->and(optional($check->pay_period_end)->toDateString())->toBe('2025-08-31');

    $dd = PayRecord::withoutGlobalScopes()->where('external_paycheck_id', 'pc-reem-002')->first();
    expect($dd->pay_method)->toBe(PayRecord::PAY_METHOD_DIRECT_DEPOSIT);

    $neg = PayRecord::withoutGlobalScopes()->where('external_paycheck_id', 'pc-reem-neg')->first();
    expect((float) $neg->gross)->toBe(-680.05);

    $multi = PayRecord::withoutGlobalScopes()->where('external_paycheck_id', 'pc-reem-multi')->first();
    expect($multi->period_key)->toBe('2025-06')
        ->and(collect($multi->lifecycle_events ?? [])->pluck('label')->join(' '))->toContain('multi-month');
});

test('reimport same paycheck id is idempotent', function () {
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
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);
    $svc = app(PayrollImportService::class);

    $first = $svc->importFromUploadedFile(paystubsUpload(), $org->id, $admin, false);
    $second = $svc->importFromUploadedFile(paystubsUpload(), $org->id, $admin, false);

    expect($first['added'])->toBe(5)
        ->and($second['added'])->toBe(0)
        ->and($second['skipped'])->toBe(5)
        ->and(PayRecord::withoutGlobalScopes()->where('external_paycheck_id', 'like', 'pc-%')->count())->toBe(5);
});

test('ambiguous name without aw id is not imported', function () {
    $org = $this->createOrganization();
    $this->createEmployee($org->id, ['first_name' => 'Sam', 'last_name' => 'Smith']);
    $this->createEmployee($org->id, ['first_name' => 'Sam', 'last_name' => 'Smith']);
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);

    $csv = "paycheck_id,payroll_employee_id,employee_name,pay_date,pay_period_start,pay_period_end,hours,rate,gross,net,payment_method\n"
        ."pc-ambig-1,,\"SMITH, SAM\",9/12/2025,8/1/2025,8/31/2025,10,16,160,140,Check\n";
    $path = storage_path('app/testing-paystubs-ambig.csv');
    file_put_contents($path, $csv);
    $file = new UploadedFile($path, 'ambig.csv', 'text/csv', null, true);

    $res = app(PayrollImportService::class)->importFromUploadedFile($file, $org->id, $admin, false);

    expect($res['added'])->toBe(0)
        ->and(count($res['problems']))->toBe(1)
        ->and(PayRecord::withoutGlobalScopes()->where('external_paycheck_id', 'pc-ambig-1')->exists())->toBeFalse();

    @unlink($path);
});

test('aw employee id wins over name mismatch', function () {
    $org = $this->createOrganization();
    $matched = $this->createEmployee($org->id, [
        'first_name' => 'Correct',
        'last_name' => 'Person',
        'aw_employee_id' => '7770001',
    ]);
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);

    $csv = "paycheck_id,payroll_employee_id,employee_name,pay_date,pay_period_start,pay_period_end,hours,rate,gross,net,payment_method\n"
        ."pc-aw-win,7770001,\"WRONG, NAME\",9/12/2025,8/1/2025,8/31/2025,10,16,160,140,Check\n";
    $path = storage_path('app/testing-paystubs-aw.csv');
    file_put_contents($path, $csv);
    $file = new UploadedFile($path, 'aw.csv', 'text/csv', null, true);

    $res = app(PayrollImportService::class)->importFromUploadedFile($file, $org->id, $admin, false);
    $row = PayRecord::withoutGlobalScopes()->where('external_paycheck_id', 'pc-aw-win')->first();

    expect($res['added'])->toBe(1)
        ->and($row->employee_id)->toBe($matched->id);

    @unlink($path);
});

test('history import route preview works for paystubs fixture', function () {
    $org = $this->createOrganization();
    $this->createEmployee($org->id, [
        'first_name' => 'Reem',
        'last_name' => 'Abdelrahim',
        'aw_employee_id' => '9001001',
    ]);
    $admin = grantHistoryImportPerms($this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]));

    $this->actingAsWithTwoFactor($admin)
        ->post(route('payroll.history.import'), [
            'file' => paystubsUpload(),
            'preview' => '1',
        ])
        ->assertRedirect()
        ->assertSessionHas('status')
        ->assertSessionHas('history_result');

    expect(PayRecord::withoutGlobalScopes()->where('organization_id', $org->id)->count())->toBe(0);
});

test('alpine stage and chunk preview processes paystubs without writing', function () {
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
    $admin = grantHistoryImportPerms($this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]));

    $stage = $this->actingAsWithTwoFactor($admin)
        ->postJson(route('payroll.history.import.stage'), ['file' => paystubsUpload()])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('format', 'paystubs')
        ->json();

    expect($stage['payment_count'])->toBeGreaterThan(0)
        ->and($stage['token'])->not->toBeEmpty();

    $added = 0;
    $offset = 0;
    $done = false;
    while (! $done) {
        $chunk = $this->actingAsWithTwoFactor($admin)
            ->postJson(route('payroll.history.import.chunk'), [
                'token' => $stage['token'],
                'offset' => $offset,
                'limit' => 2,
                'preview' => true,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->json();

        $added += $chunk['added'];
        $offset = $chunk['next_offset'];
        $done = $chunk['done'];
        expect($chunk['activities'])->not->toBeEmpty();
    }

    expect($added)->toBe(5)
        ->and(PayRecord::withoutGlobalScopes()->where('organization_id', $org->id)->count())->toBe(0);
});

test('alpine chunk import writes paid records', function () {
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
    $admin = grantHistoryImportPerms($this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]));

    $stage = $this->actingAsWithTwoFactor($admin)
        ->postJson(route('payroll.history.import.stage'), ['file' => paystubsUpload()])
        ->assertOk()
        ->json();

    $offset = 0;
    $added = 0;
    do {
        $chunk = $this->actingAsWithTwoFactor($admin)
            ->postJson(route('payroll.history.import.chunk'), [
                'token' => $stage['token'],
                'offset' => $offset,
                'limit' => 10,
                'preview' => false,
            ])
            ->assertOk()
            ->json();
        $added += $chunk['added'];
        $offset = $chunk['next_offset'];
    } while (! $chunk['done']);

    expect($added)->toBe(5)
        ->and(PayRecord::withoutGlobalScopes()->where('external_paycheck_id', 'pc-reem-001')->exists())->toBeTrue();
});

test('legacy history sheet still imports via shared service', function () {
    $org = $this->createOrganization();
    $emp = $this->createEmployee($org->id, ['first_name' => 'Legacy', 'last_name' => 'Worker']);
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);

    $csv = "Caregiver,Month,Gross,Hours,Net,Pay date,Check #\n"
        ."Legacy Worker,2025-08,500.00,25,400.00,2025-09-12,12345\n";
    $path = storage_path('app/testing-legacy-history.csv');
    file_put_contents($path, $csv);
    $file = new UploadedFile($path, 'legacy.csv', 'text/csv', null, true);

    $res = app(PayrollImportService::class)->importFromUploadedFile($file, $org->id, $admin, false);
    $row = PayRecord::withoutGlobalScopes()->where('employee_id', $emp->id)->where('period_key', '2025-08')->first();

    expect($res['format'])->toBe('legacy')
        ->and($res['added'])->toBe(1)
        ->and((float) $row->gross)->toBe(500.0)
        ->and($row->check_number)->toBe('12345')
        ->and($row->employee_tax)->toBeNull();

    @unlink($path);
});

test('csv pdf_path resolves under payroll-imports/paystubs and attaches on import', function () {
    $org = $this->createOrganization();
    $this->createEmployee($org->id, [
        'first_name' => 'Saqia',
        'last_name' => 'Ahmed',
        'aw_employee_id' => '5756435',
    ]);
    $admin = grantHistoryImportPerms($this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]));

    $relDir = 'AHMED, SAQIA__5756435';
    $fileName = '2026-03-02_8rvF1Mgt+uIVvOsocdtmSw==.pdf';
    $dir = storage_path('app/payroll-imports/paystubs/'.$relDir);
    if (! is_dir($dir)) {
        mkdir($dir, 0775, true);
    }
    $abs = $dir.DIRECTORY_SEPARATOR.$fileName;
    file_put_contents($abs, '%PDF-1.4 stub');

    $csvPath = 'data\\paystubs\\AHMED, SAQIA__5756435\\2026-03-02_8rvF1Mgt%2BuIVvOsocdtmSw%3D%3D.pdf';
    $svc = app(PayrollImportService::class);

    $resolved = $svc->resolveLocalPaystubPath($csvPath);
    expect($resolved)->not->toBeNull()
        ->and(realpath((string) $resolved))->toBe(realpath($abs));

    $csv = "paycheck_id,payroll_employee_id,employee_name,pay_date,pay_period_start,pay_period_end,hours,rate,gross,net,payment_method,pdf_path\n"
        ."pc-stub-1,5756435,\"AHMED, SAQIA\",3/15/2026,3/1/2026,3/31/2026,10,16,160,140,Check,\"{$csvPath}\"\n";
    $tmp = storage_path('app/testing-paystubs-pdfpath.csv');
    file_put_contents($tmp, $csv);
    $file = new UploadedFile($tmp, 'stubs.csv', 'text/csv', null, true);

    $res = $svc->importFromUploadedFile($file, $org->id, $admin, false);
    $row = PayRecord::withoutGlobalScopes()->where('external_paycheck_id', 'pc-stub-1')->first();

    expect($res['added'])->toBe(1)
        ->and($row)->not->toBeNull()
        ->and($row->stub_path)->not->toBeNull()
        ->and(str_starts_with((string) $row->stub_path, 'payroll/stubs/'))->toBeTrue()
        ->and(is_file(storage_path('app/'.$row->stub_path)))->toBeTrue();

    @unlink($tmp);
    @unlink($abs);
    @unlink(storage_path('app/'.$row->stub_path));
});

test('manual past payment persists through import service', function () {
    $org = $this->createOrganization();
    $emp = $this->createEmployee($org->id);
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);

    $out = app(PayrollImportService::class)->addPastPayment([
        'employee_id' => $emp->id,
        'client_id' => null,
        'month' => '2025-07',
        'hours' => 40,
        'gross' => 800,
        'net' => 700,
        'paid_date' => '2025-08-08',
        'check' => '99',
        'note' => 'manual',
        'pay_method' => PayRecord::PAY_METHOD_CHECK,
    ], PayrollImportService::HISTORY_MANUAL, $admin);

    expect($out['ok'])->toBeTrue();
    $row = PayRecord::withoutGlobalScopes()->find($out['id']);
    expect($row->status)->toBe(PayRecord::STATUS_PAID)
        ->and($row->pay_method)->toBe(PayRecord::PAY_METHOD_CHECK)
        ->and($row->employee_tax)->toBeNull();
});
