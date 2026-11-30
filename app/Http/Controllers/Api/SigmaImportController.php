<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\ImportSigmaFileRequest;
use App\Http\Requests\Billing\ImportSigmaLinesRequest;
use App\Http\Requests\Billing\ImportSigmaStatementRequest;
use App\Models\BillingClaimAudit;
use App\Models\SigmaStatement;
use App\Services\Billing\SigmaStatementService;
use App\Services\SigmaBulkImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Staff / agent API for Sigma (DHS) remittance import.
 *
 * Wednesday workflow:
 *   1. Download Checks/EFT CSV from Sigma → POST /import (posts payments)
 *   2. Download related PDF remittance advice → POST /statement (stores PDF)
 * Unmatched lines appear on Billing & Claims → Payments → Couldn't match.
 */
class SigmaImportController extends Controller
{
    public function __construct(
        protected SigmaBulkImportService $import,
        protected SigmaStatementService $statements,
    ) {}

    protected function orgId(): ?int
    {
        $u = request()->user();

        return $u->isSuperAdmin() ? null : $u->organization_id;
    }

    /** POST /api/billing/sigma/import — multipart CSV/Excel (+ optional PDF statement). */
    public function storeFile(ImportSigmaFileRequest $request): JsonResponse
    {
        $this->authorize('import', BillingClaimAudit::class);

        try {
            $summary = $this->import->import($request->file('file'), $this->orgId(), 'sigma');
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Could not read that file: '.$e->getMessage(),
            ], 422);
        }

        if (($summary['mode'] ?? null) === 'unsupported') {
            return response()->json([
                'ok' => false,
                ...$summary,
            ], 422);
        }

        $statement = null;
        if ($request->hasFile('statement')) {
            $hint = $this->referenceHintFromSummary($summary);
            $statement = $this->statements->store(
                $request->file('statement'),
                $this->orgId(),
                $request->user(),
                [
                    'document_id' => $request->input('document_id') ?: ($hint['document_id'] ?? null),
                    'check_eft_no' => $request->input('check_eft_no') ?: ($hint['check_eft_no'] ?? null),
                    'check_eft_date' => $request->input('check_eft_date') ?: ($hint['check_eft_date'] ?? null),
                    'check_eft_amount' => $request->input('check_eft_amount') ?: ($hint['check_eft_amount'] ?? null),
                    'source' => 'import',
                ]
            );
        }

        return response()->json([
            'ok' => true,
            'source' => 'sigma',
            'statement' => $statement ? $this->statementPayload($statement) : null,
            ...$summary,
        ]);
    }

    /** POST /api/billing/sigma/import/lines — JSON remittance lines (agent-parsed). */
    public function storeLines(ImportSigmaLinesRequest $request): JsonResponse
    {
        $this->authorize('import', BillingClaimAudit::class);

        $rows = array_map(
            fn (array $row) => $this->import->normalizeRow($row),
            $request->validated('lines')
        );

        try {
            $summary = $this->import->importRows($rows, $this->orgId(), 'api', 'sigma');
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => 'Could not import those lines: '.$e->getMessage(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'source' => 'sigma',
            ...$summary,
        ]);
    }

    /**
     * POST /api/billing/sigma/statement — upload the PDF remittance advice only.
     *
     * Does not post payments. Use after (or with) CSV import so staff can open
     * the EFT approval statement when reconciling deposits.
     */
    public function storeStatement(ImportSigmaStatementRequest $request): JsonResponse
    {
        $this->authorize('import', BillingClaimAudit::class);

        $statement = $this->statements->store(
            $request->file('file'),
            $this->orgId(),
            $request->user(),
            [
                'document_id' => $request->input('document_id'),
                'check_eft_no' => $request->input('check_eft_no'),
                'check_eft_date' => $request->input('check_eft_date'),
                'check_eft_amount' => $request->input('check_eft_amount'),
                'source' => 'api',
            ]
        );

        return response()->json([
            'ok' => true,
            'message' => 'Sigma remittance PDF stored. Payments are not posted from the PDF — upload the CSV/lines for that.',
            'statement' => $this->statementPayload($statement),
        ], 201);
    }

    /** GET /api/billing/sigma/statements — list stored PDFs for the org. */
    public function indexStatements(Request $request): JsonResponse
    {
        $this->authorize('import', BillingClaimAudit::class);

        $page = $this->statements->listForOrg($this->orgId(), min(100, max(1, (int) $request->integer('per_page', 25))));

        return response()->json([
            'ok' => true,
            'data' => collect($page->items())->map(fn (SigmaStatement $s) => $this->statementPayload($s))->values(),
            'meta' => [
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                'last_page' => $page->lastPage(),
            ],
        ]);
    }

    /** GET /api/billing/sigma/statements/{id}/download — download a stored PDF. */
    public function downloadStatement(SigmaStatement $statement): StreamedResponse|JsonResponse
    {
        $this->authorize('import', BillingClaimAudit::class);

        $orgId = $this->orgId();
        if ($orgId && (int) $statement->organization_id !== (int) $orgId) {
            return response()->json(['ok' => false, 'message' => 'Statement not found.'], 404);
        }

        if (! $statement->existsOnDisk()) {
            return response()->json(['ok' => false, 'message' => 'PDF file is missing on disk.'], 404);
        }

        return Storage::disk($statement->disk)->download(
            $statement->path,
            $statement->original_name,
            ['Content-Type' => $statement->mime ?: 'application/pdf']
        );
    }

    protected function statementPayload(SigmaStatement $s): array
    {
        return [
            'id' => $s->id,
            'document_id' => $s->document_id,
            'check_eft_no' => $s->check_eft_no,
            'check_eft_date' => optional($s->check_eft_date)->toDateString(),
            'check_eft_amount' => $s->check_eft_amount,
            'original_name' => $s->original_name,
            'path' => $s->path,
            'size' => $s->size,
            'source' => $s->source,
            'download_url' => url('/api/billing/sigma/statements/'.$s->id.'/download'),
            'created_at' => optional($s->created_at)->toIso8601String(),
        ];
    }

    /**
     * Best-effort EFT metadata from the rows that were just imported
     * (first non-empty reference / paid_on; amount summed for that reference).
     *
     * @return array{document_id?: ?string, check_eft_no?: ?string, check_eft_date?: ?string, check_eft_amount?: ?float}
     */
    protected function referenceHintFromSummary(array $summary): array
    {
        // importRows does not return raw rows; callers may pass document_id explicitly.
        // Keep hook for future enrichment without breaking the response shape.
        return [
            'document_id' => $summary['document_id'] ?? null,
            'check_eft_no' => $summary['check_eft_no'] ?? null,
            'check_eft_date' => $summary['check_eft_date'] ?? null,
            'check_eft_amount' => $summary['check_eft_amount'] ?? null,
        ];
    }
}
