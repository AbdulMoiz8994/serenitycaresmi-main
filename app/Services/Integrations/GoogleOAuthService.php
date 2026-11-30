<?php

namespace App\Services\Integrations;

use App\Models\IntegrationCredential;
use App\Services\CredentialVaultService;
use App\Services\IntegrationConfigService;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * "Connect Gmail" — runs Google's OAuth consent flow and saves the resulting
 * refresh token in the Credential Vault, so nobody has to mint or paste tokens by hand.
 */
class GoogleOAuthService
{
    public function __construct(
        protected CredentialVaultService $vault,
    ) {}

    public function isReady(): bool
    {
        return filled(config('google_workspace.client_id')) && filled(config('google_workspace.client_secret'));
    }

    /**
     * The URL that must be listed under "Authorized redirect URIs" on the Google OAuth client.
     */
    public function redirectUri(): string
    {
        return route('settings.global.google.callback');
    }

    public function authorizationUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('google_workspace.client_id'),
            'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code',
            'scope' => implode(' ', config('google_workspace.oauth_scopes')),
            // offline + consent forces Google to hand back a fresh refresh token every time.
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'login_hint' => config('google_workspace.delegated_user'),
            'state' => $state,
        ]);
    }

    /**
     * Trade the consent code for a refresh token, verify the mailbox, and save it to the vault.
     *
     * @return string the connected mailbox address
     *
     * @throws RuntimeException with a message safe to show the admin
     */
    public function completeConnection(string $code): string
    {
        $tokenResponse = Http::asForm()
            ->timeout((int) config('google_workspace.timeout', 30))
            ->post('https://oauth2.googleapis.com/token', [
                'code' => $code,
                'client_id' => config('google_workspace.client_id'),
                'client_secret' => config('google_workspace.client_secret'),
                'redirect_uri' => $this->redirectUri(),
                'grant_type' => 'authorization_code',
            ]);

        if (! $tokenResponse->successful()) {
            throw new RuntimeException('Google rejected the sign-in: '.(
                $tokenResponse->json('error_description') ?? $tokenResponse->json('error') ?? 'unknown error'
            ));
        }

        $refreshToken = (string) $tokenResponse->json('refresh_token');

        if ($refreshToken === '') {
            throw new RuntimeException('Google did not return a refresh token. Remove this app at myaccount.google.com/permissions and try again.');
        }

        $profile = Http::withToken((string) $tokenResponse->json('access_token'))
            ->acceptJson()
            ->timeout((int) config('google_workspace.timeout', 30))
            ->get('https://gmail.googleapis.com/gmail/v1/users/me/profile');

        $email = strtolower((string) $profile->json('emailAddress'));

        if (! $profile->successful() || $email === '') {
            throw new RuntimeException('Signed in, but Gmail access was not granted. Tick every permission box on the Google screen and try again.');
        }

        $expected = strtolower(trim((string) config('google_workspace.delegated_user')));

        if ($expected !== '' && $email !== $expected) {
            throw new RuntimeException("You signed in as {$email}, but the inbox is {$expected}. Sign in with {$expected} and try again.");
        }

        $this->vault->upsert(IntegrationCredential::KEY_GOOGLE_WORKSPACE, [
            'username' => $email,
            'metadata' => [
                'client_id' => config('google_workspace.client_id'),
                'client_secret' => config('google_workspace.client_secret'),
                'refresh_token' => $refreshToken,
            ],
        ]);

        app(IntegrationConfigService::class)->hydrateRuntimeConfig();
        app(GoogleWorkspaceClient::class)->forgetToken();

        return $email;
    }
}
