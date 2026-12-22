<?php

use App\Models\IntegrationCredential;
use App\Models\User;
use App\Services\CredentialVaultService;

beforeEach(fn () => seedModuleBasics());

function hhaVaultPayload(): array
{
    return ['credentials' => [[
        'key' => IntegrationCredential::KEY_HHA,
        'metadata' => [
            'environment' => 'implementation',
            'client_id' => 'switch-test-id',
            'client_secret' => 'switch-test-secret',
        ],
    ]]];
}

test('credential vault refuses to save without a code while the unlock switch is on', function () {
    config(['settings_unlock.required' => true]);
    $super = $this->createUser(User::ROLE_SUPER_ADMIN);

    $this->actingAsWithTwoFactor($super)
        ->post(route('settings.global.credential-vault'), hhaVaultPayload())
        ->assertRedirect()
        ->assertSessionHas('warning');

    expect(app(CredentialVaultService::class)->summaryForView()[IntegrationCredential::KEY_HHA]['configured'])->toBeFalse();
});

test('credential vault saves without a code when the unlock switch is off', function () {
    config(['settings_unlock.required' => false]);
    $super = $this->createUser(User::ROLE_SUPER_ADMIN);

    $this->actingAsWithTwoFactor($super)
        ->post(route('settings.global.credential-vault'), hhaVaultPayload())
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(app(CredentialVaultService::class)->summaryForView()[IntegrationCredential::KEY_HHA]['configured'])->toBeTrue();
});
