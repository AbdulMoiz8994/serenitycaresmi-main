<?php

namespace Database\Seeders;

use App\Models\BackgroundCheck;
use App\Models\BillingClaimAudit;
use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Reconcile two main-app pages with the Reports figures:
 *   #4  Refresh background-check next_due dates for cleared active caregivers so
 *       the Caregiver Registry reads "All clear" for ~most (matching the 92.3%
 *       background-current story) instead of "Renewal overdue" on nearly every
 *       row (their next_due dates were stranded in the past).
 *   #6  Set each 2026 claim's hourly_rate to its program rate (MICH $30 / DHS
 *       $27) so the Billing rate column matches the amount actually billed
 *       (amounts were already $27 for DHS while the rate column showed $30).
 *
 * Idempotent: dates/rates are assigned deterministically.
 */
class PageReconcileSeeder extends Seeder
{
    public function run(): void
    {
        $results = [];

        try {
            $results[] = $this->refreshBackgroundDates();
        } catch (\Throwable $e) {
            $results[] = 'bg-dates ERROR '.$e->getMessage();
        }

        try {
            $results[] = $this->alignClaimRates();
        } catch (\Throwable $e) {
            $results[] = 'rates ERROR '.$e->getMessage();
        }

        $this->command?->info('PageReconcile — '.implode(' · ', $results));
    }

    private function refreshBackgroundDates(): string
    {
        $clearedIds = Employee::query()
            ->where('position', 'Caregiver')
            ->where(fn ($q) => $q->where('status', 'Active')->orWhereNull('status'))
            ->where('has_background_check', 1)
            ->pluck('id');

        $checks = BackgroundCheck::query()->whereIn('employee_id', $clearedIds)->get()->values();
        $now = Carbon::now();
        $current = 0;
        $expiring = 0;

        foreach ($checks as $i => $check) {
            // Leave genuinely flagged rows alone (they drive real OIG/verify holds).
            if ((string) $check->status === 'Flagged') {
                continue;
            }

            $r = $i % 12;
            if ($r === 11) {
                $check->next_due = $now->copy()->addDays(10 + ($i % 15))->toDateString(); // due soon
                $expiring++;
            } else {
                $check->next_due = $now->copy()->addDays(75 + (($i * 13) % 250))->toDateString(); // current
                $current++;
            }

            // Ensure the check reads as on-file/associated so CHAMPS/ICHAT aren't "incomplete".
            if (! in_array((string) $check->status, ['Clear', 'Approved', 'Associated', 'Assoc.', 'On file'], true)) {
                $check->status = 'Clear';
            }
            $check->save();
        }

        return "bg-dates: {$current} current, {$expiring} due-soon";
    }

    private function alignClaimRates(): string
    {
        $claims = BillingClaimAudit::query()->whereYear('billing_period', 2026)->get();
        $updated = 0;

        foreach ($claims as $claim) {
            $rate = $claim->program_type === 'MICH' ? 30.0 : 27.0;
            $hours = (float) $claim->total_hours;
            $amount = round($hours * $rate, 2);

            if ((float) $claim->hourly_rate !== $rate) {
                $claim->hourly_rate = $rate;
                $claim->total_amount = $amount;   // unchanged for correct rows; realigns the rest
                $claim->save();
                $updated++;
            }
        }

        return "rates: {$updated} claims aligned";
    }
}
