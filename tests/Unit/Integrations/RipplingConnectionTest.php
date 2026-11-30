<?php

use App\Models\IntegrationCredential;
use App\Services\Directory\IntegrationConnectionTestService;
use App\Services\Payroll\RipplingClient;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['rippling.api_token' => null]);
});

test('rippling test says not configured when no API token is saved', function () {
    Http::fake();

    $result = app(IntegrationConnectionTestService::class)
        ->testCredentialKey(IntegrationCredential::KEY_RIPPLING)
        ->toArray();

    expect($result['status'] ?? $result['ok'] ?? null)->not->toBeTrue();
    Http::assertNothingSent();
});

test('rippling client connection passes when companies endpoint accepts the token', function () {
    config(['rippling.api_token' => 'test-rippling-token']);

    Http::fake([
        'https://rest.ripplingapis.com/companies/*' => Http::response([
            'results' => [['id' => '1', 'name' => 'Serenity In Home Care']],
            'next_link' => null,
        ], 200),
    ]);

    $connection = app(RipplingClient::class)->testConnection();

    expect($connection['success'])->toBeTrue()
        ->and($connection['message'])->toContain('Serenity In Home Care');

    Http::assertSent(fn ($request) => str_contains($request->url(), '/companies/')
        && $request->hasHeader('Authorization', 'Bearer test-rippling-token'));
});
