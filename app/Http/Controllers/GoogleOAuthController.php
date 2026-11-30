<?php

namespace App\Http\Controllers;

use App\Models\IntegrationCredential;
use App\Services\Integrations\GoogleOAuthService;
use App\Support\SettingsMenu;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

class GoogleOAuthController extends Controller
{
    public function __construct(
        protected GoogleOAuthService $google,
    ) {}

    public function connect(Request $request): RedirectResponse
    {
        abort_unless(SettingsMenu::isOwner(auth()->user()), 403);

        if (! $this->google->isReady()) {
            return $this->back('error', 'Save the Google Client ID and Client secret first, then click Connect Gmail.');
        }

        $state = Str::random(40);
        $request->session()->put('google_oauth_state', $state);

        return redirect()->away($this->google->authorizationUrl($state));
    }

    public function callback(Request $request): RedirectResponse
    {
        abort_unless(SettingsMenu::isOwner(auth()->user()), 403);

        $state = (string) $request->session()->pull('google_oauth_state', '');

        if ($state === '' || ! hash_equals($state, (string) $request->query('state'))) {
            return $this->back('error', 'The Google sign-in session expired. Click Connect Gmail again.');
        }

        if ($request->filled('error')) {
            return $this->back('error', $request->query('error') === 'access_denied'
                ? 'Google sign-in was cancelled. Click Connect Gmail and press Allow.'
                : 'Google sign-in failed: '.Str::limit((string) $request->query('error'), 120));
        }

        if (! $request->filled('code')) {
            return $this->back('error', 'Google did not send a sign-in code. Click Connect Gmail again.');
        }

        try {
            $email = $this->google->completeConnection((string) $request->query('code'));
        } catch (RuntimeException $e) {
            return $this->back('error', $e->getMessage());
        }

        return $this->back('success', "Gmail connected — {$email}.");
    }

    protected function back(string $flash, string $message): RedirectResponse
    {
        return redirect()
            ->route('settings.global', ['tab' => 'credential-vault', 'integration' => IntegrationCredential::KEY_GOOGLE_WORKSPACE])
            ->with($flash, $message);
    }
}
