<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Setting;

/**
 * Insurer-specific onboarding add-on steps. The base MICH checklist stays the
 * same for everyone (see OnboardingSteps); each insurance company can carry a
 * few EXTRA steps that get inserted at the right point (e.g. between "Health
 * Risk Assessment requested" and the coordinator steps), because the path from
 * HRA → prior authorization differs from plan to plan.
 *
 * Stored as one flat, admin-editable list. Each entry:
 *   ['insurer' => 'Molina Healthcare', 'after' => 'Health Risk Assessment requested',
 *    'label' => '...', 'sub' => '...']
 * `after` is the base-step label to insert behind (blank = append to the end).
 */
class InsurerAddonSteps
{
    public const SETTING_KEY = 'intake.insurer_addon_steps';

    /** @var array<int, array{insurer:string, after:string, label:string, sub:string}>|null */
    protected static ?array $allCache = null;

    /**
     * The full admin-managed add-on list (all insurers).
     *
     * @return array<int, array{insurer:string, after:string, label:string, sub:string}>
     */
    public static function all(): array
    {
        // Request-local cache: IntakeTracker calls this once per pending client
        // on the registry (~700 identical settings reads on a live roster).
        if (self::$allCache !== null) {
            return self::$allCache;
        }

        $saved = Setting::where('key', self::SETTING_KEY)->value('value_payload');
        if (! is_array($saved)) {
            return self::$allCache = [];
        }

        $clean = [];
        foreach ($saved as $row) {
            if (! is_array($row)) {
                continue;
            }
            $label = trim((string) ($row['label'] ?? ''));
            $insurer = trim((string) ($row['insurer'] ?? ''));
            if ($label === '' || $insurer === '') {
                continue;
            }
            $clean[] = [
                'insurer' => $insurer,
                'after' => trim((string) ($row['after'] ?? '')),
                'label' => $label,
                'sub' => trim((string) ($row['sub'] ?? '')),
            ];
        }

        return self::$allCache = $clean;
    }

    /** Clear the request cache after admin saves (and in tests). */
    public static function flushCache(): void
    {
        self::$allCache = null;
    }

    /**
     * Add-on steps configured for a specific insurer name.
     *
     * @return array<int, array{insurer:string, after:string, label:string, sub:string}>
     */
    public static function forInsurer(?string $insurer): array
    {
        $insurer = trim((string) $insurer);
        if ($insurer === '') {
            return [];
        }

        return array_values(array_filter(
            self::all(),
            fn ($row) => strcasecmp($row['insurer'], $insurer) === 0
        ));
    }

    /**
     * Merge a base step list with an insurer's add-on steps, each inserted after
     * its `after` anchor label (appended when the anchor is blank or missing).
     *
     * @param  array<int, array{label:string, sub:string}>  $base
     * @return array<int, array{label:string, sub:string}>
     */
    public static function mergeInto(array $base, ?string $insurer): array
    {
        $addons = self::forInsurer($insurer);
        if ($addons === []) {
            return $base;
        }

        $result = $base;

        foreach ($addons as $addon) {
            $entry = ['label' => $addon['label'], 'sub' => $addon['sub']];
            $anchor = $addon['after'];
            $pos = null;

            if ($anchor !== '') {
                foreach ($result as $i => $step) {
                    if (strcasecmp((string) ($step['label'] ?? ''), $anchor) === 0) {
                        $pos = $i + 1;
                        break;
                    }
                }
            }

            if ($pos === null) {
                $result[] = $entry;
            } else {
                array_splice($result, $pos, 0, [$entry]);
            }
        }

        return array_values($result);
    }

    /**
     * Convenience: the effective checklist for a client (base program list +
     * that client's insurer add-ons). MICH only — DHS has no MCO.
     *
     * @return array<int, array{label:string, sub:string}>
     */
    public static function checklistForClient(Client $client): array
    {
        $base = OnboardingSteps::list($client->program_label);

        if ($client->program_label !== 'MICH') {
            return $base;
        }

        return self::mergeInto($base, $client->mco_name);
    }

    /**
     * Persist the full add-on list.
     *
     * @param  array<int, array{insurer?:string, after?:string, label?:string, sub?:string}>  $rows
     */
    public static function save(array $rows): void
    {
        $clean = [];
        foreach ($rows as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            $insurer = trim((string) ($row['insurer'] ?? ''));
            if ($label === '' || $insurer === '') {
                continue;
            }
            $clean[] = [
                'insurer' => $insurer,
                'after' => trim((string) ($row['after'] ?? '')),
                'label' => $label,
                'sub' => trim((string) ($row['sub'] ?? '')),
            ];
        }

        self::flushCache();

        Setting::updateOrCreate(
            ['key' => self::SETTING_KEY],
            ['group' => 'intake', 'value_payload' => $clean],
        );
    }
}
