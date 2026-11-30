<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * The four screenings every caregiver carries — the single source of truth for
 * their labels, what they are, how they're run (API / AI agent / portal), and
 * how often they must be re-run. Used by the Background Checks tab, the record
 * flow, the monthly screening batch, and the universal Background Checks page.
 *
 * Cadence (re-run interval, in months):
 *   CHAMPS Enrollment — every 2 years (double-check)
 *   ICHAT            — annual (expires 1 year from the run date)
 *   SAM.gov          — monthly
 *   OIG LEIE         — monthly
 */
class BackgroundCheckTypes
{
    public const TYPES = [
        'CHAMPS' => [
            'label'   => 'CHAMPS Enrollment',
            'blurb'   => 'Provider enrollment and association to the agency in CHAMPS.',
            'method'  => 'CHAMPS / MILogin portal',
            'runners' => 'Human or AI agent',
            'months'  => 24,
            'cadence' => 'Re-verify every 2 years',
        ],
        'ICHAT' => [
            'label'   => 'ICHAT',
            'blurb'   => 'Michigan State Police criminal history background check.',
            'method'  => 'Michigan ICHAT portal',
            'runners' => 'Human or AI agent',
            'months'  => 12,
            'cadence' => 'Annual — expires 1 year from the run date',
        ],
        'SAM' => [
            'label'   => 'SAM.gov',
            'blurb'   => 'Federal exclusion / debarment screening (System for Award Management).',
            'method'  => 'SAM.gov API',
            'runners' => 'Automated API or AI agent',
            'months'  => 1,
            'cadence' => 'Monthly',
        ],
        'OIG' => [
            'label'   => 'OIG LEIE',
            'blurb'   => 'Federal healthcare exclusion list (OIG List of Excluded Individuals / Entities).',
            'method'  => 'OIG LEIE API / download',
            'runners' => 'Automated API or AI agent',
            'months'  => 1,
            'cadence' => 'Monthly',
        ],
            'NSOPW' => [
            'label'   => 'Sex-Offender Registry',
            'blurb'   => 'National Sex Offender Public Website (NSOPW / Dru Sjodin) — searches state registries by name and DOB.',
            'method'  => 'NSOPW public search',
            'runners' => 'Automated web search or AI agent',
            'months'  => 1,
            'cadence' => 'Monthly',
        ],
];

    /** @return array<int,string> */
    public static function keys(): array
    {
        return array_keys(self::TYPES);
    }

    public static function get(string $key): ?array
    {
        return self::TYPES[$key] ?? null;
    }

    public static function label(string $key): string
    {
        return self::TYPES[$key]['label'] ?? $key;
    }

    public static function months(string $key): ?int
    {
        return self::TYPES[$key]['months'] ?? null;
    }

    public static function cadence(string $key): ?string
    {
        return self::TYPES[$key]['cadence'] ?? null;
    }

    /**
     * True when a result says the screening never actually ran (not connected,
     * switched off, or only queued). Such a check must never count as Clear.
     */
    public static function isUnscreened(?string $result): bool
    {
        $r = strtolower((string) $result);

        return $r !== '' && (str_contains($r, 'not connected') || str_contains($r, 'screening is off') || str_contains($r, 'tracked (')
            || str_contains($r, 'run queued') || str_starts_with($r, 'queued') || str_contains($r, 'queued for an ai agent'));
    }

    /** Next-due date = run date + the type's cadence. */
    public static function nextDue(string $key, $runDate): ?Carbon
    {
        $months = self::months($key);
        if (! $months || ! $runDate) {
            return null;
        }

        return Carbon::parse($runDate)->addMonthsNoOverflow($months);
    }
}
