<?php

namespace Database\Seeders;

use App\Models\BillingClaimAudit;
use App\Models\CareDetail;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * One-off demo fix: the seeded billing claims were concentrated on a handful of
 * clients with impossible hours, which broke the Authorization Utilization
 * report and lopsided Revenue-by-program. This regenerates billing for the
 * recent months (May, Jun, Jul 2026) as ONE claim per authorized client —
 * billed hours = authorized × a 70–92% utilization, amount = hours × program
 * rate ($30 MICH / $27 DHS) — so every report that reads claims becomes
 * internally coherent and the trailing revenue chart is consistent month to
 * month. ~57% of each month is marked collected.
 *
 * Run JulyPayrollSeeder afterwards so payroll re-ties to the new billed hours.
 * Idempotent: each month's claims are deleted and rebuilt deterministically.
 */
class JulyBillingCoherenceSeeder extends Seeder
{
    private const PAID_SHARE = 0.57;

    /** Months (2026) to regenerate, oldest first. */
    private const MONTHS = [5, 6, 7];

    public function run(): void
    {
        $template = BillingClaimAudit::query()->first();
        if (! $template) {
            $this->command?->warn('No billing claims found — run BillingHistoryShiftSeeder first.');

            return;
        }

        $orgId = $template->organization_id;
        $seq = 0;
        $summary = [];

        foreach (self::MONTHS as $month) {
            $period = Carbon::create(2026, $month, 1);

            $groups = CareDetail::query()
                ->with('client')
                ->whereDate('start_date', '<=', $period->copy()->endOfMonth())
                ->whereDate('end_date', '>=', $period->copy()->startOfMonth())
                ->get()
                ->groupBy('client_id');

            $rows = [];
            $i = 0;
            foreach ($groups as $clientId => $details) {
                $client = $details->first()->client;
                $authorized = (float) $details->sum('hours_per_week_value') * 4.33;
                if (! $client || $authorized <= 0) {
                    continue;
                }

                $util = 0.70 + ((($i * 17) % 23) / 100.0);   // 70–92%, deterministic
                $hours = round($authorized * $util, 1);
                $program = $client->program_label === 'MICH' ? 'MICH' : 'DHS';
                $rate = $program === 'MICH' ? 30.0 : 27.0;

                $rows[] = [
                    'client_id' => $client->id,
                    'program' => $program,
                    'hours' => $hours,
                    'amount' => round($hours * $rate, 2),
                ];
                $i++;
            }

            if (empty($rows)) {
                continue;
            }

            $totalAmount = array_sum(array_column($rows, 'amount'));
            $targetPaid = $totalAmount * self::PAID_SHARE;

            // Hard-delete (incl. soft-deleted) so reused claim_numbers don't
            // collide with trashed rows still held by the unique index.
            BillingClaimAudit::withTrashed()
                ->whereYear('billing_period', 2026)
                ->whereMonth('billing_period', $month)
                ->forceDelete();

            $submittedAt = $period->copy()->setDay(12)->setTime(9, 0);
            $paidDate = $period->copy()->setDay(28)->setTime(12, 0);
            $paidCum = 0.0;
            $count = 0;

            foreach ($rows as $row) {
                $seq++;
                $claim = $template->replicate();
                $claim->claim_number = '837P-2026-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT)
                    .'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
                $claim->availity_reference_id = null;
                $claim->claimmd_reference_id = null;
                $claim->claimmd_era_id = null;
                $claim->organization_id = $orgId;
                $claim->client_id = $row['client_id'];
                $claim->program_type = $row['program'];
                $claim->total_hours = $row['hours'];
                $claim->total_amount = $row['amount'];
                $claim->billing_period = $period->copy()->startOfMonth()->toDateString();
                $claim->period_start = $period->copy()->startOfMonth()->toDateString();
                $claim->period_end = $period->copy()->endOfMonth()->toDateString();
                $claim->submitted_at = $submittedAt;

                // EVV/HHAeXchange match status — ~90% verified, a few pending /
                // exempt so the HHAeXchange Match report reads realistically.
                $claim->evv_status = match ($seq % 20) {
                    0 => BillingClaimAudit::EVV_PENDING,
                    1 => BillingClaimAudit::EVV_EXEMPT,
                    default => BillingClaimAudit::EVV_VERIFIED,
                };

                if ($paidCum < $targetPaid) {
                    $claim->claim_status = BillingClaimAudit::STATUS_PAID;
                    $claim->paid_amount = $row['amount'];
                    $claim->paid_at = $paidDate;
                    $claim->payment_date = $paidDate->toDateString();
                    $paidCum += $row['amount'];
                } else {
                    $claim->claim_status = BillingClaimAudit::STATUS_AWAITING_PAYMENT;
                    $claim->paid_amount = 0;
                    $claim->paid_at = null;
                    $claim->payment_date = null;
                }

                $claim->save();
                $count++;
            }

            $summary[] = $period->format('M').": {$count} claims / \$".number_format($totalAmount);
        }

        $this->command?->info('Regenerated coherent billing — '.implode(' · ', $summary).'.');
    }
}
