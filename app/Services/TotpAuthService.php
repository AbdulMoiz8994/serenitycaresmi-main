<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\Access;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Authenticator-app sign-in (Sep 29 2026).
 * Secret is stored encrypted (User cast), recovery codes are stored hashed,
 * used time steps can't be replayed, wrong codes lock the account for 15 min.
 */
class TotpAuthService
{
    public const ISSUER = 'Serenity Cares LLC';

    public const REMEMBER_COOKIE = 'vx_2fa';

    public function isEnrolled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && filled($user->two_factor_secret);
    }

    /** Secret for the QR code during setup (created once, kept until confirmed or reset). */
    public function pendingSecret(User $user): string
    {
        if (! filled($user->two_factor_secret)) {
            $user->forceFill(['two_factor_secret' => Totp::newSecret(), 'two_factor_confirmed_at' => null])->save();
        }

        return (string) $user->two_factor_secret;
    }

    public function otpauthUri(User $user): string
    {
        return Totp::uri($this->pendingSecret($user), $user->email, self::ISSUER);
    }

    /** Local only: write the current 6-digit authenticator code onto the user row. */
    public function storeCurrentCode(User $user): void
    {
        if (! app()->environment('local') || ! filled($user->two_factor_secret)) {
            return;
        }

        $user->forceFill([
            'otp_code' => Totp::code((string) $user->two_factor_secret, Totp::step()),
        ])->save();
    }

    // ── lockout (per account, not per browser session)
    protected function key(User $user): string
    {
        return 'vx-2fa-fail:'.$user->id;
    }

    protected function maxAttempts(): int
    {
        return Access::signIn()['lockout'] ? 5 : 20;
    }

    public function lockedSeconds(User $user): int
    {
        return RateLimiter::tooManyAttempts($this->key($user), $this->maxAttempts()) ? RateLimiter::availableIn($this->key($user)) : 0;
    }

    protected function fail(User $user, Request $request): string
    {
        RateLimiter::hit($this->key($user), 900);
        $left = $this->maxAttempts() - RateLimiter::attempts($this->key($user));
        if ($left <= 0) {
            $this->log($user, '2FA Locked', 'Too many wrong authenticator codes. Sign-in locked for 15 minutes.', $request);

            return 'Too many wrong codes. Sign-in is locked for 15 minutes.';
        }

        return 'That code didn’t work. '.$left.' '.Str::plural('try', $left).' left.';
    }

    /** First-time setup: check the code against the pending secret. Returns plaintext recovery codes or an error string. */
    public function confirm(User $user, string $code, Request $request): array|string
    {
        if ($s = $this->lockedSeconds($user)) {
            return 'Locked. Try again in '.ceil($s / 60).' min.';
        }
        $step = Totp::verify((string) $user->two_factor_secret, $code);
        if ($step === null) {
            return $this->fail($user, $request);
        }
        $codes = [];
        for ($i = 0; $i < 10; $i++) {
            $codes[] = strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4));
        }
        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => $step,
            'two_factor_recovery_codes' => json_encode(array_map(fn ($c) => Hash::make($c), $codes)),
        ])->save();
        RateLimiter::clear($this->key($user));
        $this->log($user, '2FA Enrolled', 'Authenticator app set up.', $request);

        return $codes;
    }

    /** Sign-in check: 6-digit code or a one-time recovery code. Returns null on success, else an error. */
    public function attempt(User $user, string $input, Request $request): ?string
    {
        if ($s = $this->lockedSeconds($user)) {
            return 'Locked. Try again in '.ceil($s / 60).' min.';
        }
        $input = trim($input);

        if (preg_match('/^[A-Za-z0-9]{4}-?[A-Za-z0-9]{4}$/', $input) && ! preg_match('/^\d{6}$/', $input)) {
            $norm = strtoupper(substr(str_replace('-', '', $input), 0, 4).'-'.substr(str_replace('-', '', $input), 4));
            $hashes = json_decode((string) $user->two_factor_recovery_codes, true) ?: [];
            foreach ($hashes as $i => $h) {
                if (Hash::check($norm, $h)) {
                    unset($hashes[$i]);
                    $user->forceFill(['two_factor_recovery_codes' => json_encode(array_values($hashes))])->save();
                    RateLimiter::clear($this->key($user));
                    $this->log($user, '2FA Recovery Code Used', count($hashes).' backup codes left.', $request);

                    return null;
                }
            }

            return $this->fail($user, $request);
        }

        $step = Totp::verify((string) $user->two_factor_secret, $input);
        if ($step === null || $step <= (int) $user->two_factor_last_step) {
            return $this->fail($user, $request);
        }
        $user->forceFill(['two_factor_last_step' => $step])->save();
        RateLimiter::clear($this->key($user));

        return null;
    }

    public function markVerified(User $user, Request $request): void
    {
        $request->session()->regenerate();
        $request->session()->put('2fa_verified', true);
        $request->session()->forget(['2fa_attempts', '2fa_locked_until']);
        $user->forceFill([
            'two_factor_verified_at' => now(),
            'otp_code' => null,
        ])->save();

        if (! Access::signIn()['every_login']) {
            Cookie::queue(self::REMEMBER_COOKIE, $this->rememberToken($user), 60 * 24 * 30, null, null, true, true, false, 'lax');
        }
    }

    protected function rememberToken(User $user): string
    {
        return $user->id.'|'.hash_hmac('sha256', $user->id.'|'.$user->two_factor_confirmed_at?->timestamp.'|'.substr((string) $user->password, 0, 20), (string) config('app.key'));
    }

    public function rememberedDevice(User $user, Request $request): bool
    {
        if (Access::signIn()['every_login']) {
            return false;
        }
        $c = (string) $request->cookie(self::REMEMBER_COOKIE, '');

        return $c !== '' && $this->isEnrolled($user) && hash_equals($this->rememberToken($user), $c);
    }

    public function recoveryLeft(User $user): int
    {
        return count(json_decode((string) $user->two_factor_recovery_codes, true) ?: []);
    }

    public function reset(User $user, ?User $actor, Request $request): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_last_step' => null,
            'otp_code' => null,
        ])->save();
        RateLimiter::clear($this->key($user));
        $this->log($user, '2FA Reset', 'Authenticator reset by '.($actor?->name ?? 'system').'. A new QR code will be shown at next sign-in.', $request, $actor);
    }

    protected function log(User $user, string $action, string $desc, Request $request, ?User $actor = null): void
    {
        try {
            ActivityLog::create([
                'user_id' => $actor?->id ?? $user->id,
                'organization_id' => $user->organization_id ?? 1,
                'action' => $action,
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'description' => $desc,
                'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable) {
        }
    }
}
