<?php

namespace App\Support;

use App\Models\User;

/** Settings › Security › Go-live checks (Sep 30 2026). Read live every time the page opens. */
class GoLiveChecks
{
    /** @return array<int, array{label:string, ok:bool, detail:string}> */
    public static function all(): array
    {
        $checks = [];
        $debug = (bool) config('app.debug');
        $checks[] = ['label' => 'Debug mode off (errors don’t show code or database details)', 'ok' => ! $debug,
            'detail' => $debug ? 'On. Set APP_DEBUG=false in .env before go-live.' : 'Off'];
        $env = (string) config('app.env');
        $checks[] = ['label' => 'Running as production', 'ok' => $env === 'production',
            'detail' => $env === 'production' ? 'production' : 'APP_ENV='.$env.'. Set APP_ENV=production.'];
        $https = str_starts_with((string) config('app.url'), 'https://');
        $checks[] = ['label' => 'Site address uses HTTPS', 'ok' => $https, 'detail' => $https ? 'Yes' : 'APP_URL should start with https://'];
        $secure = config('session.secure') === true;
        $checks[] = ['label' => 'Sign-in cookie only sent over HTTPS', 'ok' => $secure,
            'detail' => $secure ? 'Yes' : 'Set SESSION_SECURE_COOKIE=true in .env.'];
        $mail = (string) config('mail.default');
        $mailOk = ! in_array($mail, ['log', 'array', ''], true);
        $checks[] = ['label' => 'Office email can send (invites, codes, alerts)', 'ok' => $mailOk,
            'detail' => $mailOk ? 'Sending with '.$mail : 'Mail is set to "'.$mail.'", so nothing is actually sent. Set the info@ Google Workspace SMTP details.'];
        try {
            $missing = User::query()->where('is_active', true)
                ->whereIn('role', array_merge(Access::officeRoles(), ['Super Administrator']))
                ->whereNull('two_factor_confirmed_at')->count();
        } catch (\Throwable) {
            $missing = 0;
        }
        $checks[] = ['label' => 'Everyone with office access has an authenticator', 'ok' => $missing === 0,
            'detail' => $missing === 0 ? 'Yes' : $missing.' not set up yet. They scan the QR code at their next sign-in.'];
        try {
            $maint = app(\App\Services\GlobalSettingsService::class)->isMaintenanceModeEnabled();
        } catch (\Throwable) {
            $maint = false;
        }
        $checks[] = ['label' => 'Maintenance mode off', 'ok' => ! $maint, 'detail' => $maint ? 'On: only the platform admin can sign in.' : 'Off'];

        return $checks;
    }

    public static function failing(): int
    {
        return count(array_filter(self::all(), fn ($c) => ! $c['ok']));
    }
}
