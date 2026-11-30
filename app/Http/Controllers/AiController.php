<?php

namespace App\Http\Controllers;

use App\Exceptions\Ai\ClaudeException;
use App\Models\AgentActivity;
use App\Models\Client;
use App\Models\Employee;
use App\Services\Ai\CaseSummaryService;
use App\Services\Ai\DocumentRecognitionService;
use App\Services\Ai\IdDocumentExtractionService;
use App\Services\DocumentStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoints for the Claude-powered (LLM) automations used by the Client and
 * Caregiver modules: scan-ID auto-fill, document/form recognition, and the AI
 * case-summary assistant. Every endpoint returns JSON and degrades gracefully
 * when the API key is missing or Claude errors/refuses.
 */
class AiController extends Controller
{
    public function __construct(
        protected IdDocumentExtractionService $idExtraction,
        protected DocumentRecognitionService $documentRecognition,
        protected CaseSummaryService $caseSummary,
        protected DocumentStorageService $documentStorage,
    ) {}

    /** Scan an ID image and return identity fields for staff to confirm before saving. */
    public function scanId(Request $request): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:10240'],
            'client_id' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
            'documentable_type' => ['nullable', 'in:Client,Employee'],
            'documentable_id' => ['nullable', 'integer'],
        ]);

        if (! $this->idExtraction->isAvailable()) {
            return $this->unavailable();
        }

        return $this->guard(function () use ($request) {
            $file = $request->file('image');
            $result = $this->idExtraction->extractFromUpload($file);
            AgentActivity::record('document', 'Scanned ID', AgentActivity::STATUS_SUCCESS, ['minutes_saved' => 3]);

            $filed = $this->fileScanIdOntoChart($request, $file);
            if ($filed !== null) {
                $result['filed_document_id'] = $filed['document_id'];
                $result['photo_path'] = $filed['photo_path'];
                $result['photo_updated'] = $filed['photo_path'] !== null;
            }

            return response()->json(['ok' => true, 'result' => $result]);
        });
    }

    /**
     * When a chart id is supplied, file the scan as ID and set the profile photo.
     *
     * @return array{document_id:int, photo_path:?string}|null
     */
    protected function fileScanIdOntoChart(Request $request, $file): ?array
    {
        $type = $request->input('documentable_type');
        $id = $request->integer('documentable_id') ?: null;

        if ($request->filled('client_id')) {
            $type = 'Client';
            $id = $request->integer('client_id');
        } elseif ($request->filled('employee_id')) {
            $type = 'Employee';
            $id = $request->integer('employee_id');
        }

        if (! $type || ! $id) {
            return null;
        }

        $documentable = $this->documentStorage->resolveDocumentable($type, $id);
        $this->documentStorage->assertCanAttachTo($request->user(), $documentable);

        $fullName = trim(($documentable->first_name ?? '').' '.($documentable->last_name ?? '')) ?: 'Chart';
        [$document, $photoPath] = $this->documentStorage->storeIdScan(
            $file,
            $documentable,
            'Front ID — '.$fullName,
            asProfilePhoto: true,
        );

        return [
            'document_id' => (int) $document->id,
            'photo_path' => $photoPath,
        ];
    }

    /** Classify + extract from a scanned/uploaded document; returns a suggestion to approve. */
    public function recognizeDocument(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required_without:text', 'file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:20480'],
            'text' => ['required_without:file', 'nullable', 'string', 'max:50000'],
        ]);

        if (! $this->documentRecognition->isAvailable()) {
            return $this->unavailable();
        }

        return $this->guard(function () use ($request) {
            $result = $request->filled('text')
                ? $this->documentRecognition->analyzeText($request->string('text'))
                : $this->documentRecognition->analyzeUpload($request->file('file'));

            AgentActivity::record('document', 'Classified document', AgentActivity::STATUS_SUCCESS, ['minutes_saved' => 3]);

            return response()->json(['ok' => true, 'result' => $result]);
        });
    }

    /** AI summary of a client case for the assistant panel / daily brief. */
    public function clientSummary($id): JsonResponse
    {
        $client = Client::withoutGlobalScopes()
            ->with(['statusRecord', 'coverageType', 'careDetails', 'statusHistories'])
            ->findOrFail($id);
        $this->authorize('view', $client);

        if (! $this->caseSummary->isAvailable()) {
            return $this->unavailable();
        }

        return $this->guard(function () use ($client) {
            $result = $this->caseSummary->summarizeClient($client);
            AgentActivity::record('intake', 'Client case summary', AgentActivity::STATUS_SUCCESS, ['minutes_saved' => 5, 'subject' => $client]);

            return response()->json(['ok' => true, 'result' => $result]);
        });
    }

    /** AI summary of a caregiver case. */
    public function caregiverSummary($id): JsonResponse
    {
        $caregiver = Employee::withoutGlobalScopes()->with('clients.careDetails')->findOrFail($id);

        if (! $this->caseSummary->isAvailable()) {
            return $this->unavailable();
        }

        return $this->guard(function () use ($caregiver) {
            $result = $this->caseSummary->summarizeCaregiver($caregiver);
            AgentActivity::record('intake', 'Caregiver case summary', AgentActivity::STATUS_SUCCESS, ['minutes_saved' => 5, 'subject' => $caregiver]);

            return response()->json(['ok' => true, 'result' => $result]);
        });
    }

    /** Run a closure, translating ClaudeException into a clean JSON error. */
    protected function guard(\Closure $fn): JsonResponse
    {
        try {
            return $fn();
        } catch (ClaudeException $e) {
            $status = match ($e->kind) {
                ClaudeException::RATE_LIMITED => 429,
                ClaudeException::AUTH, ClaudeException::NOT_CONFIGURED => 503,
                default => 502,
            };

            return response()->json([
                'ok' => false,
                'error' => $e->getMessage(),
                'kind' => $e->kind,
                'retryable' => $e->isRetryable(),
            ], $status);
        }
    }

    protected function unavailable(): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'error' => 'AI features are not configured. Add ANTHROPIC_API_KEY to enable scan/summary.',
            'kind' => ClaudeException::NOT_CONFIGURED,
            'retryable' => false,
        ], 503);
    }
}
