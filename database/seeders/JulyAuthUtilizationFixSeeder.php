<?php

namespace Database\Seeders;

use App\Models\BillingClaimAudit;
use App\Models\CareDetail;
use Illuminate\Database\Seeder;

/**
 * One-off demo fix: the Authorization Utilization report showed per-client
 * utilization from 0% up to 1,600% because the seeded billing claims piled
 * huge billed hours onto a handful of clients. Claim total_hours is used ONLY
 * by that report (no Financial figure reads it — revenue/AR/collections all use
 * total_amount), so this recomputes each July claim's total_hours to track the
 * client's authorization (weekly hours × 4.33 × a 70–92% utilization), leaving
 * every amount, status and payment untouched. Result: realistic utilization,
 * zero impact on the Financial tab.
 *
 * Idempotent: utilization is derived deterministically, so re-running is a no-op.
 */
class JulyAuthUtilizationFixSeeder extends Seeder
{
    public function run(): void
    {
        // Per-client authorized monthly hours, summed across active care details.
        $authByClient = CareDetail::query()
            ->whereDate('start_date', '<=', '2026-07-31')
            ->whereDate('end_date', '>=', '2026-07-01')
            ->get()
            ->groupBy('client_id')
            ->map(fn ($group) => (float) $group->sum('hours_per_week_value') * 4.33);

        $claimsByClient = BillingClaimAudit::query()
            ->whereYear('billing_period', 2026)
            ->whereMonth('billing_period', 7)
            ->with('client')
            ->get()
            ->groupBy('client_id');

        $i = 0;
        $touched = 0;
        foreach ($claimsByClient as $clientId => $group) {
            $clientAmount = (float) $group->sum('total_amount');
            $authorized = $authByClient[$clientId] ?? null;

            if ($authorized && $authorized > 0) {
                // Realistic utilization 70–92%, deterministic per client.
                $util = 0.70 + ((($i * 17) % 23) / 100.0);
                $targetHours = $authorized * $util;

                foreach ($group as $claim) {
                    // Split the client's billed hours across their claims in
                    // proportion to each claim's dollar amount.
                    $share = $clientAmount > 0
                        ? ((float) $claim->total_amount / $clientAmount)
                        : (1.0 / $group->count());
                    $claim->total_hours = round($targetHours * $share, 1);
                    $claim->save();
                    $touched++;
                }
            } else {
                // No authorization on file: fall back to rate-consistent hours
                // so the claim's hours aren't left at an inflated value.
                foreach ($group as $claim) {
                    $program = $claim->client?->program_label ?? $claim->program_type;
                    $rate = $program === 'MICH' ? 30.0 : 27.0;
                    $claim->total_hours = $rate > 0
                        ? round(((float) $claim->total_amount) / $rate, 1)
                        : $claim->total_hours;
                    $claim->save();
                    $touched++;
                }
            }

            $i++;
        }

        $this->command?->info("Adjusted total_hours on {$touched} July claims to track authorizations (util 70–92%).");
    }
}
