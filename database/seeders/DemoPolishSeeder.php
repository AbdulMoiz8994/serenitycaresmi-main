<?php

namespace Database\Seeders;

use App\Models\BillingClaimAudit;
use App\Models\Client;
use App\Models\CoverageType;
use App\Models\Employee;
use App\Models\PayRecord;
use App\Models\Schedule;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Demo-realism polish (post cross-tab reconciliation). Each concern is isolated
 * in its own try/catch so one failure never aborts the rest, and every step is
 * idempotent so re-running is safe. Concerns:
 *   #1  program labels sum to the active total and claims match client label
 *   #6  May/June payroll (so the cash-trend chart isn't $0 for those months)
 *   #7  a few claim rejections (so Denials / clean-rate aren't a flat 100%)
 *   #8  payer variety (so Payer Mix isn't a single payer)
 *   #9  caregiver turnover (so Turnover isn't a flat 0%)
 *   #10 completed late-July visits (so Visit Completion weeks read sensibly)
 */
class DemoPolishSeeder extends Seeder
{
    public function run(): void
    {
        $results = [];
        foreach ([
            'normalizeProgramLabels',
            'diversifyPayers',
            'seedMayJunePayroll',
            'seedTurnover',
            'seedDenials',
            'completeLateVisits',
        ] as $step) {
            try {
                $results[] = $this->{$step}();
            } catch (\Throwable $e) {
                $results[] = $step.': ERROR '.$e->getMessage();
            }
        }

        $this->command?->info('DemoPolish — '.implode(' · ', $results));
    }

    /** #1 — classify unclassified active clients + align claim program to label. */
    protected function normalizeProgramLabels(): string
    {
        $dhsCoverage = CoverageType::query()
            ->where(fn ($q) => $q->where('name', 'like', '%Home Help%')->orWhere('name', 'like', '%DHS%'))
            ->first();

        $reclassified = 0;
        if ($dhsCoverage) {
            $unclassified = Client::withoutGlobalScopes()
                ->where('status', 'Active')
                ->with('coverageType')
                ->get()
                ->filter(fn (Client $c) => $c->program_label === '—');
            foreach ($unclassified as $c) {
                $c->coverage_type_id = $dhsCoverage->id;
                $c->save();
                $reclassified++;
            }
        }

        $aligned = 0;
        $claims = BillingClaimAudit::query()->whereYear('billing_period', 2026)->with('client')->get();
        foreach ($claims as $claim) {
            $client = $claim->client;
            if (! $client) {
                continue;
            }
            $label = $client->program_label === 'MICH' ? 'MICH' : 'DHS';
            if ($claim->program_type !== $label) {
                $claim->program_type = $label;
                $claim->save();
                $aligned++;
            }
        }

        return "labels: +{$reclassified} classified, {$aligned} claims aligned";
    }

    /** #8 — spread claims across realistic Michigan Medicaid health plans. */
    protected function diversifyPayers(): string
    {
        $payers = [
            'Meridian Health Plan',
            'Molina Healthcare of Michigan',
            'McLaren Health Plan',
            'Aetna Better Health of Michigan',
            'UnitedHealthcare Community Plan',
            'Priority Health Choice',
            'MDHHS — Home Help (FFS)',
        ];

        $claims = BillingClaimAudit::query()->whereYear('billing_period', 2026)->orderBy('id')->get();
        $updated = 0;
        foreach ($claims->values() as $i => $claim) {
            // Deterministic but varied: weight the two largest plans a bit heavier.
            $idx = [0, 0, 1, 1, 2, 3, 4, 5, 6, 0][$i % 10];
            $payer = $payers[$idx];
            if ($claim->payer_name !== $payer) {
                $claim->payer_name = $payer;
                $claim->health_plan_name = $payer;
                $claim->save();
                $updated++;
            }
        }

        return "payers: {$updated} claims across ".count($payers).' plans';
    }

    /** #6 — paid pay records for May & June, mirroring the July seeder. */
    protected function seedMayJunePayroll(): string
    {
        $template = PayRecord::query()->first();
        if (! $template) {
            return 'payroll: no template';
        }
        $orgId = $template->organization_id;

        $caregivers = Employee::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('position', 'Caregiver')
            ->where(fn ($q) => $q->where('status', 'Active')->orWhereNull('status'))
            ->get()
            ->values();
        if ($caregivers->isEmpty()) {
            return 'payroll: no caregivers';
        }

        $out = [];
        foreach ([5 => '2026-05', 6 => '2026-06'] as $month => $key) {
            $billedHours = (float) BillingClaimAudit::query()
                ->whereYear('billing_period', 2026)
                ->whereMonth('billing_period', $month)
                ->sum('total_hours');
            if ($billedHours <= 0) {
                $out[] = Carbon::create(2026, $month, 1)->format('M').': no billing';
                continue;
            }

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
            $gross = 0.0;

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
                $gross += $g;
            }

            $out[] = Carbon::create(2026, $month, 1)->format('M').': $'.number_format($gross);
        }

        return 'payroll: '.implode(' · ', $out);
    }

    /** #9 — add terminated caregivers spread across the trailing 12 months. */
    protected function seedTurnover(): string
    {
        $template = Employee::query()->where('position', 'Caregiver')->first();
        if (! $template) {
            return 'turnover: no template';
        }
        $orgId = $template->organization_id;

        // Idempotent: remove any prior demo-terminated rows first.
        Employee::query()->where('position', 'Caregiver')
            ->where('status', 'Terminated')
            ->where('notes', 'demo-turnover')
            ->delete();

        $names = [
            ['Denise', 'Coleman'], ['Marcus', 'Reed'], ['Tanya', 'Brooks'],
            ['Vernon', 'Hayes'], ['Priya', 'Nair'], ['Curtis', 'Long'],
            ['Selena', 'Ortiz'], ['Derek', 'Foster'], ['Gloria', 'Means'],
        ];
        $created = 0;
        foreach ($names as $i => [$first, $last]) {
            // Spread terminations over the trailing 12 months (skip the newest).
            $monthsAgo = 1 + (($i * 5) % 11);
            $termDate = Carbon::now()->subMonths($monthsAgo)->startOfMonth()->addDays(3 + ($i % 20));
            $hireDate = $termDate->copy()->subMonths(9 + ($i % 14));

            $emp = $template->replicate();
            $emp->organization_id = $orgId;
            $emp->first_name = $first;
            $emp->last_name = $last;
            $emp->email = null;
            $emp->status = 'Terminated';
            $emp->position = 'Caregiver';
            $emp->caregiver_type = ($i % 5 === 0) ? 'family' : 'agency';
            $emp->has_background_check = true;
            $emp->live_in = false;
            $emp->evv_exempt = false;
            $emp->hire_date = $hireDate->toDateString();
            $emp->notes = 'demo-turnover';
            $emp->save();

            // Force created/updated to the real hire/termination dates (turnover
            // buckets terminations by updated_at month).
            DB::table('employees')->where('id', $emp->id)->update([
                'created_at' => $hireDate,
                'updated_at' => $termDate,
            ]);
            $created++;
        }

        return "turnover: +{$created} terminated";
    }

    /** #7 — reject a handful of unpaid claims so clean-rate isn't a flat 100%. */
    protected function seedDenials(): string
    {
        $reasons = [
            'Missing prior authorization',
            'Service date outside auth period',
            'Duplicate claim line',
            'Member not eligible on DOS',
            'Invalid procedure code',
        ];

        // Reset any prior demo rejections back to awaiting payment first.
        BillingClaimAudit::query()
            ->where('claim_status', BillingClaimAudit::STATUS_REJECTED)
            ->whereIn('rejection_reason', $reasons)
            ->update([
                'claim_status' => BillingClaimAudit::STATUS_AWAITING_PAYMENT,
                'rejection_reason' => null,
            ]);

        // Pick recent UNPAID claims only, so collections/AR are unaffected.
        $targets = BillingClaimAudit::query()
            ->whereYear('billing_period', 2026)
            ->where('claim_status', BillingClaimAudit::STATUS_AWAITING_PAYMENT)
            ->orderByDesc('billing_period')
            ->limit(9)
            ->get();

        $rejected = 0;
        foreach ($targets->values() as $i => $claim) {
            $claim->claim_status = BillingClaimAudit::STATUS_REJECTED;
            $claim->rejection_reason = $reasons[$i % count($reasons)];
            $claim->save();
            $rejected++;
        }

        return "denials: {$rejected} claims rejected";
    }

    /** #10 — complete stale Scheduled visits in the second half of July. */
    protected function completeLateVisits(): string
    {
        $start = Carbon::create(2026, 7, 15);
        $end = Carbon::create(2026, 7, 31);

        $stale = Schedule::query()
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->whereIn('status', [Schedule::STATUS_SCHEDULED, 'Scheduled', 'scheduled'])
            ->get();

        $completed = 0;
        $missed = 0;
        foreach ($stale->values() as $i => $visit) {
            // ~1 in 12 stays a miss for realism, the rest complete with EVV.
            if ($i % 12 === 11) {
                $visit->status = Schedule::STATUS_MISSED;
                $visit->evv_status = false;
                $missed++;
            } else {
                $visit->status = Schedule::STATUS_COMPLETED;
                $visit->evv_status = true;
                $completed++;
            }
            $visit->save();
        }

        return "visits: {$completed} completed, {$missed} missed";
    }
}
