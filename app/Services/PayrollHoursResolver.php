<?php

namespace App\Services;

use App\Models\ComplianceForm;
use App\Models\Employee;
use App\Models\PayRecord;
use Carbon\Carbon;

class PayrollHoursResolver
{
    public function __construct(
        protected PayrollCalculationService $calculationService
    ) {}

    public function resolveForRecord(PayRecord $record, ?ComplianceForm $form = null): array
    {
        $employee = $record->employee;
        $form = $form ?? $this->findComplianceForm($record);

        if (! $form) {
            return $this->unresolvedResult($form, PayRecord::STATUS_AWAITING_FORM);
        }

        if ($form->status === ComplianceForm::STATUS_SUBMITTED) {
            return $this->unresolvedResult($form, PayRecord::STATUS_PENDING);
        }

        if ($form->status !== ComplianceForm::STATUS_VERIFIED) {
            return $this->unresolvedResult($form, PayRecord::STATUS_AWAITING_FORM);
        }

        $program = $this->resolveProgramTag($record, $form);
        $hours = $this->resolveHours($employee, $form, $program, $record);
        $hoursSource = $this->resolveHoursSource($employee, $program);

        if ($hours === null) {
            return $this->unresolvedResult($form, PayRecord::STATUS_AWAITING_FORM, $program);
        }

        return [
            'hours'        => $hours,
            'hours_source' => $hoursSource,
            'status'       => null,
            'form'         => $form,
            'program'      => $program,
        ];
    }

    /**
     * @return array{hours: null, hours_source: null, status: string, form: ?ComplianceForm, program?: string}
     */
    protected function unresolvedResult(?ComplianceForm $form, string $status, ?string $program = null): array
    {
        return [
            'hours'        => null,
            'hours_source' => null,
            'status'       => $status,
            'form'         => $form,
            'program'      => $program,
        ];
    }

    public function findComplianceForm(PayRecord $record): ?ComplianceForm
    {
        if ($record->compliance_form_id) {
            return $record->complianceForm;
        }

        $periodKey = $record->period_key ?? $this->periodKeyFromLabel($record->period);

        if (! $periodKey) {
            return null;
        }

        return ComplianceForm::query()
            ->where('employee_id', $record->employee_id)
            ->when($record->client_id, fn ($q) => $q->where('client_id', $record->client_id))
            ->where('period', $periodKey)
            ->first();
    }

    public function resolveHours(?Employee $employee, ComplianceForm $form, string $program, ?PayRecord $record = null): ?float
    {
        if ($employee?->live_in || $employee?->evv_exempt) {
            return $form->delivered_hours !== null ? (float) $form->delivered_hours : null;
        }

        if ($program === 'DHS') {
            return $this->resolveDhsHours($form, $record);
        }

        // MICH: pay the clocked (EVV) hours, capped at the authorized monthly
        // ceiling derived from the authorization (never the reverse).
        // Ali, Sep 2026: the compliance call sets the hours; clock-in/out never changes pay.
$evvHours = $form->delivered_hours !== null ? (float) $form->delivered_hours : ($record ? $this->resolveEvvHours($record) : null);

        if ($evvHours === null) {
            return null;
        }

        $cap = $record ? $this->michAuthorizedCap($record) : null;
        if ($cap === null) {
            $cap = $form->authorized_hours !== null ? (float) $form->authorized_hours : null;
        }

        return $cap !== null ? min($evvHours, $cap) : $evvHours;
    }

    public function requiresEvvHours(?Employee $employee, string $program): bool
    {
        if ($employee?->live_in || $employee?->evv_exempt) {
            return false;
        }

        return $program !== 'DHS';
    }

    public function resolveEvvHours(PayRecord $record): ?float
    {
        $periodKey = $record->period_key ?? $this->periodKeyFromLabel($record->period);

        if (! $periodKey || ! $record->employee_id) {
            return null;
        }

        $start = Carbon::createFromFormat('!Y-m', $periodKey)->startOfMonth();
        $end = $start->copy()->endOfMonth();

        // Shared clean-visit gate: flagged visits (missing clock-out, off-site,
        // impossible durations) never feed payroll hours.
        $total = app(VisitReportService::class)->payableHours(
            $record->organization_id,
            $start->toDateString(),
            $end->toDateString(),
            $record->client_id,
            $record->employee_id,
        );

        return $total > 0 ? $total : null;
    }

    /**
     * DHS pay hours = authorized daily rate × the number of days actually worked
     * on the monthly Time & Task sheet. A full month of worked days equals the
     * flat authorized figure; missed/hospital days drop out because they aren't
     * counted as worked. (Replaces the old flat worked-days × 4 assumption.)
     */
    protected function resolveDhsHours(ComplianceForm $form, ?PayRecord $record = null): ?float
    {
        // The compliance call sets the hours (Ali): a month verified by a wellness /
        // compliance call already carries its delivered hours — the sheet's monthly
        // total, prorated for a partial month and minus missed / hospital days.
        if (! empty($form->verification_periods) && $form->delivered_hours !== null) {
            return round((float) $form->delivered_hours, 2);
        }

        $workedDays = collect($form->days ?? [])->where('state', 'worked')->count();
        if ($workedDays === 0 && $form->delivered_hours !== null) {
            return round((float) $form->delivered_hours, 2);
        }
        $careDetail = $record ? $this->authorizationForRecord($record) : null;
        $month = $record ? $this->monthForRecord($record) : null;

        if ($careDetail && $month) {
            $daily = $careDetail->dailyAuthorizedHours($month);
            if ($daily !== null) {
                return round($daily * $workedDays, 2);
            }
        }

        // No authorization on file to compute from — fall back to the hours
        // entered on the form rather than a hardcoded per-day guess.
        return $form->delivered_hours !== null ? (float) $form->delivered_hours : null;
    }

    /** MICH authorized monthly ceiling, computed from the authorization for the pay month. */
    protected function michAuthorizedCap(PayRecord $record): ?float
    {
        $careDetail = $this->authorizationForRecord($record);
        $month = $this->monthForRecord($record);

if ($careDetail && $month) {
// Every PA covering the month, day by day (a mid-month PA change splits it).
$client = \App\Models\Client::withoutGlobalScopes()->with('careDetails')->find($record->client_id);

return $client?->authorizedHoursForMonth($month) ?? $careDetail->authorizedHoursForMonth($month);
}

return null;
    }

    protected function monthForRecord(PayRecord $record): ?Carbon
    {
        $periodKey = $record->period_key ?? $this->periodKeyFromLabel($record->period);

        return $periodKey ? Carbon::createFromFormat('!Y-m', $periodKey)->startOfMonth() : null;
    }

    protected function authorizationForRecord(PayRecord $record): ?\App\Models\CareDetail
    {
        $month = $this->monthForRecord($record);
        if (! $month || ! $record->client_id) {
            return null;
        }

        $client = \App\Models\Client::withoutGlobalScopes()->with('careDetails')->find($record->client_id);

        return $client?->authorizationForDate($month) ?? $client?->currentAuthorization();
    }

    public function resolveHoursSource(?Employee $employee, string $program): string
    {
        if ($employee?->live_in || $employee?->evv_exempt) {
            return 'from compliance form';
        }

        if ($program === 'DHS') {
            return 'authorized × days worked';
        }

        return 'EVV clocked · capped at authorized';
    }

    public function resolveProgramTag(PayRecord $record, ?ComplianceForm $form = null): string
    {
        // The client's program is the source of truth (DHS / MICH / DAAA). Before,
        // an assignment with no program text fell through to 'MICH', so DHS
        // clients were paid on the MICH (EVV-capped) path. A stale stored tag is
        // corrected here too.
        $client = $record->client_id ? \App\Models\Client::withoutGlobalScopes()->find($record->client_id) : null;
        $cp = strtoupper(trim((string) ($client?->program_label ?? '')));
        if ($cp !== '' && $cp !== '—' && $cp !== '-' && $cp !== '&MDASH;') {
            if (str_contains($cp, 'DAAA')) {
                return 'DAAA';
            }
            return preg_match('/\b(MICH|ICO)\b/', $cp) ? 'MICH' : 'DHS';
        }

        if ($record->program_tag) {
            return $record->program_tag;
        }

        $assignment = $record->employee?->assignments
            ?->firstWhere('client_id', $record->client_id);

        $program = $assignment?->program ?? '';

        if (stripos($program, 'DHS') !== false) {
            return 'DHS';
        }

        return 'MICH';
    }

    public function periodKeyFromLabel(?string $periodLabel): ?string
    {
        if (! $periodLabel) {
            return null;
        }

        try {
            return Carbon::createFromFormat('F Y', trim($periodLabel))->format('Y-m');
        } catch (\Throwable) {
            if (preg_match('/^\d{4}-\d{2}$/', trim($periodLabel))) {
                return trim($periodLabel);
            }
        }

        return null;
    }
}
