<?php

namespace App\Http\Controllers;

use App\Models\CaregiverDeduction;
use App\Models\CaregiverDeductionApplication;
use App\Models\Employee;
use App\Models\PayRecord;
use App\Models\PayrollBatch;
use App\Services\Payroll\PayrollDeskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Payroll desk (Sep 29 2026). The page is at /payroll; the old page is /payroll/classic. */
class PayrollDeskController extends Controller
{
    public function __construct(protected PayrollDeskService $desk) {}

    protected function orgId(): ?int
    {
        $u = auth()->user();

        return $u->isSuperAdmin() ? null : $u->organization_id;
    }

    protected function own($model): void
    {
        $org = $this->orgId();
        if ($org && (int) $model->organization_id !== (int) $org) {
            abort(404);
        }
    }

    protected function perm(string $p): bool
    {
        $u = auth()->user();
        try {
            if ($u->isSuperAdmin()) {
                return true;
            }
            if (method_exists($u, 'hasPermission')) {
                return (bool) $u->hasPermission($p);
            }
            if (method_exists($u, 'hasPermissionTo')) {
                return (bool) $u->hasPermissionTo($p);
            }

            return $u->can($p);
        } catch (\Throwable) {
            return false;
        }
    }

    protected function ok(string $message, array $extra = []): JsonResponse
    {
        return response()->json(['ok' => true, 'message' => $message] + $extra);
    }

    protected function fail(string $message, int $code = 422): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message], $code);
    }

    public function data(): array
    {
        $org = $this->orgId();
        $build = $this->desk->weekBuild();
        $cand = $this->desk->candidates($org, $build);
        $next = $this->desk->nextMainMonth($build);

        return [
            'today' => now()->format('D M j, Y'),
            'week' => [
                'build' => $build->format('D M j'), 'pay' => $build->copy()->addDays(2)->format('D M j'),
                'kind' => $cand['main'] ? 'main' : 'catchup', 'main_label' => $cand['main'] ? \Carbon\Carbon::createFromFormat('!Y-m', $cand['main'])->format('F') : null,
                'exists' => PayrollBatch::query()->whereNotNull('kind')->whereDate('build_date', $build)->when($org, fn ($q) => $q->where('organization_id', $org))->value('id'),
            ],
            'main' => $this->desk->mainProgress($org, $next),
            'ready' => $cand['ready'], 'held' => $cand['held'], 'waiting' => $cand['waiting'],
            'batches' => $this->desk->batches($org),
            'issues' => $this->desk->issues($org, $cand),
            'months' => $this->desk->months($org),
            'caregivers' => $this->desk->caregivers($org),
            'setup' => $this->desk->setupList($org),
            'reasons' => PayrollDeskService::REASONS,
            'overrides' => PayrollDeskService::OVERRIDES,
            'steps' => array_values(PayrollDeskService::STEPS),
        ];
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', PayRecord::class);

        if ($request->hasAny(['period', 'year', 'month', 'search', 'client_search', 'status', 'caregiver_type', 'live_in', 'evv_exempt', 'in_grace', 'held', 'range'])) {
            return app(PayrollController::class)->index($request);
        }

        return view('pages.payroll.desk', [
            'desk' => $this->data(),
            'can' => [
                'run' => $this->perm('run_payroll'),
                'edit' => $this->perm('edit_payroll'),
            ],
            'title' => 'Payroll',
        ]);
    }

    public function json(): JsonResponse
    {
        $this->authorize('viewAny', PayRecord::class);

        return response()->json($this->data());
    }

    public function monthBatches(string $pk): JsonResponse
    {
        abort_unless(preg_match('/^\d{4}-\d{2}$/', $pk), 404);

        return response()->json($this->desk->monthBatches($this->orgId(), $pk));
    }

    public function batch(PayrollBatch $batch): JsonResponse
    {
        $this->own($batch);

        return response()->json(['lines' => $this->desk->batchLines($batch)]);
    }

    public function caregiver(Employee $employee): JsonResponse
    {
        $this->own($employee);

        return response()->json(['pays' => $this->desk->caregiverHistory($employee), 'email' => $employee->email, 'name' => $employee->name]);
    }

    // -------- batch lines

    public function reason(Request $request, PayRecord $payRecord): JsonResponse
    {
        $this->own($payRecord);
        $v = $request->validate(['reason' => 'nullable|string|max:191', 'note' => 'nullable|string|max:150']);
        if ($payRecord->isImmutable()) {
            return $this->fail('This line is already in a batch.');
        }
        $reason = $v['reason'] ?? null;
        if ($reason && ! empty($v['note'])) {
            $reason .= ' · '.$v['note'];
        }
        $this->desk->setDupReason($payRecord, $reason, $request->user());

        return $this->ok($reason ? 'Reason saved. It still shows in Duplicates & owed.' : 'Reason cleared.');
    }

    public function override(Request $request, PayRecord $payRecord): JsonResponse
    {
        $this->own($payRecord);
        $v = $request->validate(['reason' => 'required|string|max:120', 'note' => 'nullable|string|max:150', 'clear' => 'nullable|boolean']);
        if ($payRecord->isImmutable()) {
            return $this->fail('This line is already in a batch.');
        }
        if ($request->boolean('clear')) {
            $this->desk->clearOverride($payRecord, $request->user());

            return $this->ok('Override removed.');
        }
        $this->desk->override($payRecord, $v['reason'], $v['note'] ?? null, $request->user());

        return $this->ok('Override saved with your name.');
    }

    public function takeOut(Request $request, PayRecord $payRecord): JsonResponse
    {
        $this->own($payRecord);
        if ($payRecord->isImmutable()) {
            return $this->fail('This line is already in a batch.');
        }
        app(\App\Services\PayrollService::class)->applyHold($payRecord, 'Taken out of the batch for review', $request->user());

        return $this->ok('Taken out of this batch. Release the hold to put it back.');
    }

    public function release(Request $request, PayRecord $payRecord): JsonResponse
    {
        $this->own($payRecord);
        if ($payRecord->isImmutable()) {
            return $this->fail('This line is already in a batch.');
        }
        app(\App\Services\PayrollService::class)->releaseHold($payRecord, $request->user(), 'Released from Payroll');

        return $this->ok('Hold released.');
    }

    public function deduction(Request $request, CaregiverDeductionApplication $application): JsonResponse
    {
        $v = $request->validate(['decision' => 'required|in:approved,declined,proposed']);
        $r = PayRecord::find($application->pay_record_id);
        if ($r) {
            $this->own($r);
            if ($r->isImmutable()) {
                return $this->fail('This line is already in a batch.');
            }
        }
        $this->desk->decideDeduction($application, $v['decision'], $request->user());

        return $this->ok(['approved' => 'Deduction approved · logged with your name', 'declined' => 'Not deducted this time · balance stays open', 'proposed' => 'Undone'][$v['decision']]);
    }

    public function settle(Request $request, CaregiverDeduction $deduction): JsonResponse
    {
        $this->own($deduction);
        $v = $request->validate(['action' => 'required|in:propose,askback,writeoff,repaid', 'note' => 'nullable|string|max:300']);
        $this->desk->settle($deduction, $v['action'], $request->user(), $v['note'] ?? null);

        return $this->ok(['propose' => 'Deduction will be proposed on their next batch line · waits for your OK', 'askback' => 'Marked as asked back · waiting on repayment', 'writeoff' => 'Written off and recorded as a loss', 'repaid' => 'Marked repaid · logged with your name'][$v['action']]);
    }

    // -------- batches

    public function build(Request $request): JsonResponse
    {
        try {
            $b = $this->desk->build($this->orgId(), $request->user(), $this->desk->weekBuild());
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        }

                // Payroll Relief matches the timesheet by Employee ID — say so before upload.
        $noId = PayRecord::query()->where('batch_id', $b->id)
            ->whereHas('employee', fn ($q) => $q->whereNull('aw_employee_id')->orWhere('aw_employee_id', ''))
            ->distinct()->count('employee_id');
        $warn = $noId ? ' Heads-up: '.$noId.' caregiver'.($noId > 1 ? 's have' : ' has').' no Payroll Relief Employee ID (Pay Setup on the caregiver) — add it before uploading.' : '';

        return $this->ok('Batch B-'.$b->id.' built · '.$b->record_count.' lines · $'.number_format((float) $b->total_gross, 2).'. Download the file and upload it in Payroll Relief.'.$warn, ['batch' => $b->id, 'missing_ids' => $noId]);
    }

    public function file(PayrollBatch $batch)
    {
        $this->own($batch);
        $path = $batch->file_path ? storage_path('app/'.$batch->file_path) : null;
        abort_unless($path && is_file($path), 404);

        return response()->download($path, basename($path), ['Content-Type' => 'text/csv']);
    }

    public function step(Request $request, PayrollBatch $batch): JsonResponse
    {
        $this->own($batch);
        $v = $request->validate(['step' => 'required|in:uploaded,approved']);
        try {
            $this->desk->markStep($batch, $v['step'], $request->user());
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        }

        return $this->ok('Saved.');
    }

    public function undo(Request $request, PayrollBatch $batch): JsonResponse
    {
        $this->own($batch);
        try {
            $this->desk->undo($batch, $request->user());
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        }

        return $this->ok('Batch undone. Its lines are back in this week\'s batch.');
    }

    public function register(Request $request, PayrollBatch $batch): JsonResponse
    {
        $this->own($batch);
        $request->validate(['file' => 'required|file|mimes:csv,txt,xlsx,xls|max:10240']);
        if ($batch->register_imported_at && ! $request->boolean('again')) {
            return $this->fail('The register for this batch was already imported.');
        }
        try {
            $res = $this->desk->importRegister($batch, $request->file('file'), $request->user());
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        }

        return $this->ok(count($res['ok']).' matched · '.count($res['diff']).' paid different · '.count($res['missing']).' missing · '.count($res['extra']).' not in this batch', ['result' => $res]);
    }

    public function stubs(Request $request, PayrollBatch $batch): JsonResponse
    {
        $this->own($batch);
        $request->validate(['files' => 'required|array|max:300', 'files.*' => 'file|mimes:pdf,png,jpg,jpeg|max:10240']);
        $res = $this->desk->importStubs($batch, $request->file('files'), $request->user());

        return $this->ok(count($res['saved']).' stub(s) saved'.($res['unmatched'] ? ' · '.count($res['unmatched']).' file(s) not matched: '.implode(', ', array_slice($res['unmatched'], 0, 5)) : ''), ['result' => $res]);
    }

    public function stub(Request $request, PayRecord $payRecord): JsonResponse
    {
        $this->own($payRecord);
        $request->validate(['file' => 'required|file|mimes:pdf,png,jpg,jpeg|max:10240']);
        $this->desk->saveStub($payRecord, $request->file('file'), $request->user());

        return $this->ok('Pay stub saved to the caregiver chart.');
    }

    // -------- caregivers

    public function email(Request $request, Employee $employee): JsonResponse
    {
        $this->own($employee);
        $v = $request->validate([
            'ids' => 'required|array|min:1', 'ids.*' => 'integer',
            'to' => 'required|email', 'subject' => 'required|string|max:150', 'body' => 'required|string|max:5000',
        ]);
        try {
            $n = $this->desk->emailStubs($employee, $v['ids'], $v['to'], $v['subject'], $v['body'], $request->user());
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        }

        return $this->ok($n.' stub(s) emailed to '.$v['to'].'.');
    }

    public function setupStep(Request $request, Employee $employee): JsonResponse
    {
        $this->own($employee);
        $v = $request->validate(['step' => 'required|in:employee,w4,dd', 'on' => 'required|boolean']);
        $this->desk->setupStep($employee, $v['step'], (bool) $v['on'], $request->user());

        return $this->ok('Saved.');
    }

    public function setupDone(Request $request, Employee $employee): JsonResponse
    {
        $this->own($employee);
        try {
            $this->desk->setupDone($employee, $request->user());
        } catch (\InvalidArgumentException $e) {
            return $this->fail($e->getMessage());
        }

        return $this->ok($employee->name.' is set up in Payroll Relief. Their pay is no longer held for setup.');
    }

    public function setupAgent(Request $request, Employee $employee): JsonResponse
    {
        $this->own($employee);
        $this->desk->setupAgent($employee, $request->user());

        return $this->ok('Setup task created for the payroll agent. It checks off each step when done.');
    }
}