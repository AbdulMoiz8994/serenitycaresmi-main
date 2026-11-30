<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\ComplianceForm;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * One-off demo seed: give ~80% of ACTIVE clients a monthly compliance form for
 * the recent cycles (Jun, Jul, Aug 2026) so the Compliance page and the Reports
 * compliance figures read realistically instead of 3/120. Idempotent — each
 * month is topped up to the ~80% target, so re-running seeds nothing new.
 */
class AugustComplianceFormsSeeder extends Seeder
{
    private const MONTHS = [6, 7, 8];

    private const TARGET_SHARE = 0.80;

    public function run(): void
    {
        $template = ComplianceForm::whereNotNull('submitted_at')
            ->whereYear('submitted_at', 2026)
            ->first();

        if (! $template) {
            $this->command?->warn('No 2026 template form found — nothing seeded.');

            return;
        }

        $orgId = $template->organization_id;

        $activeIds = Client::withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->where('status', 'Active')
            ->pluck('id')
            ->values();

        $targetTotal = (int) round($activeIds->count() * self::TARGET_SHARE);
        $summary = [];

        foreach (self::MONTHS as $month) {
            $period = Carbon::create(2026, $month, 1);

            $already = ComplianceForm::whereNotNull('submitted_at')
                ->whereMonth('submitted_at', $month)
                ->whereYear('submitted_at', 2026)
                ->pluck('client_id')
                ->filter()
                ->unique();

            $need = max(0, $targetTotal - $already->count());
            $seed = $activeIds->reject(fn ($id) => $already->contains($id))->take($need)->values();

            $count = 0;
            foreach ($seed as $i => $clientId) {
                $client = Client::withoutGlobalScopes()->find($clientId);

                $form = $template->replicate();
                $form->client_id = $clientId;
                $form->employee_id = $client?->primary_caregiver?->id ?? $template->employee_id;
                $form->period = $period->toDateString();
                $form->period_label = $period->format('F Y');
                $form->service_start = $period->copy()->startOfMonth();
                $form->service_end = $period->copy()->endOfMonth();
                $form->submitted_at = $period->copy()->addDays(2 + ($i % 12))->setTime(9, 0);
                $form->status = ComplianceForm::STATUS_SUBMITTED;
                $form->reversed_at = null;
                $form->reversal_reason = null;
                $form->reversed_by = null;
                $form->save();
                $count++;
            }

            $summary[] = $period->format('M').": +{$count} (".($already->count() + $count)."/{$activeIds->count()})";
        }

        $this->command?->info('Seeded compliance forms — '.implode(' · ', $summary).'.');
    }
}
