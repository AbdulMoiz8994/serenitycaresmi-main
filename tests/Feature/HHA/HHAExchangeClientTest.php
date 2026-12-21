<?php

use App\Services\HHA\HHAExchangeClient;
use App\Services\HHA\HHAPhase1TestService;
use App\Services\HHA\HHASyncService;
use Illuminate\Support\Facades\Http;

test('hha client reports pending attestation when oauth works but attestation not approved', function () {
    config([
        'hha.attestation_status' => 'pending',
        'hha.client_id' => 'test-client-id',
        'hha.client_secret' => 'test-client-secret',
        'hha.token_url' => 'https://implementation.hhaexchange.com/identity/connect/token',
        'hha.scope' => 'write:aggregator',
    ]);

    Http::fake([
        'https://implementation.hhaexchange.com/identity/connect/token' => Http::response([
            'access_token' => 'token-123',
            'expires_in' => 1800,
        ], 200),
    ]);

    $status = app(HHAExchangeClient::class)->getConnectionStatus();

    expect($status['connected'])->toBeFalse()
        ->and($status['oauth_ok'])->toBeTrue()
        ->and($status['status'])->toBe('pending_attestation');
});

test('hha export visit returns pending when attestation not approved even if oauth works', function () {
    config([
        'hha.attestation_status' => 'pending',
        'hha.client_id' => 'test-client-id',
        'hha.client_secret' => 'test-client-secret',
        'hha.token_url' => 'https://implementation.hhaexchange.com/identity/connect/token',
    ]);

    Http::fake([
        'https://implementation.hhaexchange.com/identity/connect/token' => Http::response([
            'access_token' => 'token-123',
            'expires_in' => 1800,
        ], 200),
    ]);

    $result = app(HHAExchangeClient::class)->exportVisit(['visit_id' => 1]);

    expect($result['success'])->toBeFalse()
        ->and($result['status'])->toBe('pending_attestation');
});

test('hha client exposes guzzle proxy options when HHA_HTTP_PROXY is set', function () {
    config(['hha.http_proxy' => '']);
    expect(app(HHAExchangeClient::class)->guzzleOptions())->toBe([]);

    config(['hha.http_proxy' => 'socks5://127.0.0.1:1080']);
    expect(app(HHAExchangeClient::class)->guzzleOptions())->toBe([
        'proxy' => 'socks5://127.0.0.1:1080',
    ]);
});

test('hha connection test acquires oauth token with scope write aggregator', function () {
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
            'access_token' => 'token-123',
            'expires_in' => 1800,
            'token_type' => 'Bearer',
        ], 200),
    ]);

    $status = app(HHAExchangeClient::class)->getConnectionStatus();

    expect($status['connected'])->toBeTrue()
        ->and($status['status'])->toBe('connected');

    Http::assertSent(function ($request) {
        return $request->url() === 'https://implementation.hhaexchange.com/identity/connect/token'
            && $request['grant_type'] === 'client_credentials'
            && $request['scope'] === 'write:aggregator'
            && $request['client_id'] === 'hha-id'
            && $request['client_secret'] === 'hha-secret';
    });
});

test('hha sync caregiver posts to v2 api when connected', function () {
    config([
        'hha.api_url' => 'https://implementation.hhaexchange.com',
        'hha.token_url' => 'https://implementation.hhaexchange.com/identity/connect/token',
        'hha.client_id' => 'hha-id',
        'hha.client_secret' => 'hha-secret',
        'hha.scope' => 'write:aggregator',
        'hha.attestation_status' => 'approved',
        'hha.endpoints.caregivers' => '/api/v2/caregivers',
    ]);

    Http::fake([
        'https://implementation.hhaexchange.com/identity/connect/token' => Http::response([
            'access_token' => 'token-123',
            'expires_in' => 1800,
        ]),
        'https://implementation.hhaexchange.com/api/v2/caregivers' => Http::response([
            'transactionId' => 'tx-cg-1',
        ], 200),
    ]);

    $result = app(HHAExchangeClient::class)->syncCaregiver([
        'providerTaxId' => '331930284',
        'qualifier' => 'ExternalID',
        'externalID' => '7',
        'ssn' => '999999999',
        'dateOfBirth' => '1985-09-19',
        'lastName' => 'Doe',
        'firstName' => 'John',
        'gender' => 'Other',
        'type' => 'Both',
        'professionalLicenseNumber' => '999999999999',
        'hireDate' => '2020-10-01',
    ]);

    expect($result['success'])->toBeTrue()
        ->and($result['transaction_id'])->toBe('tx-cg-1')
        ->and($result['http_status'])->toBe(200);
});

test('hha export visit accepts 202 and returns transaction id', function () {
    config([
        'hha.api_url' => 'https://implementation.hhaexchange.com',
        'hha.token_url' => 'https://implementation.hhaexchange.com/identity/connect/token',
        'hha.client_id' => 'hha-id',
        'hha.client_secret' => 'hha-secret',
        'hha.attestation_status' => 'approved',
        'hha.endpoints.visits' => '/api/v2/visits',
    ]);

    Http::fake([
        'https://implementation.hhaexchange.com/identity/connect/token' => Http::response([
            'access_token' => 'token-123',
            'expires_in' => 1800,
        ]),
        'https://implementation.hhaexchange.com/api/v2/visits' => Http::response([
            'transactionId' => 'tx-visit-1',
        ], 202),
    ]);

    $result = app(HHAExchangeClient::class)->exportVisit([
        'visits' => [['externalVisitId' => '1']],
    ]);

    expect($result['success'])->toBeTrue()
        ->and($result['transaction_id'])->toBe('tx-visit-1')
        ->and($result['http_status'])->toBe(202);
});

test('hha get transaction returns evvmsid', function () {
    config([
        'hha.api_url' => 'https://implementation.hhaexchange.com',
        'hha.token_url' => 'https://implementation.hhaexchange.com/identity/connect/token',
        'hha.client_id' => 'hha-id',
        'hha.client_secret' => 'hha-secret',
        'hha.attestation_status' => 'approved',
    ]);

    Http::fake([
        'https://implementation.hhaexchange.com/identity/connect/token' => Http::response([
            'access_token' => 'token-123',
            'expires_in' => 1800,
        ]),
        'https://implementation.hhaexchange.com/api/v2/visits/transactions/tx-1' => Http::response([
            'evvmsid' => 'evv-uuid-1',
        ], 200),
    ]);

    $result = app(HHAExchangeClient::class)->getTransaction('tx-1');

    expect($result['success'])->toBeTrue()
        ->and($result['evvmsid'])->toBe('evv-uuid-1');
});

test('hha normalizes api base url by stripping api version path', function () {
    $client = app(HHAExchangeClient::class);

    expect($client->normalizeApiBaseUrl('https://implementation.hhaexchange.com/api/v2/'))
        ->toBe('https://implementation.hhaexchange.com')
        ->and($client->normalizeApiBaseUrl('https://implementation.hhaexchange.com/api/v1'))
        ->toBe('https://implementation.hhaexchange.com')
        ->and($client->normalizeApiBaseUrl('https://implementation.hhaexchange.com'))
        ->toBe('https://implementation.hhaexchange.com');
});

test('hha client reports missing credentials when attestation approved but no creds', function () {
    config([
        'hha.attestation_status' => 'approved',
        'hha.client_id' => null,
        'hha.client_secret' => null,
    ]);

    $status = app(HHAExchangeClient::class)->getConnectionStatus();

    expect($status['connected'])->toBeFalse()
        ->and($status['status'])->toBe('missing_credentials');
});


test('hha parseAddress handles city-state without comma', function () {
    $sync = app(HHASyncService::class);

    expect($sync->parseAddress('111 Park St, Detroit MI'))->toMatchArray([
        'addressLine1' => '111 Park St',
        'city' => 'Detroit',
        'state' => 'MI',
    ])->and($sync->parseAddress('4705 11th St, Gulfport, MI 39501'))->toMatchArray([
        'addressLine1' => '4705 11th St',
        'city' => 'Gulfport',
        'state' => 'MI',
        'zipcode' => '39501',
    ]);
});

test('hha serviceAddressForClient merges structured city state zip', function () {
    $org = test()->createOrganization();
    $client = test()->createClient($org->id, [
        'address' => '4705 11th St #1',
        'city' => 'Gulfport',
        'state' => 'MI',
        'zip' => '39501',
    ]);

    expect(app(HHASyncService::class)->serviceAddressForClient($client))->toMatchArray([
        'addressLine1' => '4705 11th St #1',
        'city' => 'Gulfport',
        'state' => 'MI',
        'zipcode' => '39501',
    ]);
});

test('hha phase1 runtime restores attestation after run', function () {
    config(['hha.attestation_status' => 'pending']);

    Http::fake([
        'https://implementation.hhaexchange.com/identity/connect/token' => Http::response([
            'access_token' => 'phase1-token',
            'expires_in' => 1800,
        ], 200),
    ]);

    config([
        'hha.client_id' => 'hha-id',
        'hha.client_secret' => 'hha-secret',
        'hha.token_url' => 'https://implementation.hhaexchange.com/identity/connect/token',
        'hha.scope' => 'write:aggregator',
    ]);

    $result = app(HHAPhase1TestService::class)->run('1-001');

    expect($result['success'])->toBeTrue()
        ->and(config('hha.attestation_status'))->toBe('pending');
});

test('hha sync service builds official caregiver payload shape', function () {
    $org = test()->createOrganization([
        'tax_id_ein' => '331930284',
        'agency_npi' => '1619784667',
    ]);
    $employee = test()->createEmployee($org->id, [
        'first_name' => 'Jane',
        'last_name' => 'Care',
        'date_of_birth' => '1990-05-01',
        'hire_date' => '2020-10-01',
        'gender' => 'Female',
    ]);

    config([
        'hha.provider_tax_id' => '331930284',
        'hha.payer_id' => 'MI73',
    ]);

    $payload = app(HHASyncService::class)->buildCaregiverPayload($employee);

    expect($payload)->toHaveKeys([
        'providerTaxId',
        'qualifier',
        'externalID',
        'ssn',
        'dateOfBirth',
        'lastName',
        'firstName',
        'gender',
        'type',
        'professionalLicenseNumber',
        'hireDate',
    ])
        ->and($payload['qualifier'])->toBe('ExternalID')
        ->and($payload['type'])->toBe('Both')
        ->and($payload['ssn'])->toBe('999999999')
        ->and($payload['hireDate'])->toBe('2020-10-01');
});

test('hha caregiver payload sends state and zip from the chart columns', function () {
    $org = test()->createOrganization(['tax_id_ein' => '123456789']);
    $employee = test()->createEmployee($org->id, [
        'address' => '13615 Michigan Ave',
        'city' => 'Dearborn',
        'state' => 'mi',
        'zip_code' => '48126',
    ]);

    $address = app(HHASyncService::class)->buildCaregiverPayload($employee)['address'];

    expect($address)->toBe([
        'city' => 'Dearborn',
        'state' => 'MI',
        'zipcode' => '48126',
        'addressLine1' => '13615 Michigan Ave',
    ]);
});
