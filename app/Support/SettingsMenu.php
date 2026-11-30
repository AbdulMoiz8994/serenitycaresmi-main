<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * Settings menu + section rules (Sep 30 2026). Reads config/settings_menu.php.
 */
class SettingsMenu
{
    /** Groups with each item's resolved url. */
    public static function groups(): array
    {
        $out = [];
        foreach (config('settings_menu.groups', []) as $group => $items) {
            foreach ($items as $item) {
                $item['url'] = self::url($item['route'] ?? null);
                $item['group'] = $group;
                foreach ($item['tabs'] ?? [] as $i => $tab) {
                    $item['tabs'][$i]['url'] = self::url($tab['route']);
                }
                $out[$group][] = $item;
            }
        }

        return $out;
    }

    public static function items(): array
    {
        $flat = [];
        foreach (self::groups() as $items) {
            foreach ($items as $item) {
                $flat[$item['key']] = $item;
            }
        }

        return $flat;
    }

    public static function find(?string $key): ?array
    {
        return $key ? (self::items()[$key] ?? null) : null;
    }

    public static function url(?array $route): string
    {
        if (! $route) {
            return '#';
        }
        [$name, $params] = [$route[0], $route[1] ?? []];
        try {
            return Route::has($name) ? route($name, $params) : '#';
        } catch (\Throwable) {
            return '#';
        }
    }

    /** "settings.global:<tab>" for the combined page, else the route name. */
    public static function matchKey(Request $request): ?string
    {
        $name = $request->route()?->getName();
        if (! $name) {
            return null;
        }
        if ($name === 'settings.global' || $name === 'settings.global.update') {
            $tab = (string) ($request->input('_tab') ?: $request->query('tab', 'agency-profile'));

            return 'settings.global:'.$tab;
        }

        return $name;
    }

    /** The menu item a request belongs to (null if it isn't a settings route). */
    public static function sectionFor(Request $request): ?array
    {
        $key = self::matchKey($request);
        if (! $key) {
            return null;
        }
        foreach (config('settings_menu.groups', []) as $items) {
            foreach ($items as $item) {
                if (in_array($key, $item['match'] ?? [], true)) {
                    return $item;
                }
            }
        }

        return null;
    }

    /** Owner = the agency's Administrator (or the platform super admin). */
    public static function isOwner(?User $user): bool
    {
        if (! $user || ! $user->is_active) {
            return false;
        }

        return $user->isSuperAdmin() || $user->role === 'Administrator';
    }

    public static function canManage(?User $user): bool
    {
        return self::isOwner($user);
    }

    public static function keyLabel(string $key): string
    {
        $labels = config('settings_menu.key_labels', []);
        if (isset($labels[$key])) {
            return $labels[$key];
        }
        foreach ($labels as $k => $label) {
            if (str_starts_with($key, $k.'.')) {
                return $label.' ('.substr($key, strlen($k) + 1).')';
            }
        }
        try {
            $def = app(\App\Services\GlobalSettingsService::class)->definitionsForView()->get($key);
            if (! empty($def['label'])) {
                return $def['label'];
            }
        } catch (\Throwable) {
        }

        return ucfirst(str_replace(['.', '_'], [' · ', ' '], $key));
    }

    /** Search index entries for the settings sections. */
    public static function searchEntries(): array
    {
        $out = [];
        foreach (self::items() as $item) {
            $out[] = ['label' => $item['label'], 'sub' => 'Settings · '.$item['group'], 'url' => $item['url'], 'keywords' => $item['keywords'] ?? ''];
        }

        return $out;
    }
}
