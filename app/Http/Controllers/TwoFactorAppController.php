<?php

namespace App\Http\Controllers;

use App\Http\Middleware\TwoFactorMiddleware;
use App\Services\TotpAuthService;
use App\Support\Access;
use Illuminate\Http\Request;

/** Authenticator-app setup (scan QR) and the sign-in code screen. */
class TwoFactorAppController extends Controller
{
    public function __construct(protected TotpAuthService $totp) {}

    protected function done(Request $request)
    {
        return redirect()->intended(\App\Helpers\MenuHelper::getLandingRoute());
    }

    public function show(Request $request)
    {
        $user = $request->user();
        if (session('2fa_verified') || ! TwoFactorMiddleware::requiresTwoFactor($user)) {
            return $this->done($request);
        }
        if (TwoFactorMiddleware::entryRoute($user) === 'two-factor.choice') {
            return redirect()->route('two-factor.choice');
        }

        if (! $this->totp->isEnrolled($user)) {
            $secret = $this->totp->pendingSecret($user);
            $this->totp->storeCurrentCode($user);

            return view('pages.auth.two-factor-setup', [
                'title' => 'Set up your authenticator',
                'uri' => $this->totp->otpauthUri($user),
                'secret' => trim(chunk_split($secret, 4, ' ')),
                'locked' => $this->totp->lockedSeconds($user),
            ]);
        }

        $this->totp->storeCurrentCode($user);

        return view('pages.auth.two-factor-app', [
            'title' => 'Enter your code',
            'locked' => $this->totp->lockedSeconds($user),
            'fallback' => Access::signIn()['email_fallback'],
        ]);
    }

    public function confirm(Request $request)
    {
        $request->validate(['code' => 'required|string|max:12']);
        $user = $request->user();
        if ($this->totp->isEnrolled($user)) {
            return redirect()->route('two-factor.app');
        }
        $res = $this->totp->confirm($user, (string) $request->input('code'), $request);
        if (is_string($res)) {
            return back()->with('error', $res);
        }
        $this->totp->markVerified($user, $request);
        $request->session()->flash('vx_recovery_codes', $res);

        return redirect()->route('two-factor.app.recovery');
    }

    public function recovery(Request $request)
    {
        $codes = session('vx_recovery_codes');
        if (! $codes) {
            return $this->done($request);
        }

        return view('pages.auth.two-factor-recovery', ['title' => 'Save your backup codes', 'codes' => $codes]);
    }

    public function verify(Request $request)
    {
        $request->validate(['code' => 'required|string|max:12']);
        $user = $request->user();
        if (! $this->totp->isEnrolled($user)) {
            return redirect()->route('two-factor.app');
        }
        if ($err = $this->totp->attempt($user, (string) $request->input('code'), $request)) {
            return back()->with('error', $err);
        }
        $this->totp->markVerified($user, $request);

        return $this->done($request);
    }
}
