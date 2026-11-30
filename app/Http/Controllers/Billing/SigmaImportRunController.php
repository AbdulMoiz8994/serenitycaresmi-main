<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessSigmaImportRunJob;
use App\Models\BillingClaimAudit;
use App\Models\SigmaImportRun;
use App\Services\SigmaBulkImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SigmaImportRunController extends Controller
{
    public function __construct(protected SigmaBulkImportService $import) {}

    public function start(Request $request): JsonResponse
    {
        $this->authorize('import', BillingClaimAudit::class);

        $request->validate([
            'file' => ['required_without:report', 'nullable', 'file', 'max:20480', 'mimes:csv,txt,xlsx,xls'],
            'report' => ['required_without:file', 'nullable', 'file', 'max:20480', 'mimes:csv,txt,xlsx,xls'],
        ]);

        $upload = $request->file('file') ?: $request->file('report');
        $user = $request->user();
        $orgId = $user?->isSuperAdmin() ? ($user->organization_id ?: null) : $user?->organization_id;

        try {
            $run = $this->import->createRunFromUpload($upload, $orgId ? (int) $orgId : null, $user?->id);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'Could not read that file: '.$e->getMessage()], 422);
        }

        ProcessSigmaImportRunJob::dispatch($run->id);

        // Local/sync queue: job may finish before the response returns.
        $run = $run->fresh();

        return response()->json([
            'ok' => true,
            'run_id' => $run->id,
            'progress' => $run->progressPayload(),
            'progress_url' => route('billing-board.sigma-import.progress', $run),
            'stop_url' => route('billing-board.sigma-import.stop', $run),
        ]);
    }

    public function progress(Request $request, SigmaImportRun $run): JsonResponse
    {
        $this->authorize('import', BillingClaimAudit::class);
        $this->assertCanAccessRun($request, $run);

        return response()->json([
            'ok' => true,
            'progress' => $run->fresh()->progressPayload(),
        ]);
    }

    public function stop(Request $request, SigmaImportRun $run): JsonResponse
    {
        $this->authorize('import', BillingClaimAudit::class);
        $this->assertCanAccessRun($request, $run);

        $force = $request->boolean('force') || (bool) $run->cancel_requested_at;
        $run = $this->import->requestCancelRun($run, $force);

        return response()->json([
            'ok' => true,
            'forced' => $force,
            'progress' => $run->progressPayload(),
        ]);
    }

    protected function assertCanAccessRun(Request $request, SigmaImportRun $run): void
    {
        $user = $request->user();
        if ($user?->isSuperAdmin()) {
            return;
        }
        if ($run->organization_id && (int) $run->organization_id !== (int) $user?->organization_id) {
            abort(404);
        }
    }
}
