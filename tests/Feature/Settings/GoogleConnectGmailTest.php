<?php

use App\Models\IntegrationCredential;
use App\Models\User;
use App\Services\CredentialVaultService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    seedModuleBasics();

    config([
        'google_workspace.client_id' => 'cid.apps.googleusercontent.com',
        'google_workspace.client_secret' => 'GOCSPX-secret',
        'google_workspace.delegated_user' => 'info@example.com',
    ]);
});

function fakeGoogleConsent(string $mailbox = 'info@example.com', ?string $refresh = 'new-refresh-token'): void
{
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(array_filter([
            'access_token' => 'access-token',
            'refresh_token' => $refresh,
        ])),
        'https://gmail.googleapis.com/gmail/v1/users/me/profile' => Http::response(['emailAddress' => $mailbox]),
    ]);
}

test('connect redirects to google consent asking for offline access', function () {
    $super = $this->createUser(User::ROLE_SUPER_ADMIN);

    $response = $this->actingAsWithTwoFactor($super)->get(route('settings.global.google.connect'));

    $response->assertRedirectContains('https://accounts.google.com/o/oauth2/v2/auth');
    $location = $response->headers->get('Location');
    expect($location)
        ->toContain('access_type=offline')
        ->toContain('prompt=consent')
        ->toContain('login_hint=info%40example.com')
        ->toContain(urlencode(route('settings.global.google.callback')));
});

test('connect asks for client id and secret first when they are missing', function () {
    config(['google_workspace.client_id' => null]);
    $super = $this->createUser(User::ROLE_SUPER_ADMIN);

    $this->actingAsWithTwoFactor($super)
        ->get(route('settings.global.google.connect'))
        ->assertRedirect()
        ->assertSessionHas('error');
});

test('callback saves the refresh token in the vault', function () {
    fakeGoogleConsent();
    $super = $this->createUser(User::ROLE_SUPER_ADMIN);

    $this->actingAsWithTwoFactor($super)
        ->withSession(['google_oauth_state' => 'abc'])
        ->get(route('settings.global.google.callback', ['state' => 'abc', 'code' => 'auth-code']))
        ->assertRedirect()
        ->assertSessionHas('success');

    $meta = app(CredentialVaultService::class)->get(IntegrationCredential::KEY_GOOGLE_WORKSPACE)->metadata;

    expect($meta['refresh_token'])->toBe('new-refresh-token')
        ->and($meta['client_id'])->toBe('cid.apps.googleusercontent.com');
    expect(config('google_workspace.refresh_token'))->toBe('new-refresh-token');
});

test('callback rejects a wrong state and saves nothing', function () {
    fakeGoogleConsent();
    $super = $this->createUser(User::ROLE_SUPER_ADMIN);

    $this->actingAsWithTwoFactor($super)
        ->withSession(['google_oauth_state' => 'abc'])
        ->get(route('settings.global.google.callback', ['state' => 'forged', 'code' => 'auth-code']))
        ->assertSessionHas('error');

    expect(app(CredentialVaultService::class)->get(IntegrationCredential::KEY_GOOGLE_WORKSPACE))->toBeNull();
});

test('callback refuses a different mailbox than the inbox', function () {
    fakeGoogleConsent('someone-else@example.com');
    $super = $this->createUser(User::ROLE_SUPER_ADMIN);

    $this->actingAsWithTwoFactor($super)
        ->withSession(['google_oauth_state' => 'abc'])
        ->get(route('settings.global.google.callback', ['state' => 'abc', 'code' => 'auth-code']))
        ->assertSessionHas('error');

    expect(app(CredentialVaultService::class)->get(IntegrationCredential::KEY_GOOGLE_WORKSPACE))->toBeNull();
});

test('callback handles cancelled consent and a missing refresh token', function () {
    $super = $this->createUser(User::ROLE_SUPER_ADMIN);

    $this->actingAsWithTwoFactor($super)
        ->withSession(['google_oauth_state' => 'abc'])
        ->get(route('settings.global.google.callback', ['state' => 'abc', 'error' => 'access_denied']))
        ->assertSessionHas('error');

    fakeGoogleConsent(refresh: null);

    $this->actingAsWithTwoFactor($super)
        ->withSession(['google_oauth_state' => 'abc'])
        ->get(route('settings.global.google.callback', ['state' => 'abc', 'code' => 'auth-code']))
        ->assertSessionHas('error');
});

test('only an owner can connect gmail', function () {
    $staff = $this->createUser(User::ROLE_STAFF);

    $this->actingAsWithTwoFactor($staff)
        ->get(route('settings.global.google.connect'))
        ->assertForbidden();
});

test('vault form shows the connect button and redirect uri', function () {
    $super = $this->createUser(User::ROLE_SUPER_ADMIN);

    $this->actingAsWithTwoFactor($super)
        ->get(route('settings.global', ['tab' => 'credential-vault', 'integration' => IntegrationCredential::KEY_GOOGLE_WORKSPACE]))
        ->assertOk()
        ->assertSee('Connect Gmail')
        ->assertSee(route('settings.global.google.callback'));
});
