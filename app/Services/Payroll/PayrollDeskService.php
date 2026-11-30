<?php

namespace App\Services\Payroll;

use App\Models\CaregiverDeduction;
use App\Models\CaregiverDeductionApplication;
use App\Models\ComplianceForm;
use App\Models\Employee;
use App\Models\PayRecord;
use App\Models\PayrollAuditLog;
use App\Models\PayrollBatch;
use App\Models\User;
use App\Services\PayrollCalculationService;
use App\Services\PayrollDocumentService;
use App\Services\PayrollRecordWorkflowService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll desk (Ali, Sep 28–29 2026).
 *
 * - Pay is monthly. A month is paid on the 2nd Friday of the next month; that
 *   week's Wednesday batch is the "main run". Every other Wednesday batch is a
 *   catch-up (late calls, backdated approvals, top-ups) and can mix months.
 * - A done compliance call is not enough: a line is held when the caregiver is
 *   on hold, no authorization covers the month, the assignment ended before the
 *   month, or the caregiver was never set up in Payroll Relief. An admin can
 *   override with a reason (logged).
 * - Hours are capped at the authorization unless an admin approves all hours.
 * - A second payment for the same caregiver + month is flagged and needs a
 *   reason. It is never blocked.
 * - Deductions (owed hours) need an approval every time.
 * - Payroll Relief has no API: Velora builds a timesheet file; after ProACTS
 *   approves, the payroll register and stubs are imported and matched.
 */
class PayrollDeskService
{
    public const FLOOR = '2025-10';

    public const REASONS = ['Second client', 'Missed in the first run', 'Compliance call done late', 'Top-up for hours short', 'Other'];

    public const OVERRIDES = ['Renewal approved, letter coming', 'Services confirmed with case coordinator', 'Hold cleared by Ali', 'Set up in Payroll Relief', 'Pay through the last covered day', 'Other'];

    protected array $authMemo = [];

    protected array $paidBefore = [];

    public function __construct(
        protected PayrollRecordWorkflowService $workflow,
        protected PayrollDocumentService $docs,
        protected PayrollCalculationService $calc,
        protected PayrollImportService $import,
    ) {}

    // ------------------------------------------------------------------ dates

    public function weekBuild(?Carbon $today = null): Carbon
    {
        $d = ($today ?? now())->copy()->startOfDay();
        while ($d->dayOfWeek !== Carbon::WEDNESDAY) {
            $d->addDay();
        }

        return $d;
    }

    public function mainPayDate(string $pk): Carbon
    {
        $d = Carbon::createFromFormat('!Y-m', $pk)->addMonthNoOverflow()->startOfMonth();
        while ($d->dayOfWeek !== Carbon::FRIDAY) {
            $d->addDay();
        }

        return $d->addDays(7);
    }

    public function mainBuildDate(string $pk): Carbon
    {
        return $this->mainPayDate($pk)->subDays(2);
    }

    public function mainMonthForBuild(Carbon $build): ?string
    {
        $pk = $build->copy()->startOfMonth()->subMonthNoOverflow()->format('Y-m');

        return $this->mainBuildDate($pk)->isSameDay($build) ? $pk : null;
    }

    public function isDue(string $pk, Carbon $build): bool
    {
        return $this->mainBuildDate($pk)->lte($build);
    }

    /** The month whose main run is next (on or after this week's build). */
    public function nextMainMonth(Carbon $build): string
    {
        $pk = $build->copy()->startOfMonth()->subMonthNoOverflow()->format('Y-m');
        if ($this->mainBuildDate($pk)->lt($build)) {
            $pk = $build->copy()->startOfMonth()->format('Y-m');
        }

        return $pk;
    }

    protected function label(?string $pk): string
    {
        return $pk ? Carbon::createFromFormat('!Y-m', $pk)->format('M Y') : '—';
    }

    // ------------------------------------------------------------- candidates

    /**
     * Lines for this week's batch: ready (incl. duplicate warnings), held and
     * waiting. Refreshes each open regular record (same as the old page did).
     */
    public function candidates(?int $orgId, Carbon $build): array
    {
        $this->createMissingRecords($orgId, $build);

        $records = PayRecord::query()
            ->with(['employee', 'client', 'complianceForm'])
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereNull('batch_id')
            ->where('status', '!=', PayRecord::STATUS_PAID)
            ->where(fn ($q) => $q->whereNull('record_type')->orWhereIn('record_type', [PayRecord::RECORD_REGULAR, PayRecord::RECORD_SUPPLEMENTAL]))
            ->where('period_key', '>=', self::FLOOR)
            ->orderBy('period_key')->orderBy('id')
            ->get();

        $mainPk = $this->mainMonthForBuild($build);
        $ready = [];
        $held = [];
        $waiting = [];
        $seen = []; // employee|period => [line] (for duplicates inside this batch)

        foreach ($records as $r) {
            if (! $r->period_key || ! $this->isDue($r->period_key, $build)) {
                continue;
            }
            if ($r->isRegular() && ! $r->locked_at) {
                try {
                    $this->workflow->refreshRecord($r);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
            $line = $this->lineFor($r, $mainPk);

            if (in_array($r->status, [PayRecord::STATUS_AWAITING_FORM, PayRecord::STATUS_PENDING], true) && $r->isRegular()) {
                $line['why'] = $r->status === PayRecord::STATUS_PENDING ? 'Compliance call done, not verified yet' : 'Compliance call not done yet';
                $waiting[] = $line;

                continue;
            }
            if ($r->hold_reason) {
                $line['hold'] = ['why' => $r->hold_reason, 'kind' => 'manual'];
                $held[] = $line;

                continue;
            }
            $hold = $r->override_at ? null : $this->computedHold($r);
            if ($hold) {
                $line['hold'] = ['why' => $hold, 'kind' => 'rule'];
                $held[] = $line;

                continue;
            }

            // duplicates: paid or batched before, or earlier in this batch
            $dup = $this->duplicateFor($r, $seen[$r->employee_id.'|'.$r->period_key] ?? []);
            if ($dup) {
                $line['dup'] = $dup;
            }
            $seen[$r->employee_id.'|'.$r->period_key][] = ['id' => $r->id, 'client_id' => $r->client_id, 'hours' => $line['base'], 'gross' => $line['pay'], 'cl' => $line['cl']];
            $ready[] = $line;
        }

        return ['ready' => $ready, 'held' => $held, 'waiting' => $waiting, 'main' => $mainPk];
    }

    /** Verified compliance calls with no pay record yet get one (additive). */
    protected function createMissingRecords(?int $orgId, Carbon $build): void
    {
        // The last 3 months always; older months (back to FLOOR, max 12) only when
// their compliance call was verified recently — a late call for an old
// month must still reach payroll, without re-surfacing long-settled months.
$months = [];
$recentOnly = [];
for ($i = 1; $i <= 12; $i++) {
$pk = $build->copy()->startOfMonth()->subMonthsNoOverflow($i)->format('Y-m');
            // Before the Valora start month, pay was handled outside Valora (Smartsheet /
            // Payroll Relief). Never create those lines automatically; staff add them by hand.
            $start = app(\App\Services\GlobalSettingsService::class)->valoraStartMonth();
            if ($start && $pk < $start) {
                continue;
            }
            if ($pk >= self::FLOOR && $this->isDue($pk, $build)) {
$months[] = $pk;
if ($i > 3) {
$recentOnly[$pk] = true;
}
}
}
if (! $months) {
return;
}
$forms = ComplianceForm::query()
->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
->whereIn('period', $months)
->where('status', ComplianceForm::STATUS_VERIFIED)
->whereNull('reversed_at')
->get()
->filter(fn ($f) => ! isset($recentOnly[$f->period]) || ($f->updated_at && $f->updated_at->gte(now()->subDays(45))));
        foreach ($forms as $f) {
            if (! $f->employee_id || ! $f->client_id) {
                continue;
            }
                        // Any pay already on file for this caregiver + client + month counts —
            // a regular line, or an imported / outside-Valora payment. Top-ups don't.
            $exists = PayRecord::query()->where('employee_id', $f->employee_id)->where('client_id', $f->client_id)
                ->where('period_key', $f->period)
                ->where(fn ($q) => $q->whereNull('record_type')->orWhere('record_type', '!=', PayRecord::RECORD_SUPPLEMENTAL))
                ->exists();
            if ($exists) {
                continue;
            }
            $r = PayRecord::create([
                'organization_id' => $f->organization_id,
                'employee_id' => $f->employee_id,
                'client_id' => $f->client_id,
                'compliance_form_id' => $f->id,
                'period' => Carbon::createFromFormat('!Y-m', $f->period)->format('F Y'),
                'period_key' => $f->period,
                'record_type' => PayRecord::RECORD_REGULAR,
            ]);
            try {
                $this->workflow->refreshRecord($r);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    protected function monthStart(string $pk): Carbon
    {
        return Carbon::createFromFormat('!Y-m', $pk)->startOfMonth();
    }

    protected function assignmentFor(PayRecord $r)
    {
        $e = $r->employee;
        if (! $e) {
            return null;
        }
        $e->loadMissing('assignments');

        return $e->assignments->where('client_id', $r->client_id)->sortByDesc('id')->first();
    }

    protected function hasBeenPaid(int $employeeId): bool
    {
        if (! array_key_exists($employeeId, $this->paidBefore)) {
            $this->paidBefore[$employeeId] = PayRecord::query()->where('employee_id', $employeeId)->where('status', PayRecord::STATUS_PAID)->exists();
        }

        return $this->paidBefore[$employeeId];
    }

    protected function authFor(PayRecord $r): array
    {
        $key = $r->client_id.'|'.$r->period_key;
        if (! array_key_exists($key, $this->authMemo)) {
            $out = ['covered' => true, 'hours' => null];
            try {
                $client = $r->client;
                if ($client) {
                    $client->loadMissing('careDetails');
                    $start = $this->monthStart($r->period_key);
                    $cd = $client->authorizationForDate($start->copy()->endOfMonth()) ?? $client->authorizationForDate($start);
                    if (! $cd && $client->careDetails->isNotEmpty()) {
                        $out['covered'] = false;
                    }
                    if ($cd) {
$out['hours'] = $client->authorizedHoursForMonth($start) ?? $cd->authorizedHoursForMonth($start);
                    }
                }
            } catch (\Throwable $e) {
                report($e);
            }
            $this->authMemo[$key] = $out;
        }

        return $this->authMemo[$key];
    }

    /** Rule-based holds (Ali): a done call alone doesn't make a line payable. */
    public function computedHold(PayRecord $r): ?string
    {
        $e = $r->employee;
        if ($e && strcasecmp((string) $e->status, 'On Hold') === 0) {
            return 'Caregiver is on hold';
        }
        $a = $this->assignmentFor($r);
        $start = $this->monthStart($r->period_key);
        if ($a && $a->ended_at && Carbon::parse($a->ended_at)->lt($start)) {
            return 'Assignment ended '.Carbon::parse($a->ended_at)->format('M j').', before this month';
        }
        if ($r->isRegular() && ! $this->authFor($r)['covered']) {
            return 'No authorization covers '.$this->label($r->period_key);
        }
        if ($e && ! $e->payroll_portal_setup_at && ! $this->hasBeenPaid($e->id)) {
            return 'Not set up in Payroll Relief yet';
        }

        return null;
    }

    protected function duplicateFor(PayRecord $r, array $inBatch): ?array
    {
        $prior = PayRecord::query()
            ->with(['client', 'batch'])
            ->where('employee_id', $r->employee_id)
            ->where('period_key', $r->period_key)
            ->where('id', '!=', $r->id)
            ->where(fn ($q) => $q->where('status', PayRecord::STATUS_PAID)->orWhereNotNull('batch_id'))
            ->where(fn ($q) => $q->whereNull('record_type')->orWhere('record_type', '!=', PayRecord::RECORD_REVERSAL))
            ->orderByDesc('id')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id, 'client_id' => $p->client_id, 'hours' => (float) $p->hours, 'gross' => (float) $p->gross,
                'cl' => $p->client ? trim($p->client->first_name.' '.$p->client->last_name) : 'no client listed',
                'where' => $p->batch_id ? 'B-'.$p->batch_id : ($p->paid_date ? 'paid '.$p->paid_date->format('M j') : 'paid'),
            ])->all();
        foreach ($inBatch as $b) {
            $b['where'] = 'this batch';
            $prior[] = $b;
        }
        if (! $prior) {
            return null;
        }
        $hours = $r->isRegular() ? (float) $r->hours + (float) $r->deducted_hours : (float) $r->hours;
        $same = collect($prior)->firstWhere('client_id', $r->client_id);
        $pick = $same ?? $prior[0];
        $sev = $same ? (abs($same['hours'] - $hours) < 0.01 ? 'exact' : 'same') : 'other';

        return [
            'sev' => $sev,
            'of' => $pick['id'],
            'prior' => $pick['where'].' · '.$pick['cl'].' · '.number_format($pick['hours'], 2).' h · $'.number_format($pick['gross'], 2),
            'reason' => $r->dup_reason ?: ($r->isSupplemental() ? 'Top-up for hours short' : null),
        ];
    }

    /** One line as the page needs it. */
    public function lineFor(PayRecord $r, ?string $mainPk): array
    {
        $e = $r->employee;
        $c = $r->client;
        $a = $this->assignmentFor($r);
        $start = $r->period_key ? $this->monthStart($r->period_key) : null;
        $apps = CaregiverDeductionApplication::query()->with('deduction')->where('pay_record_id', $r->id)->get();
        $approved = (float) $apps->where('status', '!=', 'declined')->where('status', '!=', 'proposed')->sum('hours');
        $rate = (float) ($r->rate ?: $this->calc->resolveRate($e?->hourly_wage));
        $base = $r->isRegular() ? round((float) $r->hours + (float) $r->deducted_hours, 2) : (float) $r->hours;
        if ($r->isRegular() && ! $r->deducted_hours && $approved > 0) {
            $base = round((float) $r->hours + $approved, 2);
        }

        $type = 'late';
        if ($r->isSupplemental()) {
            $type = 'top';
        } elseif ($a && $a->ended_at && $start && Carbon::parse($a->ended_at)->between($start, $start->copy()->endOfMonth())) {
            $type = 'final';
        } elseif ($e && ! $this->hasBeenPaid($e->id)) {
            $type = 'first';
        } elseif ($r->period_key === $mainPk) {
            $type = 'reg';
        }
        if ($r->line_type && $r->batch_id) {
            $type = $r->line_type;
        }

        $cap = null;
        if ($r->isRegular() && ! $r->locked_at && ! $this->overrideCoversHours($r)) {
            $auth = $this->authFor($r)['hours'];
            if ($auth !== null && $base > $auth + 0.01) {
                $cap = round($auth, 2);
            }
        }
        $paidHours = max(0, round(($cap ?? $base) - $approved, 2));
        $pay = $r->isSupplemental() ? (float) $r->gross : round($paidHours * $rate, 2);
        if ($r->locked_at) {
            $paidHours = (float) $r->hours;
            $pay = (float) $r->gross;
        }

        $f = $r->complianceForm;
        $note = match ($type) {
            'top' => (string) ($r->adjustment_reason ?: 'Top-up'),
            'final' => 'Assignment ended '.Carbon::parse($a->ended_at)->format('M j').' · last pay',
                        default => match (true) {
                $f && $f->isReversed() => 'Month reversed'.($f->reversed_at ? ' '.Carbon::parse($f->reversed_at)->format('M j') : '').' · reopen it on the client\'s Compliance tab',
                $f && $f->status !== ComplianceForm::STATUS_VERIFIED => 'Compliance call not fully verified yet',
                $f && $f->submitted_at => 'Call verified '.Carbon::parse($f->updated_at ?? $f->submitted_at)->format('M j'),
                default => (string) ($r->hours_source ?: ''),
            },
        };

        return [
            'id' => $r->id,
            'cg' => $e?->name ?? 'Caregiver',
            'cg_id' => $r->employee_id,
            'cl' => $c ? trim($c->first_name.' '.$c->last_name) : '—',
            'cl_id' => $r->client_id,
            'prog' => $this->programFor($r),
            'pk' => $r->period_key,
            'per' => $this->label($r->period_key),
            'type' => $type,
            'note' => $note,
            'base' => $base,
            'cap' => $cap,
            'over_ok' => $this->overrideCoversHours($r),
            'ded' => round($approved, 2),
            'hours' => $paidHours,
            'rate' => $rate,
            'pay' => $pay,
            'ovr' => $r->override_reason,
            'deds' => $apps->map(fn ($x) => [
                'id' => $x->id, 'hours' => (float) $x->hours, 'amount' => round((float) $x->hours * $rate, 2),
                'status' => $x->status ?: 'approved', 'why' => (string) optional($x->deduction)->reason,
            ])->values()->all(),
            'status' => $r->status,
        ];
    }

    protected function overrideCoversHours(PayRecord $r): bool
    {
        return $r->override_at && str_contains((string) $r->override_reason, 'hours');
    }

    protected array $programMemo = [];

    public function programFor(PayRecord $r): string
    {
        $key = $r->employee_id.'|'.$r->client_id;
        if ($r->program_tag && ! $r->client_id) {
            return strtoupper($r->program_tag) === 'ICO' ? 'MICH' : strtoupper($r->program_tag);
        }
        if (! isset($this->programMemo[$key])) {
            // The client's own program decides (DHS / MICH / DAAA). The old check looked
            // for "MI" anywhere in the assignment's program text, which tagged DHS
            // clients as MICH.
            $cp = strtoupper((string) optional(\App\Models\Client::withoutGlobalScopes()->find($r->client_id))->program_label);
            if ($cp === '') {
                $cp = strtoupper((string) DB::table('caregiver_assignments')->where('employee_id', $r->employee_id)->where('client_id', $r->client_id)->orderByDesc('id')->value('program'));
            }
            $this->programMemo[$key] = str_contains($cp, 'DAAA') ? 'DAAA'
                : (preg_match('/\b(MICH|ICO)\b/', $cp) ? 'MICH' : 'DHS');
        }

        return $this->programMemo[$key];
    }

    // ---------------------------------------------------------------- actions

    protected function log(?PayRecord $r, User $u, string $action, ?string $detail = null, ?int $orgId = null): void
    {
        try {
            PayrollAuditLog::create([
                'organization_id' => $r?->organization_id ?? $orgId ?? $u->organization_id ?? 1,
                'pay_record_id' => $r?->id,
                'actor_name' => $u->name,
                'actor_role' => method_exists($u, 'getRoleNames') ? (string) $u->getRoleNames()->first() : null,
                'action' => $action,
                'detail' => $detail,
                'occurred_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function setDupReason(PayRecord $r, ?string $reason, User $u): void
    {
        $r->dup_reason = $reason ?: null;
        $r->dup_reason_by = $reason ? $u->id : null;
        $r->dup_reason_at = $reason ? now() : null;
        $r->saveQuietly();
        $this->log($r, $u, 'duplicate_reason', $reason ? 'Second payment reason: '.$reason : 'Reason cleared');
    }

    public function override(PayRecord $r, string $reason, ?string $note, User $u): void
    {
        $r->override_reason = trim($reason.($note ? ' · '.$note : ''));
        $r->override_by = $u->id;
        $r->override_at = now();
        $r->saveQuietly();
        $this->log($r, $u, 'admin_override', $r->override_reason);
    }

    public function clearOverride(PayRecord $r, User $u): void
    {
        $r->override_reason = null;
        $r->override_by = null;
        $r->override_at = null;
        $r->saveQuietly();
        $this->log($r, $u, 'admin_override_cleared');
    }

    public function decideDeduction(CaregiverDeductionApplication $app, string $decision, User $u): void
    {
        $app->update(['status' => $decision, 'decided_by' => $u->id, 'decided_at' => now()]);
        $r = PayRecord::find($app->pay_record_id);
        if ($r && ! $r->isImmutable()) {
            $r->deducted_hours = null;
            $this->workflow->refreshRecord($r);
        }
        $this->log($r, $u, 'deduction_'.$decision, number_format((float) $app->hours, 2).' h · '.optional($app->deduction)->reason);
    }

    public function settle(CaregiverDeduction $d, string $action, User $u, ?string $note = null): void
    {
        $svc = app(CaregiverDeductionService::class);
        match ($action) {
            'propose' => $d->update(['method' => CaregiverDeduction::METHOD_PAYROLL, 'status' => CaregiverDeduction::STATUS_OPEN, 'start_period' => $d->start_period ?: now()->format('Y-m')]),
            'askback' => $d->update(['method' => CaregiverDeduction::METHOD_REPAYMENT, 'status' => CaregiverDeduction::STATUS_REPAYMENT_REQUESTED]),
            'writeoff' => $svc->writeOff($d, $u->id, $note),
            'repaid' => $svc->markRepaid($d, $u->id, $note),
            default => throw new \InvalidArgumentException('Unknown action'),
        };
        $this->log(null, $u, 'owed_'.$action, trim(optional($d->employee)->name.' · '.$d->reason), $d->organization_id);
    }

    // ------------------------------------------------------------------ build

    public function build(?int $orgId, User $u, Carbon $build): PayrollBatch
    {
        $c = $this->candidates($orgId, $build);
        $lines = collect($c['ready']);
        if ($lines->isEmpty()) {
            throw new \InvalidArgumentException('Nothing is ready for this batch.');
        }
        $missing = $lines->filter(fn ($l) => ! empty($l['dup']) && empty($l['dup']['reason']));
        if ($missing->isNotEmpty()) {
            throw new \InvalidArgumentException($missing->count().' possible duplicate(s) need a reason first.');
        }
        $asks = $lines->filter(fn ($l) => collect($l['deds'])->contains('status', 'proposed'));
        if ($asks->isNotEmpty()) {
            throw new \InvalidArgumentException($asks->count().' deduction(s) need your OK first.');
        }
        if (PayrollBatch::query()->whereNotNull('kind')->whereDate('build_date', $build)->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->exists()) {
            throw new \InvalidArgumentException('A batch for Wed '.$build->format('M j').' already exists. Undo it first, or wait for next week.');
        }

        return DB::transaction(function () use ($lines, $u, $build, $orgId, $c) {
            $records = PayRecord::query()->whereIn('id', $lines->pluck('id'))->lockForUpdate()->get()->keyBy('id');
            $first = $records->first();
            $batch = PayrollBatch::create([
                'organization_id' => $orgId ?? $first->organization_id,
                'period_key' => $build->format('Y-m'),
                'build_date' => $build->toDateString(),
                'pay_date' => $build->copy()->addDays(2)->toDateString(),
                'record_count' => $lines->count(),
                'total_gross' => round($lines->sum('pay'), 2),
                'total_hours' => round($lines->sum('hours'), 2),
                'built_by' => $u->id,
                'built_at' => now(),
                'status' => 'file_built',
                'approval_status' => 'desk',
                'kind' => $c['main'] ? 'main' : 'catchup',
                'months' => $lines->pluck('per')->unique()->implode(', '),
                'file_built_at' => now(),
                'source' => 'velora',
            ]);

            foreach ($lines as $l) {
                $r = $records[$l['id']];
                if ($r->isRegular()) {
                    $r->hours = $l['hours'];
                    $r->rate = $l['rate'];
                    $r->gross = $l['pay'];
                }
                $r->line_type = $l['type'];
                if (! empty($l['dup'])) {
                    $r->dup_flag = $l['dup']['sev'];
                    $r->dup_of_id = $l['dup']['of'];
                    $r->dup_reason = $r->dup_reason ?: $l['dup']['reason'];
                }
                $r->batch_id = $batch->id;
                $r->locked_at = now();
                $r->locked_by = $u->id;
                $r->exported_at = now();
                $r->lifecycle_events = $this->workflow->appendLifecycleEvent($r->lifecycle_events ?? [], 'Added to batch B-'.$batch->id, 'completed');
                $r->saveQuietly();
            }

            $batch->file_path = $this->writeFile($batch, $records->values(), $lines);
            $batch->save();
            $this->log(null, $u, 'batch_built', 'B-'.$batch->id.' · '.$lines->count().' lines · $'.number_format($lines->sum('pay'), 2), $batch->organization_id);

            return $batch;
        });
    }

    protected function writeFile(PayrollBatch $batch, Collection $records, Collection $lines): string
    {
        $dir = storage_path('app/payroll/batches');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $rel = 'payroll/batches/B-'.$batch->id.'-'.$batch->build_date->format('Ymd').'.csv';
        $fh = fopen(storage_path('app/'.$rel), 'w');
        fputcsv($fh, ['Employee ID', 'Last Name', 'First Name', 'Hours', 'Rate', 'Gross', 'Earnings Code', 'Month Worked', 'Client', 'Program', 'Line Type', 'Velora Line ID', 'Pay Date']);
        $byId = $records->keyBy('id');
        foreach ($lines as $l) {
            $r = $byId[$l['id']];
            $e = $r->employee;
            fputcsv($fh, [
                (string) ($e?->aw_employee_id ?: ''), (string) $e?->last_name, (string) $e?->first_name,
                number_format((float) $r->hours, 2, '.', ''), number_format((float) $r->rate, 2, '.', ''), number_format((float) $r->gross, 2, '.', ''),
                'REG', $l['per'], $l['cl'], $l['prog'], ['reg' => 'Main run', 'late' => 'Late call', 'top' => 'Top-up', 'first' => 'First pay', 'final' => 'Final pay'][$l['type']] ?? $l['type'],
                'L'.$r->id, $batch->pay_date->format('m/d/Y'),
            ]);
        }
        fclose($fh);

        return $rel;
    }

    
    /** Marker on corrections created by a call edit, so they can be found and replaced. */
    public const CALL_EDIT_TAG = 'Call edited after batch';

    /**
     * A compliance call was edited after the month's pay line was already put in a
     * batch. The batch keeps what it sent; the difference becomes a correction:
     * more hours → a top-up line for the next batch, fewer hours → an "owed" item
     * in Duplicates & owed for staff to decide. Earlier unpaid corrections from a
     * previous edit are replaced, so repeated edits never stack.
     */
    public function syncLockedForForm(ComplianceForm $form): void
    {
        $records = PayRecord::query()
            ->where('client_id', $form->client_id)
            ->where('period_key', $form->period)
            ->where(fn ($q) => $q->whereNull('record_type')->orWhere('record_type', PayRecord::RECORD_REGULAR))
            ->whereNotNull('batch_id')
            ->get();

        foreach ($records as $r) {
            $tag = self::CALL_EDIT_TAG.' [L'.$r->id.']';
            DB::transaction(function () use ($r, $form, $tag) {
                // Drop corrections from earlier edits that haven't gone out yet.
                PayRecord::query()->where('parent_pay_record_id', $r->id)
                    ->where('record_type', PayRecord::RECORD_SUPPLEMENTAL)
                    ->whereNull('batch_id')
                    ->where('adjustment_reason', 'like', self::CALL_EDIT_TAG.'%')
                    ->get()->each(fn ($t) => $t->delete());
                CaregiverDeduction::query()->where('employee_id', $r->employee_id)
                    ->where('status', 'decide')
                    ->where('reason', 'like', '%'.$tag.'%')
                    ->update(['status' => CaregiverDeduction::STATUS_CANCELLED]);

                $rate = (float) ($r->rate ?: 0);
                if ($rate <= 0) {
                    return;
                }
                // What has already been sent for this month: the batched line plus any
                // corrections that have themselves gone out in a later batch.
                $sentHours = (float) $r->hours + (float) PayRecord::query()->where('parent_pay_record_id', $r->id)
                    ->where('record_type', PayRecord::RECORD_SUPPLEMENTAL)->whereNotNull('batch_id')
                    ->where('adjustment_reason', 'like', self::CALL_EDIT_TAG.'%')->sum('hours');
                $verified = ! $form->isReversed() && $form->status === ComplianceForm::STATUS_VERIFIED;
                $nowHours = $verified ? round((float) $form->delivered_hours, 2) : 0.0;
                $diff = round($nowHours - $sentHours, 2);
                if (abs($diff) < 0.01) {
                    return;
                }
                $month = $this->label($form->period);
                $batchRef = 'B-'.$r->batch_id;

                if ($diff > 0) {
                    $t = PayRecord::create([
                        'organization_id' => $r->organization_id, 'employee_id' => $r->employee_id, 'client_id' => $r->client_id,
                        'period' => $r->period, 'period_key' => $r->period_key, 'program_tag' => $r->program_tag,
                        'record_type' => PayRecord::RECORD_SUPPLEMENTAL, 'parent_pay_record_id' => $r->id,
                        'adjustment_reason' => $tag.': '.$month.' is now '.number_format($nowHours, 2).' hrs; '.$batchRef.' paid '.number_format($sentHours, 2).' hrs',
                    ]);
                    $t->hours = $diff;
                    $t->rate = $rate;
                    $t->gross = round($diff * $rate, 2);
                    $t->status = PayRecord::STATUS_READY;
                    $t->saveQuietly();
                } else {
                    $over = abs($diff);
                    CaregiverDeduction::create([
                        'organization_id' => $r->organization_id, 'employee_id' => $r->employee_id, 'client_id' => $r->client_id,
                        'source' => 'overpaid', 'method' => CaregiverDeduction::METHOD_PAYROLL,
                        'hours_owed' => $over, 'amount_owed' => round($over * $rate, 2),
                        'start_period' => now()->format('Y-m'), 'status' => 'decide',
                        'reason' => $tag.': '.$month.' is now '.number_format($nowHours, 2).' hrs'
                            .($verified ? '' : ' (month not cleared)').'; '.$batchRef.' paid '.number_format($sentHours, 2).' hrs',
                        'created_by' => auth()->id(),
                    ]);
                }
            });
        }
    }

    
    // ------------------------------------------------------------ past payroll (migration)

    public const HISTORY_IMPORTED = PayrollImportService::HISTORY_IMPORTED;

    public const HISTORY_MANUAL = PayrollImportService::HISTORY_MANUAL;

    public const HISTORY_PAYSTUBS = PayrollImportService::HISTORY_PAYSTUBS;

    public const HISTORY_API = PayrollImportService::HISTORY_API;

    /** Parse a month from "2026-09", "09/2026", "Sep 2026", "September 2026" or a full date. */
    public function parseMonth($v): ?string
    {
        return $this->import->parseMonth($v);
    }

    /**
     * Record one past payment (made in Smartsheet / Payroll Relief before Valora)
     * as Paid. Delegates to PayrollImportService.
     *
     * @param  array{employee_id:int, client_id:?int, month:string, hours:?float, gross:float, net:?float, paid_date:?string, check:?string, note:?string}  $d
     */
    public function addPastPayment(array $d, string $source, ?User $u): array
    {
        return $this->import->addPastPayment($d, $source, $u);
    }

    /**
     * Import past payroll from a CSV / Excel sheet (legacy history or paystubs.csv).
     * With $preview nothing is saved — it reports what would happen.
     */
    public function importHistory(UploadedFile $file, ?int $orgId, ?User $u, bool $preview): array
    {
        return $this->import->importFromUploadedFile($file, $orgId, $u, $preview);
    }

    
    /**
     * Attach pay stubs to past (imported / hand-added) payments in bulk. A file
     * matches when its name has "L<id>", or the caregiver's first + last name and
     * the month worked ("2026-03", "03-2026", "Mar 2026", "March"). If the month is
     * missing but that caregiver has exactly one past payment without a stub, it
     * goes there. Anything not certain is listed, never guessed.
     */
    public function importHistoryStubs(array $files, ?int $orgId, User $u): array
    {
        $records = PayRecord::query()->with('employee')
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('record_type', PayRecord::RECORD_EXTERNAL)
            ->whereIn('adjustment_reason', [self::HISTORY_IMPORTED, self::HISTORY_MANUAL, self::HISTORY_PAYSTUBS, self::HISTORY_API])
            ->get();
        $months = ['jan' => 1, 'feb' => 2, 'mar' => 3, 'apr' => 4, 'may' => 5, 'jun' => 6, 'jul' => 7, 'aug' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
        $saved = [];
        $left = [];
        foreach ($files as $f) {
            $orig = $f->getClientOriginalName();
            $fn = strtolower(pathinfo($orig, PATHINFO_FILENAME));
            $match = null;
            if (preg_match('/(?:^|[^a-z0-9])l(\d+)(?:[^0-9]|$)/', $fn, $m)) {
                $match = $records->firstWhere('id', (int) $m[1]);
            }
            if (! $match) {
                $tokens = array_values(array_filter(preg_split('/[^a-z]+/', $fn)));
                $mine = $records->filter(fn ($r) => $r->employee
                    && in_array(strtolower(preg_replace('/[^a-z]/i', '', $r->employee->first_name)), $tokens, true)
                    && in_array(strtolower(preg_replace('/[^a-z]/i', '', $r->employee->last_name)), $tokens, true));
                if ($mine->isEmpty()) {
                    $left[] = $orig.' — no caregiver name found';

                    continue;
                }
                $pk = null;
                if (preg_match('/(20\d\d)[-_. ]?(0[1-9]|1[0-2])(?![0-9])/', $fn, $m)) {
                    $pk = $m[1].'-'.$m[2];
                } elseif (preg_match('/(0?[1-9]|1[0-2])[-_. ](20\d\d)/', $fn, $m)) {
                    $pk = $m[2].'-'.str_pad($m[1], 2, '0', STR_PAD_LEFT);
                } else {
                    foreach ($tokens as $t) {
                        $k = substr($t, 0, 3);
                        if (isset($months[$k]) && (strlen($t) === 3 || str_starts_with(strtolower(date('F', mktime(0, 0, 0, $months[$k], 1))), $t))) {
                            $yr = preg_match('/(20\d\d)/', $fn, $y) ? $y[1] : null;
                            $cands = $mine->filter(fn ($r) => (int) substr((string) $r->period_key, 5, 2) === $months[$k] && (! $yr || str_starts_with((string) $r->period_key, $yr)));
                            if ($cands->count() === 1) {
                                $pk = $cands->first()->period_key;
                            } elseif ($cands->count() > 1) {
                                $pk = 'ambiguous';
                            }
                            break;
                        }
                    }
                }
                if ($pk === 'ambiguous') {
                    $left[] = $orig.' — that month appears in more than one year; add the year to the file name';

                    continue;
                }
                if ($pk) {
                    $c = $mine->where('period_key', $pk);
                    $match = $c->count() === 1 ? $c->first() : ($c->whereNull('stub_path')->count() === 1 ? $c->whereNull('stub_path')->first() : null);
                    if (! $match) {
                        $left[] = $orig.' — '.($c->isEmpty() ? 'no past payment for '.$pk : 'more than one payment for '.$pk.'; use L<id> in the name');

                        continue;
                    }
                } else {
                    $open = $mine->whereNull('stub_path');
                    if ($open->count() !== 1) {
                        $left[] = $orig.' — no month in the file name';

                        continue;
                    }
                    $match = $open->first();
                }
            }
            if (! $match) {
                $left[] = $orig.' — not matched';

                continue;
            }
            $this->saveStub($match, $f, $u);
            $saved[] = ($match->employee?->name ?? 'Caregiver').' · '.$match->period;
        }

        return ['saved' => $saved, 'unmatched' => $left];
    }

    /** Remove a past payment that was imported or added by hand by mistake. */
    public function removePastPayment(PayRecord $r, ?User $u): void
    {
        if ($r->record_type !== PayRecord::RECORD_EXTERNAL || ! in_array($r->adjustment_reason, [self::HISTORY_IMPORTED, self::HISTORY_MANUAL, self::HISTORY_PAYSTUBS, self::HISTORY_API], true)) {
            throw new \InvalidArgumentException('Only imported or hand-added past payments can be removed here.');
        }
        if ($u) {
            $this->log($r, $u, 'history_removed', $r->period_key.' · $'.number_format((float) $r->gross, 2));
        }
        $r->delete();
    }

    public function undo(PayrollBatch $batch, User $u): void
    {
        if ($batch->uploaded_at || $batch->register_imported_at) {
            throw new \InvalidArgumentException('This batch was already uploaded to Payroll Relief, so it can\'t be undone here.');
        }
        DB::transaction(function () use ($batch, $u) {
                        foreach (PayRecord::query()->where('batch_id', $batch->id)->get() as $r) {
                // The line goes back to following the call live, so any correction
                // made for a call edit after this batch was built would double-count.
                PayRecord::query()->where('parent_pay_record_id', $r->id)->whereNull('batch_id')
                    ->where('adjustment_reason', 'like', self::CALL_EDIT_TAG.'%')->get()->each(fn ($t) => $t->delete());
                CaregiverDeduction::query()->where('employee_id', $r->employee_id)->where('status', 'decide')
                    ->where('reason', 'like', '%'.self::CALL_EDIT_TAG.' [L'.$r->id.']%')
                    ->update(['status' => CaregiverDeduction::STATUS_CANCELLED]);
                $r->batch_id = null;
                $r->locked_at = null;
                $r->locked_by = null;
                $r->exported_at = null;
                $r->lifecycle_events = $this->workflow->appendLifecycleEvent($r->lifecycle_events ?? [], 'Removed from batch B-'.$batch->id.' (undone)', 'completed');
                $r->saveQuietly();
                if ($r->isRegular()) {
                    $r->deducted_hours = null;
                    $this->workflow->refreshRecord($r);
                }
            }
            if ($batch->file_path) {
                @unlink(storage_path('app/'.$batch->file_path));
            }
            $this->log(null, $u, 'batch_undone', 'B-'.$batch->id, $batch->organization_id);
            $batch->delete();
        });
    }

    public function markStep(PayrollBatch $batch, string $step, User $u): void
    {
        $col = ['uploaded' => 'uploaded_at', 'approved' => 'pr_approved_at'][$step] ?? null;
        if (! $col) {
            throw new \InvalidArgumentException('Unknown step');
        }
        if ($step === 'approved' && ! $batch->uploaded_at) {
            $batch->uploaded_at = now();
        }
        $batch->{$col} = $batch->{$col} ? null : now();
        $batch->status = $batch->pr_approved_at ? 'approved' : ($batch->uploaded_at ? 'uploaded' : 'file_built');
        $batch->save();
        $this->log(null, $u, 'batch_'.$step, 'B-'.$batch->id.($batch->{$col} ? '' : ' (undone)'), $batch->organization_id);
    }

    // ------------------------------------------------------ register import

    protected function readSheet(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        if (in_array($ext, ['xlsx', 'xls'], true) && class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)) {
            $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($file->getRealPath())->getActiveSheet();

            return $sheet->toArray(null, true, false, false);
        }
        $rows = [];
        $fh = fopen($file->getRealPath(), 'r');
        while (($row = fgetcsv($fh)) !== false) {
            $rows[] = $row;
        }
        fclose($fh);

        return $rows;
    }

    protected function norm(string $s): string
    {
        return preg_replace('/[^a-z0-9#]/', '', strtolower($s));
    }

    protected function money($v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        $s = str_replace([',', '$', ' '], '', (string) $v);
        if (preg_match('/^\((.*)\)$/', $s, $m)) {
            $s = '-'.$m[1];
        }

        return is_numeric($s) ? round((float) $s, 2) : null;
    }

    /** Import the Payroll Relief register for a batch and match every line. */
    public function importRegister(PayrollBatch $batch, UploadedFile $file, User $u): array
    {
        $rows = $this->readSheet($file);
        // header = first row with a hours/gross-like column
        $hi = null;
        foreach ($rows as $i => $row) {
            $n = array_map(fn ($c) => $this->norm((string) $c), $row);
            if (array_intersect($n, ['gross', 'grosspay', 'grossamount', 'totalgross', 'grosswages', 'grossearnings'])) {
                $hi = $i;
                break;
            }
        }
        if ($hi === null) {
            throw new \InvalidArgumentException('Couldn\'t find a Gross column. Export the Payroll Register as Excel or CSV with column headers.');
        }
        $head = array_map(fn ($c) => $this->norm((string) $c), $rows[$hi]);
        $col = function (array $names) use ($head) {
            foreach ($names as $n) {
                $k = array_search($n, $head, true);
                if ($k !== false) {
                    return $k;
                }
            }

            return null;
        };
        $cLine = $col(['veloralineid', 'lineid']);
        $cId = $col(['employeeid', 'empid', 'employee#', 'employeeno', 'empno', 'employeenumber']);
        $cName = $col(['employeename', 'employee', 'name']);
        $cFirst = $col(['firstname', 'first']);
        $cLast = $col(['lastname', 'last']);
        $cHours = $col(['hours', 'regularhours', 'reghours', 'totalhours', 'reg']);
        $cGross = $col(['gross', 'grosspay', 'grossamount', 'totalgross', 'grosswages', 'grossearnings']);
        $cNet = $col(['net', 'netpay', 'netamount']);
        $cEe = $col(['employeetaxes', 'eetaxes', 'totalemployeetaxes', 'employeetax', 'totalwithholding', 'withholdings', 'taxes']);
        $cEr = $col(['employertaxes', 'ertaxes', 'totalemployertaxes', 'employertax', 'companytaxes', 'employerliability']);
        $cCheck = $col(['checknumber', 'check#', 'checkno', 'check']);
        $cMethod = $col(['paymethod', 'paymenttype', 'paymentmethod', 'deposittype', 'type']);
        $eeParts = [];
        if ($cEe === null) {
            foreach ($head as $k => $h) {
                if (preg_match('/^(fit|federal|fedwh|federalincometax|socialsecurity|ss|oasdi|medicare|med|state|mi|miwh|michigan|sit|local|city)/', $h) && ! str_contains($h, 'employer') && ! str_starts_with($h, 'er')) {
                    $eeParts[] = $k;
                }
            }
        }

        $records = PayRecord::query()->with('employee')->where('batch_id', $batch->id)->get();
        $unmatched = $records->keyBy('id');
        $res = ['ok' => [], 'diff' => [], 'missing' => [], 'extra' => []];
        $erTotal = 0;

        for ($i = $hi + 1; $i < count($rows); $i++) {
            $row = $rows[$i];
            $gross = $cGross !== null ? $this->money($row[$cGross] ?? null) : null;
            if ($gross === null) {
                continue; // totals / blank lines
            }
            $name = $cName !== null ? trim((string) ($row[$cName] ?? '')) : trim(($row[$cFirst] ?? '').' '.($row[$cLast] ?? ''));
            if ($name === '' && $cLine === null && $cId === null) {
                continue;
            }
            if (preg_match('/^(total|grand total|report total)/i', $name)) {
                continue;
            }
            $hours = $cHours !== null ? $this->money($row[$cHours] ?? null) : null;
            $match = null;
            if ($cLine !== null && preg_match('/(\d+)/', (string) ($row[$cLine] ?? ''), $m)) {
                $match = $unmatched->get((int) $m[1]);
            }
            if (! $match && $cId !== null && trim((string) ($row[$cId] ?? '')) !== '') {
                $id = trim((string) $row[$cId]);
                $match = $unmatched->first(fn ($r) => (string) $r->employee?->aw_employee_id === $id);
            }
            if (! $match && $name !== '') {
                $key = $this->nameKey($name);
                $cands = $unmatched->filter(fn ($r) => $r->employee && $this->nameKey($r->employee->first_name.' '.$r->employee->last_name) === $key);
                $match = $cands->sortBy(fn ($r) => abs((float) $r->gross - $gross))->first();
            }
            $ee = $cEe !== null ? $this->money($row[$cEe] ?? null) : ($eeParts ? round(array_sum(array_map(fn ($k) => abs((float) $this->money($row[$k] ?? 0)), $eeParts)), 2) : null);
            $er = $cEr !== null ? $this->money($row[$cEr] ?? null) : null;
            $net = $cNet !== null ? $this->money($row[$cNet] ?? null) : null;
            $check = $cCheck !== null ? trim((string) ($row[$cCheck] ?? '')) : '';
            $method = $cMethod !== null ? strtolower((string) ($row[$cMethod] ?? '')) : '';
            $payMethod = str_contains($method, 'direct') || str_contains($method, 'dd') ? 'direct_deposit' : ($check !== '' || str_contains($method, 'check') ? 'check' : ($method !== '' ? $method : null));
            $erTotal += (float) $er;

            if (! $match) {
                $res['extra'][] = $this->recordOutside($batch, $name, $cId !== null ? trim((string) ($row[$cId] ?? '')) : '', $hours, $gross, $net, $ee, $er, $payMethod, $check, $u);

                continue;
            }
            $unmatched->forget($match->id);
            $sent = (float) $match->gross;
            $match->register_hours = $hours;
            $match->register_gross = $gross;
            $match->employee_tax = $ee;
            $match->employer_tax = $er;
            $match->net = $net ?? $match->net;
            $match->pay_method = $payMethod;
            $match->check_number = $check !== '' ? $check : null;
            $match->status = PayRecord::STATUS_PAID;
            $match->paid_date = $batch->pay_date;
            $match->lifecycle_events = $this->workflow->appendLifecycleEvent($match->lifecycle_events ?? [], 'Paid · Payroll Relief register', 'completed');
            $diff = round($gross - $sent, 2);
            if (abs($diff) < 0.01) {
                $match->register_status = 'matched';
                $res['ok'][] = $match->id;
            } else {
                $match->register_status = $diff < 0 ? 'short' : 'over';
                $match->gross = $gross;
                $res['diff'][] = ['id' => $match->id, 'cg' => $match->employee?->name, 'sent' => $sent, 'paid' => $gross];
                $diff < 0 ? $this->createTopUp($match, -$diff, $sent, $gross, $batch, $u) : $this->createOverpaid($match, $diff, $sent, $gross, $batch, $u);
            }
            $match->saveQuietly();
        }

        foreach ($unmatched as $r) {
            // Not in the register: it wasn't paid. Unlock it so it goes into the next batch.
            $r->register_status = 'missing';
            $r->batch_id = null;
            $r->locked_at = null;
            $r->exported_at = null;
            $r->lifecycle_events = $this->workflow->appendLifecycleEvent($r->lifecycle_events ?? [], 'Not in the B-'.$batch->id.' register · back to the next batch', 'completed');
            $r->saveQuietly();
            $res['missing'][] = ['id' => $r->id, 'cg' => $r->employee?->name];
        }

        $batch->register_imported_at = now();
        $batch->total_employer_tax = round($erTotal, 2);
        $batch->status = 'paid';
        $batch->match_summary = json_encode(['ok' => count($res['ok']), 'diff' => $res['diff'], 'missing' => $res['missing'], 'extra' => $res['extra']]);
        $batch->save();

        foreach (CaregiverDeduction::query()->whereIn('id', CaregiverDeductionApplication::query()->whereIn('pay_record_id', $records->pluck('id'))->pluck('caregiver_deduction_id'))->get() as $d) {
            app(CaregiverDeductionService::class)->refreshStatus($d->fresh('applications.payRecord'));
        }
        $this->log(null, $u, 'register_imported', 'B-'.$batch->id.' · '.count($res['ok']).' matched · '.count($res['diff']).' different · '.count($res['missing']).' missing · '.count($res['extra']).' not in batch', $batch->organization_id);

        return $res;
    }

    protected function nameKey(string $n): string
    {
        $n = strtolower(trim($n));
        if (str_contains($n, ',')) {
            [$last, $first] = array_map('trim', explode(',', $n, 2));
            $n = $first.' '.$last;
        }
        $parts = array_values(array_filter(preg_split('/\s+/', preg_replace('/[^a-z\s]/', '', $n))));

        return $parts ? $parts[0].'|'.end($parts) : '';
    }

    protected function createTopUp(PayRecord $r, float $amount, float $sent, float $paid, PayrollBatch $batch, User $u): void
    {
        $rate = (float) ($r->rate ?: 1);
        $t = PayRecord::create([
            'organization_id' => $r->organization_id, 'employee_id' => $r->employee_id, 'client_id' => $r->client_id,
            'period' => $r->period, 'period_key' => $r->period_key, 'program_tag' => $r->program_tag,
            'record_type' => PayRecord::RECORD_SUPPLEMENTAL, 'parent_pay_record_id' => $r->id,
            'adjustment_reason' => 'Payroll Relief paid $'.number_format($paid, 2).' of $'.number_format($sent, 2).' in B-'.$batch->id,
        ]);
        $t->hours = round($amount / $rate, 2);
        $t->rate = $rate;
        $t->gross = round($amount, 2);
        $t->status = PayRecord::STATUS_READY;
        $t->saveQuietly();
        $this->log($t, $u, 'topup_created', '$'.number_format($amount, 2).' short in B-'.$batch->id);
    }

    protected function createOverpaid(PayRecord $r, float $amount, float $sent, float $paid, PayrollBatch $batch, User $u): void
    {
        $rate = (float) ($r->rate ?: 1);
        CaregiverDeduction::create([
            'organization_id' => $r->organization_id, 'employee_id' => $r->employee_id, 'client_id' => $r->client_id,
            'source' => 'overpaid', 'method' => CaregiverDeduction::METHOD_PAYROLL, 'hours_owed' => round($amount / $rate, 2), 'amount_owed' => round($amount, 2),
            'start_period' => now()->format('Y-m'), 'status' => 'decide',
            'reason' => 'Payroll Relief paid $'.number_format($paid, 2).' instead of $'.number_format($sent, 2).' in B-'.$batch->id, 'created_by' => $u->id,
        ]);
    }

    protected function recordOutside(PayrollBatch $batch, string $name, string $awId, ?float $hours, float $gross, ?float $net, ?float $ee, ?float $er, ?string $method, string $check, User $u): array
    {
        $e = null;
        if ($awId !== '') {
            $e = Employee::query()->where('aw_employee_id', $awId)->first();
        }
        if (! $e && $name !== '') {
            $key = $this->nameKey($name);
            $e = Employee::query()->get(['id', 'first_name', 'last_name', 'organization_id', 'hourly_wage'])->first(fn ($x) => $this->nameKey($x->first_name.' '.$x->last_name) === $key);
        }
        if (! $e) {
            return ['name' => $name, 'gross' => $gross, 'linked' => false];
        }
        $pk = now()->subMonthNoOverflow()->format('Y-m');
        $r = PayRecord::create([
            'organization_id' => $e->organization_id, 'employee_id' => $e->id, 'period' => Carbon::createFromFormat('!Y-m', $pk)->format('F Y'), 'period_key' => $pk,
            'record_type' => 'external', 'adjustment_reason' => 'Paid in Payroll Relief but not in Velora batch B-'.$batch->id,
        ]);
        $r->hours = $hours;
        $r->gross = $gross;
        $r->net = $net;
        $r->employee_tax = $ee;
        $r->employer_tax = $er;
        $r->pay_method = $method;
        $r->check_number = $check !== '' ? $check : null;
        $r->status = PayRecord::STATUS_PAID;
        $r->paid_date = $batch->pay_date;
        $r->batch_id = $batch->id;
        $r->locked_at = now();
        $r->dup_flag = 'outside';
        $r->register_status = 'extra';
        $r->saveQuietly();
        $rate = (float) ($e->hourly_wage ?: 1);
        CaregiverDeduction::create([
            'organization_id' => $e->organization_id, 'employee_id' => $e->id, 'source' => 'outside', 'method' => CaregiverDeduction::METHOD_PAYROLL,
            'hours_owed' => round(($hours ?: $gross / $rate), 2), 'amount_owed' => $gross, 'start_period' => now()->format('Y-m'), 'status' => 'decide',
            'reason' => 'Paid $'.number_format($gross, 2).' in Payroll Relief outside Velora batch B-'.$batch->id.' · check if it was owed', 'created_by' => $u->id,
        ]);

        return ['name' => $name, 'gross' => $gross, 'linked' => true, 'record' => $r->id];
    }

    // ----------------------------------------------------------------- stubs

    public function saveStub(PayRecord $r, UploadedFile $file, User $u): void
    {
        $dir = storage_path('app/payroll/stubs');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
        $name = 'stub-'.$r->id.'-'.now()->format('YmdHis').'.'.$ext;
        $file->move($dir, $name);
        $r->stub_path = 'payroll/stubs/'.$name;
        $r->lifecycle_events = $this->workflow->appendLifecycleEvent($r->lifecycle_events ?? [], 'Pay stub saved', 'completed');
        $r->saveQuietly();
        $this->log($r, $u, 'stub_saved', $file->getClientOriginalName());
        if ($r->batch_id) {
            $this->refreshStubsDone(PayrollBatch::find($r->batch_id));
        }
    }

    /** Match uploaded stub files to batch lines by line id (L123) or caregiver name in the file name. */
    public function importStubs(PayrollBatch $batch, array $files, User $u): array
    {
        $records = PayRecord::query()->with('employee')->where('batch_id', $batch->id)->get();
        $done = [];
        $left = [];
        foreach ($files as $f) {
            $fn = strtolower(pathinfo($f->getClientOriginalName(), PATHINFO_FILENAME));
            $match = null;
            if (preg_match('/\bl(\d+)\b/', $fn, $m)) {
                $match = $records->firstWhere('id', (int) $m[1]);
            }
            if (! $match) {
                $tokens = array_filter(preg_split('/[^a-z]+/', $fn));
                $match = $records->filter(fn ($r) => $r->employee && in_array(strtolower($r->employee->first_name), $tokens, true) && in_array(strtolower(preg_replace('/[^a-z]/i', '', $r->employee->last_name)), array_map(fn ($t) => preg_replace('/[^a-z]/', '', $t), $tokens), true))
                    ->sortBy(fn ($r) => $r->stub_path ? 1 : 0)->first();
            }
            if ($match) {
                $this->saveStub($match, $f, $u);
                $done[] = $match->employee?->name;
            } else {
                $left[] = $f->getClientOriginalName();
            }
        }
        $this->refreshStubsDone($batch);

        return ['saved' => $done, 'unmatched' => $left];
    }

    protected function refreshStubsDone(?PayrollBatch $batch): void
    {
        if (! $batch) {
            return;
        }
        $n = PayRecord::query()->where('batch_id', $batch->id)->count();
        $s = PayRecord::query()->where('batch_id', $batch->id)->whereNotNull('stub_path')->count();
        $batch->stubs_done_at = $n > 0 && $s >= $n ? ($batch->stubs_done_at ?? now()) : null;
        $batch->save();
    }

    public function emailStubs(Employee $e, array $ids, string $to, string $subject, string $body, User $u): int
    {
        $records = PayRecord::query()->where('employee_id', $e->id)->whereIn('id', $ids)->get()->filter(fn ($r) => $this->docs->stubIsAvailable($r));
        if ($records->isEmpty()) {
            throw new \InvalidArgumentException('Pick at least one saved pay stub.');
        }
        Mail::raw($body, function ($m) use ($to, $subject, $records) {
            $m->to($to)->subject($subject);
            foreach ($records as $r) {
                $m->attach($this->docs->resolveStubPath($r), ['as' => 'pay-stub-'.str_replace(' ', '-', (string) $r->period).'-'.$r->id.'.pdf']);
            }
        });
        foreach ($records as $r) {
            $r->stub_emailed_at = now();
            $r->saveQuietly();
            $this->log($r, $u, 'stub_emailed', 'Emailed to '.$to);
        }

        return $records->count();
    }

    // ----------------------------------------------------------------- setup

    public const STEPS = ['employee' => 'Employee added in Payroll Relief', 'w4' => 'W-4 and MI-W4 entered', 'dd' => 'Direct deposit entered'];

    public function setupList(?int $orgId): array
    {
        $active = DB::table('caregiver_assignments')->where('status', 'Active')
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->select('employee_id', DB::raw('MIN(assigned_since) as since'), DB::raw('MIN(client_id) as client_id'))
            ->groupBy('employee_id')->get()->keyBy('employee_id');
        $paid = PayRecord::query()->where('status', PayRecord::STATUS_PAID)->distinct()->pluck('employee_id')->flip();
        $emps = Employee::query()->whereIn('id', $active->keys())->get();
        $out = [];
        foreach ($emps as $e) {
            if (isset($paid[$e->id]) && ! $e->payroll_setup_started_at) {
                continue; // already paid through Payroll Relief before
            }
            if ($e->payroll_portal_setup_at && Carbon::parse($e->payroll_portal_setup_at)->lt(now()->subDays(30))) {
                continue;
            }
            $steps = json_decode((string) $e->payroll_setup_steps, true) ?: [];
            $a = $active[$e->id];
            $client = DB::table('clients')->where('id', $a->client_id)->first(['first_name', 'last_name']);
            $out[] = [
                'id' => $e->id, 'cg' => $e->name, 'cl' => $client ? trim($client->first_name.' '.$client->last_name) : '—',
                'since' => $a->since ? Carbon::parse($a->since)->format('M j, Y') : '—',
                'steps' => array_map(fn ($k) => (bool) ($steps[$k] ?? false), array_keys(self::STEPS)),
                'done' => (bool) $e->payroll_portal_setup_at,
                'agent' => $e->payroll_setup_agent_at ? Carbon::parse($e->payroll_setup_agent_at)->format('M j') : null,
                'dd4' => $e->direct_deposit_last4,
            ];
        }

        return $out;
    }

    public function setupStep(Employee $e, string $step, bool $on, User $u): void
    {
        if (! isset(self::STEPS[$step])) {
            throw new \InvalidArgumentException('Unknown step');
        }
        $steps = json_decode((string) $e->payroll_setup_steps, true) ?: [];
        $steps[$step] = $on;
        $e->payroll_setup_steps = json_encode($steps);
        $e->payroll_setup_started_at = $e->payroll_setup_started_at ?? now();
        if (! $on) {
            $e->payroll_portal_setup_at = null;
            $e->payroll_portal_setup_by = null;
        }
        $e->saveQuietly();
        $this->log(null, $u, 'payroll_setup_step', $e->name.' · '.self::STEPS[$step].($on ? ' ✓' : ' (unchecked)'), $e->organization_id);
    }

    public function setupDone(Employee $e, User $u): void
    {
        $steps = json_decode((string) $e->payroll_setup_steps, true) ?: [];
        foreach (array_keys(self::STEPS) as $k) {
            if (empty($steps[$k])) {
                throw new \InvalidArgumentException('Check off all three steps first.');
            }
        }
        $e->payroll_portal_setup_at = now();
        $e->payroll_portal_setup_by = $u->id;
        $e->saveQuietly();
        $this->log(null, $u, 'payroll_setup_done', $e->name, $e->organization_id);
    }

    public function setupAgent(Employee $e, User $u): void
    {
        $e->payroll_setup_agent_at = now();
        $e->payroll_setup_started_at = $e->payroll_setup_started_at ?? now();
        $e->saveQuietly();
        try {
            if (Schema::hasTable('workflow_queue_items')) {
                DB::table('workflow_queue_items')->updateOrInsert(
                    ['slug' => 'payroll-setup-'.$e->id],
                    ['organization_id' => $e->organization_id, 'queue_type' => 'payroll_setup', 'status' => 'open', 'subject_type' => Employee::class, 'subject_id' => $e->id,
                        'meta' => json_encode(['title' => 'Set up '.$e->name.' in Payroll Relief', 'steps' => array_values(self::STEPS), 'requested_by' => $u->name]),
                        'sla_due_at' => now()->addDays(2), 'created_at' => now(), 'updated_at' => now()]
                );
            }
        } catch (\Throwable $ex) {
            report($ex);
        }
        $this->log(null, $u, 'payroll_setup_agent', $e->name, $e->organization_id);
    }

    // --------------------------------------------------------------- reading

    public function batches(?int $orgId): array
    {
        return PayrollBatch::query()->whereNotNull('kind')
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->orderByDesc('build_date')->orderByDesc('id')->limit(60)->get()
            ->map(function ($b) {
                $recs = PayRecord::query()->where('batch_id', $b->id)->get(['id', 'stub_path', 'gross', 'hours', 'employer_tax', 'register_status']);
                $m = json_decode((string) $b->match_summary, true) ?: null;

                return [
                    'id' => $b->id, 'label' => 'B-'.$b->id, 'kind' => $b->kind, 'built' => $b->build_date?->format('D M j'), 'pay' => $b->pay_date?->format('D M j'),
                    'months' => $b->months, 'lines' => $recs->count(), 'hours' => round((float) $recs->sum('hours'), 2), 'gross' => round((float) $recs->sum('gross'), 2),
                    'er' => $b->register_imported_at ? round((float) $recs->sum('employer_tax'), 2) : null,
                    'steps' => [true, (bool) $b->uploaded_at, (bool) $b->pr_approved_at, (bool) $b->register_imported_at, (bool) $b->stubs_done_at],
                    'match' => $m, 'stubs' => [$recs->whereNotNull('stub_path')->count(), $recs->count()],
                    'file' => (bool) $b->file_path,
                ];
            })->all();
    }

    public function batchLines(PayrollBatch $b): array
    {
        return PayRecord::query()->with(['employee', 'client'])->where('batch_id', $b->id)->orderBy('id')->get()
            ->map(fn ($r) => [
                'id' => $r->id, 'cg' => $r->employee?->name, 'cl' => $r->client ? trim($r->client->first_name.' '.$r->client->last_name) : '—',
                'per' => $this->label($r->period_key), 'hours' => (float) $r->hours, 'gross' => (float) $r->gross, 'net' => $r->net !== null ? (float) $r->net : null,
                'ee' => $r->employee_tax !== null ? (float) $r->employee_tax : null, 'er' => $r->employer_tax !== null ? (float) $r->employer_tax : null,
                'reg' => $r->register_status, 'stub' => $this->docs->stubIsAvailable($r), 'stub_url' => $this->docs->stubIsAvailable($r) ? route('payroll.stub', $r) : null,
                'method' => $r->pay_method === 'direct_deposit' ? 'Direct deposit' : ($r->pay_method === 'check' ? 'Check'.($r->check_number ? ' #'.$r->check_number : '') : ($r->pay_method ?: null)),
                'type' => $r->line_type, 'dup' => $r->dup_flag, 'reason' => $r->dup_reason,
            ])->all();
    }

    /** Duplicates & owed: one list. */
    public function issues(?int $orgId, array $cand): array
    {
        $out = [];
        foreach ($cand['ready'] as $l) {
            if (! empty($l['dup']) && $l['type'] !== 'top') {
                $out[] = ['k' => 'dup', 'per' => $l['per'], 'cg' => $l['cg'], 'cg_id' => $l['cg_id'], 'sev' => $l['dup']['sev'], 'amount' => $l['pay'],
                    'what' => 'This week: '.$l['cl'].' · '.number_format($l['base'], 2).' h. Before: '.$l['dup']['prior'],
                    'st' => $l['dup']['reason'] ? 'explained' : 'reason', 'note' => $l['dup']['reason'] ?: 'Pick a reason in this week\'s batch', 'line' => $l['id']];
            }
        }
        $flagged = PayRecord::query()->with(['employee', 'client'])->whereNotNull('dup_flag')->whereNotNull('batch_id')
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->orderByDesc('id')->limit(100)->get();
        foreach ($flagged as $r) {
            if ($r->dup_flag === 'outside') {
                continue; // listed once, as money owed back (needs a decision)
            }
            $out[] = ['k' => 'dup', 'per' => $this->label($r->period_key), 'cg' => $r->employee?->name, 'cg_id' => $r->employee_id, 'sev' => $r->dup_flag, 'amount' => (float) $r->gross,
                'what' => 'B-'.$r->batch_id.' · '.($r->client ? trim($r->client->first_name.' '.$r->client->last_name) : 'no client').' · '.number_format((float) $r->hours, 2).' h',
                'st' => $r->dup_flag === 'outside' ? 'outside' : 'explained', 'note' => $r->dup_reason ?: (string) $r->adjustment_reason];
        }
        $deds = CaregiverDeduction::query()->with(['employee', 'applications'])
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->orderByDesc('id')->limit(200)->get();
        foreach ($deds as $d) {
            $rate = (float) ($d->employee?->hourly_wage ?: 0) ?: null;
            $applied = (float) $d->applications->filter(fn ($a) => ($a->status ?: 'approved') === 'approved')->sum('hours');
            $proposed = $d->applications->contains(fn ($a) => $a->status === 'proposed');
            $left = max(0, (float) $d->hours_owed - $applied);
            $amt = $d->amount_owed !== null && (float) $d->hours_owed > 0 ? round((float) $d->amount_owed * $left / (float) $d->hours_owed, 2) : ($rate ? round($left * $rate, 2) : null);
            $st = match ($d->status) {
                'decide' => 'decide',
                CaregiverDeduction::STATUS_OPEN => $proposed ? 'ok' : 'deduct',
                CaregiverDeduction::STATUS_REPAYMENT_REQUESTED => 'repay',
                CaregiverDeduction::STATUS_WRITTEN_OFF => 'writeoff',
                CaregiverDeduction::STATUS_PAID_OFF, CaregiverDeduction::STATUS_REPAID => 'recovered',
                default => 'cancelled',
            };
            $out[] = ['k' => in_array($st, ['writeoff', 'recovered', 'cancelled'], true) ? 'done' : 'owe', 'per' => $d->start_period ? $this->label($d->start_period) : '—', 'cg' => $d->employee?->name, 'cg_id' => $d->employee_id,
                'sev' => in_array($d->source, ['outside', 'overpaid', 'duplicate'], true) ? $d->source : 'owes', 'amount' => $amt ?? 0, 'hours' => round($left, 2),
                'what' => (string) $d->reason, 'st' => $st, 'note' => $d->statusLabel().($applied > 0 ? ' · '.number_format($applied, 2).' h taken so far' : ''), 'ded' => $d->id];
        }
        $tops = PayRecord::query()->with('employee')->where('record_type', PayRecord::RECORD_SUPPLEMENTAL)->where('status', '!=', PayRecord::STATUS_PAID)
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->get();
        foreach ($tops as $t) {
            $out[] = ['k' => 'due', 'per' => $this->label($t->period_key), 'cg' => $t->employee?->name, 'cg_id' => $t->employee_id, 'sev' => 'short', 'amount' => (float) $t->gross,
                'what' => (string) $t->adjustment_reason, 'st' => $t->batch_id ? 'batched' : 'topup', 'note' => $t->batch_id ? 'In B-'.$t->batch_id : 'Goes into the next Wednesday batch'];
        }

        return $out;
    }

    /** Paid, taxes and billed per month worked, split by program. */
    public function months(?int $orgId): array
    {
        $rows = PayRecord::query()->where('status', PayRecord::STATUS_PAID)->where('period_key', '>=', self::FLOOR)
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->get(['id', 'employee_id', 'client_id', 'period_key', 'program_tag', 'hours', 'gross', 'employee_tax', 'employer_tax', 'batch_id']);
        $out = [];
        foreach ($rows as $r) {
            $p = $this->programFor($r);
            $m = &$out[$r->period_key][$p];
            $m = $m ?? ['h' => 0, 'g' => 0, 'ee' => 0, 'er' => 0, 'n' => 0, 'taxed' => 0, 'cg' => []];
            $m['h'] += (float) $r->hours;
            $m['g'] += (float) $r->gross;
            $m['ee'] += (float) $r->employee_tax;
            $m['er'] += (float) $r->employer_tax;
            $m['n']++;
            $m['taxed'] += $r->employer_tax !== null ? 1 : 0;
            $m['cg'][$r->employee_id] = 1;
            unset($m);
        }
        foreach ($out as $pk => $progs) {
            foreach ($progs as $p => $m) {
                $out[$pk][$p]['cg'] = count($m['cg']);
                foreach (['h', 'g', 'ee', 'er'] as $k) {
                    $out[$pk][$p][$k] = round($m[$k], 2);
                }
            }
        }
        $monthExpr = DB::connection()->getDriverName() === 'sqlite'
            ? "SUBSTR(billing_period, 1, 7)"
            : "DATE_FORMAT(billing_period, '%Y-%m')";

        $billed = DB::table('billing_claim_audits')->whereNull('deleted_at')
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereNotIn('billing_status', ['draft', 'denied', 'void', 'voided', 'ready_to_bill', 'cancelled'])
            ->where('billing_period', '>=', self::FLOOR.'-01')
            ->selectRaw("{$monthExpr} m, UPPER(COALESCE(program_type,'DHS')) p, ROUND(SUM(total_amount),2) t, ROUND(SUM(total_hours),2) h")
            ->groupBy('m', 'p')->get();
        $b = [];
        foreach ($billed as $x) {
            $p = in_array($x->p, ['MICH', 'ICO'], true) ? 'MICH' : ($x->p === 'DAAA' ? 'DAAA' : 'DHS');
            $b[$x->m][$p] = round(($b[$x->m][$p] ?? 0) + (float) $x->t, 2);
        }
        $open = PayRecord::query()->where('status', '!=', PayRecord::STATUS_PAID)->where('period_key', '>=', self::FLOOR)
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where(fn ($q) => $q->whereNull('record_type')->orWhereIn('record_type', [PayRecord::RECORD_REGULAR, PayRecord::RECORD_SUPPLEMENTAL]))
            ->selectRaw('period_key, COUNT(*) n')->groupBy('period_key')->pluck('n', 'period_key');

        $keys = collect(array_keys($out))->merge(array_keys($b))->unique()->sortDesc()->values();

        return $keys->map(fn ($pk) => ['pk' => $pk, 'label' => $this->label($pk), 'paid' => $out[$pk] ?? (object) [], 'billed' => $b[$pk] ?? (object) [], 'open' => (int) ($open[$pk] ?? 0)])->all();
    }

    /** For one month worked: every batch that paid it and what that batch cost. */
    public function monthBatches(?int $orgId, string $pk): array
    {
        $recs = PayRecord::query()->where('status', PayRecord::STATUS_PAID)->where('period_key', $pk)
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->get(['id', 'employee_id', 'client_id', 'program_tag', 'hours', 'gross', 'employer_tax', 'batch_id', 'paid_date']);
        $batches = PayrollBatch::query()->whereIn('id', $recs->pluck('batch_id')->filter()->unique())->get()->keyBy('id');
        $groups = $recs->groupBy(fn ($r) => $r->batch_id ?: 0);

        return $groups->map(function ($g, $bid) use ($batches) {
            $b = $batches->get($bid);
            $byProg = [];
            foreach ($g as $r) {
                $p = $this->programFor($r);
                $x = &$byProg[$p];
                $x = $x ?? ['n' => 0, 'h' => 0, 'g' => 0, 'er' => 0];
                $x['n']++;
                $x['h'] += (float) $r->hours;
                $x['g'] += (float) $r->gross;
                $x['er'] += (float) $r->employer_tax;
                unset($x);
            }

            return [
                'id' => $b?->id, 'label' => $b ? 'B-'.$b->id : 'Paid before batches were tracked', 'kind' => $b?->kind,
                'built' => $b?->build_date?->format('D M j'), 'pay' => $b?->pay_date?->format('D M j') ?? optional($g->first()->paid_date)->format('M j'),
                'prog' => $byProg,
            ];
        })->sortByDesc(fn ($x) => $x['id'] ?? 0)->values()->all();
    }

    public function caregivers(?int $orgId): array
    {
        $agg = PayRecord::query()->where('status', PayRecord::STATUS_PAID)
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->selectRaw('employee_id, COUNT(*) n, COUNT(DISTINCT period_key) m, SUM(hours) h, SUM(gross) g, SUM(dup_flag IS NOT NULL) fl, MAX(paid_date) last')
            ->groupBy('employee_id')->get()->keyBy('employee_id');
        $active = DB::table('caregiver_assignments')->where('status', 'Active')->distinct()->pluck('employee_id');
        $ids = $agg->keys()->merge($active)->unique();
        $owe = CaregiverDeduction::query()->whereIn('status', [CaregiverDeduction::STATUS_OPEN, 'decide', CaregiverDeduction::STATUS_REPAYMENT_REQUESTED])
            ->with('applications')->get()->groupBy('employee_id');
        $due = PayRecord::query()->where('record_type', PayRecord::RECORD_SUPPLEMENTAL)->where('status', '!=', PayRecord::STATUS_PAID)
            ->selectRaw('employee_id, SUM(gross) g')->groupBy('employee_id')->pluck('g', 'employee_id');

        return Employee::query()->whereIn('id', $ids)->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->orderBy('first_name')->get()
            ->map(function ($e) use ($agg, $owe, $due, $active) {
                $a = $agg->get($e->id);
                $o = 0.0;
                foreach ($owe->get($e->id, collect()) as $d) {
                    $applied = (float) $d->applications->filter(fn ($x) => ($x->status ?: 'approved') === 'approved')->sum('hours');
                    $left = max(0, (float) $d->hours_owed - $applied);
                    $o += $d->amount_owed !== null && (float) $d->hours_owed > 0 ? (float) $d->amount_owed * $left / (float) $d->hours_owed : $left * (float) ($e->hourly_wage ?: 0);
                }

                return [
                    'id' => $e->id, 'cg' => $e->name, 'emp' => $e->aw_employee_id ?: (string) $e->id, 'email' => $e->email,
                    'pay' => (int) ($a->n ?? 0), 'months' => (int) ($a->m ?? 0), 'h' => round((float) ($a->h ?? 0), 2), 'g' => round((float) ($a->g ?? 0), 2),
                    'fl' => (int) ($a->fl ?? 0), 'owe' => round($o, 2), 'due' => round((float) ($due[$e->id] ?? 0), 2),
                    'active' => $active->contains($e->id), 'last' => $a && $a->last ? Carbon::parse($a->last)->format('M j, Y') : null,
                ];
            })->values()->all();
    }

    public function caregiverHistory(Employee $e): array
    {
        return PayRecord::query()->with(['client', 'batch'])->where('employee_id', $e->id)
            ->where(fn ($q) => $q->where('status', PayRecord::STATUS_PAID)->orWhereNotNull('batch_id'))
            ->orderByDesc('period_key')->orderByDesc('id')->get()
            ->map(fn ($r) => [
                'id' => $r->id, 'per' => $this->label($r->period_key), 'cl' => $r->client ? trim($r->client->first_name.' '.$r->client->last_name) : '—',
                'batch' => $r->batch_id ? 'B-'.$r->batch_id : 'Earlier pay', 'date' => $r->paid_date ? Carbon::parse($r->paid_date)->format('M j, Y') : null,
                'hours' => (float) $r->hours, 'gross' => (float) $r->gross, 'net' => $r->net !== null ? (float) $r->net : null,
                'ee' => $r->employee_tax !== null ? (float) $r->employee_tax : null, 'er' => $r->employer_tax !== null ? (float) $r->employer_tax : null,
                'rate' => (float) $r->rate, 'status' => $r->status, 'type' => $r->line_type ?: ($r->isSupplemental() ? 'top' : 'reg'),
                'method' => $r->pay_method === 'direct_deposit' ? 'Direct deposit'.($e->direct_deposit_last4 ? ' ···'.$e->direct_deposit_last4 : '') : ($r->pay_method === 'check' ? 'Check'.($r->check_number ? ' #'.$r->check_number : '') : null),
                'stub' => $this->docs->stubIsAvailable($r), 'stub_url' => $this->docs->stubIsAvailable($r) ? route('payroll.stub', $r) : null,
                'emailed' => $r->stub_emailed_at ? Carbon::parse($r->stub_emailed_at)->format('M j') : null, 'dup' => $r->dup_flag,
            ])->all();
    }

    /** Next main run progress: verified calls vs active assignments for that month. */
    public function mainProgress(?int $orgId, string $pk): array
    {
        $start = $this->monthStart($pk);
        $total = DB::table('caregiver_assignments')->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where(fn ($q) => $q->where('status', 'Active')->orWhere('ended_at', '>=', $start->toDateString()))
            ->where(fn ($q) => $q->whereNull('assigned_since')->orWhere('assigned_since', '<=', $start->copy()->endOfMonth()->toDateString()))->count();
        $done = ComplianceForm::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereIn('period', [$pk, $pk.'-01'])->where('status', ComplianceForm::STATUS_VERIFIED)->count();

        return ['pk' => $pk, 'label' => $this->label($pk), 'build' => $this->mainBuildDate($pk)->format('D M j'), 'pay' => $this->mainPayDate($pk)->format('D M j'),
            'next_build' => $this->mainBuildDate($pk)->copy()->addDays(7)->format('M j'), 'done' => min($done, $total), 'total' => $total];
    }
}