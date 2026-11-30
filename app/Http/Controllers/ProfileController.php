<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Services\TotpAuthService;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * My account (rebuilt Sep 30 2026) — every signed-in person has it.
 * Profile, password, authenticator, signed-in devices and what reaches the bell.
 * Anything that could take over the account (email, password, authenticator)
 * needs the current password and/or a fresh authenticator code.
 */
class ProfileController extends Controller
{
    public function __construct(protected TotpAuthService $totp) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $current = hash('sha256', $request->session()->getId());
        $devices = DB::table('user_devices')->where('user_id', $user->id)->orderByDesc('last_active_at')->limit(20)->get()
            ->filter(function ($d) {
                try {
                    return (string) app('session')->driver()->getHandler()->read(Crypt::decryptString($d->session_ref)) !== '';
                } catch (\Throwable) {
                    return false;
                }
            })
            ->map(fn ($d) => (object) ['id' => $d->id, 'label' => self::deviceLabel($d->user_agent), 'ip' => $d->ip, 'last' => $d->last_active_at, 'current' => $d->session_hash === $current])
            ->values();

        return view('pages.profile', [
            'title' => 'My account',
            'user' => $user,
            'typeLabel' => self::typeLabel($user),
            'enrolled' => $this->totp->isEnrolled($user),
            'recoveryLeft' => $this->totp->recoveryLeft($user),
            'devices' => $devices,
            'prefs' => app(\App\Services\BellService::class)->prefs($user),
            'isOwner' => \App\Support\SettingsMenu::isOwner($user),
            'newCodes' => $request->session()->pull('vx_new_codes'),
        ]);
    }

    /** Name, phone, signature. */
    public function update(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'signature' => ['nullable', 'string', 'max:2000'],
        ]);
        $user = $request->user();
        $user->forceFill(['name' => $data['name'], 'phone' => $data['phone'] ?? null, 'signature' => $data['signature'] ?? null])->save();
        $this->log($request, 'Profile updated', 'Name / phone / signature updated.');

        return redirect()->route('profile')->with('success', 'Profile saved.');
    }

    /** Email change: current password (+ authenticator code when set up). */
    public function email(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'current_password' => ['required', 'string'],
            'code' => ['nullable', 'string', 'max:20'],
        ]);
        if ($err = $this->confirmIdentity($request, $data['current_password'], $data['code'] ?? null)) {
            return back()->withErrors(['email' => $err])->withInput($request->only('email'));
        }
        $old = $user->email;
        $user->forceFill(['email' => $data['email']])->save();
        $this->log($request, 'Email changed', 'Sign-in email changed from '.$old.' to '.$data['email'].'.');
        try {
            \Illuminate\Support\Facades\Mail::raw("The sign-in email for your Serenity Cares account was changed to {$data['email']} on ".now()->format('M j, Y g:i a').".\nIf this wasn't you, contact the office right away.", fn ($m) => $m->to($old)->subject('Serenity Cares: your sign-in email was changed'));
        } catch (\Throwable) {
        }

        return redirect()->route('profile')->with('success', 'Sign-in email changed. A notice was sent to the old address.');
    }

    /** Password change: current password, 12+ characters, signs out every other device. */
    public function password(Request $request)
    {
        $user = $request->user();
        $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:12', 'max:200', 'confirmed'],
        ]);
        if ($err = $this->confirmIdentity($request, (string) $request->input('current_password'), null)) {
            return back()->withErrors(['current_password' => $err]);
        }
        if (Hash::check((string) $request->input('password'), (string) $user->password)) {
            return back()->withErrors(['password' => 'Pick a password you haven’t used for this account.']);
        }
        $user->forceFill(['password' => (string) $request->input('password'), 'remember_token' => Str::random(60)])->save();
        $n = $this->signOutOthers($request);
        $request->session()->regenerate(true);
        $this->log($request, 'Password changed', 'Password changed. '.$n.' other device(s) signed out.');

        return redirect()->route('profile')->with('success', 'Password changed. Other devices were signed out.');
    }

    /** New set of 10 backup codes (old ones stop working). Needs a code from the app. */
    public function newCodes(Request $request)
    {
        $user = $request->user();
        if (! $this->totp->isEnrolled($user)) {
            return back()->with('warning', 'Set up the authenticator first.');
        }
        $request->validate(['code' => ['required', 'string', 'max:20']]);
        if ($err = $this->totp->attempt($user, (string) $request->input('code'), $request)) {
            return back()->withErrors(['code' => $err]);
        }
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $codes[] = strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4));
        }
        $user->forceFill(['two_factor_recovery_codes' => json_encode(array_map(fn ($c) => Hash::make($c), $codes))])->save();
        $this->log($request, '2FA Backup Codes Replaced', '10 new backup codes made. The old ones no longer work.');
        $request->session()->put('vx_new_codes', $codes);

        return redirect()->route('profile')->with('success', 'New backup codes made. Save them somewhere safe — they are shown once.');
    }

    /** Move the authenticator to a new phone: needs a code from the old phone, then shows a new QR code. */
    public function movePhone(Request $request)
    {
        $user = $request->user();
        if ($this->totp->isEnrolled($user)) {
            $request->validate(['code' => ['required', 'string', 'max:20']]);
            if ($err = $this->totp->attempt($user, (string) $request->input('code'), $request)) {
                return back()->withErrors(['code' => $err]);
            }
        }
        $this->totp->reset($user, $user, $request);
        $request->session()->forget('2fa_verified');

        return redirect()->route('two-factor.app');
    }

    public function revokeDevice(Request $request, int $id)
    {
        $d = DB::table('user_devices')->where('id', $id)->where('user_id', $request->user()->id)->first();
        if ($d && $d->session_hash !== hash('sha256', $request->session()->getId())) {
            $this->destroySession($d);
            $this->log($request, 'Device signed out', 'Signed out '.self::deviceLabel($d->user_agent).' ('.$d->ip.').');
        }

        return redirect()->route('profile')->with('success', 'That device was signed out.');
    }

    public function revokeOthers(Request $request)
    {
        $n = $this->signOutOthers($request);
        $this->log($request, 'Signed out other devices', $n.' device(s) signed out.');

        return redirect()->route('profile')->with('success', $n ? 'Signed out '.$n.' other device(s).' : 'No other devices were signed in.');
    }

    public function notices(Request $request)
    {
        $keys = ['approvals', 'messages', 'system', 'email_settings'];
        $prefs = [];
        foreach ($keys as $k) {
            $prefs[$k] = $request->boolean($k);
        }
        if (\App\Support\SettingsMenu::isOwner($request->user())) {
            $prefs['email_settings'] = true; // the Owner always hears about settings changes
        }
        $request->user()->forceFill(['notification_prefs' => $prefs])->save();
        app(\App\Services\BellService::class)->forget($request->user());

        return redirect()->to(route('profile').'#notices')->with('success', 'Saved what reaches you.');
    }

    // ── helpers
    protected function confirmIdentity(Request $request, string $password, ?string $code): ?string
    {
        $user = $request->user();
        $key = 'vx-acct-pw:'.$user->id;
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return 'Too many tries. Wait 15 minutes.';
        }
        if (! Hash::check($password, (string) $user->password)) {
            RateLimiter::hit($key, 900);

            return 'Your current password didn’t match.';
        }
        RateLimiter::clear($key);
        if ($code !== null && $this->totp->isEnrolled($user)) {
            return $this->totp->attempt($user, $code, $request);
        }
        if ($code === null && $request->routeIs('profile.email') && $this->totp->isEnrolled($user)) {
            return 'Enter the 6-digit code from your authenticator app.';
        }

        return null;
    }

    protected function signOutOthers(Request $request): int
    {
        $current = hash('sha256', $request->session()->getId());
        $n = 0;
        foreach (DB::table('user_devices')->where('user_id', $request->user()->id)->where('session_hash', '!=', $current)->get() as $d) {
            $this->destroySession($d);
            $n++;
        }

        return $n;
    }

    protected function destroySession(object $d): void
    {
        try {
            app('session')->driver()->getHandler()->destroy(Crypt::decryptString($d->session_ref));
        } catch (\Throwable) {
        }
        DB::table('user_devices')->where('id', $d->id)->delete();
    }

    protected function log(Request $request, string $action, string $desc): void
    {
        try {
            ActivityLog::create([
                'user_id' => $request->user()->id, 'organization_id' => $request->user()->organization_id ?? 1,
                'action' => $action, 'subject_type' => \App\Models\User::class, 'subject_id' => $request->user()->id,
                'description' => $desc, 'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable) {
        }
    }

    public static function typeLabel($user): string
    {
        if (! $user) {
            return '';
        }
        if ($user->isSuperAdmin()) {
            return 'Platform admin';
        }

        return Access::typeForRole($user->role)['label'] ?? (string) $user->role;
    }

    public static function deviceLabel(?string $ua): string
    {
        $ua = (string) $ua;
        $b = match (true) {
            str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'OPR/') => 'Opera', str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Firefox/') => 'Firefox', str_contains($ua, 'Safari/') => 'Safari', default => 'Browser',
        };
        $o = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone', str_contains($ua, 'iPad') => 'iPad', str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'Mac', str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Linux') => 'Linux', default => 'device',
        };

        return $b.' · '.$o;
    }
}
