<?php

namespace Database\Seeders;

use App\Models\BillingClaimAudit;
use App\Models\Client;
use App\Models\Employee;
use App\Models\PayRecord;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * One-off demo fix: the current period (Jul 2026) had no payroll, so "Payroll
 * cost" read $0, blended margin showed "pending payroll", and the Census &
 * Caregiver Utilization report had empty bands. Payroll gross is normally
 * derived from verified timesheets + EVV + authorizations (too coupled to
 * fabricate safely), BUT PAID pay records are short-circuited by the payroll
 * workflow (refreshRecord returns them untouched), so their gross/hours stick.
 *
 * This generates one paid July record per ACTIVE CAREGIVER (not per client, so
 * the utilization bands and avg-hours read correctly across all 65 caregivers)
 * with a realistic hours spread — most full-load, some single-client, a few
 * part-time / onboarding — sized so total payroll lands the blended margin in a
 * believable home-care range (~45-50%).
 *
 * Idempotent: wipes any existing Jul-2026 pay records first, then rebuilds.
 */
class JulyPayrollSeeder extends Seeder
{
    private const PERIOD_KEY = '2026-07';

    private const PERIOD_LABEL = 'July 2026';

    public function run(): void
    {
        $template = PayRecord::query()->first();
        if (! $template) {
            $this->command?->warn('No PayRecord template found — nothing seeded.');

            return;
        }

        $orgId = $template->organization_id;

        $julyBilled = (float) BillingClaimAudit::query()
            ->whereYear('billing_period', 2026)
            ->whereMonth('billing_period', 7)
            ->sum('total_amount');

        if ($julyBilled <= 0) {
            $this->command?->warn('No July 2026 billings found — run BillingHistoryShiftSeeder first.');

            return;
        }

        // Clean slate for the period (removes the earlier 9-record attempt).
        PayRecord::where('period_key', self::PERIOD_KEY)->delete();

        $caregivers = Employee::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('position', 'Caregiver')
            ->where(fn ($q) => $q->where('status', 'Active')->orWhereNull('status'))
            ->get()
            ->values();

        if ($caregivers->isEmpty()) {
            $this->command?->warn('No active caregivers found — nothing seeded.');

            return;
        }

        $activeClients = Client::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('status', 'Active')
            ->get()
            ->values();

        // Payroll hours mirror the hours actually billed in July (each billed
        // hour is a worked hour), so the blended margin lands in a believable
        // range automatically no matter what the billing total is.
        $billedHours = (float) BillingClaimAudit::query()
            ->whereYear('billing_period', 2026)
            ->whereMonth('billing_period', 7)
            ->sum('total_hours');

        // Pass 1: raw band-profile hours per caregiver (a realistic spread).
        $raw = $caregivers->map(function ($caregiver, $i) {
            $r = $i % 10;
            if ($r <= 6) {
                return 195 + (($i * 7) % 95);        // full-load
            }
            if ($r <= 8) {
                return 85 + (($i * 5) % 34);          // single-client
            }

            return 30 + (($i * 3) % 45);              // part-time / onboarding
        });
        $rawSum = max((float) $raw->sum(), 1);
        $scale = $billedHours > 0 ? $billedHours / $rawSum : 1.0;

        $paidDate = Carbon::create(2026, 7, 25);
        $count = 0;
        $totalGross = 0.0;

        foreach ($caregivers as $i => $caregiver) {
            $hours = round($raw[$i] * $scale, 1);
            $wage = (float) ($caregiver->hourly_wage ?: 15);
            $gross = round($hours * $wage, 2);
            $client = $activeClients->isNotEmpty()
                ? $activeClients[$i % $activeClients->count()]
                : null;

            $record = $template->replicate();
            $record->organization_id = $orgId;
            $record->employee_id = $caregiver->id;
            $record->client_id = $client?->id;
            $record->compliance_form_id = null;
            $record->period = self::PERIOD_LABEL;
            $record->period_key = self::PERIOD_KEY;
            $record->status = PayRecord::STATUS_PAID;
            $record->record_type = 'regular';
            $record->caregiver_type = stripos((string) ($caregiver->caregiver_type ?? ''), 'family') !== false
                ? 'family'
                : 'agency';
            $record->hours = $hours;
            $record->gross = $gross;
            $record->net = round($gross * 0.9, 2);
            $record->paid_date = $paidDate;
            $record->verified_at = $paidDate;
            $record->processed_payroll_at = $paidDate;
            $record->grace_end_date = null;
            $record->hold_reason = null;
            $record->batch_id = null;
            $record->save();

            $count++;
            $totalGross += $gross;
        }

        $this->command?->info(
            "Seeded {$count} paid July pay records across caregivers · gross \$".number_format($totalGross)
            .' vs billed $'.number_format($julyBilled)
            .' → margin ~'.round((1 - $totalGross / $julyBilled) * 100).'%.'
        );
    }
}
