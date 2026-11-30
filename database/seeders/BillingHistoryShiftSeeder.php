<?php

namespace Database\Seeders;

use App\Models\BillingClaimAudit;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * One-off demo fix: the billing-claim history was seeded in Mar–May 2024, but
 * the app's live period is July 2026, so every Financial-tab widget (DHS $0,
 * AR aging stuck in 90+, tiny billed-YTD, empty trailing chart) was reading a
 * near-empty 2026. This shifts the 2024 claims forward by 26 months so they
 * land as May/Jun/Jul 2026 — 2024-05 → 2026-07 (current month), 2024-04 → Jun,
 * 2024-03 → May — preserving amounts, program mix and paid/unpaid status.
 *
 * Idempotent: only rows still dated 2024 are moved, so re-running is a no-op.
 */
class BillingHistoryShiftSeeder extends Seeder
{
    /** Every date/datetime column that must move together to stay consistent. */
    private const DATE_FIELDS = [
        'billing_period', 'period_start', 'period_end',
        'submitted_at', 'paid_at', 'payment_date', 'overridden_at',
        'availity_status_checked_at', 'claimmd_status_checked_at',
    ];

    private const SHIFT_MONTHS = 26;

    public function run(): void
    {
        $claims = BillingClaimAudit::query()
            ->whereYear('billing_period', 2024)
            ->get();

        $count = 0;
        foreach ($claims as $claim) {
            foreach (self::DATE_FIELDS as $field) {
                $value = $claim->getAttribute($field);
                if ($value !== null && $value !== '') {
                    $claim->setAttribute($field, Carbon::parse($value)->addMonths(self::SHIFT_MONTHS));
                }
            }
            $claim->save();
            $count++;
        }

        $this->command?->info("Shifted {$count} billing claims from 2024 → 2026 (+".self::SHIFT_MONTHS." months).");
    }
}
