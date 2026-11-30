<?php

use App\Models\Client;
use App\Models\IntegrationCredential;
use App\Services\CredentialVaultService;
use Database\Seeders\HhaMiTestPatientsSeeder;
use Illuminate\Support\Facades\Artisan;

beforeEach(fn () => seedModuleBasics());

test('hha configure-mi-qa upserts vault from env and can seed dummy patients', function () {
    config([
        'hha.client_id' => 'serenity-qa-client',
        'hha.client_secret' => 'serenity-qa-secret',
        'hha.provider_tax_id' => '393517913',
        'hha.payer_id' => 'MI73',
        'hha.scope' => 'write:aggregator',
        'hha.attestation_status' => 'pending',
    ]);

    Artisan::call('hha:configure-mi-qa', ['--force' => true, '--seed-patients' => true]);

    $summary = app(CredentialVaultService::class)->summaryForView()[IntegrationCredential::KEY_HHA];

    expect($summary['configured'])->toBeTrue()
        ->and($summary['metadata']['payer_id'] ?? null)->toBe('MI73')
        ->and($summary['metadata']['provider_tax_id'] ?? null)->toBe('393517913')
        ->and($summary['metadata']['environment'] ?? null)->toBe('implementation')
        ->and($summary['metadata']['attestation_status'] ?? null)->toBe('pending');

    expect(
        Client::withoutGlobalScopes()->where('member_id', '911111111')->exists()
    )->toBeTrue();
});

test('hha mi test patients seeder is idempotent', function () {
    $this->seed(HhaMiTestPatientsSeeder::class);
    $this->seed(HhaMiTestPatientsSeeder::class);

    expect(
        Client::withoutGlobalScopes()
            ->whereIn('member_id', ['911111111', '922222222', '933333333', '944444444', '955555555'])
            ->count()
    )->toBe(5);
});
