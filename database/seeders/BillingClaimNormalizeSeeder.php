<?php

namespace Database\Seeders;

use App\Models\BillingClaimAudit;
use Illuminate\Database\Seeder;

/**
 * Normalize every 2026 claim's program-specific billing fields to match its
 * client's program — the demo claims were cloned from one 837P/MICH template, so
 * DHS claims wrongly carried MICH units, the T019 code, and the Availity channel.
 *
 * Mirrors BillingClaimGenerationService, program by program, WITHOUT touching the
 * dollar total_amount / total_hours / hourly_rate (so the whole revenue
 * reconciliation stays intact):
 *   MICH (837P, managed care): T1019, units = hours × 4 (15-min), Availity channel.
 *   DHS  (Home Help, MDHHS):   no units, day/authorization-based (days-met),
 *                              Home Help → Sigma channel.
 *
 * Also seeds a realistic "Submitted" slice so the cycle header isn't 0 submitted.
 * Idempotent.
 */
class BillingClaimNormalizeSeeder extends Seeder
{
    public function run(): void
    {
        $claims = BillingClaimAudit::query()->whereYear('billing_period', 2026)->get();

        $mich = 0;
        $dhs = 0;
        $submitted = 0;

        foreach ($claims as $claim) {
            $hours = (float) $claim->total_hours;

            if ($claim->program_type === BillingClaimAudit::PROGRAM_MICH) {
                $claim->service_code = 'T1019';
                $claim->service_description = 'Personal care services, per 15 min (837P)';
                $claim->unit_minutes = 15;
                $claim->units = (int) round($hours * 4);
                $claim->total_days = null;
                $claim->days_required_per_week = null;
                $claim->days_met_status = null;
                $claim->submission_channel = '837P - Availity';
                $claim->billing_route = 'availity_837p';
                $mich++;
            } else {
                // DHS Home Help — day/authorization-based, billed to MDHHS via Sigma.
                $daysPerWeek = [7, 6, 5, 7][$claim->id % 4];
                $claim->service_code = null;
                $claim->service_description = 'Home Help personal care (monthly authorization)';
                $claim->units = null;
                $claim->unit_minutes = 15; // column is NOT NULL; units=null already suppresses the unit line for DHS
                $claim->days_required_per_week = $daysPerWeek;
                $claim->total_days = (int) round($daysPerWeek * 4.33);
                $claim->days_met_status = 'Met';
                $claim->submission_channel = 'Home Help - Sigma Portal';
                $claim->billing_route = 'sigma_portal';
                $dhs++;
            }

            $claim->save();
        }

        // Tier 4: a realistic slice of the still-unpaid claims read as "Submitted"
        // (sent, awaiting payer acknowledgement) instead of everything Awaiting.
        $awaiting = BillingClaimAudit::query()
            ->whereYear('billing_period', 2026)
            ->where('claim_status', BillingClaimAudit::STATUS_AWAITING_PAYMENT)
            ->get();

        foreach ($awaiting as $claim) {
            if ($claim->id % 3 === 0) {
                $claim->claim_status = BillingClaimAudit::STATUS_SUBMITTED;
                $claim->save();
                $submitted++;
            }
        }

        $this->command?->info("BillingClaimNormalize — MICH: {$mich} (units) · DHS: {$dhs} (days/Home Help) · {$submitted} marked submitted.");
    }
}
