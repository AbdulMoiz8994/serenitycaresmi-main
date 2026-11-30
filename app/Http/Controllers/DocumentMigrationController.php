<?php

namespace App\Http\Controllers;

use App\Jobs\ImportDocumentMigrationDocumentsJob;
use App\Jobs\ProcessDocumentMigrationDryScanJob;
use App\Models\DocumentMigrationDocument;
use App\Models\DocumentMigrationRun;
use App\Services\Ai\ClaudeService;
use App\Services\Ai\OpenAiService;
use App\Services\Ai\OpenAiUsageReporter;
use App\Services\DocumentMigration\DocumentMigrationHistoryService;
use App\Services\DocumentMigration\DocumentMigrationService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DocumentMigrationController extends Controller
{
    public function __construct(
        protected DocumentMigrationService $migration,
        protected ClaudeService $claude,
        protected OpenAiService $openAi,
        protected OpenAiUsageReporter $openAiUsage,
        protected DocumentMigrationHistoryService $history,
    ) {}

    protected function environmentDenied(): ?\Illuminate\Http\JsonResponse
    {
        if ($this->migration->isLocalEnvironmentAllowed()) {
            return null;
        }

        return response()->json(['ok' => false, 'message' => 'Migration blocked on this environment.'], 403);
    }

    public function index(Request $request)
    {
        $historyOrigin = (string) $request->query('history_origin', 'all');
        if (! in_array($historyOrigin, ['all', 'settings', 'client_sync'], true)) {
            $historyOrigin = 'all';
        }

        // Unified history: Settings Excel + Clients selection (client_sync).
        $historyRuns = $this->history->recentRuns(
            40,
            $historyOrigin === 'all' ? null : $historyOrigin
        );

        // Keep $runs as Eloquent models for delete/open links in the list.
        $runs = DocumentMigrationRun::query()
            ->with('initiator')
            ->whereIn('id', $historyRuns->pluck('id')->filter()->all() ?: [0])
            ->orderByDesc('id')
            ->get();

        $runId = (int) $request->query('run', $runs->first()->id ?? 0);
        $run = $runId ? DocumentMigrationRun::query()->find($runId) : null;
        $runOutcomes = $run ? $this->history->outcomeBuckets($run) : null;
        $runOrigin = $run ? $this->history->resolveOrigin($run) : null;

        $bucketKeys = ['ready', 'already_exists', 'imported', 'review', 'failed'];
        $buckets = [];
        $bucketFilters = [];
        $readyTotal = 0;

        $people = null;
        $peopleFilters = [
            'q' => trim((string) $request->query('people_q', '')),
            'field' => (string) $request->query('people_field', 'all'),
            'per_page' => (int) $request->query('people_per_page', 15),
        ];

        $reconciliation = null;
        $reconFilters = [
            'q' => trim((string) $request->query('recon_q', '')),
            'field' => (string) $request->query('recon_field', 'all'),
            'per_page' => (int) $request->query('recon_per_page', 15),
        ];

        if ($run) {
            $people = $this->paginatePeople($run, $request, $peopleFilters);

            foreach ($bucketKeys as $key) {
                $filters = [
                    'q' => trim((string) $request->query($key.'_q', '')),
                    'field' => (string) $request->query($key.'_field', 'all'),
                    'per_page' => (int) $request->query($key.'_per_page', 15),
                ];
                $buckets[$key] = $this->paginateDocuments($run, $request, $key, $filters);
                $bucketFilters[$key] = $filters;
            }

            $readyTotal = (int) $run->documents()->where('status', DocumentMigrationDocument::STATUS_READY)->count();
            $reconciliation = $this->paginateReconciliation($run, $request, $reconFilters);
        } else {
            foreach ($bucketKeys as $key) {
                $buckets[$key] = null;
                $bucketFilters[$key] = ['q' => '', 'field' => 'all', 'per_page' => 15];
            }
        }

        $driveSource = $this->migration->normalizeDriveSource(
            $request->query('drive_source', config('document_migration.drive_source_default', 'google_api'))
        );
        $google = $this->migration->googleDriveClient();
        // If default is Google API but OAuth isn't configured, fall back to desktop.
        if ($driveSource === 'google_api' && ! $google->isConfigured()) {
            $driveSource = 'desktop';
        }
        $driveValue = match ($driveSource) {
            'google_api' => $request->query('folder_id') ?: config('document_migration.google.folder_id'),
            'local' => $request->query('local') ?: config('document_migration.local_root'),
            default => $request->query('drive'),
        };
        $drive = $this->migration->verifyDrive($driveValue, $driveSource);

        return view('pages.settings.document-migration', [
            'title' => 'Document Migration',
            'runs' => $runs,
            'historyRuns' => $historyRuns,
            'historyOrigin' => $historyOrigin,
            'run' => $run,
            'runOutcomes' => $runOutcomes,
            'runOrigin' => $runOrigin,
            'openAiUsage' => $this->openAiUsage->snapshot(),
            'people' => $people,
            'peopleFilters' => $peopleFilters,
            'buckets' => $buckets,
            'bucketFilters' => $bucketFilters,
            'readyTotal' => $readyTotal,
            'reconciliation' => $reconciliation,
            'reconFilters' => $reconFilters,
            'drive' => $drive,
            'driveSourceDefault' => $driveSource,
            'defaultDrive' => (string) config('document_migration.drive_root'),
            'defaultLocalRoot' => (string) config('document_migration.local_root'),
            'defaultGoogleFolderId' => (string) config('document_migration.google.folder_id'),
            'googleConfigured' => $google->isConfigured(),
            'googleAccountLabel' => $google->accountLabel(),
            'envAllowed' => $this->migration->isLocalEnvironmentAllowed(),
            'appEnv' => app()->environment(),
            'dbConnection' => (string) config('database.default'),
            'dbDatabase' => (string) config('database.connections.'.config('database.default').'.database'),
            'storageDisk' => \App\Services\DocumentStorageService::DISK,
            'progressUrl' => $run ? route('settings.document-migration.progress', $run) : null,
            'initialProgress' => $run?->progressPayload(),
            'canResume' => $run ? $this->migration->canResume($run) : false,
            'isActivelyRunning' => $run ? $this->migration->isActivelyRunning($run) : false,
            'claudeConfigured' => $this->claude->isConfigured(),
            'openAiConfigured' => $this->openAi->isConfigured(),
            'aiConfigured' => $this->openAi->isConfigured() || $this->claude->isConfigured(),
        ]);
    }

    /**
     * @param  array{q: string, field: string, per_page: int}  $filters
     */
    protected function paginatePeople(DocumentMigrationRun $run, Request $request, array &$filters)
    {
        $allowedPerPage = [1, 10, 15, 100];
        if (! in_array($filters['per_page'], $allowedPerPage, true)) {
            $filters['per_page'] = 15;
        }

        $allowedFields = ['all', 'name', 'excel_key', 'laravel', 'drive', 'status'];
        if (! in_array($filters['field'], $allowedFields, true)) {
            $filters['field'] = 'all';
        }

        $query = $run->people()->orderBy('id');
        $q = $filters['q'];

        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $field = $filters['field'];

            $query->where(function ($builder) use ($like, $field, $q) {
                $nameMatch = function ($b) use ($like) {
                    $b->where('first_name', 'like', $like)
                        ->orWhere('last_name', 'like', $like)
                        ->orWhere('normalized_name', 'like', $like)
                        ->orWhereRaw("CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) LIKE ?", [$like]);
                };

                if ($field === 'name') {
                    $builder->where($nameMatch);

                    return;
                }

                if ($field === 'excel_key') {
                    $builder->where(function ($b) use ($like) {
                        $b->where('excel_key', 'like', $like)
                            ->orWhere('source_sheet', 'like', $like);
                    });

                    return;
                }

                if ($field === 'laravel') {
                    $builder->where(function ($b) use ($like, $q) {
                        $b->where('laravel_match_confidence', 'like', $like)
                            ->orWhere('laravel_match_method', 'like', $like)
                            ->orWhere('laravel_entity_type', 'like', $like)
                            ->orWhere('review_reason', 'like', $like);
                        if (ctype_digit($q)) {
                            $b->orWhere('laravel_entity_id', (int) $q);
                        }
                    });

                    return;
                }

                if ($field === 'drive') {
                    $builder->where(function ($b) use ($like) {
                        $b->where('drive_folder_relative', 'like', $like)
                            ->orWhere('drive_folder_confidence', 'like', $like);
                    });

                    return;
                }

                if ($field === 'status') {
                    $builder->where(function ($b) use ($like, $q) {
                        $b->where('person_status', 'like', $like)
                            ->orWhere('excel_status', 'like', $like);
                        if (str_contains(strtolower($q), 'review')) {
                            $b->orWhere('needs_review', true);
                        }
                    });

                    return;
                }

                // all
                $builder->where(function ($b) use ($nameMatch, $like, $q) {
                    $b->where($nameMatch)
                        ->orWhere('excel_key', 'like', $like)
                        ->orWhere('source_sheet', 'like', $like)
                        ->orWhere('excel_status', 'like', $like)
                        ->orWhere('laravel_match_confidence', 'like', $like)
                        ->orWhere('laravel_match_method', 'like', $like)
                        ->orWhere('laravel_entity_type', 'like', $like)
                        ->orWhere('drive_folder_relative', 'like', $like)
                        ->orWhere('drive_folder_confidence', 'like', $like)
                        ->orWhere('person_status', 'like', $like)
                        ->orWhere('review_reason', 'like', $like);
                    if (ctype_digit($q)) {
                        $b->orWhere('laravel_entity_id', (int) $q);
                    }
                    if (str_contains(strtolower($q), 'review')) {
                        $b->orWhere('needs_review', true);
                    }
                });
            });
        }

        return $query
            ->paginate($filters['per_page'], ['*'], 'people_page')
            ->withQueryString();
    }

    /**
     * @param  array{q: string, field: string, per_page: int}  $filters
     */
    protected function paginateDocuments(DocumentMigrationRun $run, Request $request, string $bucket, array &$filters)
    {
        $allowedPerPage = [1, 10, 15, 100];
        if (! in_array($filters['per_page'], $allowedPerPage, true)) {
            $filters['per_page'] = 15;
        }

        $allowedFields = ['all', 'file', 'person', 'type', 'status', 'path'];
        if (! in_array($filters['field'], $allowedFields, true)) {
            $filters['field'] = 'all';
        }

        $statuses = match ($bucket) {
            'ready' => [DocumentMigrationDocument::STATUS_READY],
            'already_exists' => [DocumentMigrationDocument::STATUS_ALREADY_EXISTS],
            'imported' => [DocumentMigrationDocument::STATUS_IMPORTED],
            'review' => [DocumentMigrationDocument::STATUS_AMBIGUOUS, DocumentMigrationDocument::STATUS_DISCOVERED],
            'failed' => [DocumentMigrationDocument::STATUS_FAILED, DocumentMigrationDocument::STATUS_SKIPPED],
            default => [],
        };

        $query = DocumentMigrationDocument::query()
            ->where('migration_run_id', $run->id)
            ->whereIn('status', $statuses)
            ->with('person')
            ->orderBy('id');

        $q = $filters['q'];
        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $field = $filters['field'];

            $query->where(function ($builder) use ($like, $field, $q) {
                $personMatch = function ($b) use ($like) {
                    $b->whereHas('person', function ($p) use ($like) {
                        $p->where('first_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhere('normalized_name', 'like', $like)
                            ->orWhere('excel_key', 'like', $like)
                            ->orWhereRaw("CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, '')) LIKE ?", [$like]);
                    });
                };

                if ($field === 'file') {
                    $builder->where(function ($b) use ($like) {
                        $b->where('original_filename', 'like', $like)
                            ->orWhere('drive_relative_path', 'like', $like);
                    });

                    return;
                }

                if ($field === 'person') {
                    $builder->where($personMatch);

                    return;
                }

                if ($field === 'type') {
                    $builder->where(function ($b) use ($like) {
                        $b->where('detected_document_type', 'like', $like)
                            ->orWhere('intended_destination', 'like', $like)
                            ->orWhere('intended_folder', 'like', $like);
                    });

                    return;
                }

                if ($field === 'status') {
                    $builder->where(function ($b) use ($like) {
                        $b->where('status', 'like', $like)
                            ->orWhere('error_message', 'like', $like)
                            ->orWhere('match_confidence', 'like', $like);
                    });

                    return;
                }

                if ($field === 'path') {
                    $builder->where('drive_relative_path', 'like', $like);

                    return;
                }

                // all
                $builder->where(function ($b) use ($like, $personMatch, $q) {
                    $b->where('original_filename', 'like', $like)
                        ->orWhere('drive_relative_path', 'like', $like)
                        ->orWhere('detected_document_type', 'like', $like)
                        ->orWhere('intended_destination', 'like', $like)
                        ->orWhere('intended_folder', 'like', $like)
                        ->orWhere('status', 'like', $like)
                        ->orWhere('error_message', 'like', $like)
                        ->orWhere('match_confidence', 'like', $like)
                        ->orWhere($personMatch);
                    if (ctype_digit($q)) {
                        $b->orWhere('laravel_entity_id', (int) $q)
                            ->orWhere('id', (int) $q);
                    }
                });
            });
        }

        return $query
            ->paginate($filters['per_page'], ['*'], $bucket.'_page')
            ->withQueryString();
    }

    /**
     * @param  array{q: string, field: string, per_page: int}  $filters
     */
    protected function paginateReconciliation(DocumentMigrationRun $run, Request $request, array &$filters): ?LengthAwarePaginator
    {
        $rows = collect($run->summary['reconciliation'] ?? []);
        if ($rows->isEmpty()) {
            return null;
        }

        $allowedPerPage = [1, 10, 15, 100];
        if (! in_array($filters['per_page'], $allowedPerPage, true)) {
            $filters['per_page'] = 15;
        }

        $allowedFields = ['all', 'person', 'outcome'];
        if (! in_array($filters['field'], $allowedFields, true)) {
            $filters['field'] = 'all';
        }

        $q = mb_strtolower($filters['q']);
        if ($q !== '') {
            $field = $filters['field'];
            $rows = $rows->filter(function ($row) use ($q, $field) {
                $person = mb_strtolower((string) ($row['person'] ?? ''));
                $outcome = mb_strtolower((string) ($row['outcome'] ?? ''));
                $hay = trim($person.' '.$outcome.' '
                    .($row['expected_missing'] ?? '').' '
                    .($row['imported'] ?? '').' '
                    .($row['reviewed_or_skipped'] ?? '').' '
                    .($row['failed'] ?? ''));

                return match ($field) {
                    'person' => str_contains($person, $q),
                    'outcome' => str_contains($outcome, $q),
                    default => str_contains($hay, $q),
                };
            })->values();
        }

        $page = max(1, (int) $request->query('recon_page', 1));
        $perPage = $filters['per_page'];
        $total = $rows->count();
        $items = $rows->slice(($page - 1) * $perPage, $perPage)->values();

        return (new LengthAwarePaginator(
            $items,
            $total,
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'pageName' => 'recon_page',
                'query' => $request->query(),
            ]
        ))->withQueryString();
    }

    public function verifyDrive(Request $request)
    {
        $data = $request->validate([
            'drive_source' => 'nullable|in:desktop,local,google_api',
            'drive_root' => 'nullable|string|max:500',
            'drive_folder_id' => 'nullable|string|max:128',
            'local_root' => 'nullable|string|max:500',
        ]);
        $source = $this->migration->normalizeDriveSource($data['drive_source'] ?? null);
        $value = match ($source) {
            'google_api' => $data['drive_folder_id'] ?? null,
            'local' => $data['local_root'] ?? null,
            default => $data['drive_root'] ?? null,
        };
        $result = $this->migration->verifyDrive($value, $source);

        if ($request->expectsJson() || $request->ajax() || $request->wantsJson()) {
            return response()->json([
                'ok' => (bool) ($result['ok'] ?? false),
                'source' => $source,
                'message' => (string) ($result['message'] ?? ''),
                'path' => $result['path'] ?? null,
                'account' => $result['account'] ?? null,
                'folder_id' => $result['folder_id'] ?? null,
                'folder_name' => $result['folder_name'] ?? null,
            ], ($result['ok'] ?? false) ? 200 : 422);
        }

        $suffix = $result['path'] ?? '';
        if (! empty($result['account'])) {
            $suffix .= ($suffix !== '' ? ' · ' : '').$result['account'];
        }

        return back()
            ->withInput(['drive_source' => $source])
            ->with($result['ok'] ? 'success' : 'warning', $result['message'].($suffix !== '' ? ' ('.$suffix.')' : ''));
    }

    /**
     * Upload Excel and return sheet checkboxes (no scan yet).
     */
    public function excelInspect(Request $request)
    {
        if (! $this->migration->isLocalEnvironmentAllowed()) {
            return response()->json(['ok' => false, 'message' => 'Migration blocked on this environment.'], 403);
        }

        $data = $request->validate([
            'excel' => 'required|file|mimes:xlsx,xls|max:51200',
        ]);

        try {
            @set_time_limit(120);
            $result = $this->migration->inspectExcel($data['excel']);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 500);
        }

        return response()->json([
            'ok' => true,
            'excel_token' => $result['excel_token'],
            'filename' => $result['filename'],
            'sheets' => $result['sheets'],
        ]);
    }

    /**
     * People list for the wizard People step (same parse/status rules as dry scan).
     */
    public function previewPeople(Request $request)
    {
        if (! $this->migration->isLocalEnvironmentAllowed()) {
            return response()->json(['ok' => false, 'message' => 'Migration blocked on this environment.'], 403);
        }

        $data = $request->validate([
            'excel' => 'nullable|file|mimes:xlsx,xls|max:51200',
            'excel_token' => 'nullable|string|max:500',
            'selected_sheets' => 'required|array|min:1',
            'selected_sheets.*' => 'string|max:120',
            'status_mode' => 'nullable|in:'.implode(',', \App\Services\DocumentMigration\DocumentMigrationExcelParser::allowedStatusModes()),
        ]);

        if (empty($data['excel']) && empty($data['excel_token'])) {
            return response()->json(['ok' => false, 'message' => 'Upload or inspect an Excel file first.'], 422);
        }

        @set_time_limit(120);

        try {
            if (! empty($data['excel'])) {
                $stored = $this->migration->storeExcel($data['excel']);
                $path = $stored['path'];
            } else {
                $resolved = $this->migration->resolveExcelToken($data['excel_token']);
                $path = $resolved['path'];
            }

            $people = $this->migration->previewPeople(
                $path,
                array_values($data['selected_sheets']),
                $data['status_mode'] ?? 'active'
            );
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 500);
        }

        return response()->json([
            'ok' => true,
            'people' => $people,
            'total' => count($people),
        ]);
    }

    /**
     * Start queued dry scan for selected sheets (optionally limited to selected people).
     */
    public function dryScanStart(Request $request)
    {
        if (! $this->migration->isLocalEnvironmentAllowed()) {
            return response()->json(['ok' => false, 'message' => 'Migration blocked on this environment.'], 403);
        }

        $data = $request->validate([
            'excel' => 'nullable|file|mimes:xlsx,xls|max:51200',
            'excel_token' => 'nullable|string|max:500',
            'drive_source' => 'nullable|in:desktop,local,google_api',
            'drive_root' => 'nullable|string|max:500',
            'drive_folder_id' => 'nullable|string|max:128',
            'local_root' => 'nullable|string|max:500',
            'selected_sheets' => 'required|array|min:1',
            'selected_sheets.*' => 'string|max:120',
            'status_mode' => 'nullable|in:'.implode(',', \App\Services\DocumentMigration\DocumentMigrationExcelParser::allowedStatusModes()),
            'selected_person_keys' => 'nullable|array|max:500',
            'selected_person_keys.*' => 'string|max:180',
            'force_drive_reindex' => 'nullable|boolean',
        ]);

        if (empty($data['excel']) && empty($data['excel_token'])) {
            return response()->json(['ok' => false, 'message' => 'Upload or inspect an Excel file first.'], 422);
        }

        $driveSource = $this->migration->normalizeDriveSource($data['drive_source'] ?? null);
        $driveValue = match ($driveSource) {
            'google_api' => $data['drive_folder_id'] ?? null,
            'local' => $data['local_root'] ?? null,
            default => $data['drive_root'] ?? null,
        };
        $drive = $this->migration->verifyDrive($driveValue, $driveSource);
        if (! $drive['ok']) {
            return response()->json(['ok' => false, 'message' => $drive['message'], 'path' => $drive['path'] ?? null], 422);
        }

        @set_time_limit(120);

        try {
            if (! empty($data['excel'])) {
                $stored = $this->migration->storeExcel($data['excel']);
            } else {
                $resolved = $this->migration->resolveExcelToken($data['excel_token']);
                $stored = [
                    'path' => $resolved['path'],
                    'disk_path' => $resolved['disk_path'],
                    'filename' => $request->input('excel_filename') ?: $resolved['filename'],
                ];
            }

            $run = $this->migration->startInteractiveDryRun(
                $stored['path'],
                $stored['filename'],
                $drive['path'],
                $request->user(),
                $request->user()->organization_id,
                $stored['disk_path'],
                array_values($data['selected_sheets']),
                $data['status_mode'] ?? 'active',
                array_values($data['selected_person_keys'] ?? []),
                $driveSource,
                $request->boolean('force_drive_reindex')
            );

            ProcessDocumentMigrationDryScanJob::dispatch($run->id, $request->user()->id);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 500);
        }

        return response()->json([
            'ok' => true,
            'run_id' => $run->id,
            'queued' => true,
            'progress' => $run->progressPayload(),
            'progress_url' => route('settings.document-migration.progress', $run),
            'report_url' => route('settings.document-migration', ['run' => $run->id]),
        ]);
    }

    /**
     * @deprecated Browser batch steps — kept for compatibility; prefer queued dry scan.
     */
    public function dryScanDrive(Request $request, int $run)
    {
        if ($denied = $this->environmentDenied()) {
            return $denied;
        }

        $run = DocumentMigrationRun::query()->findOrFail($run);
        @set_time_limit(0);

        try {
            $run = $this->migration->scanDriveForRun($run);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage(), 'progress' => $run->fresh()->progressPayload()], 500);
        }

        return response()->json([
            'ok' => true,
            'next' => 'batch',
            'progress' => $run->progressPayload(),
        ]);
    }

    /**
     * @deprecated Browser batch steps — kept for compatibility; prefer queued dry scan.
     */
    public function dryScanBatch(Request $request, int $run)
    {
        if ($denied = $this->environmentDenied()) {
            return $denied;
        }

        $run = DocumentMigrationRun::query()->findOrFail($run);
        @set_time_limit(0);
        @ignore_user_abort(true);

        try {
            $batch = (int) ($request->query('batch', $request->input('batch', 1)));
            $result = $this->migration->processPeopleBatch($run, $batch > 0 ? $batch : 1);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage(), 'progress' => $run->fresh()->progressPayload()], 500);
        }

        return response()->json([
            'ok' => true,
            'next' => $result['done'] ? 'finalize' : 'batch',
            'done' => $result['done'],
            'processed' => $result['processed'],
            'remaining' => $result['remaining'],
            'progress' => $result['payload'],
        ]);
    }

    /**
     * @deprecated Browser batch steps — kept for compatibility; prefer queued dry scan.
     */
    public function dryScanFinalize(Request $request, int $run)
    {
        if ($denied = $this->environmentDenied()) {
            return $denied;
        }

        $run = DocumentMigrationRun::query()->findOrFail($run);

        try {
            $run = $this->migration->finalizeDryRun($run, $request->user());
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 500);
        }

        return response()->json([
            'ok' => true,
            'next' => 'done',
            'progress' => $run->progressPayload(),
            'report_url' => route('settings.document-migration', ['run' => $run->id]),
        ]);
    }

    public function progress(int $run)
    {
        $run = DocumentMigrationRun::query()->findOrFail($run);

        return response()->json([
            'ok' => true,
            'progress' => $run->progressPayload(),
            'can_resume' => $this->migration->canResume($run),
            'is_actively_running' => $this->migration->isActivelyRunning($run),
        ]);
    }

    /**
     * Active migration runs started by the current user (for cross-page toasts).
     */
    public function myActive(Request $request)
    {
        $userId = (int) $request->user()->id;
        $runs = DocumentMigrationRun::query()
            ->where('initiated_by', $userId)
            ->where('status', 'running')
            ->where(function ($q) {
                $q->whereNull('summary->origin')
                    ->orWhere('summary->origin', '!=', 'client_sync');
            })
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn (DocumentMigrationRun $run) => $this->watchRunPayload($run))
            ->values();

        // Also surface the latest completed run that still awaits an overwrite decision
        // (Excel migration → Settings page; Clients Sync → Clients page popup).
        $awaiting = DocumentMigrationRun::query()
            ->where('initiated_by', $userId)
            ->where('status', 'completed')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->filter(function (DocumentMigrationRun $run) {
                $fe = $run->summary['field_extract'] ?? [];

                return (bool) ($fe['awaiting_overwrite_decision'] ?? false);
            })
            ->map(fn (DocumentMigrationRun $run) => $this->watchRunPayload($run, true))
            ->values();

        return response()->json([
            'ok' => true,
            'runs' => $runs->concat($awaiting)->unique('id')->values(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function watchRunPayload(DocumentMigrationRun $run, bool $forceAwaiting = false): array
    {
        $payload = $run->progressPayload();
        $fe = is_array($payload['summary']['field_extract'] ?? null)
            ? $payload['summary']['field_extract']
            : (is_array($run->summary['field_extract'] ?? null) ? $run->summary['field_extract'] : []);
        $isClientSync = $run->mode === 'client_sync'
            || (bool) data_get($run->summary, 'client_sync', false)
            || data_get($run->summary, 'origin') === 'client_sync';

        return [
            'id' => $run->id,
            'status' => $run->status,
            'mode' => $run->mode,
            'client_sync' => $isClientSync,
            'progress_percent' => (int) ($run->progress_percent ?: ($forceAwaiting ? 100 : 0)),
            'progress_stage' => $run->progress_stage,
            'progress_message' => $run->progress_message,
            'is_actively_running' => $this->migration->isActivelyRunning($run),
            'field_extract_status' => $fe['status'] ?? ($forceAwaiting ? 'completed' : null),
            'awaiting_overwrite_decision' => $forceAwaiting
                ? true
                : (bool) ($fe['awaiting_overwrite_decision'] ?? false),
            'conflicts_remaining' => (int) ($fe['conflicts_remaining'] ?? 0),
            'url' => $isClientSync
                ? route('clients.index', ['drive_sync_run' => $run->id])
                : route('settings.document-migration', ['run' => $run->id]),
        ];
    }

    public function dryScanStop(Request $request, int $run)
    {
        if ($denied = $this->environmentDenied()) {
            return $denied;
        }

        $run = DocumentMigrationRun::query()->findOrFail($run);

        try {
            $run = $this->migration->requestCancel($run);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage(), 'progress' => $run->fresh()->progressPayload()], 422);
        }

        return response()->json([
            'ok' => true,
            'progress' => $run->progressPayload(),
        ]);
    }

    public function dryScanResume(Request $request, int $run)
    {
        if ($denied = $this->environmentDenied()) {
            return $denied;
        }

        $run = DocumentMigrationRun::query()->findOrFail($run);

        try {
            $run = $this->migration->prepareResume($run);
            ProcessDocumentMigrationDryScanJob::dispatch($run->id, $request->user()->id);
        } catch (\Throwable $e) {
            return response()->json([
                'ok' => false,
                'message' => $e->getMessage(),
                'progress' => $run->fresh()->progressPayload(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'queued' => true,
            'next' => 'poll',
            'progress' => $run->progressPayload(),
        ]);
    }

    /**
     * Remove one migration run / staging rows. Chart documents already imported are kept.
     */
    public function destroy(Request $request, DocumentMigrationRun $run)
    {
        if (! $this->migration->isLocalEnvironmentAllowed()) {
            return back()->with('warning', 'Delete is blocked on this environment.');
        }

        $request->validate([
            'confirm' => 'required|accepted',
        ]);

        try {
            $result = $this->migration->deleteRun($run, $request->user());
        } catch (\Throwable $e) {
            return back()->with('warning', $e->getMessage());
        }

        return redirect()
            ->route('settings.document-migration')
            ->with('success', sprintf(
                'Stopped (if running) and removed run #%d (%d people row(s), %d staging document(s)). Chart files were not deleted.',
                $result['run_id'],
                $result['people'],
                $result['documents']
            ));
    }

    /**
     * Remove all migration runs / staging rows so the user can start clean.
     */
    public function clearAll(Request $request)
    {
        if (! $this->migration->isLocalEnvironmentAllowed()) {
            return back()->with('warning', 'Clear is blocked on this environment.');
        }

        $request->validate([
            'confirm' => 'required|accepted',
        ]);

        try {
            $result = $this->migration->clearAllRuns($request->user());
        } catch (\Throwable $e) {
            return back()->with('warning', $e->getMessage());
        }

        return redirect()
            ->route('settings.document-migration')
            ->with('success', sprintf(
                'Stopped any running work and removed %d run(s), %d people row(s), %d staging document(s). Chart files were not deleted.',
                $result['runs'],
                $result['people'],
                $result['documents']
            ));
    }

    /**
     * Queue form/demographics extract + empty chart fills (chunked for scale).
     */
    public function extractFields(Request $request)
    {
        if (! $this->migration->isLocalEnvironmentAllowed()) {
            return back()->with('warning', 'Field extract is blocked on this environment.');
        }

        $data = $request->validate([
            'run_id' => 'required|integer|exists:document_migration_runs,id',
            'person_ids' => 'nullable|array|max:500',
            'person_ids.*' => 'integer',
            'auto_apply' => 'nullable|boolean',
            'apply_mode' => 'nullable|string|in:fill_empty,overwrite',
            'skip_ai' => 'nullable|boolean',
        ]);

        $run = DocumentMigrationRun::query()->findOrFail($data['run_id']);
        $personIds = array_values($data['person_ids'] ?? []) ?: null;
        $applyMode = (string) ($data['apply_mode'] ?? 'fill_empty');
        if (! in_array($applyMode, ['fill_empty', 'overwrite'], true)) {
            $applyMode = 'fill_empty';
        }
        $skipAi = $request->boolean('skip_ai');

        try {
            $queued = $this->migration->queuePostImportFieldExtract(
                $run,
                $request->user(),
                $run->summary,
                'Re-run extract & fill',
                $personIds,
                $applyMode !== 'extract_only',
                $applyMode,
                $skipAi
            );
        } catch (\Throwable $e) {
            return back()->with('warning', $e->getMessage());
        }

        if (! $queued) {
            return redirect()
                ->route('settings.document-migration', ['run' => $run->id])
                ->with('warning', 'No matched people available for form fill, or extract is disabled in this environment.');
        }

        $countQuery = $run->people()
            ->whereIn('laravel_match_confidence', ['exact', 'high'])
            ->whereNotNull('laravel_entity_id');
        if ($personIds) {
            $countQuery->whereIn('id', $personIds);
        }
        $people = $countQuery->count();
        $chunkSize = max(1, (int) config('document_migration.field_extract_chunk_size', 5));
        $chunks = (int) ceil($people / $chunkSize);
        $modeLabel = $applyMode === 'overwrite'
            ? 'fill empty + overwrite conflicts'
            : 'fill empty fields only';
        if ($skipAi) {
            $modeLabel .= ', regex only (AI skipped)';
        }

        return redirect()
            ->route('settings.document-migration', ['run' => $run->id])
            ->with('success', sprintf(
                'Form fill queued for %d person(s) across %d chunk job(s) (%s). You can leave this page — progress toasts will follow you. Keep php artisan queue:work --timeout=7200 running.',
                $people,
                max(1, $chunks),
                $modeLabel
            ))
            ->with('dm_watch_run', $run->id);
    }

    /** Re-queue extract only for people parked as openai_quota after credits are restored. */
    public function retryOpenAiQuota(Request $request)
    {
        if (! $this->migration->isLocalEnvironmentAllowed()) {
            return back()->with('warning', 'Field extract is blocked on this environment.');
        }

        $data = $request->validate([
            'run_id' => 'required|integer|exists:document_migration_runs,id',
            'apply_mode' => 'nullable|string|in:fill_empty,overwrite',
            'skip_ai' => 'nullable|boolean',
        ]);

        $run = DocumentMigrationRun::query()->findOrFail($data['run_id']);
        $applyMode = (string) ($data['apply_mode'] ?? 'fill_empty');
        $skipAi = $request->boolean('skip_ai');

        try {
            $chunks = $this->migration->queueRetryOpenAiQuotaPeople(
                $run,
                $request->user(),
                $applyMode,
                $skipAi
            );
        } catch (\Throwable $e) {
            return back()->with('warning', $e->getMessage());
        }

        if ($chunks === 0) {
            return redirect()
                ->route('settings.document-migration', ['run' => $run->id])
                ->with('warning', 'No openai_quota people to retry on this run.');
        }

        return redirect()
            ->route('settings.document-migration', ['run' => $run->id])
            ->with('success', sprintf(
                'Retry queued for OpenAI-quota people (%d chunk job(s)). Keep php artisan queue:work --timeout=7200 running.',
                $chunks
            ))
            ->with('dm_watch_run', $run->id);
    }

    /** Apply fill_empty for all people with proposed/partial extracts (no re-download). */
    public function applyProposed(Request $request)
    {
        if (! $this->migration->isLocalEnvironmentAllowed()) {
            return back()->with('warning', 'Field apply is blocked on this environment.');
        }

        $data = $request->validate([
            'run_id' => 'required|integer|exists:document_migration_runs,id',
        ]);

        $run = DocumentMigrationRun::query()->findOrFail($data['run_id']);

        try {
            $result = $this->migration->applyProposedFieldFills($run, $request->user());
        } catch (\Throwable $e) {
            return back()->with('warning', $e->getMessage());
        }

        if ($result['people'] === 0) {
            return redirect()
                ->route('settings.document-migration', ['run' => $run->id])
                ->with('warning', 'No proposed/partial people to apply on this run.');
        }

        return redirect()
            ->route('settings.document-migration', ['run' => $run->id])
            ->with('success', sprintf(
                'Applied proposed fills for %d person(s): %d filled, %d skipped.',
                $result['people'],
                $result['applied'],
                $result['skipped']
            ));
    }

    /** Bulk Mark READY for AMBIGUOUS / review / failed docs. */
    public function markReadyBulk(Request $request)
    {
        if (! $this->migration->isLocalEnvironmentAllowed()) {
            return back()->with('warning', 'Migration actions are blocked on this environment.');
        }

        $data = $request->validate([
            'run_id' => 'required|integer|exists:document_migration_runs,id',
            'document_ids' => 'required|array|min:1|max:500',
            'document_ids.*' => 'integer',
        ]);

        $run = DocumentMigrationRun::query()->findOrFail($data['run_id']);

        try {
            $result = $this->migration->markDocumentsReadyBulk($run, $data['document_ids']);
        } catch (\Throwable $e) {
            return back()->with('warning', $e->getMessage());
        }

        $msg = sprintf('Marked %d document(s) READY.', $result['ready']);
        if ($result['skipped'] > 0) {
            $msg .= sprintf(' Skipped %d (no match or wrong status).', $result['skipped']);
        }

        return redirect()
            ->route('settings.document-migration', ['run' => $run->id, 'dm_tab' => 'ready'])
            ->with($result['ready'] > 0 ? 'success' : 'warning', $msg);
    }

    /**
     * Apply proposed chart-field fills from Drive PDFs (empty fields + optional conflict overwrites).
     */
    public function applyFields(Request $request)
    {
        if (! $this->migration->isLocalEnvironmentAllowed()) {
            return back()->with('warning', 'Field apply is blocked on this environment.');
        }

        $data = $request->validate([
            'run_id' => 'required|integer|exists:document_migration_runs,id',
            'person_ids' => 'nullable|array|max:500',
            'person_ids.*' => 'integer',
            'paths' => 'nullable|array|max:200',
            'paths.*' => 'string|max:180',
            'conflict_use_pdf' => 'nullable|array|max:200',
            'conflict_use_pdf.*' => 'string|max:180',
            'apply_mode' => 'nullable|string|in:fill_empty,overwrite,dismiss_overwrite',
        ]);

        $run = DocumentMigrationRun::query()->findOrFail($data['run_id']);
        $personIds = array_values($data['person_ids'] ?? []) ?: null;
        $applyMode = (string) ($data['apply_mode'] ?? 'fill_empty');

        if ($applyMode === 'dismiss_overwrite') {
            $summary = $run->summary ?? [];
            $fe = $summary['field_extract'] ?? [];
            $fe['awaiting_overwrite_decision'] = false;
            $summary['field_extract'] = $fe;
            $run->forceFill(['summary' => $summary])->save();

            return redirect()
                ->route('settings.document-migration', ['run' => $run->id])
                ->with('success', 'Kept existing chart values for conflicts. Empty fills already applied stay in place.');
        }

        try {
            if ($applyMode === 'overwrite') {
                $empty = $this->migration->applyFieldFills($run, $request->user(), $personIds);
                $over = $this->migration->overwriteConflictsForPeople($run, $request->user(), $personIds);
                $summary = $run->fresh()->summary ?? [];
                $fe = $summary['field_extract'] ?? [];
                $fe['awaiting_overwrite_decision'] = false;
                $fe['conflicts_remaining'] = 0;
                $summary['field_extract'] = $fe;
                $run->forceFill(['summary' => $summary])->save();

                return redirect()
                    ->route('settings.document-migration', ['run' => $run->id])
                    ->with('success', sprintf(
                        'Applied empty fills (%d) and overwrote conflicts (%d) for %d person(s).',
                        $empty['applied'],
                        $over['applied'],
                        max($empty['people'], $over['people'])
                    ));
            }

            $result = $this->migration->applyFieldFills(
                $run,
                $request->user(),
                $personIds,
                isset($data['paths']) ? array_values($data['paths']) : null,
                array_values($data['conflict_use_pdf'] ?? [])
            );
        } catch (\Throwable $e) {
            return back()->with('warning', $e->getMessage());
        }

        return redirect()
            ->route('settings.document-migration', ['run' => $run->id])
            ->with('success', sprintf(
                'Applied chart fields for %d person(s): %d filled, %d skipped (already set).',
                $result['people'],
                $result['applied'],
                $result['skipped']
            ));
    }

    /** Staff: promote an AMBIGUOUS/SKIPPED/FAILED doc to READY for the next import. */
    public function markReady(Request $request, DocumentMigrationDocument $document)
    {
        if (! $this->migration->isLocalEnvironmentAllowed()) {
            return back()->with('warning', 'Migration actions are blocked on this environment.');
        }

        $data = $request->validate([
            'detected_document_type' => 'nullable|string|max:120',
            'intended_folder' => 'nullable|string|max:60',
        ]);

        try {
            $this->migration->markDocumentReady(
                $document,
                $data['detected_document_type'] ?? null,
                $data['intended_folder'] ?? null,
            );
        } catch (\InvalidArgumentException $e) {
            return back()->with('warning', $e->getMessage());
        }

        return back()->with('success', 'Marked "'.$document->original_filename.'" as READY — include it in Import & auto-fill.');
    }

    public function import(Request $request)
    {
        if (! $this->migration->isLocalEnvironmentAllowed()) {
            return back()->with('warning', 'Import is blocked on this environment until local validation is complete (DRIVE_MIGRATION_ALLOW_NON_LOCAL).');
        }

        $data = $request->validate([
            'run_id' => 'required|integer|exists:document_migration_runs,id',
            'confirm' => 'required|accepted',
        ]);

        $run = DocumentMigrationRun::query()->findOrFail($data['run_id']);
        $ready = $run->documents()->where('status', DocumentMigrationDocument::STATUS_READY)->count();
        if ($ready === 0) {
            return back()->with('warning', 'No READY documents to import for this run.');
        }

        $run->forceFill([
            'mode' => 'import',
            'status' => 'running',
            'progress_stage' => 'import_queued',
            'progress_message' => 'Import queued — waiting for worker…',
            'progress_percent' => 1,
        ])->save();

        ImportDocumentMigrationDocumentsJob::dispatch($run->id, $request->user()->id);

        if ($request->expectsJson() || $request->wantsJson()) {
            return response()->json([
                'ok' => true,
                'run_id' => $run->id,
                'progress' => $run->fresh()->progressPayload(),
                'report_url' => route('settings.document-migration', ['run' => $run->id]),
            ]);
        }

        return redirect()
            ->route('settings.document-migration', ['run' => $run->id, 'watch' => 1])
            ->with('status', 'Import queued for '.$ready.' READY document(s). After files land on charts, form fields are filled automatically from those PDFs (genuine empty-fill only). You can leave this page — progress toasts will follow you. Keep `php artisan queue:work --timeout=7200` running.')
            ->with('dm_watch_run', $run->id);
    }

    public function export(Request $request, int $run): StreamedResponse
    {
        $run = DocumentMigrationRun::query()->findOrFail($run);
        $cohort = (string) $request->query('cohort', 'all');
        if (! in_array($cohort, ['all', 'ambiguous', 'openai_quota'], true)) {
            $cohort = 'all';
        }

        $filename = $cohort === 'all'
            ? 'document-migration-run-'.$run->id.'.csv'
            : 'document-migration-run-'.$run->id.'-'.$cohort.'.csv';

        return response()->streamDownload(function () use ($run, $cohort) {
            $out = fopen('php://output', 'w');

            if ($cohort === 'openai_quota') {
                fputcsv($out, [
                    'Person', 'Entity', 'Excel Key', 'Laravel Match', 'Field Extract Status', 'Review Reason', 'Drive Folder',
                ]);
                $people = $run->people()
                    ->where('field_extract_status', 'openai_quota')
                    ->orderBy('id');
                foreach ($people->cursor() as $person) {
                    fputcsv($out, [
                        $person->displayName(),
                        $person->entity_type,
                        $person->excel_key,
                        $person->laravel_entity_type && $person->laravel_entity_id
                            ? class_basename($person->laravel_entity_type).'#'.$person->laravel_entity_id
                            : '',
                        $person->field_extract_status,
                        $person->review_reason,
                        $person->drive_folder_relative,
                    ]);
                }
                fclose($out);

                return;
            }

            if ($cohort === 'ambiguous') {
                fputcsv($out, [
                    'Filename', 'Relative Path', 'Person', 'Type', 'Destination', 'Status', 'Error', 'Laravel Entity',
                ]);
                $docs = $run->documents()
                    ->with('person')
                    ->where('status', DocumentMigrationDocument::STATUS_AMBIGUOUS)
                    ->orderBy('id');
                foreach ($docs->cursor() as $doc) {
                    fputcsv($out, [
                        $doc->original_filename,
                        $doc->drive_relative_path,
                        $doc->person?->displayName(),
                        $doc->detected_document_type,
                        $doc->intended_destination,
                        $doc->status,
                        $doc->error_message,
                        $doc->laravel_entity_id
                            ? class_basename((string) $doc->laravel_entity_type).'#'.$doc->laravel_entity_id
                            : '',
                    ]);
                }
                fclose($out);

                return;
            }

            fputcsv($out, [
                'Person', 'Entity', 'Excel Key', 'Laravel Match', 'Match Method', 'Drive Folder', 'Folder Confidence',
                'Drive Docs', 'Existing', 'Missing', 'Needs Review', 'Review Reason', 'Person Status',
            ]);
            foreach ($run->people()->orderBy('id')->cursor() as $person) {
                fputcsv($out, [
                    $person->displayName(),
                    $person->entity_type,
                    $person->excel_key,
                    $person->laravel_entity_type && $person->laravel_entity_id
                        ? class_basename($person->laravel_entity_type).'#'.$person->laravel_entity_id
                        : '',
                    $person->laravel_match_method,
                    $person->drive_folder_relative,
                    $person->drive_folder_confidence,
                    $person->drive_docs_count,
                    $person->existing_docs_count,
                    $person->missing_docs_count,
                    $person->needs_review ? 'Y' : 'N',
                    $person->review_reason,
                    $person->person_status,
                ]);
            }
            fputcsv($out, []);
            fputcsv($out, [
                'Filename', 'Relative Path', 'Person', 'Type', 'Destination', 'Hash', 'Size', 'Status', 'Error',
            ]);
            foreach ($run->documents()->with('person')->orderBy('id')->cursor() as $doc) {
                fputcsv($out, [
                    $doc->original_filename,
                    $doc->drive_relative_path,
                    $doc->person?->displayName(),
                    $doc->detected_document_type,
                    $doc->intended_destination,
                    $doc->file_hash,
                    $doc->file_size,
                    $doc->status,
                    $doc->error_message,
                ]);
            }
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
