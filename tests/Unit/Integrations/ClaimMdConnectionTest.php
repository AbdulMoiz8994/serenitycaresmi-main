<?php

use App\Models\GlobalIntegrationHealth;
use App\Models\IntegrationCredential;
use App\Services\Directory\IntegrationConnectionTestService;
use Illuminate\Support\Facades\Http;

const CLAIMMD_RESPONSE_URL = 'https://svc.claim.md/services/response/';

beforeEach(function () {
    Http::preventStrayRequests();
});

function claimMdKey(string $key = 'secret-account-key-123'): void
{
    IntegrationCredential::create(['key' => IntegrationCredential::KEY_CLAIMMD, 'api_key' => $key]);
}

function claimMdTest(): array
{
    return app(IntegrationConnectionTestService::class)->testCredentialKey(IntegrationCredential::KEY_CLAIMMD)->toArray();
}

test('claim.md test says not configured when no AccountKey is saved, and makes no request', function () {
    $payload = claimMdTest();

    expect($payload['success'])->toBeFalse()
        ->and($payload['status'])->toBe(GlobalIntegrationHealth::STATUS_NOT_CONFIGURED)
        ->and($payload['recommendation'])->toContain('Credential Vault');
    Http::assertNothingSent();
});

test('claim.md test passes when Claim.MD accepts the AccountKey', function () {
    claimMdKey();
    Http::fake([CLAIMMD_RESPONSE_URL => Http::response(['response' => []], 200)]);

    $payload = claimMdTest();

    expect($payload['success'])->toBeTrue()
        ->and($payload['status'])->toBe(GlobalIntegrationHealth::STATUS_CONNECTED)
        ->and(collect($payload['checks'])->every(fn (array $c) => $c['passed']))->toBeTrue();
    Http::assertSent(fn ($request) => $request->url() === CLAIMMD_RESPONSE_URL && $request['AccountKey'] === 'secret-account-key-123');
});

test('claim.md test fails with a clear message when Claim.MD rejects the key, and never shows the key', function () {
    claimMdKey();
    Http::fake([CLAIMMD_RESPONSE_URL => Http::response(['error' => 'Invalid AccountKey'], 200)]);

    $payload = claimMdTest();

    expect($payload['success'])->toBeFalse()
        ->and($payload['status'])->toBe(GlobalIntegrationHealth::STATUS_ERROR)
        ->and($payload['message'])->toContain('rejected')
        ->and(json_encode($payload))->not->toContain('secret-account-key-123');
});

test('claim.md test fails on an HTTP error, an unreadable answer, or no connection', function () {
    claimMdKey();

    Http::fake([CLAIMMD_RESPONSE_URL => Http::response('Server error', 500)]);
    expect(claimMdTest()['success'])->toBeFalse();

    Http::fake([CLAIMMD_RESPONSE_URL => Http::response('<html>login page</html>', 200)]);
    expect(claimMdTest()['success'])->toBeFalse();

    Http::fake([CLAIMMD_RESPONSE_URL => fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout')]);
    expect(claimMdTest()['success'])->toBeFalse();
});
