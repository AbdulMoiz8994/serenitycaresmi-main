<?php

namespace Database\Seeders;

use App\Models\ComplianceForm;
use App\Models\PayRecord;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Stand up a live, in-progress Aug 2026 payroll cycle so the manual workflow is
 * demonstrable — Build batch, Mark Processed, attach pay stub, apply/release hold.
 *
 * July stays the completed (all-Paid) cycle. August is mid-flight: compliance
 * forms arriving, some through the grace window, a couple held for review, a few
 * still awaiting forms. Status is derived by PayrollRecordWorkflowService from the
 * linked form's submitted_at vs the 10-day grace window (and hold_reason), so we
 * seed the forms and let the app compute the state.
 *
 * Anchored to Aug 12 2026 ("today"): grace = 10 days.
 *   submitted Aug 1  → grace cleared  → Ready for batch
 *   submitted Aug 8  → within 10 days → In grace
 *   status Submitted (unverified)     → Pending
 *   hold_reason set                   → Held / review
 *   no form                           → Awaiting form
 *
 * Idempotent (firstOrNew by employee + Aug period). No deletes.
 */
class AugPayrollCycleSeeder extends Seeder
{
    public function run(): void
    {
        // Source caregivers from July DHS records (avoid MICH — its hours need EVV).
        $seed = PayRecord::query()
            ->where('period_key', '2026-07')
            ->where(fn ($q) => $q->whereNull('program_tag')->orWhere('program_tag', '!=', 'MICH'))
            ->whereNotNull('employee_id')
            ->whereNotNull('client_id')
            ->with('employee')
            ->orderBy('id')
            ->get()
            ->unique('employee_id')
            ->values();

        // state => [count, form status, submitted_at | null, hold?]
        $plan = [
            ['n' => 6, 'form' => ComplianceForm::STATUS_VERIFIED, 'sub' => '2026-08-01', 'hold' => null],   // Ready
            ['n' => 5, 'form' => ComplianceForm::STATUS_VERIFIED, 'sub' => '2026-08-08', 'hold' => null],   // In grace
            ['n' => 3, 'form' => ComplianceForm::STATUS_SUBMITTED, 'sub' => '2026-08-11', 'hold' => null],  // Pending
            ['n' => 2, 'form' => ComplianceForm::STATUS_VERIFIED, 'sub' => '2026-08-05', 'hold' => 'Eligibility re-check — SAM/OIG rescan pending'], // Held
            ['n' => 2, 'form' => null, 'sub' => null, 'hold' => null],                                      // Awaiting form
        ];

        $days = collect(range(1, 26))->map(fn ($d) => [
            'date'  => sprintf('2026-08-%02d', $d),
            'state' => 'worked',
        ])->all();

        $i = 0;
        $created = 0;
        foreach ($plan as $bucket) {
            for ($k = 0; $k < $bucket['n']; $k++) {
                if (! isset($seed[$i])) {
                    break 2;
                }
                $src = $seed[$i++];
                $hours = (float) ($src->hours ?: 120);

                $formId = null;
                if ($bucket['form'] !== null) {
                    $form = ComplianceForm::firstOrNew([
                        'employee_id' => $src->employee_id,
                        'client_id'   => $src->client_id,
                        'period'      => '2026-08',
                    ]);
                    $form->organization_id = $src->organization_id;
                    $form->period_label = 'August 2026';
                    $form->service_start = '2026-08-01';
                    $form->service_end = '2026-08-31';
                    $form->status = $bucket['form'];
                    $form->required_days_per_week = 6;
                    $form->days = $days;
                    $form->delivered_hours = $hours;
                    $form->submitted_via = 'Caregiver portal';
                    $form->submitted_at = $bucket['sub'] ? Carbon::parse($bucket['sub'].' 09:00:00') : null;
                    $form->save();
                    $formId = $form->id;
                }

                $rec = PayRecord::firstOrNew([
                    'employee_id' => $src->employee_id,
                    'period_key'  => '2026-08',
                ]);
                $rec->organization_id = $src->organization_id;
                $rec->client_id = $src->client_id;
                $rec->period = 'August 2026';
                $rec->compliance_form_id = $formId;
                $rec->caregiver_type = $src->caregiver_type;
                $rec->program_tag = $src->program_tag ?: 'DHS';
                $rec->hold_reason = $bucket['hold'];
                // Reset any prior projection so refreshRecord recomputes cleanly.
                $rec->status = PayRecord::STATUS_PENDING;
                $rec->hours = null;
                $rec->gross = null;
                $rec->batch_id = null;
                $rec->paid_date = null;
                $rec->locked_at = null;
                $rec->save();
                $created++;
            }
        }

        // Resolve each record's real status/program, then drop any that resolve to
        // MICH — the Aug demo cycle is DHS-only (MICH pay needs EVV hours we don't seed).
        $workflow = app(\App\Services\PayrollRecordWorkflowService::class);
        $dropped = 0;
        foreach (PayRecord::where('period_key', '2026-08')->get() as $r) {
            $workflow->refreshRecord($r);
            if ($r->program_tag === 'MICH') {
                ComplianceForm::where('employee_id', $r->employee_id)
                    ->where('client_id', $r->client_id)
                    ->where('period', '2026-08')
                    ->delete();
                $r->delete();
                $dropped++;
            }
        }

        $this->command?->info("AugPayrollCycle — seeded {$created} Aug 2026 records across Ready / In-grace / Pending / Held / Awaiting · dropped {$dropped} MICH.");
    }
}
