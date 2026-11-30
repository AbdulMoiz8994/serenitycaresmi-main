<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\PayRecord;
use Illuminate\Database\Seeder;

/**
 * Give caregivers realistic, varying hourly wages instead of a flat $15.00, and
 * re-derive every paid record's gross from hours × wage.
 *
 * Wages were never set on the employees (hourly_wage null), so payroll fell back
 * to the $15 default for everyone. This assigns a believable per-caregiver wage
 * (by type + a deterministic spread, centred on ~$15 so the blended rate — and
 * thus the ~44% margin — barely moves), then recomputes each PAID record's
 * rate / gross / net so verified-hours × wage = gross on every row. That also
 * fixes the handful of records whose seeded gross didn't equal hours × rate.
 *
 * Non-paid records pick the new wage up automatically on next view (refreshRecord
 * reads employee.hourly_wage). Idempotent.
 */
class PayrollWageVarianceSeeder extends Seeder
{
    public function run(): void
    {
        // Assign a wage to every caregiver that has pay records.
        $employeeIds = PayRecord::query()->whereNotNull('employee_id')->distinct()->pluck('employee_id');
        $employees = Employee::query()->whereIn('id', $employeeIds)->get();
        $waged = 0;

        foreach ($employees as $emp) {
            $isFamily = stripos((string) ($emp->caregiver_type ?? ''), 'family') !== false;
            $base = $emp->live_in ? 14.00 : ($isFamily ? 14.50 : 15.25);
            // Deterministic spread centred on 0 (-2.00 … +2.00) so the fleet mean
            // stays ~$15 and the margin story holds.
            $spread = ((($emp->id * 3) % 9) - 4) * 0.5;
            $emp->hourly_wage = max(13.00, round($base + $spread, 2));
            $emp->save();
            $waged++;
        }

        $wageById = $employees->keyBy('id');

        // Recompute paid records (refreshRecord skips paid, so set them here).
        $paidUpdated = 0;
        PayRecord::query()
            ->where('status', PayRecord::STATUS_PAID)
            ->whereNotNull('employee_id')
            ->with('employee')
            ->chunkById(200, function ($records) use (&$paidUpdated, $wageById) {
                foreach ($records as $r) {
                    $wage = $wageById[$r->employee_id]->hourly_wage ?? null;
                    if ($wage === null || $r->hours === null) {
                        continue;
                    }
                    $gross = round((float) $r->hours * (float) $wage, 2);
                    $r->rate = $wage;
                    $r->gross = $gross;
                    $r->net = round($gross * 0.90, 2); // ~10% withholding (demo)
                    $r->saveQuietly();
                    $paidUpdated++;
                }
            });

        $this->command?->info("PayrollWageVariance — wages set: {$waged} caregivers · paid records recomputed: {$paidUpdated}.");
    }
}
