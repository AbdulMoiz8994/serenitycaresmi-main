<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Payroll\ImportPayrollFileRequest;
use App\Http\Requests\Payroll\ImportPayrollPaymentsRequest;
use App\Http\Requests\Payroll\ImportPayrollStubLibraryRequest;
use App\Http\Requests\Payroll\ImportPayrollStubRequest;
use App\Http\Requests\Payroll\ImportPayrollStubsRequest;
use App\Models\PayRecord;
use App\Services\Payroll\PayrollDeskService;
use App\Services\Payroll\PayrollImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;

/**
 * Staff/integration API for historical payroll import.
 * CSV / JSON payments and pay-stub PDF uploads → PayRecord.
 */
class PayrollImportController extends Controller
{
    public function __construct(
        protected PayrollImportService $import,
        protected PayrollDeskService $desk,
    ) {}

    protected function orgId(): ?int
    {
        $u = request()->user();

        return $u->isSuperAdmin() ? null : $u->organization_id;
    }

    /** POST /api/payroll/import — JSON payments body. */
    public function store(ImportPayrollPaymentsRequest $request): JsonResponse
    {
        $this->authorize('import', PayRecord::class);
        $preview = $request->boolean('preview');

        try {
            $res = $this->import->importFromApiPayments(
                $request->validated('payments'),
                $this->orgId(),
                $request->user(),
                $preview
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->resultResponse($res, $preview);
    }

    /** POST /api/payroll/import/file — multipart CSV/Excel (paystubs or legacy). */
    public function storeFile(ImportPayrollFileRequest $request): JsonResponse
    {
        $this->authorize('import', PayRecord::class);
        $preview = $request->boolean('preview');

        try {
            $res = $this->import->importFromUploadedFile(
                $request->file('file'),
                $this->orgId(),
                $request->user(),
                $preview
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return $this->resultResponse($res, $preview);
    }

    /**
     * POST /api/payroll/import/stub — attach one PDF/image to a pay record
     * identified by paycheck_id or pay_record_id.
     */
    public function storeStub(ImportPayrollStubRequest $request): JsonResponse
    {
        $this->authorize('import', PayRecord::class);

        $record = $this->findExternalRecord(
            $request->input('pay_record_id'),
            $request->input('paycheck_id')
        );

        if (! $record) {
            return response()->json(['message' => 'Pay record not found for the given paycheck_id / pay_record_id.'], 404);
        }

        $this->desk->saveStub($record, $request->file('file'), $request->user());
        $record->refresh();

        return response()->json([
            'ok' => true,
            'attached' => 1,
            'pay_record_id' => $record->id,
            'paycheck_id' => $record->external_paycheck_id,
            'stub_path' => $record->stub_path,
            'message' => 'Pay stub attached.',
        ]);
    }

    /**
     * POST /api/payroll/import/stubs — attach many PDFs.
     *
     * Modes:
     * 1) files[] + paycheck_ids[] (same order) → attach by paycheck id
     * 2) files[] + pay_record_ids[] (same order) → attach by Valora pay record id
     * 3) files[] only → match by caregiver name + month in the filename
     */
    public function storeStubs(ImportPayrollStubsRequest $request): JsonResponse
    {
        $this->authorize('import', PayRecord::class);

        /** @var list<UploadedFile> $files */
        $files = array_values($request->file('files') ?: []);

        if ($request->has('paycheck_ids') || $request->has('pay_record_ids')) {
            return $this->attachMappedStubs(
                $files,
                $request->input('paycheck_ids'),
                $request->input('pay_record_ids'),
                $request->user()
            );
        }

        $res = $this->desk->importHistoryStubs($files, $this->orgId(), $request->user());

        return response()->json([
            'ok' => count($res['saved']) > 0 || count($res['unmatched']) === 0,
            'mode' => 'filename',
            'attached' => count($res['saved']),
            'saved' => $res['saved'],
            'unmatched' => $res['unmatched'],
            'message' => count($res['saved']).' stub(s) attached'
                .($res['unmatched'] ? ', '.count($res['unmatched']).' not matched.' : '.'),
        ]);
    }

    /**
     * POST /api/payroll/import/stub-library — store PDF(s) under payroll-imports/paystubs
     * for later resolution via CSV/JSON pdf_path.
     *
     * Single:  file + relative_path
     * Multiple: files[] + relative_paths[]
     */
    public function storeStubLibrary(ImportPayrollStubLibraryRequest $request): JsonResponse
    {
        $this->authorize('import', PayRecord::class);

        $items = [];
        if ($request->hasFile('file')) {
            $items[] = [
                'file' => $request->file('file'),
                'relative_path' => (string) $request->input('relative_path'),
            ];
        } else {
            $files = array_values($request->file('files') ?: []);
            $paths = array_values($request->input('relative_paths', []));
            foreach ($files as $i => $file) {
                $items[] = [
                    'file' => $file,
                    'relative_path' => (string) ($paths[$i] ?? ''),
                ];
            }
        }

        $stored = [];
        $failed = [];

        foreach ($items as $item) {
            /** @var UploadedFile $file */
            $file = $item['file'];
            $relative = $this->normalizeLibraryRelativePath($item['relative_path']);
            if ($relative === null) {
                $failed[] = [
                    'original_name' => $file->getClientOriginalName(),
                    'relative_path' => $item['relative_path'],
                    'error' => 'relative_path is invalid.',
                ];

                continue;
            }

            $dest = $this->libraryDestination($relative);
            $dir = dirname($dest);
            if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
                $failed[] = [
                    'original_name' => $file->getClientOriginalName(),
                    'relative_path' => $relative,
                    'error' => 'Could not create stub library directory.',
                ];

                continue;
            }

            $source = $file->getRealPath() ?: $file->getPathname();
            if ($source === '' || ! is_file($source) || ! @copy($source, $dest)) {
                $failed[] = [
                    'original_name' => $file->getClientOriginalName(),
                    'relative_path' => $relative,
                    'error' => 'Could not store the uploaded stub.',
                ];

                continue;
            }

            $csvPath = 'data\\paystubs\\'.str_replace('/', '\\', $relative);
            $stored[] = [
                'original_name' => $file->getClientOriginalName(),
                'relative_path' => $relative,
                'csv_pdf_path' => $csvPath,
                'stored' => true,
            ];
        }

        return response()->json([
            'ok' => $stored !== [] && $failed === [],
            'stored_count' => count($stored),
            'failed_count' => count($failed),
            'stored' => $stored,
            'failed' => $failed,
            'message' => count($stored).' stub file(s) stored in import library'
                .(count($failed) ? ', '.count($failed).' failed.' : '.'),
        ], $stored === [] ? 422 : 200);
    }

    /**
     * @param  list<UploadedFile>  $files
     * @param  list<string|null>|null  $paycheckIds
     * @param  list<int|null>|null  $payRecordIds
     */
    protected function attachMappedStubs(array $files, ?array $paycheckIds, ?array $payRecordIds, $user): JsonResponse
    {
        $saved = [];
        $unmatched = [];
        $usePaycheck = is_array($paycheckIds);

        foreach ($files as $i => $file) {
            $record = $usePaycheck
                ? $this->findExternalRecord(null, $paycheckIds[$i] ?? null)
                : $this->findExternalRecord($payRecordIds[$i] ?? null, null);

            $label = $file->getClientOriginalName();
            if (! $record) {
                $key = $usePaycheck ? 'paycheck_id' : 'pay_record_id';
                $val = $usePaycheck ? ($paycheckIds[$i] ?? '') : ($payRecordIds[$i] ?? '');
                $unmatched[] = $label.' — no pay record for '.$key.' '.$val;

                continue;
            }

            $this->desk->saveStub($record, $file, $user);
            $saved[] = [
                'original_name' => $label,
                'pay_record_id' => $record->id,
                'paycheck_id' => $record->external_paycheck_id,
                'stub_path' => $record->fresh()->stub_path,
                'label' => ($record->employee?->name ?? 'Caregiver').' · '.$record->period,
            ];
        }

        return response()->json([
            'ok' => $saved !== [] || $unmatched === [],
            'mode' => $usePaycheck ? 'paycheck_id' : 'pay_record_id',
            'attached' => count($saved),
            'saved' => $saved,
            'unmatched' => $unmatched,
            'message' => count($saved).' stub(s) attached'
                .($unmatched ? ', '.count($unmatched).' not matched.' : '.'),
        ]);
    }

    protected function findExternalRecord(mixed $payRecordId, mixed $paycheckId): ?PayRecord
    {
        $org = $this->orgId();
        $q = PayRecord::query()
            ->with('employee')
            ->when($org, fn ($query) => $query->where('organization_id', $org))
            ->where('record_type', PayRecord::RECORD_EXTERNAL);

        if ($payRecordId !== null && $payRecordId !== '') {
            return $q->where('id', (int) $payRecordId)->first();
        }

        if ($paycheckId !== null && trim((string) $paycheckId) !== '') {
            return $q->where('external_paycheck_id', trim((string) $paycheckId))->first();
        }

        return null;
    }

    protected function normalizeLibraryRelativePath(string $relative): ?string
    {
        $relative = str_replace('\\', '/', trim($relative));
        $relative = ltrim($relative, '/');
        if (str_starts_with(strtolower($relative), 'data/paystubs/')) {
            $relative = substr($relative, strlen('data/paystubs/'));
        }

        if ($relative === '' || str_contains($relative, '..')) {
            return null;
        }

        return $relative;
    }

    protected function libraryDestination(string $relative): string
    {
        $root = rtrim((string) config('payroll.paystubs_import_root', storage_path('app/payroll-imports/paystubs')), DIRECTORY_SEPARATOR.'\\/');

        return $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative);
    }

    /**
     * @param  array{added:int,skipped:int,problems:list<string>,after_start:int,total:float,rows:int,multi_month:int,format:string}  $res
     */
    protected function resultResponse(array $res, bool $preview): JsonResponse
    {
        return response()->json([
            'preview' => $preview,
            'format' => $res['format'],
            'added' => $res['added'],
            'skipped' => $res['skipped'],
            'problems' => $res['problems'],
            'multi_month' => $res['multi_month'] ?? 0,
            'after_start' => $res['after_start'] ?? 0,
            'total' => $res['total'],
            'rows' => $res['rows'],
            'message' => $preview
                ? 'Preview only — nothing saved. Unmatched caregivers are listed in problems.'
                : ($res['added'].' payment(s) imported, '.$res['skipped'].' skipped, '.count($res['problems']).' problem(s).'),
        ]);
    }
}
