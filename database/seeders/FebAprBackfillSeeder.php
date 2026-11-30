<?php

namespace Database\Seeders;

use App\Models\BillingClaimAudit;
use App\Models\CareDetail;
use App\Models\Employee;
use App\Models\PayRecord;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * #5 — Backfill Feb/Mar/Apr 2026 billing + payroll so the trailing 6-month
 * Revenue and Cash-Position charts aren't empty for the first three months.
 *
 * Each month only bills clients that already existed by that month-end
 * (created_at gate), so billing tracks the census growth curve (Feb ~36 →
 * Apr ~74) instead of billing the full current roster in every month. Billing
 * is internally coherent (hours × program rate), ~57% collected, and payroll
 * mirrors billed hours — exactly like the May/Jun/Jul seeders — so every
 * trailing month reconciles the same way.
 *
 * Idempotent: each month's claims and pay records are rebuilt from scratch.
 */
class FebAprBackfillSeeder extends Seeder
{
    private const MONTHS = [2, 3, 4];

    private const PAID_SHARE = 0.57;

    private const PAYERS = [
        'Meridian Health Plan',
        'Molina Healthcare of Michigan',
        'McLaren Health Plan',
        'Aetna Better Health of Michigan',
        'UnitedHealthcare Community Plan',
        'Priority Health Choice',
        'MDHHS — Home Help (FFS)',
    ];

    public function run(): void
    {
        $template = BillingClaimAudit::query()->first();
        if (! $template) {
            $this->command?->warn('No billing template — nothing seeded.');

            return;
        }
        $orgId = $template->organization_id;

        $caregivers = Employee::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('position', 'Caregiver')
            ->where(fn ($q) => $q->where('status', 'Active')->orWhereNull('status'))
            ->get()
            ->values();

        $summary = [];

        foreach (self::MONTHS as $month) {
            $period = Carbon::create(2026, $month, 1);
            $monthEnd = $period->copy()->endOfMonth();

            $groups = CareDetail::query()
                ->with('client')
                ->whereDate('start_date', '<=', $monthEnd)
                ->whereDate('end_date', '>=', $period->copy()->startOfMonth())
                ->get()
                ->groupBy('client_id');

            $rows = [];
            $i = 0;
            foreach ($groups as $details) {
                $client = $details->first()->client;
                $authorized = (float) $details->sum('hours_per_week_value') * 4.33;
                // Census gate: only clients that already existed this month.
                if (! $client || $authorized <= 0 || ($client->created_at && $client->created_at->gt($monthEnd))) {
                    continue;
                }

                $util = 0.70 + ((($i * 17) % 23) / 100.0);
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

            // Hard-delete any prior claims for the month (incl. soft-deleted) so
            // reused claim_numbers don't collide on the unique index.
            BillingClaimAudit::withTrashed()
                ->whereYear('billing_period', 2026)
                ->whereMonth('billing_period', $month)
                ->forceDelete();

            if (empty($rows)) {
                $summary[] = $period->format('M').': no clients yet';
                continue;
            }

            $totalAmount = array_sum(array_column($rows, 'amount'));
            $targetPaid = $totalAmount * self::PAID_SHARE;
            $submittedAt = $period->copy()->setDay(12)->setTime(9, 0);
            $paidDate = $period->copy()->setDay(28)->setTime(12, 0);
            $paidCum = 0.0;
            $seq = 0;
            $billedHours = 0.0;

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
                $claim->payer_name = self::PAYERS[$seq % count(self::PAYERS)];
                $claim->health_plan_name = $claim->payer_name;
                $claim->rejection_reason = null;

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
                $billedHours += (float) $row['hours'];
            }

            // Payroll for the month, mirroring billed hours (like the other months).
            $this->seedPayroll($orgId, $month, $billedHours, $caregivers);

            $summary[] = $period->format('M').': '.count($rows).' claims / $'.number_format($totalAmount);
        }

        $this->command?->info('Backfilled Feb–Apr — '.implode(' · ', $summary).'.');
    }

    private function seedPayroll(?int $orgId, int $month, float $billedHours, $caregivers): void
    {
        $template = PayRecord::query()->first();
        if (! $template || $caregivers->isEmpty() || $billedHours <= 0) {
            return;
        }

        $key = '2026-'.str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        PayRecord::where('period_key', $key)->delete();

        $raw = $caregivers->map(function ($caregiver, $i) {
            $r = $i % 10;
            if ($r <= 6) {
                return 195 + (($i * 7) % 95);
            }
            if ($r <= 8) {
                return 85 + (($i * 5) % 34);
            }

            return 30 + (($i * 3) % 45);
        });
        $scale = $billedHours / max((float) $raw->sum(), 1);
        $paidDate = Carbon::create(2026, $month, 25);
        $label = Carbon::create(2026, $month, 1)->format('F Y');

        foreach ($caregivers as $i => $caregiver) {
            $hours = round($raw[$i] * $scale, 1);
            $wage = (float) ($caregiver->hourly_wage ?: 15);
            $g = round($hours * $wage, 2);

            $record = $template->replicate();
            $record->organization_id = $orgId;
            $record->employee_id = $caregiver->id;
            $record->client_id = null;
            $record->compliance_form_id = null;
            $record->period = $label;
            $record->period_key = $key;
            $record->status = PayRecord::STATUS_PAID;
            $record->record_type = 'regular';
            $record->caregiver_type = stripos((string) ($caregiver->caregiver_type ?? ''), 'family') !== false ? 'family' : 'agency';
            $record->hours = $hours;
            $record->gross = $g;
            $record->net = round($g * 0.9, 2);
            $record->paid_date = $paidDate;
            $record->verified_at = $paidDate;
            $record->processed_payroll_at = $paidDate;
            $record->grace_end_date = null;
            $record->hold_reason = null;
            $record->batch_id = null;
            $record->save();
        }
    }
}
