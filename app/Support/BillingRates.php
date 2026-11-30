<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Billing rates, editable in Admin Settings → Billing Rates. Nothing is
 * hardcoded in the billing engine — it reads from here.
 *
 * - DHS Home Help is billed HOURLY (one rate, default $27). Stored under the
 *   same key the rest of the app uses (programs.dhs_hourly_rate) so it stays
 *   a single source of truth.
 * - MICH / ICO is billed per 15-MINUTE UNIT (T1019), and the per-unit rate
 *   VARIES BY MCO — so this is a table of { mco, rate }.
 */
class BillingRates
{
    public const DHS_HOURLY_KEY = 'programs.dhs_hourly_rate';
    public const MICH_UNIT_KEY = 'billing.mich_unit_rates';

    public const DHS_HOURLY_DEFAULT = 27.00;

    /**
     * The MCOs Supportive Solutions actually contracts with. Rates start at 0
     * until set. `channel` marks how claims reach the payer:
     *   - 'clearinghouse' → 837P via a clearinghouse (can be automated later)
     *   - 'manual_portal' → keyed into the payer's own portal only (Humana runs
     *     through the DAAA / Detroit Area Agency on Aging portal, which cannot be
     *     connected — a human or AI agent enters it by hand).
     */
    public static function defaultMcoRates(): array
    {
        $seed = [
            ['UnitedHealthcare Community Plan', 'clearinghouse'],
            ['Meridian Health Plan', 'clearinghouse'],
            ['Molina Healthcare', 'clearinghouse'],
            ['Aetna Better Health', 'clearinghouse'],
            ['HAP CareSource', 'clearinghouse'],
            ['Humana (via DAAA portal)', 'manual_portal'],
        ];

        return array_map(fn ($row) => [
            'mco' => $row[0], 'rate' => 0.0, 'payer_id' => '', 'modifier' => '', 'channel' => $row[1],
        ], $seed);
    }

    /** Submission channel for a client's MCO ('clearinghouse' or 'manual_portal'). */
    public static function channelForMco(?string $mco): string
    {
        $c = self::mcoField($mco, 'channel');

        return $c !== '' ? $c : 'clearinghouse';
    }

    public static function dhsHourlyRate(): float
    {
        $v = Setting::where('key', self::DHS_HOURLY_KEY)->value('value_payload');

        return is_numeric($v) ? (float) $v : self::DHS_HOURLY_DEFAULT;
    }

    /**
     * @return array<int, array{mco:string, rate:float}>
     */
    public static function michUnitRates(): array
    {
        $saved = Setting::where('key', self::MICH_UNIT_KEY)->value('value_payload');

        if (! is_array($saved) || count($saved) === 0) {
            return self::defaultMcoRates();
        }

        $clean = [];
        foreach ($saved as $row) {
            if (! is_array($row)) {
                continue;
            }
            $mco = trim((string) ($row['mco'] ?? ''));
            if ($mco === '') {
                continue;
            }
            $clean[] = [
                'mco' => $mco,
                'rate' => round((float) ($row['rate'] ?? 0), 4),
                'payer_id' => trim((string) ($row['payer_id'] ?? '')),
                'modifier' => trim((string) ($row['modifier'] ?? '')),
                'channel' => in_array(($row['channel'] ?? ''), ['clearinghouse', 'manual_portal'], true) ? $row['channel'] : 'clearinghouse',
            ];
        }

        return count($clean) > 0 ? $clean : self::defaultMcoRates();
    }

    /** The 837P payer ID (electronic routing) for a client's MCO, or '' if unset. */
    public static function payerIdForMco(?string $mco): string
    {
        return self::mcoField($mco, 'payer_id');
    }

    /** The default T1019 modifier for a client's MCO, or '' if unset. */
    public static function modifierForMco(?string $mco): string
    {
        return self::mcoField($mco, 'modifier');
    }

    private static function mcoField(?string $mco, string $field): string
    {
        $mco = trim((string) $mco);
        if ($mco === '') {
            return '';
        }
        $row = self::rowForMco($mco);

return $row ? trim((string) ($row[$field] ?? '')) : '';
    }

    /**
     * The per-15-minute-unit rate for a client's MCO, or null when it isn't on
     * file yet (billing should HOLD and flag "missing rate" rather than guess).
     */
    public static function unitRateForMco(?string $mco): ?float
    {
        $mco = trim((string) $mco);
        if ($mco === '') {
            return null;
        }

        $row = self::rowForMco($mco);

return $row && $row['rate'] > 0 ? (float) $row['rate'] : null;
    }

    /**
 * The rate-table row for a client's insurer. The chart's insurer list and
 * the rate table name the same MCO differently ("Molina Healthcare of
 * Michigan" vs "Molina Healthcare", "Aetna Better Health (via Availity)"
 * vs "Aetna Better Health"), so names are compared after normalising:
 * an exact match wins, then one name containing the other.
 */
public static function rowForMco(?string $mco): ?array
{
$want = self::normMco($mco);
if ($want === '') {
return null;
}
$rows = self::michUnitRates();
foreach ($rows as $row) {
if (self::normMco($row['mco']) === $want) {
return $row;
}
}
foreach ($rows as $row) {
$have = self::normMco($row['mco']);
if ($have !== '' && (str_starts_with($want, $have) || str_starts_with($have, $want))) {
return $row;
}
}

return null;
}

private static function normMco(?string $name): string
{
$n = strtolower((string) $name);
$n = (string) preg_replace('/\([^)]*\)/', ' ', $n);
$n = (string) preg_replace('/\b(of michigan|michigan|inc|llc|co)\b/', ' ', $n);
$n = (string) preg_replace('/[^a-z0-9 ]+/', ' ', $n);

return trim((string) preg_replace('/\s+/', ' ', $n));
}

public static function saveDhsHourly(float $rate): void
    {
        Setting::updateOrCreate(
            ['key' => self::DHS_HOURLY_KEY],
            ['group' => 'programs', 'value_payload' => round($rate, 2)],
        );
    }

    /**
     * @param  array<int, array{mco?:string, rate?:mixed}>  $rows
     */
    public static function saveMichRates(array $rows): void
    {
        $clean = [];
        foreach ($rows as $row) {
            $mco = trim((string) ($row['mco'] ?? ''));
            if ($mco === '') {
                continue;
            }
            $clean[] = [
                'mco' => $mco,
                'rate' => round((float) ($row['rate'] ?? 0), 4),
                'payer_id' => trim((string) ($row['payer_id'] ?? '')),
                'modifier' => trim((string) ($row['modifier'] ?? '')),
                'channel' => in_array(($row['channel'] ?? ''), ['clearinghouse', 'manual_portal'], true) ? $row['channel'] : 'clearinghouse',
            ];
        }

        Setting::updateOrCreate(
            ['key' => self::MICH_UNIT_KEY],
            ['group' => 'billing', 'value_payload' => $clean],
        );
    }
}