<?php

namespace App\Services;

use App\Models\ComplianceForm;
use App\Models\PayRecord;
use Carbon\Carbon;

class PayrollRecordWorkflowService
{
    public function __construct(
        protected PayrollCalculationService $calculationService,
        protected PayrollGraceWindowService $graceWindowService,
        protected PayrollHoursResolver $hoursResolver,
        protected PayrollEligibilityService $eligibilityService
    ) {}

    public function refreshRecord(PayRecord $record, ?Carbon $asOf = null): PayRecord
    {
        // Only persist the recomputed projection when we're computing the record's
        // real, current state (no historical $asOf override). This keeps the stored
        // fields in sync with what every page shows, so downstream consumers that
        // read raw columns (dashboard totals, reports) never diverge from Payroll.
        $persist = $asOf === null;

        $record->loadMissing(['employee.assignments', 'client', 'complianceForm']);

        if (! $record->period_key) {
            $record->period_key = $this->hoursResolver->periodKeyFromLabel($record->period);
        }

        if (! $record->caregiver_type) {
            $record->caregiver_type = $this->eligibilityService->resolveCaregiverType($record);
        }

        if ($record->isPaid()) {
            return $this->persist($record, $persist);
        }

        if (! $record->isRegular()) {
            // Top-ups and outside payments keep their own hours and amount (Payroll desk, Sep 2026).
            if ($record->hold_reason) {
                $record->status = PayRecord::STATUS_HELD;
            } elseif ($record->status === PayRecord::STATUS_HELD || ! $record->status) {
                $record->status = PayRecord::STATUS_READY;
            }

            return $this->persist($record, $persist);
        }

        if ($record->hold_reason) {
            $record->status = PayRecord::STATUS_HELD;

            return $this->persist($record, $persist);
        }

        $resolved = $this->hoursResolver->resolveForRecord($record);
        $form = $resolved['form'];

        if ($form) {
            $record->compliance_form_id = $form->id;
            // Attach the resolved form so callers read the SAME form used to compute
            // status/hours. Without this the relation stays cached as null and the
            // detail page falsely shows "Awaiting compliance form submission".
            $record->setRelation('complianceForm', $form);
            $record->program_tag = $resolved['program'] ?? $this->hoursResolver->resolveProgramTag($record, $form);
        }

        if (in_array($resolved['status'], [PayRecord::STATUS_AWAITING_FORM, PayRecord::STATUS_PENDING], true)) {
            $record->hours = null;
            $record->hours_source = null;
            $record->gross = null;
            $record->grace_end_date = null;
            $record->status = $resolved['status'];

            return $this->persist($record, $persist);
        }

        $record->hours = $resolved['hours'];
        // Hours a caregiver owes back from an underpaid / rejected bill come off
        // this record (and carry into later months if they don't fit). Sep 2026.
        try {
            $record->hours = app(\App\Services\Payroll\CaregiverDeductionService::class)->applyToRecord($record, (float) $record->hours, $persist);
        } catch (\Throwable $e) {
            report($e);
        }
        $record->hours_source = $resolved['hours_source'];
        $rate = $this->calculationService->resolveRate($record->employee?->hourly_wage);
        $this->calculationService->applyCalculation($record, $record->hours, $rate);

        if ($form?->submitted_at && $this->isLateSubmission($form, $record)) {
            $record->status = PayRecord::STATUS_LATE_ROLLED;
            $record->grace_end_date = null;

            return $this->persist($record, $persist);
        }

        if ($form?->status === ComplianceForm::STATUS_VERIFIED && $form->submitted_at) {
            $record->verified_at = $form->submitted_at;
            $record->grace_end_date = $this->graceWindowService->graceEndDate($form->submitted_at)?->toDateString();
            $record->status = $this->graceWindowService->graceStatus($form->submitted_at, $asOf) ?? PayRecord::STATUS_READY;
        } else {
            $record->status = PayRecord::STATUS_PENDING;
        }

        return $this->persist($record, $persist);
    }

    /**
     * Persist the recomputed projection only when it actually changed, so a stale
     * stored row self-heals on first view and steady-state reads stay write-free.
     */
    private function persist(PayRecord $record, bool $shouldPersist): PayRecord
    {
        if ($shouldPersist && $record->exists && $record->isDirty()) {
            $record->saveQuietly();
        }

        return $record;
    }

    protected function isLateSubmission(ComplianceForm $form, PayRecord $record): bool
    {
        if (! $form->submitted_at || ! $record->period_key) {
            return false;
        }

        $periodEnd = Carbon::createFromFormat('!Y-m', $record->period_key)->endOfMonth();
        $cutoffDay = (int) config('payroll.period_cutoff_day', 5);
        $cutoff = $periodEnd->copy()->addDays($cutoffDay)->endOfDay();

        return $form->submitted_at->greaterThan($cutoff);
    }

    public function appendLifecycleEvent(array $events, string $label, string $state): array
    {
        $events[] = [
            'label'      => $label,
            'state'      => $state,
            'occurred_at'=> now()->toIso8601String(),
        ];

        return $events;
    }

    public function buildLifecycleTimeline(PayRecord $record): array
    {
        $form = $record->complianceForm ?? $this->hoursResolver->findComplianceForm($record);
        $formVerified = $form?->status === ComplianceForm::STATUS_VERIFIED;
        $submitted = $formVerified ? $form?->submitted_at : null;
        $inGrace = $submitted && $this->graceWindowService->isInGrace($submitted);
        $graceCleared = $submitted && ! $inGrace;
        $inBatch = (bool) $record->batch_id;
        $paid = $record->isPaid();

        // A paid record has, by definition, cleared the earlier steps — even if the
        // demo record isn't linked back to its verified form / batch row.
        return [
            ['label' => 'Compliance form verified', 'state' => ($formVerified || $paid) ? 'completed' : 'pending'],
            ['label' => 'Grace window cleared', 'state' => ($graceCleared || $paid) ? 'completed' : ($inGrace ? 'in_progress' : 'pending')],
            ['label' => 'Added to batch', 'state' => $inBatch ? ($paid ? 'completed' : 'in_progress') : ($paid ? 'completed' : 'pending')],
            ['label' => 'Direct deposit', 'state' => $paid ? 'completed' : 'pending'],
            ['label' => 'Pay stub stored', 'state' => $paid && $record->stub_path ? 'completed' : 'pending'],
        ];
    }
}
