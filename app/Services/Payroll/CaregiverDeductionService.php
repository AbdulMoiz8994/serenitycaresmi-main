<?php

namespace App\Services\Payroll;

use App\Models\BillingClaimAudit;
use App\Models\CaregiverDeduction;
use App\Models\CaregiverDeductionApplication;
use App\Models\Employee;
use App\Models\PayRecord;
use App\Models\User;
use App\Services\Communication\CommunicationNotificationService;
use Carbon\Carbon;

/**
 * Caregiver hours owed (Ali, Sep 28 2026).
 *
 * When a bill is underpaid, or rejected and can't be fixed, the office can
 * decide the caregiver owes the hours back:
 *  - payroll:   the hours come off the caregiver's next month of payroll hours,
 *               automatically. Anything that doesn't fit carries into the
 *               following months until it's paid off.
 *  - repayment: the caregiver is asked to pay it back; a person confirms it was
 *               received (never automatic).
 *  - write_off: recorded as a loss.
 *
 * The deduction is caregiver-based: it comes out of the caregiver's hours for
 * the same client first, then any other client they work for.
 */
class CaregiverDeductionService
{
    /** Hours the caregiver would owe for this bill. */
    public function suggestedHours(BillingClaimAudit $a, string $source): float
    {
        $billed = (float) ($a->total_hours ?? 0);
        if ($source === CaregiverDeduction::SOURCE_REJECTED) {
            return round($billed, 2);
        }
        if ($a->paid_hours !== null && $billed > 0) {
            return max(0, round($billed - (float) $a->paid_hours, 2));
        }
        $short = max(0, (float) $a->total_amount - (float) ($a->paid_amount ?? 0));
        $perHour = $billed > 0 && (float) $a->total_amount > 0 ? (float) $a->total_amount / $billed : (float) ($a->hourly_rate ?: 27);

        return $perHour > 0 ? round($short / $perHour, 2) : 0.0;
    }

    public function caregiverActive(?Employee $e): bool
    {
        return $e !== null && ! in_array(strtolower((string) $e->status), ['terminated', 'inactive'], true);
    }

    public function create(BillingClaimAudit $a, string $source, string $method, float $hours, ?string $note, ?int $userId): CaregiverDeduction
    {
        $period = $a->billing_period ? Carbon::parse($a->billing_period)->startOfMonth()->addMonth() : now()->startOfMonth();
        $clientName = trim((string) optional($a->client)->first_name.' '.(string) optional($a->client)->last_name);
        $month = optional($a->billing_period)->format('M Y');
        $reason = $source === CaregiverDeduction::SOURCE_REJECTED
            ? 'Rejected '.$month.' bill for '.$clientName.' couldn\'t be fixed'.($a->rejection_reason ? ' ('.$a->rejection_reason.')' : '')
            : 'Underpaid '.$month.' bill for '.$clientName.': billed '.$this->h($a->total_hours).' hrs'.($a->paid_hours !== null ? ', paid '.$this->h($a->paid_hours).' hrs' : ', paid $'.number_format((float) $a->paid_amount, 2).' of $'.number_format((float) $a->total_amount, 2));
        $perHour = (float) $a->total_hours > 0 ? (float) $a->total_amount / (float) $a->total_hours : null;

        $d = CaregiverDeduction::create([
            'organization_id' => $a->organization_id,
            'employee_id' => $a->employee_id,
            'client_id' => $a->client_id,
            'billing_claim_audit_id' => $a->id,
            'source' => $source,
            'method' => $method,
            'hours_owed' => round($hours, 2),
            'amount_owed' => $perHour ? round($hours * $perHour, 2) : null,
            'start_period' => $period->format('Y-m'),
            'status' => match ($method) {
                CaregiverDeduction::METHOD_PAYROLL => CaregiverDeduction::STATUS_OPEN,
                CaregiverDeduction::METHOD_REPAYMENT => CaregiverDeduction::STATUS_REPAYMENT_REQUESTED,
                default => CaregiverDeduction::STATUS_WRITTEN_OFF,
            },
            'reason' => $reason,
            'note' => $note,
            'created_by' => $userId,
            'resolved_by' => $method === CaregiverDeduction::METHOD_WRITE_OFF ? $userId : null,
            'resolved_at' => $method === CaregiverDeduction::METHOD_WRITE_OFF ? now() : null,
        ]);

        $this->notifyCaregiver($d);

        return $d;
    }

    /**
     * Owed hours on this pay record (Ali, Sep 29 2026: every deduction waits for
     * an OK). Idempotent — safe on every refresh. New shares are saved as
     * "proposed" and change nothing until approved on the Payroll page; a
     * declined share is not proposed again for this record. Returns the
     * record's hours after approved deductions only.
     */
    public function applyToRecord(PayRecord $record, float $baseHours, bool $persist = true): float
    {
        if (! $record->employee_id || ! $record->exists || ! $record->isRegular() || $record->isImmutable()) {
            return $baseHours;
        }
        $period = $record->period_key;
        if (! $period) {
            return $baseHours;
        }

        $existing = CaregiverDeductionApplication::where('pay_record_id', $record->id)->get()->keyBy('caregiver_deduction_id');
        $approvedOf = fn ($apps) => (float) $apps->filter(fn ($a) => ($a->status ?: 'approved') === 'approved')->sum('hours');

        if (! $persist) {
            return max(0, round($baseHours - $approvedOf($existing), 2));
        }

        $deductions = CaregiverDeduction::query()
            ->where('employee_id', $record->employee_id)
            ->where('method', CaregiverDeduction::METHOD_PAYROLL)
            ->where('status', CaregiverDeduction::STATUS_OPEN)
            ->where(fn ($q) => $q->whereNull('start_period')->orWhere('start_period', '<=', $period))
            // Same client first, then oldest first.
            ->orderByRaw('CASE WHEN client_id = ? THEN 0 ELSE 1 END', [(int) $record->client_id])
            ->orderBy('id')
            ->with('applications')
            ->get();

        $available = max(0, $baseHours);
        $want = [];
        foreach ($deductions as $d) {
            $mine = $existing->get($d->id);
            if ($mine && $mine->status === 'declined') {
                continue;
            }
            $elsewhere = (float) $d->applications->where('pay_record_id', '!=', $record->id)->filter(fn ($a) => $a->status !== 'declined')->sum('hours');
            $remaining = max(0, round((float) $d->hours_owed - $elsewhere, 2));
            $take = round(min($available, $remaining), 2);
            if ($mine && ($mine->status ?: 'approved') === 'approved') {
                $take = round(min((float) $mine->hours, $available), 2);
            }
            if ($take > 0) {
                $want[$d->id] = $take;
                $available = round($available - $take, 2);
            }
        }

        foreach ($existing as $dId => $app) {
            if (! isset($want[$dId]) && $app->status !== 'declined') {
                $app->delete();
            }
        }
        $approved = 0.0;
        foreach ($want as $dId => $hrs) {
            $app = $existing->get($dId);
            if ($app) {
                if ((float) $app->hours !== (float) $hrs) {
                    $app->update(['hours' => $hrs, 'period_key' => $period]);
                }
            } else {
                $app = CaregiverDeductionApplication::create(['caregiver_deduction_id' => $dId, 'pay_record_id' => $record->id, 'period_key' => $period, 'hours' => $hrs, 'status' => 'proposed']);
            }
            if (($app->status ?: 'approved') === 'approved') {
                $approved += $hrs;
            }
        }

        $approved = round($approved, 2);
        $record->deducted_hours = $approved > 0 ? $approved : null;

        foreach ($deductions as $d) {
            $this->refreshStatus($d->fresh('applications.payRecord'));
        }

        return max(0, round($baseHours - $approved, 2));
    }

    /** Paid off once every owed hour sits (approved) on a paid pay record. */
    public function refreshStatus(CaregiverDeduction $d): void
    {
        if ($d->method !== CaregiverDeduction::METHOD_PAYROLL || ! in_array($d->status, [CaregiverDeduction::STATUS_OPEN, CaregiverDeduction::STATUS_PAID_OFF], true)) {
            return;
        }
        $paid = (float) $d->applications->filter(fn ($a) => ($a->status ?: 'approved') === 'approved' && $a->payRecord && $a->payRecord->isPaid())->sum('hours');
        $new = $paid + 0.001 >= (float) $d->hours_owed ? CaregiverDeduction::STATUS_PAID_OFF : CaregiverDeduction::STATUS_OPEN;
        if ($new !== $d->status) {
            $d->update(['status' => $new, 'resolved_at' => $new === CaregiverDeduction::STATUS_PAID_OFF ? now() : null]);
        }
    }

    public function markRepaid(CaregiverDeduction $d, int $userId, ?string $note = null): void
    {
        $d->update(['status' => CaregiverDeduction::STATUS_REPAID, 'resolved_by' => $userId, 'resolved_at' => now(), 'note' => trim(($d->note ? $d->note."\n" : '').'Repayment received'.($note ? ': '.$note : ''))]);
    }

    /** Write off what's left. Hours already taken from paid payroll stay taken. */
    public function writeOff(CaregiverDeduction $d, int $userId, ?string $note = null): void
    {
        // Close it first so the payroll refresh below doesn't re-apply it.
        $d->update(['status' => CaregiverDeduction::STATUS_WRITTEN_OFF, 'resolved_by' => $userId, 'resolved_at' => now(), 'note' => trim(($d->note ? $d->note."\n" : '').'Written off'.($note ? ': '.$note : ''))]);
        $this->dropPendingApplications($d);
    }

    public function cancel(CaregiverDeduction $d, int $userId, ?string $note = null): void
    {
        $d->update(['status' => CaregiverDeduction::STATUS_CANCELLED, 'resolved_by' => $userId, 'resolved_at' => now(), 'note' => trim(($d->note ? $d->note."\n" : '').'Cancelled'.($note ? ': '.$note : ''))]);
        $this->dropPendingApplications($d);
    }

    /** Switch a repayment request to a payroll deduction (e.g. caregiver didn't pay). */
    public function switchToPayroll(CaregiverDeduction $d, int $userId): void
    {
        $d->update(['method' => CaregiverDeduction::METHOD_PAYROLL, 'status' => CaregiverDeduction::STATUS_OPEN, 'start_period' => now()->format('Y-m') > (string) $d->start_period ? now()->format('Y-m') : $d->start_period, 'note' => trim(($d->note ? $d->note."\n" : '').'Switched to payroll deduction')]);
        $this->notifyCaregiver($d->fresh());
    }

    /** Unpaid records lose their share; their hours are recomputed on next refresh. */
    protected function dropPendingApplications(CaregiverDeduction $d): void
    {
        foreach ($d->applications()->with('payRecord')->get() as $app) {
            if (! $app->payRecord || ! $app->payRecord->isImmutable()) {
                $app->delete();
                if ($app->payRecord) {
                    try {
                        app(\App\Services\PayrollRecordWorkflowService::class)->refreshRecord($app->payRecord->fresh());
                    } catch (\Throwable) {
                        // The record recomputes the next time payroll loads it.
                    }
                }
            }
        }
    }

    protected function notifyCaregiver(CaregiverDeduction $d): void
    {
        $employee = $d->employee;
        $user = $employee?->user_id ? User::find($employee->user_id) : null;
        if (! $user || ! in_array($d->method, [CaregiverDeduction::METHOD_PAYROLL, CaregiverDeduction::METHOD_REPAYMENT], true)) {
            return;
        }
        try {
            $body = $d->method === CaregiverDeduction::METHOD_PAYROLL
                ? $this->h($d->hours_owed).' hours may come off your pay starting with '.Carbon::createFromFormat('!Y-m', (string) $d->start_period)->format('F Y').' hours. Reason: '.$d->reason.'. The office confirms each deduction before it comes off a paycheck. Questions? Call the office.'
                : 'Please repay '.$this->h($d->hours_owed).' hours'.($d->amount_owed ? ' ($'.number_format((float) $d->amount_owed, 2).')' : '').'. Reason: '.$d->reason.'. Call the office to arrange it.';
            app(CommunicationNotificationService::class)->create($user, 'caregiver_deduction', $d->method === CaregiverDeduction::METHOD_PAYROLL ? 'Hours owed from a bill' : 'Repayment requested', $body, $d);
        } catch (\Throwable) {
            // Notification is best-effort; the deduction stands.
        }
    }

    private function h($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    }
}
