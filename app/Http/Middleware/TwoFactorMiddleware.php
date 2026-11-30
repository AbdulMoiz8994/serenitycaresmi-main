<?php

namespace App\Http\Middleware;

use App\Services\TotpAuthService;
use App\Support\Access;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TwoFactorMiddleware
{
    public const EXEMPT = [
        'two-factor.choice', 'two-factor.send', 'two-factor.resend', 'two-factor.verify', 'two-factor.verify.post',
        'two-factor.app', 'two-factor.app.confirm', 'two-factor.app.verify', 'two-factor.app.recovery',
        'logout',
    ];

    public function __construct(protected TotpAuthService $totp) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = auth()->user();

        if ($user && ! session('2fa_verified') && self::requiresTwoFactor($user)) {
            if ($this->totp->rememberedDevice($user, $request)) {
                $request->session()->put('2fa_verified', true);

                return $next($request);
            }
            if (! $request->routeIs(self::EXEMPT)) {
                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Two-factor verification required.'], 401);
                }

                return redirect()->route(self::entryRoute($user));
            }
        }

        return $next($request);
    }

    /** Where a person who still needs 2FA goes. */
    public static function entryRoute($user): string
    {
        $mode = Access::signIn()['mode'];

        return ($mode === 'code' && ! $user->isSuperAdmin()) ? 'two-factor.choice' : 'two-factor.app';
    }

    public static function requiresTwoFactor($user): bool
    {
        // Master switch for local/dev only (TWO_FACTOR_ENFORCED=false).
        if (! config('two_factor.enforced', true)) {
            return false;
        }
        $email = strtolower((string) $user->email);
        if ($email !== '' && in_array($email, (array) config('two_factor.exempt_emails', []), true)) {
            return false;
        }
        if ($user->isSuperAdmin()) {
            return true;
        }
        if (method_exists($user, 'isAiAgent') && $user->isAiAgent()) {
            return false; // agents use API tokens, never the web sign-in
        }

        $mode = Access::signIn()['mode'];
        if ($mode === 'off') {
            return false;
        }
        // Owner can never be switched off per person.
        if ($user->role === \App\Models\User::ROLE_ADMIN) {
            return true;
        }

        return $user->two_factor_required === null ? true : (bool) $user->two_factor_required;
    }
}
