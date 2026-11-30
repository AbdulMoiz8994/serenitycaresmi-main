<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Employee;
use App\Models\PayRecord;
use App\Services\Payroll\PayrollDeskService;
use App\Services\Payroll\PayrollImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Past payroll (data migration). Payments made before Valora — imported from a
 * sheet (legacy or paystubs.csv) or added one at a time — are stored as Paid so
 * the caregiver's history is complete and a second payment for the same month is
 * flagged on the payroll desk. They never go into a batch.
 */
class PayrollHistoryController extends Controller
{
    public function __construct(
        protected PayrollDeskService $desk,
        protected PayrollImportService $import,
    ) {}

    protected function orgId(): ?int
    {
        $u = auth()->user();

        return $u->isSuperAdmin() ? null : $u->organization_id;
    }

    protected function historyReasons(): array
    {
        return [
            PayrollImportService::HISTORY_IMPORTED,
            PayrollImportService::HISTORY_MANUAL,
            PayrollImportService::HISTORY_PAYSTUBS,
            PayrollImportService::HISTORY_API,
        ];
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', PayRecord::class);
        $org = $this->orgId();

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'cg' => $request->query('cg') !== null && $request->query('cg') !== '' ? (int) $request->query('cg') : null,
            'month' => trim((string) $request->query('month', '')),
            'how' => trim((string) $request->query('how', '')),
            'stub' => trim((string) $request->query('stub', '')),
            'per_page' => (int) $request->query('per_page', 20),
        ];
        if (! in_array($filters['per_page'], [10, 20, 50, 100], true)) {
            $filters['per_page'] = 20;
        }
        if ($filters['month'] !== '' && ! preg_match('/^\d{4}-\d{2}$/', $filters['month'])) {
            $filters['month'] = '';
        }
        $howMap = [
            'paystubs' => PayrollImportService::HISTORY_PAYSTUBS,
            'imported' => PayrollImportService::HISTORY_IMPORTED,
            'api' => PayrollImportService::HISTORY_API,
            'manual' => PayrollImportService::HISTORY_MANUAL,
        ];
        if ($filters['how'] !== '' && ! isset($howMap[$filters['how']])) {
            $filters['how'] = '';
        }
        if (! in_array($filters['stub'], ['', 'with', 'missing'], true)) {
            $filters['stub'] = '';
        }

        // Past payroll = external / non-batch migration rows. Prefer known history
        // reasons, but also include paycheck-id imports so a DB restore still shows
        // even if adjustment_reason text drifted between environments.
        $base = PayRecord::query()
            ->when($org, fn ($q) => $q->where('organization_id', $org))
            ->where('record_type', PayRecord::RECORD_EXTERNAL)
            ->where(function ($q) {
                $q->whereIn('adjustment_reason', $this->historyReasons())
                    ->orWhereNotNull('external_paycheck_id')
                    ->orWhere(function ($q2) {
                        $q2->whereNull('batch_id')
                            ->where('status', PayRecord::STATUS_PAID)
                            ->where(function ($q3) {
                                $q3->where('adjustment_reason', 'like', 'Imported:%')
                                    ->orWhere('adjustment_reason', 'like', 'Added by hand:%');
                            });
                    });
            });

        $missingStubCount = (clone $base)->whereNull('stub_path')->count();

        $filtered = (clone $base)
            ->when($filters['cg'], fn ($q, $cg) => $q->where('employee_id', $cg))
            ->when($filters['month'] !== '', fn ($q) => $q->where('period_key', $filters['month']))
            ->when($filters['how'] !== '', fn ($q) => $q->where('adjustment_reason', $howMap[$filters['how']]))
            ->when($filters['stub'] === 'with', fn ($q) => $q->whereNotNull('stub_path'))
            ->when($filters['stub'] === 'missing', fn ($q) => $q->whereNull('stub_path'))
            ->when($filters['q'] !== '', function ($q) use ($filters) {
                $term = '%'.$filters['q'].'%';
                $q->where(function ($inner) use ($term, $filters) {
                    $inner->where('external_paycheck_id', 'like', $term)
                        ->orWhere('check_number', 'like', $term)
                        ->orWhere('period', 'like', $term)
                        ->orWhereHas('employee', function ($eq) use ($term, $filters) {
                            $eq->where('first_name', 'like', $term)
                                ->orWhere('last_name', 'like', $term)
                                ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", [$term])
                                ->orWhereRaw("CONCAT(last_name, ', ', first_name) like ?", [$term]);
                            if (ctype_digit($filters['q'])) {
                                $eq->orWhere('aw_employee_id', $filters['q'])
                                    ->orWhere('id', (int) $filters['q']);
                            }
                        });
                });
            });

        $filteredTotal = (clone $filtered)->count();
        $filteredGross = (float) (clone $filtered)->sum('gross');

        $records = (clone $filtered)->with(['employee', 'client'])
            ->orderByDesc('period_key')->orderByDesc('id')
            ->paginate($filters['per_page'])
            ->withQueryString();

        $months = (clone $base)->select('period_key')
            ->whereNotNull('period_key')
            ->distinct()
            ->orderByDesc('period_key')
            ->pluck('period_key');

        return view('pages.payroll.history', [
            'title' => 'Past payroll',
            'records' => $records,
            'filters' => $filters,
            'months' => $months,
            'filteredTotal' => $filteredTotal,
            'filteredGross' => $filteredGross,
            'missingStubCount' => $missingStubCount,
            'caregivers' => Employee::query()->when($org, fn ($q) => $q->where('organization_id', $org))
                ->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name']),
            'clients' => Client::withoutGlobalScopes()->when($org, fn ($q) => $q->where('organization_id', $org))
                ->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name']),
            'start' => app(\App\Services\GlobalSettingsService::class)->valoraStartMonth(),
            'result' => session('history_result'),
        ]);
    }

    public function import(Request $request)
    {
        $this->authorize('viewAny', PayRecord::class);
        $request->validate(['file' => 'required|file|mimes:csv,txt,xlsx,xls|max:20480']);
        $preview = $request->boolean('preview');
        try {
            $res = $this->import->importFromUploadedFile($request->file('file'), $this->orgId(), $request->user(), $preview);
        } catch (\InvalidArgumentException $e) {
            return back()->with('warning', $e->getMessage());
        }
        $res['preview'] = $preview;

        $multi = ! empty($res['multi_month']) ? ', '.$res['multi_month'].' multi-month period(s) flagged for review' : '';
        $msg = $preview
            ? 'Preview only, nothing saved: '.$res['added'].' would be added ($'.number_format($res['total'], 2).'), '.$res['skipped'].' already on file, '.count($res['problems']).' need a look'.$multi.'. Unmatched caregivers stay in the problems list — import only confidently matched rows.'
            : $res['added'].' past payments added ($'.number_format($res['total'], 2).'), '.$res['skipped'].' already on file, '.count($res['problems']).' need a look'.$multi.'.';

        return back()->with('history_result', $res)->with($preview ? 'status' : 'success', $msg);
    }

    /** Alpine: upload + parse sheet into a short-lived cache token. */
    public function stageImport(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PayRecord::class);
        $request->validate(['file' => 'required|file|mimes:csv,txt,xlsx,xls|max:20480']);
        try {
            $staged = $this->import->stageUploadedFile($request->file('file'), $this->orgId(), $request->user());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'ok' => true,
            'token' => $staged['token'],
            'format' => $staged['format'],
            'filename' => $staged['filename'],
            'sheet_row_count' => $staged['sheet_row_count'],
            'payment_count' => $staged['payment_count'],
            'early_problem_count' => $staged['early_problem_count'],
            'early_problems' => $staged['early_problems'],
            'message' => 'Ready: '.$staged['sheet_row_count'].' row(s) as '.$staged['format'].' — matching in batches…',
        ]);
    }

    /** Alpine: process one chunk of a staged preview/import. */
    public function processImportChunk(Request $request): JsonResponse
    {
        $this->authorize('viewAny', PayRecord::class);
        $data = $request->validate([
            'token' => 'required|string|uuid',
            'offset' => 'required|integer|min:0',
            'limit' => 'nullable|integer|min:1|max:200',
            'preview' => 'nullable|boolean',
        ]);
        $preview = $request->boolean('preview', true);
        try {
            $chunk = $this->import->processStagedChunk(
                $data['token'],
                (int) $data['offset'],
                (int) ($data['limit'] ?? 100),
                $request->user(),
                $preview,
                $this->orgId()
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true] + $chunk);
    }

    public function store(Request $request)
    {
        $this->authorize('viewAny', PayRecord::class);
        $d = $request->validate([
            'employee_id' => 'required|integer|exists:employees,id',
            'client_id' => 'nullable|integer|exists:clients,id',
            'month' => 'required|date_format:Y-m',
            'hours' => 'nullable|numeric|min:-744|max:744',
            'gross' => 'required|numeric|min:-100000|max:100000',
            'net' => 'nullable|numeric|min:-100000|max:100000',
            'paid_date' => 'nullable|date',
            'check' => 'nullable|string|max:40',
            'note' => 'nullable|string|max:300',
        ]);
        $out = $this->import->addPastPayment($d, PayrollImportService::HISTORY_MANUAL, $request->user());

        return back()->with($out['ok'] ? 'success' : 'warning', $out['ok']
            ? 'Past payment saved as Paid. It shows in the caregiver\'s pay history and flags any second payment for that month.'
            : 'Not saved: '.$out['why'].'.');
    }

    public function stub(Request $request, PayRecord $payRecord)
    {
        $this->authorize('viewAny', PayRecord::class);
        $org = $this->orgId();
        abort_if($org && (int) $payRecord->organization_id !== (int) $org, 404);
        $request->validate(['file' => 'required|file|mimes:pdf,png,jpg,jpeg|max:10240']);
        $this->desk->saveStub($payRecord, $request->file('file'), $request->user());

        return back()->with('success', 'Pay stub attached. It shows on the caregiver\'s chart.');
    }

    public function stubs(Request $request)
    {
        $this->authorize('viewAny', PayRecord::class);
        $request->validate(['files' => 'required|array|max:300', 'files.*' => 'file|mimes:pdf,png,jpg,jpeg|max:10240']);
        $res = $this->desk->importHistoryStubs($request->file('files'), $this->orgId(), $request->user());
        $msg = count($res['saved']).' stub(s) attached'.($res['unmatched'] ? ', '.count($res['unmatched']).' not matched (listed below).' : '.');

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'ok' => count($res['saved']) > 0 || count($res['unmatched']) === 0,
                'saved' => $res['saved'],
                'unmatched' => $res['unmatched'],
                'message' => $msg,
            ]);
        }

        return back()->with('history_result', ['problems' => $res['unmatched']])
            ->with(count($res['saved']) ? 'success' : 'warning', $msg);
    }

    /** Link PDFs already under storage/app/payroll-imports/paystubs to imported rows missing stub_path. */
    public function attachImportedStubs(Request $request)
    {
        $this->authorize('viewAny', PayRecord::class);
        $res = $this->import->attachPendingImportedStubs($this->orgId(), $request->user());
        $msg = $res['attached'].' stub(s) linked from payroll-imports'
            .($res['missing_file'] ? ', '.$res['missing_file'].' file(s) not found' : '')
            .($res['no_path'] ? ', '.$res['no_path'].' row(s) had no saved pdf_path' : '')
            .'.';

        return back()->with($res['attached'] > 0 ? 'success' : 'warning', $msg);
    }

    public function destroy(PayRecord $payRecord)
    {
        $this->authorize('viewAny', PayRecord::class);
        $org = $this->orgId();
        abort_if($org && (int) $payRecord->organization_id !== (int) $org, 404);
        try {
            $this->desk->removePastPayment($payRecord, auth()->user());
        } catch (\InvalidArgumentException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return back()->with('success', 'Past payment removed.');
    }
}
