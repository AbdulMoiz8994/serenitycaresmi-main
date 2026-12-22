<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * "Code to save" window for locked Settings sections (Sep 30 2026).
 * A fresh authenticator code (or the password, for someone with no authenticator)
 * unlocks saving for N minutes in this browser session only.
 */
class SettingsUnlock
{
    public const KEY = 'vx_settings_unlock';

    /** False when SETTINGS_REQUIRE_UNLOCK=false: locked sections then save without a code. */
    public static function required(): bool
    {
        return (bool) config('settings_unlock.required', true);
    }

    /** Minutes one code covers. 0 = ask for a code on every save. */
    public static function minutes(): int
    {
        try {
            $v = app(\App\Services\GlobalSettingsService::class)->get('security.reauth_minutes', 10);
        } catch (\Throwable) {
            $v = 10;
        }

        return max(0, min(60, (int) $v));
    }

    public static function until(Request $request): int
    {
        $s = $request->session()->get(self::KEY);
        if (! is_array($s) || (int) ($s['uid'] ?? 0) !== (int) $request->user()?->id) {
            return 0;
        }

        return (int) ($s['until'] ?? 0);
    }

    public static function isUnlocked(Request $request): bool
    {
        if (! self::required()) {
            return true;
        }

        return self::until($request) > time();
    }

    public static function grant(Request $request): int
    {
        $mins = self::minutes();
        $until = time() + ($mins === 0 ? 120 : $mins * 60);
        $request->session()->put(self::KEY, ['uid' => $request->user()->id, 'until' => $until, 'once' => $mins === 0]);

        return $until;
    }

    /** After a locked save: "every save" mode closes the window again. */
    public static function afterSave(Request $request): void
    {
        $s = $request->session()->get(self::KEY);
        if (is_array($s) && ! empty($s['once'])) {
            $request->session()->forget(self::KEY);
        }
    }

    public static function lock(Request $request): void
    {
        $request->session()->forget(self::KEY);
    }
}
