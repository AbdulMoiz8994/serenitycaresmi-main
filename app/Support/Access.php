<?php

namespace App\Support;

use App\Models\Permission;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Staff access (Sep 29 2026): checkbox permissions, per-person overrides,
 * dollar-amount hiding and Away mode. Catalog lives in config/staff_access.php.
 */
class Access
{
    /** @var array<int, array<string, bool>> per-request cache: user id => slug => allowed */
    protected static array $cache = [];

    protected static ?bool $awayMemo = null;

    // ───────────────────────────── catalog helpers
    public static function groups(): array
    {
        return config('staff_access.groups', []);
    }

    /** box key => slugs */
    public static function boxSlugs(): array
    {
        $out = [];
        foreach (self::groups() as $g) {
            foreach ($g['boxes'] as $k => $b) {
                $out[$k] = $b[2];
            }
        }

        return $out;
    }

    public static function allBoxes(): array
    {
        return array_keys(self::boxSlugs());
    }

    public static function allSlugs(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::boxSlugs()))));
    }

    public static function types(bool $withLegacy = false): array
    {
        return array_filter(config('staff_access.types', []), fn ($t) => $withLegacy || empty($t['legacy']));
    }

    public static function typeForRole(?string $role): ?array
    {
        foreach (config('staff_access.types', []) as $k => $t) {
            if ($t['role'] === $role) {
                return $t + ['key' => $k];
            }
        }

        return null;
    }

    public static function officeRoles(): array
    {
        return config('staff_access.office_roles', []);
    }

    public static function slugsForBoxes(array $boxes): array
    {
        $map = self::boxSlugs();
        $slugs = [];
        foreach ($boxes as $b) {
            foreach ($map[$b] ?? [] as $s) {
                $slugs[$s] = true;
            }
        }

        return array_keys($slugs);
    }

    /** Boxes fully covered by a set of slugs. */
    public static function boxesForSlugs(array $slugs): array
    {
        $set = array_flip($slugs);

        return array_values(array_filter(self::allBoxes(), function ($box) use ($set) {
            foreach (self::boxSlugs()[$box] as $s) {
                if (! isset($set[$s])) {
                    return false;
                }
            }

            return true;
        }));
    }

    // ───────────────────────────── effective permissions
    public static function roleSlugs(?string $roleName): array
    {
        if (! $roleName) {
            return [];
        }
        $role = Role::where('name', $roleName)->first();

        return $role ? $role->permissions()->pluck('slug')->all() : [];
    }

    /** slug => granted(bool) overrides for one person */
    public static function overrides(User $user): array
    {
        if (! $user->id || ! Schema::hasTable('permission_user')) {
            return [];
        }

        return DB::table('permission_user')->join('permissions', 'permissions.id', '=', 'permission_user.permission_id')
            ->where('permission_user.user_id', $user->id)
            ->pluck('permission_user.granted', 'permissions.slug')
            ->map(fn ($g) => (bool) $g)->all();
    }

    public static function effectiveSlugs(User $user): array
    {
        $set = array_fill_keys(self::roleSlugs($user->role), true);
        foreach (self::overrides($user) as $slug => $granted) {
            if ($granted) {
                $set[$slug] = true;
            } else {
                unset($set[$slug]);
            }
        }

        return array_keys($set);
    }

    public static function boxesFor(User $user): array
    {
        return self::boxesForSlugs(self::effectiveSlugs($user));
    }

    public static function defaultBoxesForRole(?string $roleName): array
    {
        return self::boxesForSlugs(self::roleSlugs($roleName));
    }

    /**
     * Human permission check (agents are handled in User::hasPermission).
     * Role default ± per-person override, plus Away-mode approvals.
     */
    public static function userHas(User $user, string $slug): bool
    {
        $uid = (int) $user->id;
        if (isset(self::$cache[$uid][$slug])) {
            return self::$cache[$uid][$slug];
        }

        $ov = self::$cache[$uid]['__ov'] ?? null;
        if ($ov === null) {
            $ov = self::overrides($user);
            self::$cache[$uid]['__ov'] = $ov;
        }

        if (array_key_exists($slug, $ov)) {
            $ok = $ov[$slug];
        } else {
            $role = $user->roleModel;
            $ok = $role ? $role->permissions()->where('slug', $slug)->exists() : false;
        }

        if (! $ok && $slug === 'approve_queue_items' && self::awayModeOn()) {
            $ok = self::userHas($user, 'approve_away_mode');
        }

        return self::$cache[$uid][$slug] = $ok;
    }

    public static function forget(?int $userId = null): void
    {
        self::$awayMemo = null;
        if ($userId) {
            unset(self::$cache[$userId]);
        } else {
            self::$cache = [];
        }
    }

    /** Current user can do $slug (super admin always). */
    public static function can(string $slug): bool
    {
        $u = auth()->user();
        if (! $u) {
            return false;
        }

        return $u->isSuperAdmin() || $u->hasPermission($slug);
    }

    public static function money(): bool
    {
        return self::can('view_billing_amounts');
    }

    public static function moneyReports(): bool
    {
        return self::can('view_money_reports');
    }

    public static function hiddenReport(string $slug): bool
    {
        if ($slug === 'custom') {
            return false;
        }
        if (! self::can('view_reports')) {
            return true;
        }

        return in_array($slug, config('staff_access.money_reports', []), true) && ! self::moneyReports();
    }

    /**
     * Save a person's checkboxes as overrides against their staff type's defaults.
     * Only differences are stored, so later changes to the type default still flow through.
     */
    public static function applyBoxes(User $user, array $boxes): void
    {
        $boxes = array_values(array_intersect($boxes, self::allBoxes()));
        $want = array_flip(self::slugsForBoxes($boxes));
        $roleSet = array_flip(self::roleSlugs($user->role));
        $ids = Permission::whereIn('slug', self::allSlugs())->pluck('id', 'slug');

        DB::transaction(function () use ($user, $want, $roleSet, $ids) {
            DB::table('permission_user')->where('user_id', $user->id)->delete();
            $rows = [];
            foreach ($ids as $slug => $id) {
                $has = isset($want[$slug]);
                $def = isset($roleSet[$slug]);
                if ($has !== $def) {
                    $rows[] = ['user_id' => $user->id, 'permission_id' => $id, 'granted' => $has ? 1 : 0, 'created_at' => now(), 'updated_at' => now()];
                }
            }
            if ($rows) {
                DB::table('permission_user')->insert($rows);
            }
        });
        self::forget($user->id);
    }

    public static function clearOverrides(User $user): void
    {
        DB::table('permission_user')->where('user_id', $user->id)->delete();
        self::forget($user->id);
    }

    /** Replace a staff type's default boxes (affects everyone of that type without overrides). */
    public static function setRoleBoxes(Role $role, array $boxes): void
    {
        $slugs = self::slugsForBoxes(array_values(array_intersect($boxes, self::allBoxes())));
        $catalog = self::allSlugs();
        $keepOther = $role->permissions()->whereNotIn('slug', $catalog)->pluck('permissions.id')->all();
        $ids = Permission::whereIn('slug', $slugs)->pluck('id')->all();
        $role->permissions()->sync(array_merge($keepOther, $ids));
        self::forget();
    }

    // ───────────────────────────── settings (Away mode + sign-in)
    public static function setting(string $key, mixed $default = null): mixed
    {
        try {
            $row = Setting::where('key', $key)->first();
        } catch (\Throwable) {
            return $default;
        }
        if (! $row) {
            return $default;
        }
        $v = $row->value_payload;

        return is_array($v) && array_key_exists('v', $v) ? $v['v'] : ($v ?? $default);
    }

    public static function setSetting(string $key, mixed $value, string $group = 'security'): void
    {
        Setting::updateOrCreate(['key' => $key], ['value_payload' => ['v' => $value], 'group' => $group]);
        self::forget();
    }

    public static function awayModeOn(): bool
    {
        if (self::$awayMemo !== null) {
            return self::$awayMemo;
        }
        if (! self::setting('approvals.away_mode', false)) {
            return self::$awayMemo = false;
        }
        $until = self::setting('approvals.away_until');
        if ($until && now()->toDateString() > $until) {
            self::setSetting('approvals.away_mode', false, 'approvals');

            return self::$awayMemo = false;
        }

        return self::$awayMemo = true;
    }

    /** Sign-in settings with safe defaults (authenticator on, every sign-in, no email fallback, lockout on). */
    public static function signIn(): array
    {
        $mode = self::setting('security.2fa_mode', 'app');
        if (! in_array($mode, ['app', 'code', 'off'], true)) {
            $mode = 'app';
        }

        return [
            'mode' => $mode,
            'every_login' => (bool) self::setting('security.2fa_every_login', true),
            'email_fallback' => (bool) self::setting('security.2fa_email_fallback', false),
            'lockout' => (bool) self::setting('security.2fa_lockout', true),
        ];
    }

    // ───────────────────────────── install / sync (idempotent)
    public static function syncCatalog(bool $resetTypeDefaults = false): array
    {
        $log = [];
        $existing = Permission::pluck('id', 'slug');
        foreach (self::allSlugs() as $slug) {
            if (! isset($existing[$slug])) {
                Permission::create([
                    'name' => ucwords(str_replace('_', ' ', $slug)),
                    'slug' => $slug,
                    'module' => config("staff_access.new_slugs.$slug", 'Staff'),
                ]);
                $log[] = "permission +$slug";
            }
        }

        foreach (config('staff_access.types') as $key => $t) {
            $role = Role::firstOrCreate(['name' => $t['role']], ['slug' => \Illuminate\Support\Str::slug($t['role'])]);
            $isNew = $role->wasRecentlyCreated;
            if (! empty($t['all'])) {
                $role->permissions()->syncWithoutDetaching(Permission::whereIn('slug', self::allSlugs())->pluck('id')->all());
                $log[] = "role {$t['role']}: all";
            } elseif ($isNew || $resetTypeDefaults) {
                self::setRoleBoxes($role, $t['boxes']);
                $log[] = "role {$t['role']}: ".count($t['boxes']).' boxes';
            }
        }

        return $log;
    }
}
