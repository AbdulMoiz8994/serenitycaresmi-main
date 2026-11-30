<?php

namespace App\Support;

use App\Models\IntegrationCredential;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Change history for everything Settings stores (Sep 30 2026).
 *
 * Model observers call record() on create / update / delete of the settings
 * stores (Setting, Status, Organization, IntegrationCredential, Location,
 * CaregiverActivationCode). Each change becomes a settings_changes row with
 * old → new. Secrets are never written to the log — only that they changed.
 */
class SettingsAudit
{
    /** Section of the current request: ['key' => …, 'label' => …]. */
    public static ?array $section = null;

    public static int $recorded = 0;

    /** Record even outside a signed-in web request (tests, one-off scripts). */
    public static bool $force = false;

    public const MODELS = [
        \App\Models\Setting::class,
        \App\Models\Status::class,
        \App\Models\Organization::class,
        \App\Models\IntegrationCredential::class,
        \App\Models\Location::class,
        \App\Models\CaregiverActivationCode::class,
    ];

    protected const SKIP = ['created_at', 'updated_at', 'remember_token'];

    protected const SECRET_RE = '/secret|password|passwd|token|api_?key|private|credential/i';

    protected const MODEL_LABELS = [
        \App\Models\Status::class => 'Client status',
        \App\Models\Organization::class => 'Agency profile',
        \App\Models\Location::class => 'Office location',
        \App\Models\CaregiverActivationCode::class => 'Caregiver app code',
    ];

    public static function boot(): void
    {
        foreach (self::MODELS as $class) {
            if (class_exists($class)) {
                $class::observe(\App\Observers\SettingsChangeObserver::class);
            }
        }
    }

    public static function begin(?array $item): void
    {
        self::$section = $item ? ['key' => $item['key'], 'label' => $item['label']] : null;
        self::$recorded = 0;
    }

    protected static function shouldRecord(): bool
    {
        if (self::$force) {
            return true;
        }

        return ! app()->runningInConsole() && auth()->check();
    }

    protected static function section(): array
    {
        if (self::$section) {
            return self::$section;
        }
        try {
            $item = app()->bound('request') ? SettingsMenu::sectionFor(request()) : null;
        } catch (\Throwable) {
            $item = null;
        }

        return $item ? ['key' => $item['key'], 'label' => $item['label']] : ['key' => 'other', 'label' => 'Other'];
    }

    public static function record(Model $m, string $event): void
    {
        if (! self::shouldRecord()) {
            return;
        }
        try {
            if ($m instanceof IntegrationCredential) {
                self::recordCredential($m, $event);
            } elseif ($m instanceof Setting) {
                self::recordSetting($m, $event);
            } else {
                self::recordModel($m, $event);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    protected static function write(array $row): void
    {
        $sec = self::section();
        DB::table('settings_changes')->insert($row + [
            'user_id' => auth()->id(),
            'section' => $sec['key'],
            'section_label' => $sec['label'],
            'ip' => app()->bound('request') ? request()->ip() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        self::$recorded++;
    }

    // ── Credential vault: names of what changed, never values
    protected static function recordCredential(IntegrationCredential $m, string $event): void
    {
        $fields = $event === 'updated' ? array_keys($m->getChanges()) : [];
        $fields = array_values(array_diff($fields, self::SKIP));
        if ($event === 'updated' && ! $fields) {
            return;
        }
        $name = self::integrationName((string) $m->key);
        $what = $fields ? ' ('.implode(', ', array_map(fn ($f) => str_replace('_', ' ', $f), $fields)).')' : '';
        $verb = ['created' => 'added', 'updated' => 'updated', 'deleted' => 'removed'][$event] ?? $event;
        self::write([
            'event' => $event, 'model_type' => $m::class, 'model_id' => $m->getKey(), 'attribute' => null,
            'label' => $name.' login', 'old_value' => null, 'new_value' => null,
            'summary' => Str::limit($name.' login '.$verb.$what, 490),
            'is_secret' => true, 'undoable' => false,
        ]);
    }

    protected static function integrationName(string $key): string
    {
        foreach (config('global_settings.integrations', []) as $row) {
            if (($row['credential_key'] ?? null) === $key || ($row['slug'] ?? null) === $key) {
                return $row['name'];
            }
        }

        return Str::headline($key);
    }

    // ── Setting rows (key → value_payload json)
    protected static function recordSetting(Setting $m, string $event): void
    {
        if ($event === 'updated' && ! array_key_exists('value_payload', $m->getChanges())) {
            return;
        }
        $key = (string) $m->key;
        $old = $event === 'created' ? null : $m->getRawOriginal('value_payload');
        $new = $event === 'deleted' ? null : ($m->getAttributes()['value_payload'] ?? null);
        if ($event === 'updated' && self::sameJson($old, $new)) {
            return;
        }
        $label = SettingsMenu::keyLabel($key);
        $secret = (bool) preg_match(self::SECRET_RE, $key);
        $oldD = self::decode($old);
        $newD = self::decode($new);
        $summary = $secret ? $label.' changed' : $label.': '.self::describe($oldD, $newD);

        self::write([
            'event' => $event, 'model_type' => $m::class, 'model_id' => $m->getKey(), 'attribute' => 'value_payload',
            'label' => Str::limit($label, 185),
            'old_value' => $secret ? null : $old, 'new_value' => $secret ? null : $new,
            'summary' => Str::limit($summary, 490),
            'is_secret' => $secret, 'undoable' => ! $secret && $event !== 'deleted',
        ]);
    }

    // ── Plain models: one row per changed column
    protected static function recordModel(Model $m, string $event): void
    {
        $base = self::MODEL_LABELS[$m::class] ?? Str::headline(class_basename($m));
        $name = $m->getAttribute('name') ?? $m->getAttribute('code') ?? ('#'.$m->getKey());
        if ($m instanceof \App\Models\CaregiverActivationCode) {
            $name = 'code …'.substr((string) $m->code, -4);
        }

        if ($event !== 'updated') {
            $verb = $event === 'created' ? 'added' : 'removed';
            self::write([
                'event' => $event, 'model_type' => $m::class, 'model_id' => $m->getKey(), 'attribute' => null,
                'label' => $base, 'old_value' => null, 'new_value' => null,
                'summary' => Str::limit($base.' '.$verb.': '.$name, 490),
                'is_secret' => false, 'undoable' => false,
            ]);

            return;
        }

        foreach (array_keys($m->getChanges()) as $attr) {
            if (in_array($attr, self::SKIP, true)) {
                continue;
            }
            $secret = (bool) preg_match(self::SECRET_RE, $attr) || in_array($attr, ['code'], true);
            $old = $m->getRawOriginal($attr);
            $new = $m->getAttributes()[$attr] ?? null;
            $label = $base.' · '.str_replace('_', ' ', $attr).($m instanceof \App\Models\Organization ? '' : ' ('.$name.')');
            self::write([
                'event' => 'updated', 'model_type' => $m::class, 'model_id' => $m->getKey(), 'attribute' => $attr,
                'label' => Str::limit($label, 185),
                'old_value' => $secret ? null : (is_scalar($old) || $old === null ? $old : json_encode($old)),
                'new_value' => $secret ? null : (is_scalar($new) || $new === null ? $new : json_encode($new)),
                'summary' => Str::limit($label.': '.($secret ? 'changed' : self::describe(self::decode($old), self::decode($new))), 490),
                'is_secret' => $secret,
                'undoable' => ! $secret && ! str_ends_with($attr, '_path'),
            ]);
        }
    }

    // ── value helpers
    public static function decode(mixed $raw): mixed
    {
        if (! is_string($raw)) {
            return $raw;
        }
        $t = trim($raw);
        if ($t !== '' && ($t[0] === '{' || $t[0] === '[' || $t === 'true' || $t === 'false' || $t === 'null' || is_numeric($t) || $t[0] === '"')) {
            $d = json_decode($t, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return is_array($d) && array_keys($d) === ['v'] ? $d['v'] : $d;
            }
        }

        return $raw;
    }

    protected static function sameJson(mixed $a, mixed $b): bool
    {
        return self::decode($a) == self::decode($b);
    }

    public static function show(mixed $v): string
    {
        if ($v === null || $v === '') {
            return '(blank)';
        }
        if (is_bool($v)) {
            return $v ? 'On' : 'Off';
        }
        if (is_array($v)) {
            if (array_is_list($v)) {
                return count($v).' '.Str::plural('item', count($v));
            }
            if (count($v) <= 4) {
                $parts = [];
                foreach ($v as $k => $x) {
                    $parts[] = str_replace('_', ' ', (string) $k).' '.(is_array($x) ? '…' : self::show($x));
                }

                return implode(', ', $parts);
            }

            return count($v).' values';
        }

        return Str::limit((string) $v, 80);
    }

    /** "old → new", or for lists "3 → 4 items (1 added)". */
    public static function describe(mixed $old, mixed $new): string
    {
        if (is_array($old) && is_array($new) && array_is_list($old) && array_is_list($new)) {
            $o = array_map('json_encode', $old);
            $n = array_map('json_encode', $new);
            $added = count(array_diff($n, $o));
            $removed = count(array_diff($o, $n));
            $bits = array_filter([$added ? $added.' added' : null, $removed ? $removed.' removed' : null]);
            if (! $bits && $o !== $n) {
                $bits = ['order changed'];
            }

            return 'list of '.count($new).($bits ? ' ('.implode(', ', $bits).')' : '');
        }
        if (is_array($old) && is_array($new)) {
            $changed = [];
            foreach (array_unique(array_merge(array_keys($old), array_keys($new))) as $k) {
                if (($old[$k] ?? null) != ($new[$k] ?? null)) {
                    $changed[] = str_replace('_', ' ', (string) $k).' '.self::show($old[$k] ?? null).' → '.self::show($new[$k] ?? null);
                }
            }

            return $changed ? implode('; ', array_slice($changed, 0, 4)).(count($changed) > 4 ? '; +'.(count($changed) - 4).' more' : '') : 'no change';
        }

        return self::show($old).' → '.self::show($new);
    }
}
