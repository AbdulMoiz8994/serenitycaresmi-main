<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\DocumentMigrationDocument;
use App\Models\DocumentMigrationRun;
use App\Models\Employee;
use App\Services\ClientDriveSync\ClientDriveSyncService;
use App\Services\DocumentMigration\DocumentMigrationFileMaterializer;
use App\Services\DocumentMigration\DocumentMigrationService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ClientDriveSyncController extends Controller
{
    public function __construct(
        protected ClientDriveSyncService $sync,
        protected DocumentMigrationService $migration,
        protected DocumentMigrationFileMaterializer $materializer,
    ) {}

    public function start(Request $request)
    {
        if (! $this->sync->isAllowed()) {
            return response()->json(['ok' => false, 'message' => 'Drive sync is blocked on this environment.'], 403);
        }

        $this->authorize('viewAny', \App\Models\Client::class);

        $data = $request->validate([
            'client_ids' => 'required|array|min:1|max:200',
            'client_ids.*' => 'integer|exists:clients,id',
            'drive_source' => 'nullable|in:google_api,desktop,local',
            'drive_root' => 'nullable|string|max:500',
            'drive_folder_id' => 'nullable|string|max:128',
            'local_root' => 'nullable|string|max:500',
            'include_caregivers' => 'nullable|boolean',
            'apply_mode' => 'nullable|in:fill_empty,overwrite',
            'force_drive_reindex' => 'nullable|boolean',
            'review_mode' => 'nullable|boolean',
        ]);

        $driveSource = $this->migration->normalizeDriveSource($data['drive_source'] ?? null);
        $driveValue = match ($driveSource) {
            'google_api' => $data['drive_folder_id'] ?? null,
            'local' => $data['local_root'] ?? null,
            default => $data['drive_root'] ?? null,
        };

        try {
            $run = $this->sync->start(
                array_values($data['client_ids']),
                $request->user(),
                $driveSource,
                $driveValue,
                $request->boolean('include_caregivers', true),
                $data['apply_mode'] ?? 'fill_empty',
                $request->boolean('force_drive_reindex'),
                $request->boolean('review_mode')
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 500);
        }

        return response()->json([
            'ok' => true,
            'run_id' => $run->id,
            'queued' => true,
            'progress' => $this->clientSyncProgress($run, $request),
            'progress_url' => route('clients.sync.progress', $run),
        ]);
    }

    /**
     * Resume Sync-from-Drive UI after refresh / re-login.
     * Prefers an in-progress run; otherwise a completed run awaiting overwrite decision or review.
     */
    public function active(Request $request)
    {
        if (! $this->sync->isAllowed()) {
            return response()->json(['ok' => true, 'run' => null]);
        }

        $this->authorize('viewAny', \App\Models\Client::class);

        $userId = (int) $request->user()->id;

        $running = DocumentMigrationRun::query()
            ->where('initiated_by', $userId)
            ->where('status', 'running')
            ->where(function ($q) {
                $q->where('mode', 'client_sync')
                    ->orWhere('summary->client_sync', true)
                    ->orWhere('summary->origin', 'client_sync');
            })
            ->where(function ($q) {
                $q->whereNull('summary->client_sync_abandoned')
                    ->orWhere('summary->client_sync_abandoned', false);
            })
            ->orderByDesc('id')
            ->first();

        if ($running) {
            return response()->json([
                'ok' => true,
                'run' => [
                    'id' => $running->id,
                    'state' => 'running',
                    'progress' => $this->clientSyncProgress($running, $request),
                    'is_actively_running' => $this->migration->isActivelyRunning($running),
                ],
            ]);
        }

        $awaiting = DocumentMigrationRun::query()
            ->where('initiated_by', $userId)
            ->where('status', 'completed')
            ->where(function ($q) {
                $q->where('mode', 'client_sync')
                    ->orWhere('summary->client_sync', true)
                    ->orWhere('summary->origin', 'client_sync');
            })
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->first(function (DocumentMigrationRun $run) {
                if ((bool) data_get($run->summary, 'client_sync_abandoned', false)) {
                    return false;
                }
                if ((string) ($run->progress_stage ?? '') === 'awaiting_review') {
                    return true;
                }

                return (bool) data_get($run->summary, 'field_extract.awaiting_overwrite_decision', false);
            });

        if ($awaiting) {
            $state = ((string) ($awaiting->progress_stage ?? '') === 'awaiting_review')
                ? 'awaiting_review'
                : 'awaiting_decision';

            return response()->json([
                'ok' => true,
                'run' => [
                    'id' => $awaiting->id,
                    'state' => $state,
                    'progress' => $this->clientSyncProgress($awaiting, $request),
                    'is_actively_running' => false,
                ],
            ]);
        }

        return response()->json(['ok' => true, 'run' => null]);
    }

    public function progress(Request $request, int $run)
    {
        if (! $this->sync->isAllowed()) {
            return response()->json(['ok' => false, 'message' => 'Drive sync is blocked on this environment.'], 403);
        }

        $this->authorize('viewAny', \App\Models\Client::class);

        $run = DocumentMigrationRun::query()->findOrFail($run);
        if (! (bool) data_get($run->summary, 'client_sync', false) && $run->mode !== 'client_sync') {
            return response()->json(['ok' => false, 'message' => 'Not a client Drive sync run.'], 404);
        }

        return response()->json([
            'ok' => true,
            'progress' => $this->clientSyncProgress($run, $request),
            'is_actively_running' => $this->migration->isActivelyRunning($run),
        ]);
    }

    /**
     * Stream a discovered Drive/desktop file before import (review pills).
     */
    public function preview(Request $request, int $run, int $document): BinaryFileResponse|\Illuminate\Http\JsonResponse
    {
        if (! $this->sync->isAllowed()) {
            return response()->json(['ok' => false, 'message' => 'Drive sync is blocked on this environment.'], 403);
        }

        $this->authorize('viewAny', \App\Models\Client::class);

        $run = DocumentMigrationRun::query()->findOrFail($run);
        if (! (bool) data_get($run->summary, 'client_sync', false) && $run->mode !== 'client_sync') {
            return response()->json(['ok' => false, 'message' => 'Not a client Drive sync run.'], 404);
        }

        $doc = DocumentMigrationDocument::query()
            ->where('migration_run_id', $run->id)
            ->whereKey($document)
            ->firstOrFail();

        try {
            $absolute = $this->materializer->absolutePath($run, $doc);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'Could not open file: '.$e->getMessage()], 422);
        }

        if (! is_file($absolute)) {
            return response()->json(['ok' => false, 'message' => 'Source file is missing.'], 404);
        }

        $filename = $doc->original_filename ?: basename($absolute);
        $mime = mime_content_type($absolute) ?: 'application/octet-stream';

        return response()->file($absolute, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="'.addslashes($filename).'"',
        ]);
    }

    /**
     * Chart review: import selected docs and continue into field extract / avatar.
     */
    public function confirm(Request $request, int $run)
    {
        if (! $this->sync->isAllowed()) {
            return response()->json(['ok' => false, 'message' => 'Drive sync is blocked on this environment.'], 403);
        }

        $this->authorize('viewAny', \App\Models\Client::class);

        $data = $request->validate([
            'profile_document_id' => 'nullable|integer',
            'demographics_document_ids' => 'nullable|array',
            'demographics_document_ids.*' => 'integer',
            'document_upload_ids' => 'nullable|array',
            'document_upload_ids.*' => 'integer',
            'apply_mode' => 'nullable|in:fill_empty,overwrite',
        ]);

        $run = DocumentMigrationRun::query()->findOrFail($run);
        if (! (bool) data_get($run->summary, 'client_sync', false) && $run->mode !== 'client_sync') {
            return response()->json(['ok' => false, 'message' => 'Not a client Drive sync run.'], 404);
        }

        try {
            $run = $this->sync->confirmReview(
                $run,
                $request->user(),
                isset($data['profile_document_id']) ? (int) $data['profile_document_id'] : null,
                $data['demographics_document_ids'] ?? [],
                $data['document_upload_ids'] ?? [],
                $data['apply_mode'] ?? (string) data_get($run->summary, 'client_sync_apply_mode', 'fill_empty')
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 500);
        }

        return response()->json([
            'ok' => true,
            'message' => 'Importing selected documents…',
            'progress' => $this->clientSyncProgress($run, $request),
            'is_actively_running' => true,
        ]);
    }

    /**
     * Abandon chart review sync completely so staff can start over from scratch.
     */
    public function abandon(Request $request, int $run)
    {
        if (! $this->sync->isAllowed()) {
            return response()->json(['ok' => false, 'message' => 'Drive sync is blocked on this environment.'], 403);
        }

        $this->authorize('viewAny', \App\Models\Client::class);

        $run = DocumentMigrationRun::query()->findOrFail($run);
        if (! (bool) data_get($run->summary, 'client_sync', false) && $run->mode !== 'client_sync') {
            return response()->json(['ok' => false, 'message' => 'Not a client Drive sync run.'], 404);
        }

        try {
            $run = $this->sync->abandonReview($run, $request->user());
        } catch (\InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 500);
        }

        return response()->json([
            'ok' => true,
            'message' => 'Sync abandoned. You can start again from scratch.',
            'progress' => $this->clientSyncProgress($run, $request),
        ]);
    }

    /**
     * Keep chart values vs overwrite PDF conflicts after Clients Sync extract.
     * Stays on the Clients UI (JSON) instead of redirecting to Settings migration.
     */
    public function decide(Request $request, int $run)
    {
        if (! $this->sync->isAllowed()) {
            return response()->json(['ok' => false, 'message' => 'Drive sync is blocked on this environment.'], 403);
        }

        $this->authorize('viewAny', \App\Models\Client::class);

        $data = $request->validate([
            'apply_mode' => 'required|in:dismiss_overwrite,overwrite',
        ]);

        $run = DocumentMigrationRun::query()->findOrFail($run);
        if (! (bool) data_get($run->summary, 'client_sync', false) && $run->mode !== 'client_sync') {
            return response()->json(['ok' => false, 'message' => 'Not a client Drive sync run.'], 404);
        }

        if (! $this->migration->isLocalEnvironmentAllowed()) {
            return response()->json(['ok' => false, 'message' => 'Field apply is blocked on this environment.'], 403);
        }

        try {
            if ($data['apply_mode'] === 'dismiss_overwrite') {
                $summary = $run->summary ?? [];
                $fe = $summary['field_extract'] ?? [];
                $fe['awaiting_overwrite_decision'] = false;
                $summary['field_extract'] = $fe;
                $run->forceFill(['summary' => $summary])->save();

                return response()->json([
                    'ok' => true,
                    'message' => 'Kept existing chart values for conflicts. Empty fills already applied stay in place.',
                    'progress' => $this->clientSyncProgress($run->fresh(), $request),
                ]);
            }

            $empty = $this->migration->applyFieldFills($run, $request->user(), null);
            $over = $this->migration->overwriteConflictsForPeople($run, $request->user(), null);
            $summary = $run->fresh()->summary ?? [];
            $fe = $summary['field_extract'] ?? [];
            $fe['awaiting_overwrite_decision'] = false;
            $fe['conflicts_remaining'] = 0;
            $summary['field_extract'] = $fe;
            $run->forceFill(['summary' => $summary])->save();

            return response()->json([
                'ok' => true,
                'message' => sprintf(
                    'Applied empty fills (%d) and overwrote conflicts (%d).',
                    $empty['applied'] ?? 0,
                    $over['applied'] ?? 0
                ),
                'progress' => $this->clientSyncProgress($run->fresh(), $request),
            ]);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function clientSyncProgress(DocumentMigrationRun $run, ?Request $request = null): array
    {
        $payload = $run->progressPayload();
        $fe = is_array($payload['summary']['field_extract'] ?? null)
            ? $payload['summary']['field_extract']
            : [];

        $payload['awaiting_overwrite_decision'] = (bool) ($fe['awaiting_overwrite_decision'] ?? false);
        $payload['conflicts_remaining'] = (int) ($fe['conflicts_remaining'] ?? 0);
        $payload['field_extract_status'] = $fe['status'] ?? null;
        $payload['client_sync'] = true;
        $payload['client_sync_review'] = (bool) data_get($run->summary, 'client_sync_review', false);
        $payload['awaiting_review'] = ((string) ($run->progress_stage ?? '') === 'awaiting_review');

        $afterId = (int) ($request?->query('after_id', 0) ?? 0);
        $docsQuery = $run->documents()
            ->with('person:id,first_name,last_name,entity_type,laravel_entity_id')
            ->orderBy('id');
        if ($afterId > 0) {
            $docsQuery->where('id', '>', $afterId);
        }

        $docs = $docsQuery->limit(500)->get();
        $employeeIds = $docs
            ->filter(fn (DocumentMigrationDocument $doc) => ($doc->entity_type ?: $doc->person?->entity_type) === 'caregiver'
                && (int) $doc->laravel_entity_id > 0)
            ->pluck('laravel_entity_id')
            ->unique()
            ->values()
            ->all();
        $clientIds = $docs
            ->filter(fn (DocumentMigrationDocument $doc) => ($doc->entity_type ?: $doc->person?->entity_type) === 'client'
                && (int) $doc->laravel_entity_id > 0)
            ->pluck('laravel_entity_id')
            ->unique()
            ->values()
            ->all();
        $employeesById = $employeeIds === []
            ? collect()
            : Employee::withoutGlobalScopes()->whereIn('id', $employeeIds)->get(['id', 'first_name', 'last_name'])->keyBy('id');
        $clientsById = $clientIds === []
            ? collect()
            : Client::withoutGlobalScopes()->whereIn('id', $clientIds)->get(['id', 'first_name', 'last_name'])->keyBy('id');

        $payload['documents'] = $docs
            ->map(function (DocumentMigrationDocument $doc) use ($run, $employeesById, $clientsById) {
                $entityType = $doc->entity_type ?: $doc->person?->entity_type;
                $fromPerson = trim(($doc->person?->first_name ?? '').' '.($doc->person?->last_name ?? ''));
                $personName = $fromPerson;
                // Prefer the chart entity the file is routed to — avoids "Jamila · Caregiver"
                // when Amal's PDFs were still hung off the client person row.
                if ($entityType === 'caregiver'
                    && ($doc->person?->entity_type !== 'caregiver'
                        || (int) $doc->person?->laravel_entity_id !== (int) $doc->laravel_entity_id)) {
                    $emp = $employeesById->get((int) $doc->laravel_entity_id);
                    if ($emp) {
                        $personName = trim($emp->first_name.' '.$emp->last_name);
                    }
                } elseif ($entityType === 'client'
                    && $doc->person?->entity_type !== 'client'
                    && (int) $doc->laravel_entity_id > 0) {
                    $client = $clientsById->get((int) $doc->laravel_entity_id);
                    if ($client) {
                        $personName = trim($client->first_name.' '.$client->last_name);
                    }
                }

                return [
                    'id' => $doc->id,
                    'filename' => $doc->original_filename,
                    'status' => $doc->status,
                    'detected_document_type' => $doc->detected_document_type,
                    'entity_type' => $entityType,
                    'person_name' => $personName !== '' ? $personName : $fromPerson,
                    'preview_url' => route('clients.sync.document.preview', ['run' => $run->id, 'document' => $doc->id]),
                    'selectable' => in_array($doc->status, [
                        DocumentMigrationDocument::STATUS_READY,
                        DocumentMigrationDocument::STATUS_AMBIGUOUS,
                        DocumentMigrationDocument::STATUS_DISCOVERED,
                        DocumentMigrationDocument::STATUS_ALREADY_EXISTS,
                    ], true),
                ];
            })
            ->values()
            ->all();
        $payload['documents_after_id'] = $afterId;
        $payload['documents_max_id'] = (int) ($run->documents()->max('id') ?: 0);

        return $payload;
    }

    public function stop(Request $request, int $run)
    {
        if (! $this->sync->isAllowed()) {
            return response()->json(['ok' => false, 'message' => 'Drive sync is blocked on this environment.'], 403);
        }

        $this->authorize('viewAny', \App\Models\Client::class);

        $run = DocumentMigrationRun::query()->findOrFail($run);
        if (! (bool) data_get($run->summary, 'client_sync', false) && $run->mode !== 'client_sync') {
            return response()->json(['ok' => false, 'message' => 'Not a client Drive sync run.'], 404);
        }

        $force = $request->boolean('force')
            || (bool) $run->cancel_requested_at;

        try {
            $run = $this->migration->requestCancel($run, $force);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
                'progress' => $this->clientSyncProgress($run->fresh(), $request),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'progress' => $this->clientSyncProgress($run, $request),
            'is_actively_running' => $this->migration->isActivelyRunning($run),
            'forced' => $force,
        ]);
    }
}
