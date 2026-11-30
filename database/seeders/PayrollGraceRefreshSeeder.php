<?php

namespace Database\Seeders;

use App\Models\ComplianceForm;
use Illuminate\Database\Seeder;

/**
 * Keeps the August demo's grace-window pipeline fresh. Grace status is derived
 * live from each compliance form's submitted_at (in-grace = now < submitted+10d),
 * but the seeded submission dates are fixed, so the "6 in grace" example decays
 * as the clock advances.
 *
 * The 6 most-recently-submitted VERIFIED August forms are the intended in-grace
 * cohort (they submit later than the ready cohort). This re-anchors their
 * submitted_at to a fresh 1-6 day grace ladder relative to today, so
 * refreshRecord recomputes them as in-grace on next load. Re-runnable any day —
 * always targets the same cohort and re-freshens it. Touches nothing else
 * (ready / held / paid / pending records and all other months are untouched).
 */
class PayrollGraceRefreshSeeder extends Seeder
{
    public function run(): void
    {
        $forms = ComplianceForm::query()
            ->where('period', '2026-08')
            ->where('status', ComplianceForm::STATUS_VERIFIED)
            ->whereNotNull('submitted_at')
            ->orderByDesc('submitted_at')
            ->limit(6)
            ->get();

        // days-ago -> grace remaining: 9->1, 8->2, 7->3, 6->4, 5->5, 4->6
        $daysAgo = [9, 8, 7, 6, 5, 4];
        foreach ($forms as $i => $form) {
            $form->submitted_at = now()->subDays($daysAgo[$i] ?? 6)->setTime(9, 0);
            $form->save();
        }

        $this->command?->info('PayrollGraceRefresh — re-anchored '.$forms->count().' Aug forms to a fresh 1-6 day grace ladder.');
    }
}
