<?php

use App\Services\HHA\HHAPhase1TestService;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => seedModuleBasics());

// Scenarios 2-001..10-001 now refuse real data unless allow_real_data is passed (the tests below pass it
// because they build ordinary non-dummy rows). Dummy-data behaviour is in HHAPhase1DummyDataTest.php.

test('hha phase1 test 1-001 authenticates via identity connect token', function () {
    config([
        'hha.api_url' => 'https://implementation.hhaexchange.com',
        'hha.token_url' => 'https://implementation.hhaexchange.com/identity/connect/token',
        'hha.client_id' => 'hha-id',
        'hha.client_secret' => 'hha-secret',
        'hha.scope' => 'write:aggregator',
        'hha.attestation_status' => 'approved',
    ]);

    Http::fake([
        'https://implementation.hhaexchange.com/identity/connect/token' => Http::response([
            'access_token' => 'phase1-token',
            'expires_in' => 1800,
        ], 200),
    ]);

    $result = app(HHAPhase1TestService::class)->run('1-001');

    expect($result['success'])->toBeTrue()
        ->and($result['scenario'])->toBe('1-001');
});

test('hha phase1 test 9-001 expects http 400 when provider tax id missing', function () {
    config([
        'hha.api_url' => 'https://implementation.hhaexchange.com',
        'hha.token_url' => 'https://implementation.hhaexchange.com/identity/connect/token',
        'hha.client_id' => 'hha-id',
        'hha.client_secret' => 'hha-secret',
        'hha.attestation_status' => 'approved',
        'hha.provider_tax_id' => '331930284',
    ]);

    Http::fake([
        'https://implementation.hhaexchange.com/identity/connect/token' => Http::response([
            'access_token' => 'phase1-token',
            'expires_in' => 1800,
        ], 200),
        'https://implementation.hhaexchange.com/api/v2/caregivers' => Http::response([
            'transactionId' => 'tx-err',
            'message' => 'providerTaxId required',
        ], 400),
    ]);

    $org = $this->createOrganization(['tax_id_ein' => '331930284']);
    $employee = $this->createEmployee($org->id, [
        'date_of_birth' => '1985-09-19',
        'hire_date' => '2020-10-01',
    ]);

    $result = app(HHAPhase1TestService::class)->run('9-001', ['employee_id' => $employee->id, 'allow_real_data' => true]);

    expect($result['success'])->toBeTrue()
        ->and($result['scenario'])->toBe('9-001');
});

test('hha phase1 test 4-001 and 4-002 export batch visits with verified office NPI and polls EVVMSID', function () {
    config([
        'hha.api_url' => 'https://implementation.hhaexchange.com',
        'hha.token_url' => 'https://implementation.hhaexchange.com/identity/connect/token',
        'hha.client_id' => 'hha-id',
        'hha.client_secret' => 'hha-secret',
        'hha.scope' => 'write:aggregator',
        'hha.attestation_status' => 'approved',
        'hha.provider_tax_id' => '393517913',
        'hha.payer_id' => 'MI73',
        'hha.office_npi' => '1679459770',
    ]);

    Http::fake([
        'https://implementation.hhaexchange.com/identity/connect/token' => Http::response([
            'access_token' => 'phase1-token',
            'expires_in' => 1800,
        ], 200),
        'https://implementation.hhaexchange.com/api/v2/visits' => Http::response([
            'transactionId' => 'tx-batch-test-4001',
            'message' => 'Accepted',
        ], 202),
        'https://implementation.hhaexchange.com/api/v2/visits/transactions/tx-batch-test-4001' => Http::response([
            'transactionId' => 'tx-batch-test-4001',
            'status' => 'completed',
            'evvmsid' => 'EVVMSID-MI-TEST-001',
        ], 200),
    ]);

    $org = $this->createOrganization(['tax_id_ein' => '393517913', 'agency_npi' => '1679459770']);
    $employee = $this->createEmployee($org->id, [
        'position' => 'Caregiver',
        'champs_provider_id' => '7654321',
    ]);
    $client = $this->createClient($org->id, [
        'member_id' => '911111111',
    ]);
    $schedule = $this->createSchedule($org->id, $client->id, $employee->id, [
        'actual_clock_in' => '2026-10-01 09:00:00',
        'actual_clock_out' => '2026-10-01 10:00:00',
        'start_time' => '09:00:00',
        'end_time' => '10:00:00',
    ]);

    $service = app(HHAPhase1TestService::class);

    // 4-001: Batch visit export
    $result4001 = $service->run('4-001', ['schedule_id' => $schedule->id, 'allow_real_data' => true]);
    expect($result4001['success'])->toBeTrue()
        ->and($result4001['scenario'])->toBe('4-001')
        ->and($result4001['details']['transaction_id'])->toBe('tx-batch-test-4001');

    Http::assertSent(function (\Illuminate\Http\Client\Request $request) {
        if ($request->url() === 'https://implementation.hhaexchange.com/api/v2/visits') {
            $data = $request->data();
            return isset($data[0]['office']['identifier'])
                && $data[0]['office']['identifier'] === '1679459770'
                && $data[0]['office']['qualifier'] === 'NPI'
                && $data[0]['providerTaxId'] === '393517913'
                && $data[0]['payerId'] === 'MI73';
        }
        return true;
    });

    // 4-002: Transaction status
    $result4002 = $service->run('4-002', ['transaction_id' => 'tx-batch-test-4001']);
    expect($result4002['success'])->toBeTrue()
        ->and($result4002['scenario'])->toBe('4-002')
        ->and($result4002['details']['evvmsid'])->toBe('EVVMSID-MI-TEST-001');
});

test('hha phase1 test 7-001 and 8-001 edit and delete visit using confirmed EVVMSID', function () {
    config([
        'hha.api_url' => 'https://implementation.hhaexchange.com',
        'hha.token_url' => 'https://implementation.hhaexchange.com/identity/connect/token',
        'hha.client_id' => 'hha-id',
        'hha.client_secret' => 'hha-secret',
        'hha.scope' => 'write:aggregator',
        'hha.attestation_status' => 'approved',
        'hha.provider_tax_id' => '393517913',
        'hha.payer_id' => 'MI73',
        'hha.office_npi' => '1679459770',
    ]);

    Http::fake([
        'https://implementation.hhaexchange.com/identity/connect/token' => Http::response([
            'access_token' => 'phase1-token',
            'expires_in' => 1800,
        ], 200),
        'https://implementation.hhaexchange.com/api/v2/visits/EVVMSID-MI-TEST-001' => Http::response([
            'transactionId' => 'tx-edit-001',
            'message' => 'Accepted',
        ], 202),
    ]);

    $org = $this->createOrganization(['tax_id_ein' => '393517913', 'agency_npi' => '1679459770']);
    $employee = $this->createEmployee($org->id, ['position' => 'Caregiver']);
    $client = $this->createClient($org->id, ['member_id' => '911111111']);
    $schedule = $this->createSchedule($org->id, $client->id, $employee->id, [
        'actual_clock_in' => '2026-10-01 09:00:00',
        'actual_clock_out' => '2026-10-01 10:00:00',
    ]);

    $service = app(HHAPhase1TestService::class);

    // 7-001: Edit visit
    $result7001 = $service->run('7-001', [
        'schedule_id' => $schedule->id,
        'evvmsid' => 'EVVMSID-MI-TEST-001',
        'allow_real_data' => true,
    ]);
    expect($result7001['success'])->toBeTrue()
        ->and($result7001['scenario'])->toBe('7-001');

    // 8-001: Delete visit
    $result8001 = $service->run('8-001', [
        'evvmsid' => 'EVVMSID-MI-TEST-001',
    ]);
    expect($result8001['success'])->toBeTrue()
        ->and($result8001['scenario'])->toBe('8-001');
});

test('hha phase1 test 2-001, 3-001, 5-001, 6-001 and 10-001 complete all Phase 1 scenarios', function () {
    config([
        'hha.api_url' => 'https://implementation.hhaexchange.com',
        'hha.token_url' => 'https://implementation.hhaexchange.com/identity/connect/token',
        'hha.client_id' => 'hha-id',
        'hha.client_secret' => 'hha-secret',
        'hha.scope' => 'write:aggregator',
        'hha.attestation_status' => 'approved',
        'hha.provider_tax_id' => '393517913',
        'hha.payer_id' => 'MI73',
        'hha.office_npi' => '1679459770',
    ]);

    Http::fake([
        'https://implementation.hhaexchange.com/identity/connect/token' => Http::response([
            'access_token' => 'phase1-token',
            'expires_in' => 1800,
        ], 200),
        'https://implementation.hhaexchange.com/api/v2/caregivers' => Http::response([
            'transactionId' => 'tx-caregiver-001',
            'message' => 'Accepted',
        ], 200),
        'https://implementation.hhaexchange.com/api/v2/visits' => Http::response([
            'transactionId' => 'tx-visit-001',
            'message' => 'Accepted',
        ], 202),
        'https://implementation.hhaexchange.com/api/v2/visits/transactions/tx-visit-001' => Http::response([
            'transactionId' => 'tx-visit-001',
            'status' => 'completed',
            'evvmsid' => 'EVVMSID-SINGLE-001',
        ], 200),
    ]);

    $org = $this->createOrganization(['tax_id_ein' => '393517913', 'agency_npi' => '1679459770']);
    $employee = $this->createEmployee($org->id, [
        'position' => 'Caregiver',
        'date_of_birth' => '1985-09-19',
        'hire_date' => '2020-10-01',
        'address' => '111 Park St, Detroit, MI 48201',
    ]);
    $client = $this->createClient($org->id, ['member_id' => '911111111']);
    $schedule = $this->createSchedule($org->id, $client->id, $employee->id, [
        'actual_clock_in' => '2026-10-01 09:00:00',
        'actual_clock_out' => '2026-10-01 10:00:00',
    ]);

    $service = app(HHAPhase1TestService::class);

    // 2-001: Create Caregiver
    $res2001 = $service->run('2-001', ['employee_id' => $employee->id, 'allow_real_data' => true]);
    expect($res2001['success'])->toBeTrue()
        ->and($res2001['scenario'])->toBe('2-001');

    // 3-001: Update Caregiver
    $res3001 = $service->run('3-001', ['employee_id' => $employee->id, 'allow_real_data' => true]);
    expect($res3001['success'])->toBeTrue()
        ->and($res3001['scenario'])->toBe('3-001');

    // 5-001: Single visit
    $res5001 = $service->run('5-001', ['schedule_id' => $schedule->id, 'allow_real_data' => true]);
    expect($res5001['success'])->toBeTrue()
        ->and($res5001['scenario'])->toBe('5-001');

    // 5-002: Single visit transaction status
    $res5002 = $service->run('5-002', ['transaction_id' => 'tx-visit-001']);
    expect($res5002['success'])->toBeTrue()
        ->and($res5002['scenario'])->toBe('5-002')
        ->and($res5002['details']['evvmsid'])->toBe('EVVMSID-SINGLE-001');

    // 6-001: Missed visit
    $res6001 = $service->run('6-001', ['schedule_id' => $schedule->id, 'allow_real_data' => true]);
    expect($res6001['success'])->toBeTrue()
        ->and($res6001['scenario'])->toBe('6-001');
});

test('hha phase1 test 10-001 expects http 400 when invalid hire date format is sent', function () {
    config([
        'hha.api_url' => 'https://implementation.hhaexchange.com',
        'hha.token_url' => 'https://implementation.hhaexchange.com/identity/connect/token',
        'hha.client_id' => 'hha-id',
        'hha.client_secret' => 'hha-secret',
        'hha.scope' => 'write:aggregator',
        'hha.attestation_status' => 'approved',
        'hha.provider_tax_id' => '393517913',
        'hha.payer_id' => 'MI73',
        'hha.office_npi' => '1679459770',
    ]);

    Http::fake([
        'https://implementation.hhaexchange.com/identity/connect/token' => Http::response([
            'access_token' => 'phase1-token',
            'expires_in' => 1800,
        ], 200),
        'https://implementation.hhaexchange.com/api/v2/caregivers' => Http::response([
            'transactionId' => 'tx-invalid-hire',
            'message' => 'Invalid hire date format',
        ], 400),
    ]);

    $org = $this->createOrganization(['tax_id_ein' => '393517913', 'agency_npi' => '1679459770']);
    $employee = $this->createEmployee($org->id, [
        'position' => 'Caregiver',
        'date_of_birth' => '1985-09-19',
        'hire_date' => '2020-10-01',
    ]);

    $service = app(HHAPhase1TestService::class);
    $res10001 = $service->run('10-001', ['employee_id' => $employee->id, 'allow_real_data' => true]);

    expect($res10001['success'])->toBeTrue()
        ->and($res10001['scenario'])->toBe('10-001');
});
