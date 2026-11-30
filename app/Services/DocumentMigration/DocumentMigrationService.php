<?php

namespace App\Services\DocumentMigration;

use App\Jobs\ImportDocumentMigrationChunkJob;
use App\Jobs\ImportDocumentMigrationDocumentsJob;
use App\Jobs\ProcessDocumentMigrationDryScanChunkJob;
use App\Jobs\ProcessDocumentMigrationFieldExtractChunkJob;
use App\Jobs\ProcessDocumentMigrationFieldExtractJob;
use App\Models\Client;
use App\Models\Document;
use App\Models\DocumentMigrationDocument;
use App\Models\DocumentMigrationPerson;
use App\Models\DocumentMigrationRun;
use App\Models\Employee;
use App\Models\Intake;
use App\Models\Organization;
use App\Models\User;
use App\Services\AuditLogQueryService;
use App\Services\CaregiverAssignmentService;
use App\Services\DocumentStorageService;
use App\Services\Inbox\ChartFilingService;
use App\Support\CommunicationOrganizationResolver;
use App\Support\DocumentMigrationNameMatch;
use App\Support\DocumentMigrationNormalizer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DocumentMigrationService
{
    public function __construct(
        protected DocumentMigrationExcelParser $excelParser,
        protected DocumentMigrationMatcher $matcher,
        protected DocumentMigrationDriveScanner $scanner,
        protected DocumentMigrationGoogleDriveClient $googleDrive,
        protected DocumentMigrationFileMaterializer $materializer,
        protected DocumentMigrationFolderMatcher $folderMatcher,
        protected DocumentMigrationClassifier $classifier,
        protected ChartFilingService $chartFiling,
        protected DocumentStorageService $documentStorage,
        protected DriveFieldExtractOrchestrator $fieldExtract,
        protected ChartFieldApplyService $fieldApply,
        protected CaregiverAssignmentService $assignmentService,
    ) {}

    /**
     * Super Admins often have null organization_id; migration runs/audit still need one.
     */
    public function resolveOrganizationId(?int $organizationId = null, ?User $actor = null): ?int
    {
        if ($organizationId) {
            return (int) $organizationId;
        }

        if ($actor?->organization_id) {
            return (int) $actor->organization_id;
        }

        try {
            return CommunicationOrganizationResolver::defaultOrganizationId();
        } catch (\Throwable) {
            $fallback = Organization::query()->orderBy('id')->value('id');

            return $fallback ? (int) $fallback : null;
        }
    }

    /**
     * Block accidental production runs until local validation is complete.
     * Set DRIVE_MIGRATION_ALLOW_NON_LOCAL=true only on a deliberate production cutover.
     */
    public function assertLocalEnvironmentAllowed(): void
    {
        $env = (string) app()->environment();
        $allowed = config('document_migration.allowed_environments', ['local', 'testing']);
        if (in_array($env, $allowed, true)) {
            return;
        }
        if (config('document_migration.allow_non_local')) {
            return;
        }

        throw new \RuntimeException(
            'Document migration is restricted to local/testing until validated. '.
            'Current APP_ENV='.$env.'. Set DRIVE_MIGRATION_ALLOW_NON_LOCAL=true only for a deliberate production run.'
        );
    }

    public function isLocalEnvironmentAllowed(): bool
    {
        try {
            $this->assertLocalEnvironmentAllowed();

            return true;
        } catch (\RuntimeException) {
            return false;
        }
    }

    public function storeExcel(UploadedFile $file): array
    {
        $name = $file->getClientOriginalName();
        $stored = $file->storeAs('document-migrations/excel', Str::uuid().'_'.preg_replace('/[^A-Za-z0-9._-]+/', '_', $name), 'local');

        return [
            'filename' => $name,
            'path' => Storage::disk('local')->path($stored),
            'disk_path' => $stored,
        ];
    }

    /**
     * Upload Excel and return sheet checkboxes for the UI (no scan yet).
     *
     * @return array{excel_token: string, filename: string, sheets: list<array<string, mixed>>}
     */
    public function inspectExcel(UploadedFile $file): array
    {
        $this->assertLocalEnvironmentAllowed();
        $stored = $this->storeExcel($file);
        $sheets = $this->excelParser->listSheets($stored['path']);

        return [
            'excel_token' => $stored['disk_path'],
            'filename' => $stored['filename'],
            'sheets' => $sheets,
        ];
    }

    public function resolveExcelToken(string $excelToken): array
    {
        $excelToken = ltrim(str_replace('\\', '/', $excelToken), '/');
        if ($excelToken === '' || str_contains($excelToken, '..') || ! str_starts_with($excelToken, 'document-migrations/excel/')) {
            throw new \InvalidArgumentException('Invalid excel token.');
        }
        if (! Storage::disk('local')->exists($excelToken)) {
            throw new \InvalidArgumentException('Uploaded Excel expired or missing. Inspect the file again.');
        }

        return [
            'path' => Storage::disk('local')->path($excelToken),
            'disk_path' => $excelToken,
            'filename' => basename($excelToken),
        ];
    }

    public function resolveDriveRoot(?string $override = null): string
    {
        $root = trim((string) ($override ?: config('document_migration.drive_root')));
        if ($root === '') {
            throw new \InvalidArgumentException('DRIVE_MIGRATION_ROOT is not configured.');
        }

        return $this->scanner->normalizeRoot($root);
    }

    public function resolveLocalRoot(?string $override = null): string
    {
        $root = trim((string) ($override ?: config('document_migration.local_root')));
        if ($root === '') {
            throw new \InvalidArgumentException('DRIVE_MIGRATION_LOCAL_ROOT is not configured.');
        }

        return $this->scanner->normalizeRoot($root);
    }

    public function normalizeDriveSource(?string $source = null): string
    {
        $source = strtolower(trim((string) ($source ?: config('document_migration.drive_source_default', 'desktop'))));

        return in_array($source, ['desktop', 'local', 'google_api'], true) ? $source : 'google_api';
    }

    public function isFilesystemSource(?string $source = null): bool
    {
        return in_array($this->normalizeDriveSource($source), ['desktop', 'local'], true);
    }

    public function resolveFilesystemRoot(?string $override = null, ?string $source = null): string
    {
        $source = $this->normalizeDriveSource($source);

        return $source === 'local'
            ? $this->resolveLocalRoot($override)
            : $this->resolveDriveRoot($override);
    }

    public function resolveGoogleFolderId(?string $override = null): string
    {
        $folderId = trim((string) ($override ?: config('document_migration.google.folder_id', '')));
        if ($folderId === '') {
            // Convenience: extract shared-folder id from a Desktop shortcut path.
            $desktop = (string) config('document_migration.drive_root', '');
            if (preg_match('/shortcut-targets-by-id[\\\\\\/]+([a-zA-Z0-9_-]+)/', $desktop, $m)) {
                $folderId = $m[1];
            }
        }
        if ($folderId === '') {
            throw new \InvalidArgumentException('DRIVE_MIGRATION_GOOGLE_FOLDER_ID is not configured.');
        }

        return $folderId;
    }

    /**
     * @return array{ok: bool, path: string, message: string, source: string, account?: ?string, folder_name?: ?string}
     */
    public function verifyDrive(?string $override = null, ?string $source = null): array
    {
        $source = $this->normalizeDriveSource($source);

        if ($source === 'google_api') {
            try {
                $folderId = $this->resolveGoogleFolderId($override);
            } catch (\InvalidArgumentException $e) {
                return [
                    'ok' => false,
                    'path' => (string) $override,
                    'message' => $e->getMessage(),
                    'source' => $source,
                    'account' => $this->googleDrive->accountLabel(),
                ];
            }

            $result = $this->googleDrive->verify($folderId);

            return [
                'ok' => (bool) $result['ok'],
                'path' => 'gdrive://'.($result['folder_id'] ?? $folderId),
                'message' => (string) $result['message'],
                'source' => $source,
                'account' => $result['account'] ?? $this->googleDrive->accountLabel(),
                'folder_name' => $result['folder_name'] ?? null,
                'folder_id' => $result['folder_id'] ?? $folderId,
            ];
        }

        try {
            $root = $this->resolveFilesystemRoot($override, $source);
        } catch (\InvalidArgumentException $e) {
            return [
                'ok' => false,
                'path' => (string) $override,
                'message' => $e->getMessage(),
                'source' => $source,
            ];
        }

        $result = $this->scanner->verify($root);
        if ($source === 'local') {
            $result['message'] = ($result['ok'] ?? false)
                ? str_replace('Drive folder is accessible.', 'Local directory is accessible.', (string) ($result['message'] ?? ''))
                : 'Local directory is missing or cannot be listed. Extract the PDFs ZIP under this path (or set DRIVE_MIGRATION_LOCAL_ROOT).';
        }

        return array_merge($result, ['source' => $source]);
    }

    public function googleDriveClient(): DocumentMigrationGoogleDriveClient
    {
        return $this->googleDrive;
    }

    /**
     * Dry-run scan (CLI / sync): parse Excel, match people/folders, build manifest. Never imports documents.
     *
     * @param  list<string>|null  $selectedSheets
     * @param  list<string>|null  $selectedPersonKeys  `entity_type|excel_key` keys; null/empty = all people
     */
    public function dryRun(
        string $excelAbsolutePath,
        string $excelFilename,
        string $driveRoot,
        User $actor,
        ?int $organizationId = null,
        ?string $excelDiskPath = null,
        ?array $selectedSheets = null,
        string $statusMode = 'active',
        ?array $selectedPersonKeys = null,
        string $driveSource = 'desktop'
    ): DocumentMigrationRun {
        $run = $this->startInteractiveDryRun(
            $excelAbsolutePath,
            $excelFilename,
            $driveRoot,
            $actor,
            $organizationId,
            $excelDiskPath,
            $selectedSheets,
            $statusMode,
            $selectedPersonKeys,
            $driveSource
        );
        // Sync path (tests/CLI): index + process people chunks inline so Queue::fake
        // and sync drivers still produce a completed run.
        $this->runSynchronousDryScan($run, $actor);

        return $run->fresh(['people', 'documents']);
    }

    /**
     * Lightweight people list for the wizard "People" step (same parse rules as dry scan).
     *
     * @param  list<string>  $selectedSheets
     * @return list<array{key: string, entity_type: string, first_name: ?string, last_name: ?string, excel_key: ?string, source_sheet: ?string, excel_status: ?string}>
     */
    public function previewPeople(
        string $excelAbsolutePath,
        array $selectedSheets,
        string $statusMode = 'active'
    ): array {
        $this->assertLocalEnvironmentAllowed();
        $parsed = $this->excelParser->parse($excelAbsolutePath, $selectedSheets, $statusMode);
        $people = array_values(array_merge($parsed['clients'], $parsed['caregivers']));

        return array_values(array_map(function (array $person) {
            return [
                'key' => $this->personSelectionKey($person),
                'entity_type' => (string) ($person['entity_type'] ?? 'client'),
                'first_name' => $person['first_name'] ?? null,
                'last_name' => $person['last_name'] ?? null,
                'excel_key' => $person['excel_key'] ?? null,
                'source_sheet' => $person['source_sheet'] ?? null,
                'excel_status' => $person['excel_status'] ?? null,
            ];
        }, $people));
    }

    /**
     * Stable selection key matching Excel parser dedupe (`entity_type|excel_key`).
     *
     * @param  array<string, mixed>  $person
     */
    public function personSelectionKey(array $person): string
    {
        $key = ($person['entity_type'] ?? '').'|'.($person['excel_key'] ?? '');
        if ($key === '|') {
            return md5(json_encode($person) ?: uniqid('', true));
        }

        return $key;
    }

    /**
     * @param  list<array<string, mixed>>  $people
     * @param  list<string>  $selectedPersonKeys
     * @return list<array<string, mixed>>
     */
    public function filterPeopleByKeys(array $people, array $selectedPersonKeys): array
    {
        $wanted = array_values(array_unique(array_filter(array_map('strval', $selectedPersonKeys))));
        if ($wanted === []) {
            return array_values($people);
        }

        $set = array_fill_keys($wanted, true);

        return array_values(array_filter(
            $people,
            fn (array $person) => isset($set[$this->personSelectionKey($person)])
        ));
    }

    /**
     * Background orchestrator: Drive index once → dispatch people-matching chunk jobs.
     * Does not process people in this process; chunks finalize when pending hits 0.
     */
    public function runQueuedDryScan(DocumentMigrationRun $run, User $actor): DocumentMigrationRun
    {
        $this->assertLocalEnvironmentAllowed();
        $run->refresh();

        if ($run->cancel_requested_at) {
            return $this->markCancelled($run);
        }

        if (! Cache::has($this->scanCacheKey($run))) {
            $this->scanDriveForRun($run);
            $run->refresh();
        }

        if ($run->cancel_requested_at) {
            return $this->markCancelled($run);
        }

        $this->queueDryScanChunks($run->fresh(), $actor);

        return $run->fresh();
    }

    /**
     * Sync dry scan for tests/CLI: index + process every people chunk inline.
     */
    public function runSynchronousDryScan(DocumentMigrationRun $run, User $actor): DocumentMigrationRun
    {
        $this->assertLocalEnvironmentAllowed();
        $run->refresh();

        if ($run->cancel_requested_at) {
            return $this->markCancelled($run);
        }

        if (! Cache::has($this->scanCacheKey($run))) {
            $this->scanDriveForRun($run);
            $run->refresh();
        }

        if ($run->cancel_requested_at) {
            return $this->markCancelled($run);
        }

        $indexes = $this->remainingDryScanPersonIndexes($run->fresh());
        if ($indexes === []) {
            return $this->finalizeDryRun($run->fresh(), $actor);
        }

        $chunkSize = $this->dryScanChunkSize();
        $chunks = array_values(array_chunk($indexes, $chunkSize));
        $chunkTotal = count($chunks);
        $this->beginDryScanMatching($run->fresh(), count($indexes), $chunkTotal);

        foreach ($chunks as $index => $slice) {
            $run->refresh();
            if ($run->cancel_requested_at) {
                return $this->markCancelled($run);
            }
            $this->processDryScanChunk($run->id, $actor, $slice, $index + 1, $chunkTotal);
        }

        return $run->fresh();
    }

    /**
     * Split remaining cached people into parallel chunk jobs. Returns chunks dispatched.
     * Resume-safe: skips people already persisted on the run (by excel_key).
     */
    public function queueDryScanChunks(DocumentMigrationRun $run, User $actor): int
    {
        $this->assertLocalEnvironmentAllowed();
        $run->refresh();

        if ($run->cancel_requested_at) {
            $this->markCancelled($run);

            return 0;
        }

        if (! Cache::has($this->scanCacheKey($run))) {
            throw new \RuntimeException('Drive scan cache missing. Re-run dry scan from the start.');
        }

        $indexes = $this->remainingDryScanPersonIndexes($run);
        if ($indexes === []) {
            $this->finalizeDryRun($run->fresh(), $actor);

            return 0;
        }

        $chunkSize = $this->dryScanChunkSize();
        $chunks = array_values(array_chunk($indexes, $chunkSize));
        $chunkTotal = count($chunks);
        $this->beginDryScanMatching($run, count($indexes), $chunkTotal);

        foreach ($chunks as $index => $slice) {
            ProcessDocumentMigrationDryScanChunkJob::dispatch(
                $run->id,
                $actor->id,
                $slice,
                $index + 1,
                $chunkTotal
            );
        }

        return $chunkTotal;
    }

    /**
     * @param  list<int>  $personIndexes
     */
    public function processDryScanChunk(
        int $runId,
        User $actor,
        array $personIndexes,
        int $chunkIndex = 1,
        int $chunkTotal = 1
    ): void {
        $run = DocumentMigrationRun::query()->findOrFail($runId);
        $this->assertLocalEnvironmentAllowed();

        $people = Cache::get($this->peopleCacheKey($run), []);
        $scan = Cache::get($this->scanCacheKey($run));
        if (! is_array($scan)) {
            throw new \RuntimeException('Drive scan cache missing. Re-run dry scan from the start.');
        }

        $orgId = $this->resolveOrganizationId($run->organization_id);
        if ($orgId && (int) $run->organization_id !== $orgId) {
            $run->forceFill(['organization_id' => $orgId])->save();
        }

        $total = max(1, (int) $run->people_total);
        $doneKeys = $this->persistedExcelKeys($run);

        foreach ($personIndexes as $idx) {
            $run->refresh();
            if ($run->cancel_requested_at) {
                break;
            }

            $personRow = $people[$idx] ?? null;
            if (! is_array($personRow)) {
                continue;
            }

            $excelKey = $personRow['excel_key'] ?? null;
            if ($excelKey && isset($doneKeys[$excelKey])) {
                continue;
            }

            $name = trim(($personRow['first_name'] ?? '').' '.($personRow['last_name'] ?? ''))
                ?: ($excelKey ?: 'person');

            try {
                $this->processPerson($run, $personRow, $scan, $orgId);
            } catch (\Throwable $e) {
                Log::warning('Document migration person failed (continuing)', [
                    'run_id' => $run->id,
                    'person' => $name,
                    'chunk' => $chunkIndex.'/'.$chunkTotal,
                    'error' => $e->getMessage(),
                ]);
                $this->recordPersonFailure($run, $personRow, $e);
            }

            if ($excelKey) {
                $doneKeys[$excelKey] = true;
            }

            // Progress from saved people count (safe under parallel chunks; no shared cursor race).
            $done = DocumentMigrationPerson::query()
                ->where('migration_run_id', $run->id)
                ->count();
            $pct = (int) max(35, min(90, round(($done / $total) * 100)));
            $run->forceFill(['people_cursor' => $done])->save();
            $run->setProgress(
                'matching',
                "Checking {$name} ({$done}/{$total})",
                $pct,
                [
                    'stage' => 'matching',
                    'message' => "Chunk {$chunkIndex}/{$chunkTotal}: {$name}",
                    'person' => $name,
                ]
            );
        }

        $this->markDryScanChunkFinished($runId, $actor);
    }

    public function markDryScanChunkFinished(int $runId, ?User $actor = null): void
    {
        $shouldFinalize = false;
        $shouldCancel = false;

        DB::transaction(function () use ($runId, &$shouldFinalize, &$shouldCancel) {
            /** @var DocumentMigrationRun|null $run */
            $run = DocumentMigrationRun::query()->lockForUpdate()->find($runId);
            if (! $run || in_array($run->status, ['completed', 'cancelled', 'failed'], true)) {
                return;
            }

            $summary = $run->summary ?? [];
            $pending = max(0, ((int) ($summary['dry_scan_chunks_pending'] ?? 1)) - 1);
            $summary['dry_scan_chunks_pending'] = $pending;
            $run->forceFill(['summary' => $summary])->save();

            if ($pending > 0) {
                return;
            }

            if ($run->cancel_requested_at) {
                $shouldCancel = true;
            } else {
                $shouldFinalize = true;
            }
        });

        if ($shouldCancel) {
            $this->markCancelled(DocumentMigrationRun::query()->findOrFail($runId));

            return;
        }

        if ($shouldFinalize) {
            $run = DocumentMigrationRun::query()->findOrFail($runId);
            $user = $actor ?? User::query()->find($run->initiated_by);
            if ($user) {
                $this->finalizeDryRun($run, $user);
            }
        }
    }

    protected function beginDryScanMatching(DocumentMigrationRun $run, int $remainingPeople, int $chunkTotal): void
    {
        $summary = $run->summary ?? [];
        $summary['dry_scan_chunks_total'] = $chunkTotal;
        $summary['dry_scan_chunks_pending'] = $chunkTotal;

        $done = DocumentMigrationPerson::query()
            ->where('migration_run_id', $run->id)
            ->count();
        $total = max(1, (int) $run->people_total);
        $pct = (int) max(35, min(90, round(($done / $total) * 100)));

        $run->forceFill([
            'status' => 'running',
            'completed_at' => null,
            'error_message' => null,
            'summary' => $summary,
            'people_cursor' => $done,
            'progress_percent' => $pct,
            'progress_stage' => 'matching',
            'progress_message' => sprintf(
                'Matching %d people across %d parallel chunk(s)…',
                $remainingPeople,
                $chunkTotal
            ),
        ])->save();
        $run->setProgress('matching', 'Matching people to Drive folders…', $pct, [
            'stage' => 'matching',
            'message' => "Queued {$chunkTotal} matching chunk(s) for {$remainingPeople} people — run multiple queue:work for speed",
        ]);
    }

    /**
     * Indexes into the cached people list that are not yet saved on the run.
     *
     * @return list<int>
     */
    protected function remainingDryScanPersonIndexes(DocumentMigrationRun $run): array
    {
        $people = Cache::get($this->peopleCacheKey($run), []);
        if (! is_array($people) || $people === []) {
            return [];
        }

        $doneKeys = $this->persistedExcelKeys($run);
        $indexes = [];

        foreach ($people as $i => $personRow) {
            if (! is_array($personRow)) {
                continue;
            }
            $excelKey = $personRow['excel_key'] ?? null;
            if ($excelKey && isset($doneKeys[$excelKey])) {
                continue;
            }
            if (! $excelKey) {
                $exists = DocumentMigrationPerson::query()
                    ->where('migration_run_id', $run->id)
                    ->where('entity_type', $personRow['entity_type'] ?? 'client')
                    ->where('normalized_name', $personRow['normalized_name'] ?? '')
                    ->where('source_excel_row', $personRow['source_excel_row'] ?? null)
                    ->exists();
                if ($exists) {
                    continue;
                }
            }
            $indexes[] = (int) $i;
        }

        return $indexes;
    }

    /**
     * @return array<string, true>
     */
    protected function persistedExcelKeys(DocumentMigrationRun $run): array
    {
        $keys = DocumentMigrationPerson::query()
            ->where('migration_run_id', $run->id)
            ->pluck('excel_key')
            ->filter()
            ->unique()
            ->all();

        return array_fill_keys($keys, true);
    }

    protected function dryScanChunkSize(): int
    {
        $size = (int) config('document_migration.dry_scan_chunk_size');
        if ($size <= 0) {
            $size = (int) config('document_migration.dry_scan_batch_size', 25);
        }

        return max(1, $size);
    }

    public function requestCancel(DocumentMigrationRun $run, bool $force = false): DocumentMigrationRun
    {
        $this->assertLocalEnvironmentAllowed();

        if ($run->status !== 'running') {
            throw new \RuntimeException('Only a running sync can be stopped.');
        }

        // Excel dry_run, Clients Sync (client_sync), and post-match import/field-extract.
        $cancellable = in_array($run->mode, ['dry_run', 'client_sync', 'import'], true)
            || (bool) data_get($run->summary, 'client_sync', false);
        if (! $cancellable) {
            throw new \RuntimeException('This run cannot be stopped.');
        }

        $isClientSync = $run->mode === 'client_sync'
            || (bool) data_get($run->summary, 'client_sync', false);

        // Second stop (or explicit force) after the worker was killed: finalize immediately
        // so the Clients modal is not stuck on "Stopping…".
        if ($force || $run->cancel_requested_at) {
            return $this->forceCancelRun($run, $isClientSync
                ? 'Sync stopped (worker finished or was cancelled).'
                : 'Matching stopped (worker finished or was cancelled).');
        }

        $message = $isClientSync
            ? 'Stop requested — finishing current Drive step…'
            : 'Stop requested — finishing current matching chunk…';

        $run->forceFill([
            'cancel_requested_at' => now(),
            'progress_message' => $message,
        ])->save();
        $run->setProgress('cancelling', $message, (int) $run->progress_percent, [
            'stage' => 'cancel',
            'message' => 'Stop requested by user',
        ]);

        return $run->fresh();
    }

    /**
     * Mark a stuck/running migration cancelled without waiting for the queue worker.
     * Use when the worker was killed or cancel was already requested.
     */
    public function forceCancelRun(DocumentMigrationRun $run, ?string $message = null): DocumentMigrationRun
    {
        $this->assertLocalEnvironmentAllowed();

        $message = $message ?: 'Sync stopped.';

        $run->forceFill([
            'cancel_requested_at' => $run->cancel_requested_at ?: now(),
            'status' => 'cancelled',
            'progress_stage' => 'cancelled',
            'progress_message' => $message,
            'completed_at' => now(),
        ])->save();
        $run->setProgress('cancelled', $message, (int) $run->progress_percent, [
            'stage' => 'cancelled',
            'message' => 'Force-cancelled by user',
        ]);

        return $run->fresh();
    }

    /**
     * Delete one migration run (people + staging docs + caches). Does not touch chart Documents.
     *
     * @return array{runs: int, people: int, documents: int, run_id: int}
     */
    public function deleteRun(DocumentMigrationRun $run, ?User $actor = null, bool $audit = true): array
    {
        $this->assertLocalEnvironmentAllowed();

        $runId = (int) $run->id;
        $auditOrgId = $this->resolveOrganizationId(
            $run->organization_id ? (int) $run->organization_id : null,
            $actor
        );

        // Stop workers first (dry-scan / import / form-fill all honor cancel_requested_at).
        if ($run->status === 'running') {
            $run->forceFill([
                'cancel_requested_at' => now(),
                'status' => 'cancelled',
                'progress_stage' => 'cancelled',
                'progress_message' => 'Stopped and deleted by user',
                'completed_at' => now(),
            ])->save();
        }

        Cache::forget($this->peopleCacheKey($run));
        Cache::forget($this->scanCacheKey($run));
        Cache::forget($this->assignmentCacheKey($run));

        if ($run->excel_disk_path && Storage::disk('local')->exists($run->excel_disk_path)) {
            Storage::disk('local')->delete($run->excel_disk_path);
        }

        $peopleCount = (int) $run->people()->count();
        $docCount = (int) $run->documents()->count();
        $run->documents()->delete();
        $run->people()->delete();
        $run->delete();

        if ($audit && $actor) {
            AuditLogQueryService::log($actor, 'Document migration run deleted', $actor, [
                'run_id' => $runId,
                'people_deleted' => $peopleCount,
                'documents_deleted' => $docCount,
            ], $auditOrgId ? (int) $auditOrgId : null);
        }

        return [
            'runs' => 1,
            'people' => $peopleCount,
            'documents' => $docCount,
            'run_id' => $runId,
        ];
    }

    /**
     * Delete every migration run (people + staging docs + caches). Does not touch chart Documents.
     *
     * @return array{runs: int, people: int, documents: int}
     */
    public function clearAllRuns(?User $actor = null): array
    {
        $this->assertLocalEnvironmentAllowed();

        $runs = DocumentMigrationRun::query()->orderBy('id')->get();
        $runCount = 0;
        $peopleCount = 0;
        $docCount = 0;
        $auditOrgId = $this->resolveOrganizationId(
            $actor?->organization_id ? (int) $actor->organization_id : null,
            $actor
        ) ?: $runs->pluck('organization_id')->filter()->first();

        foreach ($runs as $run) {
            $result = $this->deleteRun($run, null, false);
            $runCount += $result['runs'];
            $peopleCount += $result['people'];
            $docCount += $result['documents'];
        }

        if ($actor) {
            AuditLogQueryService::log($actor, 'Document migration runs cleared', $actor, [
                'runs_deleted' => $runCount,
                'people_deleted' => $peopleCount,
                'documents_deleted' => $docCount,
            ], $auditOrgId ? (int) $auditOrgId : null);
        }

        return [
            'runs' => $runCount,
            'people' => $peopleCount,
            'documents' => $docCount,
        ];
    }

    public function markCancelled(DocumentMigrationRun $run): DocumentMigrationRun
    {
        $run->refreshCounters();
        $isClientSync = $run->mode === 'client_sync'
            || (bool) data_get($run->summary, 'client_sync', false);
        $message = $isClientSync
            ? 'Sync stopped.'
            : 'Dry scan stopped — partial results kept. Resume when ready.';
        $short = $isClientSync
            ? 'Sync stopped'
            : 'Dry scan stopped — partial results kept';

        $run->forceFill([
            'status' => 'cancelled',
            'progress_stage' => 'cancelled',
            'progress_message' => $message,
            'completed_at' => now(),
        ])->save();
        $run->setProgress('cancelled', $short, (int) $run->progress_percent, [
            'stage' => 'cancelled',
            'message' => $isClientSync
                ? 'Stopped by user'
                : 'Stopped at person '.$run->people_cursor.' of '.$run->people_total,
        ]);

        return $run->fresh();
    }

    /**
     * Step 1 — create run + parse Excel into a cached work queue.
     *
     * @param  list<string>|null  $selectedSheets
     */
    /**
     * @param  list<string>|null  $selectedSheets
     * @param  list<string>|null  $selectedPersonKeys  `entity_type|excel_key` keys; null/empty = all people
     */
    public function startInteractiveDryRun(
        string $excelAbsolutePath,
        string $excelFilename,
        string $driveRoot,
        User $actor,
        ?int $organizationId = null,
        ?string $excelDiskPath = null,
        ?array $selectedSheets = null,
        string $statusMode = 'active',
        ?array $selectedPersonKeys = null,
        string $driveSource = 'desktop',
        bool $forceDriveReindex = false
    ): DocumentMigrationRun {
        $this->assertLocalEnvironmentAllowed();
        $driveSource = $this->normalizeDriveSource($driveSource);
        if ($driveSource === 'google_api') {
            $folderId = $this->resolveGoogleFolderId(
                str_starts_with(trim($driveRoot), 'gdrive://')
                    ? substr(trim($driveRoot), strlen('gdrive://'))
                    : $driveRoot
            );
            $driveRoot = 'gdrive://'.$folderId;
        } else {
            $driveRoot = $this->resolveFilesystemRoot($driveRoot, $driveSource);
        }
        $statusMode = $this->excelParser->normalizeStatusMode($statusMode);
        $selectedPersonKeys = array_values(array_unique(array_filter(array_map(
            'strval',
            $selectedPersonKeys ?? []
        ))));
        $organizationId = $this->resolveOrganizationId($organizationId, $actor);

        $run = DocumentMigrationRun::create([
            'initiated_by' => $actor->id,
            'organization_id' => $organizationId,
            'excel_filename' => $excelFilename,
            'excel_disk_path' => $excelDiskPath,
            'selected_sheets' => $selectedSheets,
            'status_mode' => $statusMode,
            'drive_root' => $driveRoot,
            'drive_source' => $driveSource,
            'mode' => 'dry_run',
            'status' => 'running',
            'started_at' => now(),
            'cancel_requested_at' => null,
            'progress_percent' => 2,
            'progress_stage' => 'excel',
            'progress_message' => 'Uploading and reading Excel…',
            'progress_log' => [[
                'at' => now()->toIso8601String(),
                'stage' => 'excel',
                'message' => 'Started dry scan for '.$excelFilename,
            ]],
            'summary' => [
                'people_selection_mode' => $selectedPersonKeys === [] ? 'all' : 'selected',
                'selected_person_keys' => $selectedPersonKeys,
                'selected_person_count' => count($selectedPersonKeys),
                'force_drive_reindex' => $forceDriveReindex,
            ],
        ]);

        try {
            $sheetLabel = $selectedSheets ? implode(', ', $selectedSheets) : 'all supported sheets';
            $run->setProgress('excel', 'Parsing selected Excel sheets…', 8, [
                'stage' => 'excel',
                'message' => 'Sheets: '.$sheetLabel.' · status mode: '.$statusMode,
            ]);

            $parsed = $this->excelParser->parse($excelAbsolutePath, $selectedSheets, $statusMode);
            $people = array_values(array_merge($parsed['clients'], $parsed['caregivers']));
            $assignments = array_values($parsed['assignments'] ?? []);
            $beforeFilter = count($people);
            if ($selectedPersonKeys !== []) {
                $people = $this->filterPeopleByKeys($people, $selectedPersonKeys);
                if ($people === []) {
                    throw new \InvalidArgumentException(
                        'None of the selected people were found in the chosen Excel tabs (after status filter).'
                    );
                }
            }
            $clientCount = count(array_filter($people, fn ($p) => ($p['entity_type'] ?? '') === 'client'));
            $caregiverCount = count(array_filter($people, fn ($p) => ($p['entity_type'] ?? '') === 'caregiver'));

            Cache::put($this->peopleCacheKey($run), $people, now()->addHours(12));
            Cache::put($this->assignmentCacheKey($run), $assignments, now()->addHours(12));

            $summary = $run->summary ?? [];
            $summary['people_selection_mode'] = $selectedPersonKeys === [] ? 'all' : 'selected';
            $summary['selected_person_keys'] = $selectedPersonKeys;
            $summary['selected_person_count'] = count($selectedPersonKeys);
            $summary['people_before_selection_filter'] = $beforeFilter;
            $summary['excel_assignments'] = $assignments;
            $summary['excel_assignments_count'] = count($assignments);

            $run->forceFill([
                'people_total' => count($people),
                'people_cursor' => 0,
                'summary' => $summary,
            ])->save();

            $selectionNote = $selectedPersonKeys === []
                ? 'all people from tabs'
                : count($people).' selected of '.$beforeFilter.' from tabs';
            $run->setProgress('excel_done', 'Excel loaded: '.count($people).' people to check', 15, [
                'stage' => 'excel',
                'message' => "Found {$clientCount} clients and {$caregiverCount} caregivers (".count($people).' total · '.$selectionNote.')',
            ]);
        } catch (\Throwable $e) {
            $this->failRun($run, $e);
            throw $e;
        }

        return $run->fresh();
    }

    /**
     * Step 2 — recursively index Drive (desktop path or Google API).
     */
    public function scanDriveForRun(DocumentMigrationRun $run): DocumentMigrationRun
    {
        $this->assertLocalEnvironmentAllowed();

        try {
            $source = $this->normalizeDriveSource($run->drive_source ?? 'desktop');
            $label = match ($source) {
                'google_api' => 'Google Drive API',
                'local' => 'local directory',
                default => 'Google Drive for Desktop',
            };
            $run->setProgress('drive', "Scanning {$label} folder (this can take a while)…", 20, [
                'stage' => 'drive',
                'message' => 'Indexing folders and files under '.$run->drive_root.' ('.$source.')',
            ]);

            $lastLoggedListed = 0;
            $usedDriveCache = false;
            $progressCb = function (array $stats) use ($run, &$lastLoggedListed, &$usedDriveCache): bool {
                // Always re-read cancel flag on each progress tick (ticks are already throttled).
                $run->refresh();
                if ($run->cancel_requested_at) {
                    return false;
                }

                $folders = (int) ($stats['folders'] ?? 0);
                $files = (int) ($stats['files'] ?? 0);
                $listed = (int) ($stats['folders_listed'] ?? 0);
                $queueLeft = (int) ($stats['queue_remaining'] ?? 0);
                $path = (string) ($stats['current_path'] ?? '');
                $fromCache = (bool) ($stats['from_cache'] ?? false);
                if ($fromCache) {
                    $usedDriveCache = true;
                }

                $scoped = (bool) ($stats['scoped'] ?? false);
                if ($fromCache) {
                    $age = (int) ($stats['cache_age_seconds'] ?? 0);
                    $ageLabel = $age > 0 ? ' · cached '.max(1, (int) round($age / 60)).'m ago' : '';
                    $percent = 34;
                    $message = "Using cached Drive index: {$folders} folders, {$files} files{$ageLabel}"
                        .' · people matching starts next (check "Re-index Drive" to refresh)';
                } elseif ($scoped) {
                    $percent = 22 + (int) min(12, floor(log(max(1, $listed + $folders), 1.4)));
                    $message = "Searching Drive for selected people: {$folders} folders, {$files} files"
                        .($queueLeft > 0 ? " · {$queueLeft} still queued" : '')
                        .' · matching selected charts only';
                    if ($path !== '' && $path !== '(scoped)' && $path !== '(root)') {
                        $message .= ' · '.$path;
                    }
                } else {
                    // Soft climb 20 → 34 while listing (unknown total size).
                    $percent = 20 + (int) min(14, floor(log(max(1, $listed), 1.35)));
                    $message = "Indexing Drive tree: {$folders} folders, {$files} files"
                        .($queueLeft > 0 ? " · {$queueLeft} folders still queued" : ' · finishing index')
                        .' · people matching starts after this';
                }

                $run->forceFill([
                    'progress_stage' => 'drive',
                    'progress_message' => $message,
                    'progress_percent' => $percent,
                    'folders_found' => $folders,
                    'documents_discovered' => $files,
                ])->save();

                // Occasional log breadcrumb (not every tick). Keep folder path secondary.
                if ($fromCache || $listed === 1 || ($listed - $lastLoggedListed) >= 50 || $queueLeft === 0) {
                    $lastLoggedListed = $listed;
                    $log = $run->progress_log ?? [];
                    $logPath = ! $fromCache && $path !== '' && $path !== '(root)' && $path !== '(cache)'
                        ? ' · under '.$path
                        : '';
                    $log[] = [
                        'at' => now()->toIso8601String(),
                        'stage' => 'drive',
                        'message' => $message.$logPath,
                    ];
                    if (count($log) > 80) {
                        $log = array_slice($log, -80);
                    }
                    $run->forceFill(['progress_log' => $log])->save();
                }

                return true;
            };

            if ($source === 'google_api') {
                $folderId = str_starts_with((string) $run->drive_root, 'gdrive://')
                    ? substr((string) $run->drive_root, strlen('gdrive://'))
                    : $this->resolveGoogleFolderId((string) $run->drive_root);
                $forceReindex = (bool) data_get($run->summary, 'force_drive_reindex', false);
                $isClientSync = (bool) data_get($run->summary, 'client_sync', false)
                    || $run->mode === 'client_sync';
                // Clients Sync (list or chart): search by selected people — do not walk the whole Drive.
                if ($isClientSync) {
                    $people = Cache::get($this->peopleCacheKey($run), []);
                    if (! is_array($people)) {
                        $people = [];
                    }
                    $scan = $this->googleDrive->scanForPeople($folderId, $people, $progressCb, $forceReindex);
                } else {
                    $scan = $this->googleDrive->scan($folderId, $progressCb, $forceReindex);
                }
            } else {
                $scan = $this->scanner->scan((string) $run->drive_root, $progressCb);
            }

            $folderCount = count($scan['folders'] ?? []);
            $fileCount = 0;
            foreach ($scan['files_by_folder'] ?? [] as $files) {
                $fileCount += count($files);
            }

            Cache::put($this->scanCacheKey($run), $scan, now()->addHours(12));

            $summary = $run->summary ?? [];
            if ($source === 'google_api') {
                if ($usedDriveCache) {
                    $summary['drive_index_source'] = 'cache';
                } elseif (! empty($scan['scoped'])) {
                    $summary['drive_index_source'] = 'scoped_people';
                } else {
                    $summary['drive_index_source'] = (bool) data_get($summary, 'force_drive_reindex', false)
                        ? 'live_forced'
                        : 'live';
                }
            }

            $run->forceFill([
                'folders_found' => $folderCount,
                'documents_discovered' => $fileCount,
                'summary' => $summary,
            ])->save();

            $indexNote = ($source === 'google_api' && $usedDriveCache) ? ' (from cache)' : '';
            $run->setProgress('drive_done', "Drive indexed: {$folderCount} folders, {$fileCount} files{$indexNote}", 35, [
                'stage' => 'drive',
                'message' => "Found {$folderCount} folders and {$fileCount} document files via {$label}{$indexNote}",
            ]);
        } catch (\Throwable $e) {
            if (str_contains(strtolower($e->getMessage()), 'cancelled')) {
                $run->refresh();
                if ($run->cancel_requested_at) {
                    return $this->markCancelled($run);
                }
            }
            $this->failRun($run, $e);
            throw $e;
        }

        return $run->fresh();
    }

    /**
     * Whether an interrupted / cancelled dry-scan can be resumed.
     */
    public function canResume(DocumentMigrationRun $run): bool
    {
        if ($run->mode !== 'dry_run') {
            return false;
        }
        if (! in_array($run->status, ['running', 'cancelled'], true)) {
            return false;
        }
        if (! Cache::has($this->peopleCacheKey($run)) || ! Cache::has($this->scanCacheKey($run))) {
            return false;
        }

        // Actively running jobs are watched via polling; resume is for cancelled or stuck workers.
        if ($run->status === 'running' && ! $run->cancel_requested_at) {
            return $run->updated_at !== null && $run->updated_at->lt(now()->subMinutes(2));
        }

        return true;
    }

    public function isActivelyRunning(DocumentMigrationRun $run): bool
    {
        if ($run->cancel_requested_at || $run->status !== 'running') {
            return false;
        }

        // Dry scan, client sync, import chunks, and post-import form fill all keep status=running.
        return in_array($run->mode, ['dry_run', 'import', 'client_sync'], true)
            || in_array((string) $run->progress_stage, ['field_extract', 'import', 'import_queued'], true)
            || (bool) data_get($run->summary, 'client_sync', false);
    }

    /**
     * Prepare a cancelled/stuck run to continue via a new queue job.
     */
    public function prepareResume(DocumentMigrationRun $run): DocumentMigrationRun
    {
        $this->assertLocalEnvironmentAllowed();

        if (! $this->canResume($run)) {
            throw new \RuntimeException('This run cannot be resumed. Start a new dry scan.');
        }

        $remaining = count($this->remainingDryScanPersonIndexes($run));
        $run->forceFill([
            'status' => 'running',
            'cancel_requested_at' => null,
            'completed_at' => null,
            'error_message' => null,
            'progress_stage' => 'matching',
            'progress_message' => $remaining > 0
                ? "Resuming dry scan — {$remaining} people remaining…"
                : 'Resuming dry scan…',
        ])->save();
        $run->setProgress('resume', $remaining > 0
            ? "Resuming dry scan — {$remaining} people remaining"
            : 'Resuming dry scan', (int) $run->progress_percent, [
            'stage' => 'resume',
            'message' => 'Queue job re-dispatched for remaining people',
        ]);

        return $run->fresh();
    }

    /**
     * Step 3 — match a batch of Excel people to Laravel + Drive.
     *
     * @return array{done: bool, cancelled?: bool, processed: int, remaining: int, payload: array}
     */
    public function processPeopleBatch(DocumentMigrationRun $run, int $batchSize = 1): array
    {
        $this->assertLocalEnvironmentAllowed();

        $people = Cache::get($this->peopleCacheKey($run), []);
        $scan = Cache::get($this->scanCacheKey($run));
        if (! is_array($scan)) {
            throw new \RuntimeException('Drive scan cache missing. Re-run dry scan from the start.');
        }

        // Align cursor with already-saved people so resume never rewinds into duplicates.
        $cursor = max((int) $run->people_cursor, $this->processedPeopleCount($run, $people));
        if ($cursor !== (int) $run->people_cursor) {
            $run->forceFill(['people_cursor' => $cursor])->save();
        }
        $totalPeople = (int) $run->people_total;
        if ($totalPeople === 0 || $cursor >= $totalPeople) {
            $run->refreshCounters();

            return [
                'done' => true,
                'processed' => $cursor,
                'remaining' => 0,
                'payload' => $run->fresh()->progressPayload(),
            ];
        }

        $batchSize = max(1, min($batchSize, 25));
        $total = max(1, $totalPeople);
        $slice = array_slice($people, $cursor, $batchSize);
        $orgId = $this->resolveOrganizationId($run->organization_id);
        if ($orgId && (int) $run->organization_id !== $orgId) {
            $run->forceFill(['organization_id' => $orgId])->save();
        }

        foreach ($slice as $personRow) {
            $run->refresh();
            if ($run->cancel_requested_at) {
                $run->refreshCounters();

                return [
                    'done' => false,
                    'cancelled' => true,
                    'processed' => $cursor,
                    'remaining' => max(0, (int) $run->people_total - $cursor),
                    'payload' => $run->fresh()->progressPayload(),
                ];
            }

            $name = trim(($personRow['first_name'] ?? '').' '.($personRow['last_name'] ?? '')) ?: ($personRow['excel_key'] ?? 'person');
            try {
                $this->processPerson($run, $personRow, $scan, $orgId);
            } catch (\Throwable $e) {
                Log::warning('Document migration person failed (continuing)', [
                    'run_id' => $run->id,
                    'person' => $name,
                    'error' => $e->getMessage(),
                ]);
                $this->recordPersonFailure($run, $personRow, $e);
            }
            $cursor++;

            $pct = (int) max(35, min(90, round(($cursor / $total) * 100)));
            $run->forceFill(['people_cursor' => $cursor])->save();
            $run->setProgress(
                'matching',
                "Checking {$name} ({$cursor}/{$total})",
                $pct,
                [
                    'stage' => 'matching',
                    'message' => "Processed {$name}",
                    'person' => $name,
                ]
            );
        }

        $run->refreshCounters();
        $done = $cursor >= (int) $run->people_total;

        return [
            'done' => $done,
            'processed' => $cursor,
            'remaining' => max(0, (int) $run->people_total - $cursor),
            'payload' => $run->fresh()->progressPayload(),
        ];
    }

    /**
     * @param  array<string, mixed>  $personRow
     */
    protected function recordPersonFailure(DocumentMigrationRun $run, array $personRow, \Throwable $e): void
    {
        $excelKey = $personRow['excel_key'] ?? null;
        $entityType = $personRow['entity_type'] ?? 'client';
        $person = DocumentMigrationPerson::query()
            ->where('migration_run_id', $run->id)
            ->where('entity_type', $entityType)
            ->when(
                $excelKey,
                fn ($q) => $q->where('excel_key', $excelKey),
                fn ($q) => $q->where('normalized_name', $personRow['normalized_name'] ?? '')
                    ->where('source_excel_row', $personRow['source_excel_row'] ?? null)
            )
            ->first();

        if (! $person) {
            $person = DocumentMigrationPerson::create([
                'migration_run_id' => $run->id,
                'entity_type' => $entityType,
                'excel_key' => $excelKey,
                'source_excel_row' => $personRow['source_excel_row'] ?? null,
                'source_sheet' => $personRow['source_sheet'] ?? null,
                'first_name' => $personRow['first_name'] ?? null,
                'last_name' => $personRow['last_name'] ?? null,
                'normalized_name' => $personRow['normalized_name'] ?? null,
                'dob' => $personRow['dob'] ?? null,
                'phone_normalized' => $personRow['phone_normalized'] ?? null,
                'email_normalized' => $personRow['email_normalized'] ?? null,
                'medicaid_id' => $personRow['medicaid_id'] ?? null,
                'medicare_id' => $personRow['medicare_id'] ?? null,
                'champs_provider_id' => $personRow['champs_provider_id'] ?? null,
                'excel_status' => $personRow['excel_status'] ?? null,
                'needs_review' => true,
                'review_reason' => DocumentMigrationPerson::clipReviewReason('Processing error: '.$e->getMessage()),
                'person_status' => 'failed',
                'drive_docs_count' => 0,
                'existing_docs_count' => 0,
                'missing_docs_count' => 0,
            ]);
        } else {
            $person->forceFill([
                'needs_review' => true,
                'review_reason' => DocumentMigrationPerson::clipReviewReason('Processing error: '.$e->getMessage()),
                'person_status' => 'failed',
                'drive_docs_count' => $person->drive_docs_count ?? 0,
            ])->save();
        }
    }

    /**
     * Step 4 — finalize counters + summary report.
     */
    public function finalizeDryRun(DocumentMigrationRun $run, User $actor): DocumentMigrationRun
    {
        $run->refreshCounters();
        $prior = $run->summary ?? [];
        $summary = $this->buildSummary($run);
        $summary['dry_scan_chunks_pending'] = 0;
        // Preserve Clients sync flags across buildSummary.
        foreach (['origin', 'client_sync', 'client_sync_review', 'auto_import_after_dry_scan', 'source_client_ids', 'include_caregivers', 'client_sync_apply_mode', 'force_drive_reindex', 'field_extract'] as $key) {
            if (array_key_exists($key, $prior)) {
                $summary[$key] = $prior[$key];
            }
        }

        $isClientSync = (bool) ($summary['client_sync'] ?? false)
            || ($run->mode === 'client_sync')
            || (bool) ($summary['auto_import_after_dry_scan'] ?? false);
        $isClientSyncReview = (bool) ($summary['client_sync_review'] ?? false)
            || ((bool) ($summary['client_sync'] ?? false) && ! (bool) ($summary['auto_import_after_dry_scan'] ?? true));
        $isClientSyncAutoImport = $isClientSync && ! $isClientSyncReview
            && (bool) ($summary['auto_import_after_dry_scan'] ?? false);

        // Create missing Valora client↔caregiver assignments from the Excel Assignments tab
        // (and confident Drive caregiver-folder matches) so chart routing + form fill succeed.
        $assignmentSync = $this->syncExcelAssignmentsForRun($run);
        $summary['assignment_sync'] = $assignmentSync;

        $auditOrgId = $this->resolveOrganizationId($run->organization_id, $actor);
        if ($auditOrgId && (int) $run->organization_id !== $auditOrgId) {
            $run->forceFill(['organization_id' => $auditOrgId])->save();
        }

        Cache::forget($this->peopleCacheKey($run));
        Cache::forget($this->scanCacheKey($run));
        Cache::forget($this->assignmentCacheKey($run));

        if ($isClientSyncReview) {
            $run->forceFill([
                'summary' => $summary,
                'status' => 'completed',
                'completed_at' => now(),
                'progress_percent' => 100,
                'progress_stage' => 'awaiting_review',
                'progress_message' => 'Drive match complete — review PDFs, then choose what to import',
            ])->save();
            $run->setProgress('awaiting_review', 'Review matched PDFs, then confirm what to apply', 100, [
                'stage' => 'awaiting_review',
                'message' => sprintf(
                    'Matched: %d ready, %d already on file, %d need review — waiting for staff selection',
                    $run->documents_ready,
                    $run->documents_already_exists,
                    $run->documents_review
                ),
            ]);

            AuditLogQueryService::log($actor, 'Client Drive sync dry-scan completed — awaiting review', $run, [
                'run_id' => $run->id,
                'documents_ready' => $run->documents_ready,
            ], $auditOrgId);

            return $run->fresh();
        }

        if ($isClientSyncAutoImport) {
            $run->forceFill([
                'summary' => $summary,
                'progress_stage' => 'import_queued',
                'progress_message' => 'Drive match complete — importing READY PDFs…',
                'progress_percent' => 92,
                'status' => 'running',
                'completed_at' => null,
            ])->save();
            $run->setProgress('import_queued', 'Importing READY documents from Drive…', 92, [
                'stage' => 'import',
                'message' => sprintf(
                    'Matched: %d ready, %d already on file, %d need review — starting import',
                    $run->documents_ready,
                    $run->documents_already_exists,
                    $run->documents_review
                ),
            ]);

            AuditLogQueryService::log($actor, 'Client Drive sync dry-scan completed — auto import', $run, [
                'run_id' => $run->id,
                'documents_ready' => $run->documents_ready,
            ], $auditOrgId);

            ImportDocumentMigrationDocumentsJob::dispatch($run->id, $actor->id);

            return $run->fresh();
        }

        $run->forceFill([
            'status' => 'completed',
            'completed_at' => now(),
            'summary' => $summary,
            'progress_percent' => 100,
            'progress_stage' => 'completed',
            'progress_message' => 'Dry scan complete — nothing was imported yet',
        ])->save();

        $run->setProgress('completed', 'Dry scan complete — review the report below', 100, [
            'stage' => 'completed',
            'message' => sprintf(
                'Done: %d ready, %d already on file, %d need review, %d failed/skipped',
                $run->documents_ready,
                $run->documents_already_exists,
                $run->documents_review,
                $run->documents_failed + $run->documents_skipped
            ),
        ]);

        AuditLogQueryService::log($actor, 'Document migration dry-run completed', $run, [
            'run_id' => $run->id,
            'documents_discovered' => $run->documents_discovered,
            'documents_ready' => $run->documents_ready,
            'documents_review' => $run->documents_review,
        ], $auditOrgId);

        return $run->fresh();
    }

    protected function failRun(DocumentMigrationRun $run, \Throwable $e): void
    {
        Log::error('Document migration dry-run failed', ['run_id' => $run->id, 'error' => $e->getMessage()]);
        $run->forceFill([
            'status' => 'failed',
            'error_message' => $e->getMessage(),
            'completed_at' => now(),
            'progress_stage' => 'failed',
            'progress_message' => 'Failed: '.$e->getMessage(),
        ])->save();
        $run->setProgress('failed', 'Failed: '.$e->getMessage(), (int) $run->progress_percent, [
            'stage' => 'failed',
            'message' => $e->getMessage(),
        ]);
    }

    protected function peopleCacheKey(DocumentMigrationRun $run): string
    {
        return 'doc_mig_people_'.$run->id;
    }

    protected function scanCacheKey(DocumentMigrationRun $run): string
    {
        return 'doc_mig_scan_'.$run->id;
    }

    protected function assignmentCacheKey(DocumentMigrationRun $run): string
    {
        return 'doc_mig_assignments_'.$run->id;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function excelAssignmentsForRun(DocumentMigrationRun $run): array
    {
        $cached = Cache::get($this->assignmentCacheKey($run));
        if (is_array($cached)) {
            return $cached;
        }

        $fromSummary = $run->summary['excel_assignments'] ?? null;

        return is_array($fromSummary) ? $fromSummary : [];
    }

    /**
     * Create missing Valora assignments from Excel Assignment pairs when both sides matched.
     *
     * @return array{created: int, already: int, skipped: int}
     */
    public function syncExcelAssignmentsForRun(DocumentMigrationRun $run): array
    {
        $created = 0;
        $already = 0;
        $skipped = 0;

        $clients = $run->people()
            ->where('entity_type', 'client')
            ->whereIn('laravel_match_confidence', ['exact', 'high'])
            ->whereNotNull('laravel_entity_id')
            ->get();

        foreach ($clients as $person) {
            $result = $this->ensureAssignmentFromExcelPair($run, $person, (int) $person->laravel_entity_id);
            if ($result === 'created') {
                $created++;
            } elseif ($result === 'already') {
                $already++;
            } else {
                $skipped++;
            }
        }

        return compact('created', 'already', 'skipped');
    }

    /**
     * @return 'created'|'already'|'skipped'
     */
    protected function ensureAssignmentFromExcelPair(DocumentMigrationRun $run, DocumentMigrationPerson $clientPerson, int $clientId): string
    {
        $client = Client::withoutGlobalScopes()->with('caregiverAssignments')->find($clientId);
        if (! $client) {
            return 'skipped';
        }

        $active = $client->caregiverAssignments
            ->where('status', 'Active')
            ->whereNull('ended_at')
            ->first();
        if ($active) {
            return 'already';
        }

        $employeeId = $this->resolveCaregiverIdFromExcelAssignments(
            $run,
            $client,
            $client->organization_id ? (int) $client->organization_id : null,
            $clientPerson
        );
        if (! $employeeId) {
            return 'skipped';
        }

        return $this->ensureAssignmentIfMissing($clientId, $employeeId, $run) ? 'created' : 'already';
    }

    protected function ensureAssignmentIfMissing(int $clientId, int $employeeId, ?DocumentMigrationRun $run = null): bool
    {
        $client = Client::withoutGlobalScopes()->with('caregiverAssignments')->find($clientId);
        $employee = Employee::withoutGlobalScopes()->find($employeeId);
        if (! $client || ! $employee) {
            return false;
        }

        $active = $client->caregiverAssignments
            ->where('status', 'Active')
            ->whereNull('ended_at')
            ->first();
        if ($active) {
            return false;
        }

        $pair = null;
        if ($run) {
            foreach ($this->excelAssignmentsForRun($run) as $row) {
                if ($this->assignmentRowMatchesClient($row, $client, null)
                    && $this->assignmentRowMatchesCaregiver($row, $employee)) {
                    $pair = $row;
                    break;
                }
            }
        }

        try {
            $this->assignmentService->assignToClient(
                $client,
                $employeeId,
                $pair['relationship'] ?? null,
                false,
                $pair['assigned_since'] ?? null
            );
            Log::info('Document migration created caregiver assignment', [
                'run_id' => $run?->id,
                'client_id' => $clientId,
                'employee_id' => $employeeId,
            ]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('Document migration assignment create failed', [
                'run_id' => $run?->id,
                'client_id' => $clientId,
                'employee_id' => $employeeId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    protected function resolveCaregiverIdFromExcelAssignments(
        DocumentMigrationRun $run,
        Client $client,
        ?int $organizationId = null,
        ?DocumentMigrationPerson $clientPerson = null
    ): ?int {
        $pairs = $this->excelAssignmentsForRun($run);
        if ($pairs === []) {
            return null;
        }

        $employeeIds = [];
        foreach ($pairs as $pair) {
            if (! $this->assignmentRowMatchesClient($pair, $client, $clientPerson)) {
                continue;
            }

            $cgKey = trim((string) ($pair['caregiver_key'] ?? ''));

            // Prefer a matched caregiver person on this run (by excel key, then name).
            $cgPeople = $run->people()
                ->where('entity_type', 'caregiver')
                ->whereIn('laravel_match_confidence', ['exact', 'high'])
                ->whereNotNull('laravel_entity_id')
                ->get();
            $cgPerson = $cgPeople->first(function (DocumentMigrationPerson $p) use ($pair, $cgKey) {
                if ($cgKey !== '' && strcasecmp((string) $p->excel_key, $cgKey) === 0) {
                    return true;
                }
                $employee = Employee::withoutGlobalScopes()->find($p->laravel_entity_id);

                return $employee && $this->assignmentRowMatchesCaregiver($pair, $employee, $p);
            });
            if ($cgPerson) {
                $employeeIds[] = (int) $cgPerson->laravel_entity_id;
                continue;
            }

            $orgId = $organizationId ?? ($client->organization_id ? (int) $client->organization_id : null);

            // Resolve caregiver names from the Caregivers sheet person list when the
            // Assignments row only has keys.
            if (($pair['caregiver_first_name'] ?? '') === '' && $cgKey !== '') {
                $namedFromPeople = $cgPeople->first(
                    fn (DocumentMigrationPerson $p) => strcasecmp((string) $p->excel_key, $cgKey) === 0
                );
                if ($namedFromPeople) {
                    $employeeIds[] = (int) $namedFromPeople->laravel_entity_id;
                    continue;
                }
                $fromCache = collect(Cache::get($this->peopleCacheKey($run), []))
                    ->first(fn ($p) => ($p['entity_type'] ?? '') === 'caregiver'
                        && strcasecmp((string) ($p['excel_key'] ?? ''), $cgKey) === 0);
                if (is_array($fromCache) && ($fromCache['first_name'] ?? '') !== '') {
                    $pair['caregiver_first_name'] = $fromCache['first_name'];
                    $pair['caregiver_last_name'] = $fromCache['last_name'] ?? '';
                    $pair['caregiver_normalized'] = $fromCache['normalized_name']
                        ?? DocumentMigrationNormalizer::name($pair['caregiver_first_name'], $pair['caregiver_last_name']);
                }
            }

            $fromIndex = collect($this->caregiverNameIndex($orgId))
                ->first(function (array $e) use ($pair) {
                    $norm = DocumentMigrationNormalizer::fold((string) ($pair['caregiver_normalized'] ?? ''));

                    return $norm !== '' && ($e['first_last'] === $norm || $e['last_first'] === $norm);
                });
            if ($fromIndex) {
                $employeeIds[] = (int) $fromIndex['id'];
                continue;
            }

            if (trim((string) ($pair['caregiver_first_name'] ?? '')) !== ''
                && trim((string) ($pair['caregiver_last_name'] ?? '')) !== '') {
                $byName = Employee::withoutGlobalScopes()
                    ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
                    ->where('first_name', $pair['caregiver_first_name'])
                    ->where('last_name', $pair['caregiver_last_name'])
                    ->value('id');
                if ($byName) {
                    $employeeIds[] = (int) $byName;
                }
            }
        }

        $employeeIds = array_values(array_unique(array_filter($employeeIds)));

        return count($employeeIds) === 1 ? $employeeIds[0] : null;
    }

    /**
     * @param  array<string, mixed>  $pair
     */
    protected function assignmentRowMatchesClient(array $pair, Client $client, ?DocumentMigrationPerson $person = null): bool
    {
        $key = trim((string) ($pair['client_key'] ?? ''));
        if ($person && $key !== '' && strcasecmp((string) $person->excel_key, $key) === 0) {
            return true;
        }
        $norm = DocumentMigrationNormalizer::fold((string) ($pair['client_normalized'] ?? ''));
        $clientNorm = DocumentMigrationNormalizer::name($client->first_name, $client->last_name);
        if ($norm !== '' && $norm === $clientNorm) {
            return true;
        }
        $first = trim((string) ($pair['client_first_name'] ?? ''));
        $last = trim((string) ($pair['client_last_name'] ?? ''));

        return $first !== '' && $last !== ''
            && strcasecmp((string) $client->first_name, $first) === 0
            && strcasecmp((string) $client->last_name, $last) === 0;
    }

    /**
     * @param  array<string, mixed>  $pair
     */
    protected function assignmentRowMatchesCaregiver(array $pair, Employee $employee, ?DocumentMigrationPerson $person = null): bool
    {
        $key = trim((string) ($pair['caregiver_key'] ?? ''));
        if ($person && $key !== '' && strcasecmp((string) $person->excel_key, $key) === 0) {
            return true;
        }
        $norm = DocumentMigrationNormalizer::fold((string) ($pair['caregiver_normalized'] ?? ''));
        $empNorm = DocumentMigrationNormalizer::name($employee->first_name, $employee->last_name);
        if ($norm !== '' && $norm === $empNorm) {
            return true;
        }
        $first = trim((string) ($pair['caregiver_first_name'] ?? ''));
        $last = trim((string) ($pair['caregiver_last_name'] ?? ''));

        return $first !== '' && $last !== ''
            && strcasecmp((string) $employee->first_name, $first) === 0
            && strcasecmp((string) $employee->last_name, $last) === 0;
    }

    /**
     * How many leading Excel people are already persisted for this run.
     *
     * @param  list<array<string, mixed>>  $people
     */
    protected function processedPeopleCount(DocumentMigrationRun $run, array $people): int
    {
        $keys = DocumentMigrationPerson::query()
            ->where('migration_run_id', $run->id)
            ->pluck('excel_key')
            ->filter()
            ->unique()
            ->all();
        if ($keys === []) {
            return 0;
        }

        $count = 0;
        foreach ($people as $row) {
            $key = $row['excel_key'] ?? null;
            if (! $key || ! in_array($key, $keys, true)) {
                break;
            }
            $count++;
        }

        return $count;
    }

    /**
     * @param  array<string, mixed>  $personRow
     * @param  array<string, mixed>  $scan
     */
    protected function processPerson(DocumentMigrationRun $run, array $personRow, array $scan, ?int $organizationId): void
    {
        $excelKey = $personRow['excel_key'] ?? null;
        $entityType = $personRow['entity_type'] ?? 'client';

        // Idempotent resume: if this Excel person was already processed for the run, skip.
        // Also reuse a sidecar created while scanning the client folder (same Laravel entity).
        $already = DocumentMigrationPerson::query()
            ->where('migration_run_id', $run->id)
            ->where('entity_type', $entityType)
            ->where(function ($q) use ($excelKey, $personRow, $entityType) {
                if ($excelKey) {
                    $q->where('excel_key', $excelKey);
                } else {
                    $q->where('normalized_name', $personRow['normalized_name'] ?? '')
                        ->where('source_excel_row', $personRow['source_excel_row'] ?? null);
                }
                $preseedId = (int) ($personRow['laravel_entity_id'] ?? 0);
                $preseedType = (string) ($personRow['laravel_entity_type'] ?? '');
                if ($preseedId > 0 && $preseedType !== '') {
                    $q->orWhere(function ($q2) use ($preseedId, $preseedType, $entityType) {
                        $q2->where('entity_type', $entityType)
                            ->where('laravel_entity_type', $preseedType)
                            ->where('laravel_entity_id', $preseedId);
                    });
                }
            })
            ->orderByRaw('CASE WHEN excel_key = ? THEN 0 ELSE 1 END', [$excelKey ?? ''])
            ->first();

        // Fully finished person (docs counted, or review with no folder work left).
        // Still backfill chart-field extract when an older run never attempted it.
        if ($already && $already->drive_docs_count !== null) {
            if ($already->field_extract_sources === null
                && in_array($already->laravel_match_confidence, ['exact', 'high'], true)
                && $already->laravel_entity_id) {
                try {
                    $this->extractFieldsForPerson($already->fresh(), (string) $run->drive_root);
                } catch (\Throwable $e) {
                    Log::warning('Document migration field extract backfill failed', [
                        'run_id' => $run->id,
                        'person_id' => $already->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            return;
        }

        // Clients Drive sync (and similar) may pre-bind the chart entity — skip re-matching.
        if (($personRow['laravel_match_confidence'] ?? null) === 'exact'
            && ! empty($personRow['laravel_entity_id'])
            && ! empty($personRow['laravel_entity_type'])) {
            $match = [
                'entity_type' => (string) $personRow['laravel_entity_type'],
                'entity_id' => (int) $personRow['laravel_entity_id'],
                'method' => (string) ($personRow['laravel_match_method'] ?? 'preseeded'),
                'confidence' => 'exact',
                'reason' => null,
            ];
        } else {
            $match = $this->matcher->match($personRow, $organizationId);
        }
        $folder = $this->folderMatcher->match($personRow, $scan['folders'] ?? []);

        $needsReview = in_array($match['confidence'], ['ambiguous', 'not_found'], true)
            || in_array($folder['confidence'], ['ambiguous', 'not_found'], true);

        $person = $already ?: DocumentMigrationPerson::create([
            'migration_run_id' => $run->id,
            'entity_type' => $entityType,
            'excel_key' => $excelKey,
            'source_excel_row' => $personRow['source_excel_row'] ?? null,
            'source_sheet' => $personRow['source_sheet'] ?? null,
            'first_name' => $personRow['first_name'] ?? null,
            'last_name' => $personRow['last_name'] ?? null,
            'normalized_name' => $personRow['normalized_name'] ?? null,
            'dob' => $personRow['dob'] ?? null,
            'phone_normalized' => $personRow['phone_normalized'] ?? null,
            'email_normalized' => $personRow['email_normalized'] ?? null,
            'medicaid_id' => $personRow['medicaid_id'] ?? null,
            'medicare_id' => $personRow['medicare_id'] ?? null,
            'champs_provider_id' => $personRow['champs_provider_id'] ?? null,
            'excel_status' => $personRow['excel_status'] ?? null,
            'laravel_entity_type' => $match['entity_type'],
            'laravel_entity_id' => $match['entity_id'],
            'laravel_match_method' => $match['method'],
            'laravel_match_confidence' => $match['confidence'],
            'drive_folder_relative' => $folder['relative'],
            'drive_folder_confidence' => $folder['confidence'],
            'needs_review' => $needsReview,
            'review_reason' => DocumentMigrationPerson::clipReviewReason($match['reason'] ?? $folder['reason'] ?? null),
            'person_status' => $needsReview ? 'review' : 'matched',
        ]);

        if ($already) {
            $person->forceFill([
                'laravel_entity_type' => $match['entity_type'],
                'laravel_entity_id' => $match['entity_id'],
                'laravel_match_method' => $match['method'],
                'laravel_match_confidence' => $match['confidence'],
                'drive_folder_relative' => $folder['relative'],
                'drive_folder_confidence' => $folder['confidence'],
                'needs_review' => $needsReview,
                'review_reason' => DocumentMigrationPerson::clipReviewReason($match['reason'] ?? $folder['reason'] ?? null),
                'person_status' => $needsReview ? 'review' : 'matched',
            ])->save();
        }

        $filesByFolder = $scan['files_by_folder'] ?? [];
        $folderOk = $folder['relative'] && in_array($folder['confidence'], ['exact', 'high'], true);
        $folderFromFilenames = false;

        // Flat Drive layouts: files named "Sabah Ahmad …" / "AHMAD, SABAH …" with no person folder.
        $nameFiles = $this->filesMatchingPersonName($filesByFolder, $personRow);
        if (! $folderOk && $nameFiles !== []) {
            $inferred = $this->inferFolderRelativeFromFiles($nameFiles);
            $folder = [
                'relative' => $inferred,
                'confidence' => 'high',
                'reason' => 'matched Drive files by person name in filename',
            ];
            $person->forceFill([
                'drive_folder_relative' => $inferred,
                'drive_folder_confidence' => 'high',
                'needs_review' => $person->needs_review || in_array($match['confidence'], ['ambiguous', 'not_found'], true),
                'review_reason' => DocumentMigrationPerson::appendReviewReason(
                    $person->review_reason,
                    'Drive files matched by filename (no exact folder)'
                ),
                'person_status' => $person->needs_review ? 'review' : 'matched',
            ])->save();
            $folderOk = true;
            $folderFromFilenames = true;
        }

        if (! $folderOk) {
            // Mark docs counted as 0 so resume skips this person next time.
            $person->forceFill([
                'drive_docs_count' => 0,
                'existing_docs_count' => 0,
                'missing_docs_count' => 0,
            ])->save();

            return;
        }

        // Excel Assignments → Valora assignment before caregiver-folder routing.
        if ($entityType === 'client'
            && in_array($match['confidence'] ?? '', ['exact', 'high'], true)
            && ! empty($match['entity_id'])) {
            $this->ensureAssignmentFromExcelPair($run, $person, (int) $match['entity_id']);
        }

        // Filename-only matches must not pull the whole parent folder (caregiver PDFs
        // often live under the client's folder — taking all of it attributes the wrong people).
        if ($folderFromFilenames) {
            $files = $nameFiles;
            $files = $this->mergeUniqueFiles(
                $files,
                $this->genericSiblingFiles($filesByFolder, '', $nameFiles)
            );
        } else {
            $files = $this->filesForFolder($filesByFolder, (string) $folder['relative']);
            $files = $this->mergeUniqueFiles($files, $nameFiles);
            $files = $this->mergeUniqueFiles(
                $files,
                $this->genericSiblingFiles($filesByFolder, (string) $folder['relative'], $files)
            );
        }
        $seenPaths = [];
        $existing = 0;
        $missing = 0;

        foreach ($files as $file) {
            $rel = (string) ($file['drive_relative_path'] ?? '');
            if ($rel === '' || isset($seenPaths[$rel])) {
                continue;
            }
            $seenPaths[$rel] = true;

            $fileMatch = $match;
            $classifyAs = (string) $person->entity_type;
            $docPerson = $person;
            $filename = (string) ($file['original_filename'] ?? basename($rel));
            $caregiverSegment = $classifyAs === 'client'
                ? $this->caregiverSubfolder((string) $folder['relative'], $rel)
                : null;
            if ($classifyAs === 'client'
                && ! $this->isClientOnlyDocument($filename)
                && (
                    $caregiverSegment !== null
                    || $this->looksLikeCaregiverForm($filename)
                    || $this->filenameNamesKnownCaregiver($filename, $organizationId)
                )) {
                $fileMatch = $this->resolveCaregiverFromClientMatch(
                    $match,
                    $caregiverSegment ?? 'caregiver',
                    $filename,
                    $organizationId,
                    $run
                );
                if (in_array($fileMatch['confidence'] ?? '', ['exact', 'high'], true) && ! empty($fileMatch['entity_id'])) {
                    $classifyAs = 'caregiver';
                    $docPerson = $this->ensureCaregiverPersonForEmployee(
                        $run,
                        (int) $fileMatch['entity_id'],
                        (string) $folder['relative'],
                        (string) ($person->drive_folder_confidence ?? 'high'),
                        $fileMatch
                    ) ?? $person;
                } else {
                    $fileMatch = $match;
                }
            }

            try {
                $status = $this->classifyAndCompare($run, $docPerson, $file, $fileMatch, $classifyAs);
            } catch (\Throwable $e) {
                Log::warning('Document migration file classify failed (continuing)', [
                    'run_id' => $run->id,
                    'path' => $rel,
                    'error' => $e->getMessage(),
                ]);
                try {
                    DocumentMigrationDocument::create([
                        'migration_run_id' => $run->id,
                        'migration_person_id' => $person->id,
                        'entity_type' => $person->entity_type,
                        'drive_relative_path' => $rel,
                        'drive_file_id' => $file['drive_file_id'] ?? null,
                        'original_filename' => $file['original_filename'] ?? basename($rel),
                        'file_extension' => $file['file_extension'] ?? null,
                        'file_size' => (int) ($file['file_size'] ?? 0),
                        'status' => DocumentMigrationDocument::STATUS_FAILED,
                        'error_message' => $e->getMessage(),
                    ]);
                } catch (\Throwable) {
                    // ignore secondary insert failure
                }
                continue;
            }

            if ($status === DocumentMigrationDocument::STATUS_ALREADY_EXISTS) {
                $existing++;
            } elseif ($status === DocumentMigrationDocument::STATUS_READY) {
                $missing++;
            }
        }

        $person->forceFill([
            'drive_docs_count' => count($seenPaths),
            'existing_docs_count' => $existing,
            'missing_docs_count' => $missing,
        ])->save();

        // Extract chart-field proposals from known PDF types (empty-fill + conflicts).
        $extractFiles = array_values(array_filter($files, function (array $file) use ($folder, $entityType) {
            $rel = (string) ($file['drive_relative_path'] ?? '');
            if ($entityType === 'client' && $this->caregiverSubfolder((string) $folder['relative'], $rel) !== null) {
                return false;
            }

            return true;
        }));
        try {
            $classifyAs = $entityType === 'caregiver' ? 'caregiver' : 'client';
            $topByType = $this->fieldExtract->pickTopFilesPerType($extractFiles, $classifyAs);
            $toHydrate = $this->filesToHydrateForExtract($extractFiles, $topByType);
            $this->fieldExtract->process(
                $person->fresh(),
                $match,
                $this->materializer->hydrateFiles($run, $toHydrate),
                (string) $run->drive_root,
                $classifyAs
            );
            if ($entityType === 'client') {
                $this->extractCaregiverSidecarsForRun($run, [$person->id]);
            }
        } catch (\Throwable $e) {
            Log::warning('Document migration field extract failed (continuing)', [
                'run_id' => $run->id,
                'person_id' => $person->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Re-run PDF field extraction for people on a run (Client Application, Medicaid,
     * Medical Needs, Time & Task, Live-In, Referral, Caregiver Application, MSA-204,
     * I-9, W-4, Direct Deposit, Insurance Waiver, etc.).
     *
     * @param  list<int>|null  $personIds
     * @param  'extract_only'|'fill_empty'|'overwrite'  $applyMode
     * @return array{people: int, proposed: int, needs_ai: int, openai_quota: int, none: int, applied: int, skipped: int, person_failures: int, conflicts_remaining: int}
     */
    public function reExtractFieldsForRun(
        DocumentMigrationRun $run,
        User $actor,
        ?array $personIds = null,
        bool $autoApplyEmpties = true,
        string $applyMode = 'fill_empty'
    ): array {
        $this->assertLocalEnvironmentAllowed();
        $applyMode = $this->normalizeApplyMode($applyMode, $autoApplyEmpties);
        $skipAi = (bool) ($run->summary['field_extract']['skip_ai'] ?? false);
        $this->fieldExtract->setSkipAi($skipAi);

        $query = $run->people()
            ->whereIn('laravel_match_confidence', ['exact', 'high'])
            ->whereNotNull('laravel_entity_id');
        if ($personIds) {
            $query->whereIn('id', $personIds);
        }

        $people = 0;
        $proposed = 0;
        $needsAi = 0;
        $openaiQuota = 0;
        $none = 0;
        $personFailures = 0;
        $driveRoot = (string) $run->drive_root;
        $touchedIds = [];

        foreach ($query->get() as $person) {
            if ($run->fresh()?->cancel_requested_at) {
                break;
            }
            try {
                $this->extractFieldsForPerson($person, $driveRoot);
            } catch (\Throwable $e) {
                $personFailures++;
                Log::warning('Field extract failed for person — continuing', [
                    'run_id' => $run->id,
                    'person_id' => $person->id,
                    'error' => $e->getMessage(),
                ]);
                $person->forceFill([
                    'field_extract_status' => 'review',
                    'needs_review' => true,
                    'review_reason' => DocumentMigrationPerson::appendReviewReason(
                        $person->review_reason,
                        'extraction_failure: '.$e->getMessage()
                    ),
                    'person_status' => 'review',
                ])->save();
            }
            $people++;
            $touchedIds[] = (int) $person->id;
            $status = (string) $person->fresh()->field_extract_status;
            if ($status === 'proposed' || $status === 'partial') {
                $proposed++;
            } elseif ($status === 'needs_ai') {
                $needsAi++;
            } elseif ($status === 'openai_quota') {
                $openaiQuota++;
            } else {
                $none++;
            }
        }

        // Also extract caregiver-typed docs that landed under a client person's folder
        // onto the matched caregiver chart (stored on a sidecar person row).
        try {
            $sidecarIds = $this->extractCaregiverSidecarsForRun($run, $personIds);
            $touchedIds = array_values(array_unique(array_merge($touchedIds, $sidecarIds)));
        } catch (\Throwable $e) {
            Log::warning('Caregiver sidecar extract failed — continuing', [
                'run_id' => $run->id,
                'error' => $e->getMessage(),
            ]);
        }

        $applied = 0;
        $skipped = 0;
        if ($applyMode !== 'extract_only' && $touchedIds !== []) {
            $apply = $this->applyFieldFills($run, $actor, $touchedIds);
            $applied = $apply['applied'];
            $skipped = $apply['skipped'];
            if ($applyMode === 'overwrite') {
                $overwrite = $this->overwriteConflictsForPeople($run, $actor, $touchedIds);
                $applied += $overwrite['applied'];
                $skipped += $overwrite['skipped'];
            }
        }

        $conflictsRemaining = (int) $run->people()
            ->when($touchedIds !== [], fn ($q) => $q->whereIn('id', $touchedIds))
            ->get()
            ->sum(fn (DocumentMigrationPerson $p) => count($p->field_conflicts ?? []));

        return [
            'people' => $people,
            'proposed' => $proposed,
            'needs_ai' => $needsAi,
            'openai_quota' => $openaiQuota,
            'none' => $none,
            'applied' => $applied,
            'skipped' => $skipped,
            'person_failures' => $personFailures,
            'conflicts_remaining' => $conflictsRemaining,
            'apply_mode' => $applyMode,
        ];
    }

    /**
     * @param  list<int>|null  $personIds
     * @return array{people: int, applied: int, skipped: int}
     */
    public function overwriteConflictsForPeople(
        DocumentMigrationRun $run,
        User $actor,
        ?array $personIds = null
    ): array {
        $query = $run->people()->whereIn('field_extract_status', ['proposed', 'partial', 'applied']);
        if ($personIds) {
            $query->whereIn('id', $personIds);
        }

        $people = 0;
        $applied = 0;
        $skipped = 0;
        foreach ($query->get() as $person) {
            $paths = collect($person->field_conflicts ?? [])
                ->pluck('path')
                ->filter(fn ($p) => is_string($p) && $p !== '')
                ->values()
                ->all();
            if ($paths === []) {
                continue;
            }
            $people++;
            try {
                $result = $this->fieldApply->applyForPerson($person, $actor, null, $paths);
                $applied += $result['applied'];
                $skipped += $result['skipped'];
            } catch (\Throwable $e) {
                Log::warning('Conflict overwrite failed for person — continuing', [
                    'run_id' => $run->id,
                    'person_id' => $person->id,
                    'error' => $e->getMessage(),
                ]);
                $skipped++;
            }
        }

        return compact('people', 'applied', 'skipped');
    }

    protected function normalizeApplyMode(string $applyMode, bool $autoApplyEmpties = true): string
    {
        $mode = strtolower(trim($applyMode));
        if (in_array($mode, ['extract_only', 'fill_empty', 'overwrite'], true)) {
            return $mode;
        }

        return $autoApplyEmpties ? 'fill_empty' : 'extract_only';
    }

    /**
     * Extract chart-field proposals for one migration person from their Drive files.
     */
    public function extractFieldsForPerson(DocumentMigrationPerson $person, string $driveRoot): void
    {
        $run = $person->relationLoaded('run')
            ? $person->run
            : DocumentMigrationRun::query()->find($person->migration_run_id);

        $files = $person->documents()
            ->get(['drive_relative_path', 'drive_file_id', 'original_filename', 'file_size'])
            ->map(fn (DocumentMigrationDocument $d) => [
                'drive_relative_path' => $d->drive_relative_path,
                'drive_file_id' => $d->drive_file_id,
                'original_filename' => $d->original_filename,
                'file_size' => (int) $d->file_size,
            ])
            ->all();

        if ($files === [] && $person->drive_folder_relative && $run) {
            // Fallback: rescan folder when documents were not staged yet.
            $source = $this->normalizeDriveSource($run->drive_source ?? 'desktop');
            if ($source === 'google_api') {
                $folderId = str_starts_with($driveRoot, 'gdrive://')
                    ? substr($driveRoot, strlen('gdrive://'))
                    : $this->resolveGoogleFolderId($driveRoot);
                $scan = $this->googleDrive->scan($folderId);
            } else {
                $scan = $this->scanner->scan($driveRoot);
            }
            $files = $this->filesForFolder($scan['files_by_folder'] ?? [], (string) $person->drive_folder_relative);
        }

        $entityType = (string) $person->entity_type;
        $classifyAs = $entityType === 'caregiver' ? 'caregiver' : 'client';

        // Client people: only client-side docs (skip caregiver subfolder files here).
        if ($classifyAs === 'client' && $person->drive_folder_relative) {
            $folder = (string) $person->drive_folder_relative;
            $files = array_values(array_filter($files, function (array $file) use ($folder) {
                $rel = (string) ($file['drive_relative_path'] ?? '');

                return $this->caregiverSubfolder($folder, $rel) === null;
            }));
        }

        $match = [
            'entity_type' => $person->laravel_entity_type,
            'entity_id' => $person->laravel_entity_id,
            'method' => $person->laravel_match_method,
            'confidence' => $person->laravel_match_confidence,
            'reason' => $person->review_reason,
        ];

        // Classify/score from metadata first, then download only top-K winners (+ ID files for photo).
        $topByType = $this->fieldExtract->pickTopFilesPerType($files, $classifyAs);
        $toHydrate = $this->filesToHydrateForExtract($files, $topByType);

        if ($run) {
            $toHydrate = $this->materializer->hydrateFiles($run, $toHydrate);
            $this->fieldExtract->setSkipAi((bool) ($run->summary['field_extract']['skip_ai'] ?? false));
        }

        $this->fieldExtract->process($person, $match, $toHydrate, $driveRoot, $classifyAs);
    }

    /**
     * Unique file rows to download: top-K per type plus up to 2 front-ID candidates.
     *
     * @param  list<array<string, mixed>>  $allFiles
     * @param  array<string, list<array{file: array<string, mixed>, score: int}>>|array<string, array<string, mixed>>  $topByType
     * @return list<array<string, mixed>>
     */
    protected function filesToHydrateForExtract(array $allFiles, array $topByType): array
    {
        $toHydrate = [];
        $paths = [];
        foreach ($topByType as $rows) {
            // Support legacy winner map (type => file) and top-K (type => list of {file,score}).
            if (isset($rows['drive_relative_path']) || isset($rows['original_filename'])) {
                $rows = [['file' => $rows]];
            }
            foreach ($rows as $row) {
                $file = is_array($row['file'] ?? null) ? $row['file'] : (is_array($row) ? $row : null);
                if (! is_array($file)) {
                    continue;
                }
                $rel = (string) ($file['drive_relative_path'] ?? '');
                if ($rel !== '' && isset($paths[$rel])) {
                    continue;
                }
                $toHydrate[] = $file;
                if ($rel !== '') {
                    $paths[$rel] = true;
                }
            }
        }

        $extra = 0;
        foreach ($allFiles as $file) {
            if ($extra >= 2) {
                break;
            }
            $name = (string) ($file['original_filename'] ?? basename((string) ($file['drive_relative_path'] ?? '')));
            $rel = (string) ($file['drive_relative_path'] ?? '');
            if ($rel !== '' && isset($paths[$rel])) {
                continue;
            }
            if (! $this->documentStorage->isIdDocument(null, $name.' '.$rel, $name)) {
                continue;
            }
            if (preg_match('/\bback\s*id\b/i', $name.' '.$rel)) {
                continue;
            }
            $toHydrate[] = $file;
            $paths[$rel] = true;
            $extra++;
        }

        return $toHydrate !== [] ? $toHydrate : $allFiles;
    }

    /**
     * For client people, pull caregiver Application / I-9 / W-4 / Direct Deposit /
     * MSA-204 / Waiver / Live-In from caregiver subfolders onto matched caregivers.
     *
     * @param  list<int>|null  $limitToClientPersonIds
     * @return list<int> sidecar person ids touched
     */
    protected function extractCaregiverSidecarsForRun(DocumentMigrationRun $run, ?array $limitToClientPersonIds = null): array
    {
        $query = $run->people()->where('entity_type', 'client')
            ->whereIn('laravel_match_confidence', ['exact', 'high'])
            ->whereNotNull('laravel_entity_id');
        if ($limitToClientPersonIds) {
            $query->whereIn('id', $limitToClientPersonIds);
        }

        $driveRoot = (string) $run->drive_root;
        $touched = [];

        foreach ($query->with('documents')->get() as $clientPerson) {
            $folder = (string) ($clientPerson->drive_folder_relative ?? '');
            if ($folder === '') {
                continue;
            }

            $byCaregiver = [];
            foreach ($clientPerson->documents as $doc) {
                $rel = (string) $doc->drive_relative_path;
                $segment = $this->caregiverSubfolder($folder, $rel);
                if ($segment === null && ! $this->looksLikeCaregiverForm((string) $doc->original_filename)) {
                    continue;
                }
                // Root-level caregiver forms under the client folder still count when named for a caregiver.
                $cgMatch = $this->resolveCaregiverFromClientMatch(
                    [
                        'entity_type' => $clientPerson->laravel_entity_type,
                        'entity_id' => $clientPerson->laravel_entity_id,
                        'method' => $clientPerson->laravel_match_method,
                        'confidence' => $clientPerson->laravel_match_confidence,
                        'reason' => null,
                    ],
                    $segment ?? 'caregiver',
                    (string) $doc->original_filename,
                    $run->organization_id ? (int) $run->organization_id : null,
                    $run
                );
                if (! in_array($cgMatch['confidence'] ?? '', ['exact', 'high'], true) || empty($cgMatch['entity_id'])) {
                    continue;
                }
                $type = $this->chartFiling->guessType((string) $doc->original_filename.' '.$rel);
                if (! DriveFieldMap::isExtractable($type)) {
                    continue;
                }
                $def = DriveFieldMap::definition($type);
                if (($def['entity'] ?? null) === 'client') {
                    continue;
                }

                $id = (int) $cgMatch['entity_id'];
                $byCaregiver[$id]['match'] = $cgMatch;
                $byCaregiver[$id]['files'][] = [
                    'drive_relative_path' => $rel,
                    'drive_file_id' => $doc->drive_file_id,
                    'original_filename' => $doc->original_filename,
                    'file_size' => (int) $doc->file_size,
                ];
            }

            foreach ($byCaregiver as $employeeId => $bucket) {
                $employee = Employee::withoutGlobalScopes()->find($employeeId);
                if (! $employee) {
                    continue;
                }
                $sidecar = DocumentMigrationPerson::query()
                    ->where('migration_run_id', $run->id)
                    ->where('entity_type', 'caregiver')
                    ->where('laravel_entity_type', Employee::class)
                    ->where('laravel_entity_id', $employeeId)
                    ->first();

                if (! $sidecar) {
                    $sidecar = DocumentMigrationPerson::create([
                        'migration_run_id' => $run->id,
                        'entity_type' => 'caregiver',
                        'excel_key' => 'drive:caregiver:'.$employeeId,
                        'first_name' => $employee->first_name,
                        'last_name' => $employee->last_name,
                        'normalized_name' => DocumentMigrationNormalizer::name($employee->first_name, $employee->last_name),
                        'laravel_entity_type' => Employee::class,
                        'laravel_entity_id' => $employeeId,
                        'laravel_match_method' => $bucket['match']['method'] ?? 'caregiver_from_client_folder',
                        'laravel_match_confidence' => $bucket['match']['confidence'] ?? 'high',
                        'drive_folder_relative' => $folder,
                        'drive_folder_confidence' => $clientPerson->drive_folder_confidence,
                        'person_status' => 'matched',
                        'drive_docs_count' => count($bucket['files']),
                        'existing_docs_count' => 0,
                        'missing_docs_count' => 0,
                    ]);
                }

                $best = $this->fieldExtract->pickTopFilesPerType($bucket['files'], 'caregiver');
                $toHydrate = $this->filesToHydrateForExtract($bucket['files'], $best);
                $this->fieldExtract->process(
                    $sidecar,
                    $bucket['match'],
                    $this->materializer->hydrateFiles($run, $toHydrate),
                    $driveRoot,
                    'caregiver'
                );
                $touched[] = (int) $sidecar->id;
            }
        }

        return array_values(array_unique($touched));
    }

    protected function looksLikeCaregiverForm(string $filename): bool
    {
        $type = $this->chartFiling->guessType($filename);
        $fold = mb_strtolower($filename);

        return in_array($type, [
            'Caregiver Application (signed)',
            'CHAMPS Enrollment (MSA-204)',
            'I-9',
            'W-4',
            'Direct Deposit Form',
            'Insurance Waiver',
            'Live-In Attestation',
        ], true)
            || (str_contains($fold, 'employment') && str_contains($fold, 'appli'))
            || (str_contains($fold, 'caregiver') && str_contains($fold, 'appli'));
    }

    /**
     * Reuse the seeded caregiver person (CG-{id}) or create a sidecar so review UI
     * groups caregiver-named files under the caregiver, not the client folder owner.
     *
     * @param  array<string, mixed>  $match
     */
    protected function ensureCaregiverPersonForEmployee(
        DocumentMigrationRun $run,
        int $employeeId,
        string $folderRelative,
        string $folderConfidence,
        array $match
    ): ?DocumentMigrationPerson {
        $existing = DocumentMigrationPerson::query()
            ->where('migration_run_id', $run->id)
            ->where('entity_type', 'caregiver')
            ->where('laravel_entity_type', Employee::class)
            ->where('laravel_entity_id', $employeeId)
            ->orderByRaw("CASE WHEN excel_key = ? THEN 0 ELSE 1 END", ['CG-'.$employeeId])
            ->first();
        if ($existing) {
            return $existing;
        }

        $employee = Employee::withoutGlobalScopes()->find($employeeId);
        if (! $employee) {
            return null;
        }

        return DocumentMigrationPerson::create([
            'migration_run_id' => $run->id,
            'entity_type' => 'caregiver',
            'excel_key' => 'drive:caregiver:'.$employeeId,
            'first_name' => $employee->first_name,
            'last_name' => $employee->last_name,
            'normalized_name' => DocumentMigrationNormalizer::name($employee->first_name, $employee->last_name),
            'laravel_entity_type' => Employee::class,
            'laravel_entity_id' => $employeeId,
            'laravel_match_method' => $match['method'] ?? 'caregiver_from_client_folder',
            'laravel_match_confidence' => $match['confidence'] ?? 'high',
            'drive_folder_relative' => $folderRelative,
            'drive_folder_confidence' => $folderConfidence,
            'person_status' => 'matched',
            // null = not finished yet so the seeded CG-{id} pass can still run.
            'drive_docs_count' => null,
            'existing_docs_count' => null,
            'missing_docs_count' => null,
        ]);
    }

    protected function filenameNamesKnownCaregiver(string $filename, ?int $organizationId): bool
    {
        $hay = ' '.DocumentMigrationNormalizer::fold(pathinfo($filename, PATHINFO_FILENAME)).' ';
        if (trim($hay) === '') {
            return false;
        }

        foreach ($this->caregiverNameIndex($organizationId) as $entry) {
            $fl = trim((string) ($entry['first_last'] ?? ''));
            $lf = trim((string) ($entry['last_first'] ?? ''));
            if ($fl !== '' && str_contains($hay, ' '.$fl.' ')) {
                return true;
            }
            if ($lf !== '' && str_contains($hay, ' '.$lf.' ')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Apply proposed chart-field fills (and optional conflict overwrites) for people on a run.
     *
     * @param  list<int>|null  $personIds
     * @param  list<string>|null  $paths
     * @param  list<string>  $conflictUsePdf
     * @return array{people: int, applied: int, skipped: int}
     */
    public function applyFieldFills(
        DocumentMigrationRun $run,
        User $actor,
        ?array $personIds = null,
        ?array $paths = null,
        array $conflictUsePdf = []
    ): array {
        $this->assertLocalEnvironmentAllowed();

        $query = $run->people()->whereIn('field_extract_status', ['proposed', 'partial']);
        if ($personIds) {
            $query->whereIn('id', $personIds);
        }

        $people = 0;
        $applied = 0;
        $skipped = 0;
        foreach ($query->get() as $person) {
            try {
                $result = $this->fieldApply->applyForPerson($person, $actor, $paths, $conflictUsePdf);
                $people++;
                $applied += $result['applied'];
                $skipped += $result['skipped'];
            } catch (\Throwable $e) {
                Log::warning('Field apply failed for person — continuing', [
                    'run_id' => $run->id,
                    'person_id' => $person->id,
                    'error' => $e->getMessage(),
                ]);
                $people++;
                $skipped++;
            }
        }

        return compact('people', 'applied', 'skipped');
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $filesByFolder
     * @return list<array<string, mixed>>
     */
    protected function filesForFolder(array $filesByFolder, string $folderRelative): array
    {
        $out = [];
        foreach ($filesByFolder as $folder => $files) {
            if ($folder === $folderRelative || str_starts_with($folder, $folderRelative.'/')) {
                foreach ($files as $file) {
                    $out[] = $file;
                }
            }
        }

        return $out;
    }

    /**
     * Find files anywhere in the Drive index whose filename fuzzy-matches the person.
     *
     * @param  array<string, list<array<string, mixed>>>  $filesByFolder
     * @param  array<string, mixed>  $personRow
     * @return list<array<string, mixed>>
     */
    public function filesMatchingPersonName(array $filesByFolder, array $personRow): array
    {
        $first = (string) ($personRow['first_name'] ?? '');
        $last = (string) ($personRow['last_name'] ?? '');
        $normalized = (string) ($personRow['normalized_name'] ?? '');
        if ($first === '' && $last === '' && $normalized === '') {
            return [];
        }

        $out = [];
        foreach ($filesByFolder as $files) {
            foreach ($files as $file) {
                $name = (string) ($file['original_filename'] ?? '');
                $path = (string) ($file['drive_relative_path'] ?? $name);
                $hay = $name.' '.$path;
                if (DocumentMigrationNameMatch::haystackMatchesPerson($hay, $first, $last, $normalized)) {
                    $out[] = $file;
                }
            }
        }

        return $out;
    }

    /**
     * Generic identity files (ID.PNG, SSN.HEIC, Adobe Scan…) in the same folder as known person files.
     *
     * @param  array<string, list<array<string, mixed>>>  $filesByFolder
     * @param  list<array<string, mixed>>  $already
     * @return list<array<string, mixed>>
     */
    public function genericSiblingFiles(array $filesByFolder, string $folderRelative, array $already): array
    {
        $parents = [];
        foreach ($already as $file) {
            $rel = str_replace('\\', '/', (string) ($file['drive_relative_path'] ?? ''));
            $dir = trim(dirname($rel), '/.');
            if ($dir !== '' && $dir !== '.') {
                $parents[$dir] = true;
            }
        }
        if ($folderRelative !== '') {
            $parents[$folderRelative] = true;
        }
        if ($parents === []) {
            return [];
        }

        $out = [];
        foreach ($filesByFolder as $folder => $files) {
            $folder = str_replace('\\', '/', (string) $folder);
            $inScope = false;
            foreach (array_keys($parents) as $parent) {
                if ($folder === $parent || str_starts_with($folder, $parent.'/')) {
                    $inScope = true;
                    break;
                }
            }
            if (! $inScope) {
                continue;
            }
            foreach ($files as $file) {
                $filename = (string) ($file['original_filename'] ?? '');
                if (DocumentMigrationNameMatch::isGenericIdentityFilename($filename)) {
                    $out[] = $file;
                }
            }
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $files
     */
    public function inferFolderRelativeFromFiles(array $files): string
    {
        $dirs = [];
        foreach ($files as $file) {
            $rel = str_replace('\\', '/', (string) ($file['drive_relative_path'] ?? ''));
            $dir = trim(dirname($rel), '/.');
            if ($dir === '' || $dir === '.') {
                $dirs[''] = ($dirs[''] ?? 0) + 1;
            } else {
                $dirs[$dir] = ($dirs[$dir] ?? 0) + 1;
            }
        }
        if ($dirs === []) {
            return '';
        }
        arsort($dirs);

        return (string) array_key_first($dirs);
    }

    /**
     * @param  list<array<string, mixed>>  $base
     * @param  list<array<string, mixed>>  $extra
     * @return list<array<string, mixed>>
     */
    protected function mergeUniqueFiles(array $base, array $extra): array
    {
        $seen = [];
        $out = [];
        foreach (array_merge($base, $extra) as $file) {
            $key = (string) ($file['drive_relative_path'] ?? $file['original_filename'] ?? '');
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $file;
        }

        return $out;
    }

    /**
     * Name of the first subfolder under Patient Folder/{Client}/ when it is a caregiver
     * folder ("Caregiver", "NEW CAREGIVER", "Old Caregiver", "Caregiver- Jane Doe", …).
     */
    public function caregiverSubfolder(string $personFolder, string $relativePath): ?string
    {
        $base = str_replace('\\', '/', mb_strtolower(trim($personFolder, '/\\')));
        $path = str_replace('\\', '/', mb_strtolower(trim($relativePath, '/\\')));
        if ($base === '' || ! str_starts_with($path, $base.'/')) {
            return null;
        }
        $rest = substr($path, strlen($base) + 1);
        $slash = strpos($rest, '/');
        if ($slash === false) {
            return null;
        }
        $segment = substr($rest, 0, $slash);

        return str_contains($segment, 'caregiver') ? $segment : null;
    }

    /**
     * Pick the caregiver chart for a file in a client's caregiver subfolder: a Valora
     * caregiver named in the subfolder/filename wins; otherwise the client's active
     * caregiver, but only when the file can't belong to a former caregiver.
     * Excel Assignments (and newly created Valora assignments) fill gaps when the
     * generic "Caregiver" folder has no name in the path.
     *
     * @param  array{entity_type: ?string, entity_id: ?int, method: ?string, confidence: string, reason: ?string}  $clientMatch
     * @return array{entity_type: ?string, entity_id: ?int, method: ?string, confidence: string, reason: ?string}
     */
    public function resolveCaregiverFromClientMatch(
        array $clientMatch,
        string $segment = 'caregiver',
        string $filename = '',
        ?int $organizationId = null,
        ?DocumentMigrationRun $run = null
    ): array {
        $miss = fn (string $reason) => [
            'entity_type' => null,
            'entity_id' => null,
            'method' => null,
            'confidence' => 'not_found',
            'reason' => $reason,
        ];
        $hit = function (int $id, string $method) use ($clientMatch, $run) {
            $this->ensureAssignmentIfMissing((int) $clientMatch['entity_id'], $id, $run);

            return [
                'entity_type' => Employee::class,
                'entity_id' => $id,
                'method' => $method,
                'confidence' => 'high',
                'reason' => null,
            ];
        };

        if (($clientMatch['entity_type'] ?? null) !== Client::class || ! $clientMatch['entity_id']) {
            return $miss('Caregiver subfolder but client Laravel match missing');
        }

        $client = Client::withoutGlobalScopes()->with('caregiverAssignments')->find($clientMatch['entity_id']);
        if (! $client) {
            return $miss('Caregiver subfolder but client Laravel match missing');
        }
        $organizationId ??= $client->organization_id;
        $hay = ' '.DocumentMigrationNormalizer::fold($segment.' '.pathinfo($filename, PATHINFO_FILENAME)).' ';

        $named = collect($this->caregiverNameIndex($organizationId))
            ->filter(fn (array $e) => str_contains($hay, ' '.$e['first_last'].' ') || str_contains($hay, ' '.$e['last_first'].' '))
            ->pluck('id')->unique()->values();
        if ($named->count() === 1) {
            return $hit((int) $named->first(), 'caregiver_name_in_path');
        }
        $assignedIds = $client->caregiverAssignments->pluck('employee_id')->filter()->unique();
        if ($named->count() > 1) {
            $assignedNamed = $named->intersect($assignedIds)->values();
            if ($assignedNamed->count() === 1) {
                return $hit((int) $assignedNamed->first(), 'caregiver_name_in_path');
            }

            return $miss('Caregiver folder file names more than one caregiver');
        }

        if (preg_match('/\b(old|former|previous|prior|past)\b/', $segment)) {
            return $miss('Former-caregiver folder and no Valora caregiver named in the file');
        }

        // Excel Assignments sheet: resolve when Valora has no active caregiver yet.
        if ($run) {
            $fromExcel = $this->resolveCaregiverIdFromExcelAssignments($run, $client, $organizationId);
            if ($fromExcel) {
                return $hit($fromExcel, 'excel_assignment');
            }
        }

        $client->load('caregiverAssignments');
        $client->setRelation('caregiverAssignments', $client->caregiverAssignments->where('status', 'Active')->values());
        $caregiver = $client->primary_caregiver;
        if (! $caregiver) {
            return $miss('Caregiver subfolder but no active assigned caregiver in Valora');
        }

        $first = DocumentMigrationNormalizer::fold((string) $caregiver->first_name);
        $last = DocumentMigrationNormalizer::fold((string) $caregiver->last_name);
        $mentionsPrimary = ($first !== '' && str_contains($hay, ' '.$first.' '))
            || ($last !== '' && str_contains($hay, ' '.$last.' '));
        if ($mentionsPrimary || $assignedIds->count() <= 1) {
            return $hit((int) $caregiver->id, 'client_assignment');
        }

        return $miss('Caregiver folder file does not name the active caregiver (client has had several)');
    }

    /** Client paperwork (invoices, authorizations, eligibility) stays on the client even inside a caregiver folder. */
    public function isClientOnlyDocument(string $filename): bool
    {
        $type = $this->chartFiling->guessType($filename);
        $category = ChartFilingService::TYPES[$type][0] ?? null;

        return in_array($category, ['Authorizations', 'Billing'], true)
            || in_array($type, ['MDHHS-6200 Medical Needs', 'DHS-390', 'MSA-4676', 'DHS-4771 FICA Form'], true)
            || ($type === 'Client Application (signed)' && stripos($filename, 'client') !== false)
            || ($type === 'Signed Form' && (bool) preg_match('/checklist|monthly check/i', $filename));
    }

    /** @var array<int|string, list<array{id: int, first_last: string, last_first: string}>> */
    protected array $caregiverNameIndexCache = [];

    /**
     * @return list<array{id: int, first_last: string, last_first: string}>
     */
    protected function caregiverNameIndex(?int $organizationId): array
    {
        $key = $organizationId ?? 'all';
        if (! isset($this->caregiverNameIndexCache[$key])) {
            $this->caregiverNameIndexCache[$key] = Employee::withoutGlobalScopes()
                ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))
                ->get(['id', 'first_name', 'last_name'])
                ->map(fn (Employee $e) => [
                    'id' => (int) $e->id,
                    'first_last' => DocumentMigrationNormalizer::name($e->first_name, $e->last_name),
                    'last_first' => DocumentMigrationNormalizer::name($e->last_name, $e->first_name),
                ])
                ->filter(fn (array $e) => str_contains($e['first_last'], ' '))
                ->values()
                ->all();
        }

        return $this->caregiverNameIndexCache[$key];
    }

    /**
     * @param  array<string, mixed>  $file
     * @param  array{entity_type: ?string, entity_id: ?int, method: ?string, confidence: string, reason: ?string}  $match
     */
    protected function classifyAndCompare(
        DocumentMigrationRun $run,
        DocumentMigrationPerson $person,
        array $file,
        array $match,
        ?string $classifyAs = null
    ): string {
        $relativePath = (string) ($file['drive_relative_path'] ?? '');
        $prior = DocumentMigrationDocument::query()
            ->where('migration_run_id', $run->id)
            ->where('drive_relative_path', $relativePath)
            ->first();
        if ($prior) {
            return (string) $prior->status;
        }

        // Dry-scan must NOT hash Drive files — Google Drive for Desktop I/O routinely
        // exceeds PHP request limits. Content-hash duplicate checks run at import time.
        $hash = null;
        $maxBytes = ((int) config('document_migration.max_kilobytes', 10240)) * 1024;
        $size = (int) ($file['file_size'] ?? 0);
        $entityType = $classifyAs ?: (string) $person->entity_type;

        $classification = $this->classifier->classify(
            (string) $file['original_filename'],
            $relativePath,
            $entityType
        );

        // Align with Caregiver Pay tab + CaregiverPayStubController.
        if ($entityType === 'caregiver' && ($classification['folder'] ?? null) === 'pay') {
            $classification['type'] = 'Pay stub';
            $classification['destination'] = 'Pay & Payroll';
            $classification['certain'] = true;
        }

        $status = DocumentMigrationDocument::STATUS_DISCOVERED;
        $error = null;
        // Caregiver-classified files must hang off a caregiver person row (not the client
        // folder owner) so review UI does not show "Jamila · Caregiver" for Amal's PDFs.
        $personForDoc = $person;
        if ($entityType === 'caregiver'
            && ($match['entity_type'] ?? null) === Employee::class
            && ! empty($match['entity_id'])
            && (
                $person->entity_type !== 'caregiver'
                || (int) $person->laravel_entity_id !== (int) $match['entity_id']
            )) {
            $personForDoc = $this->ensureCaregiverPersonForEmployee(
                $run,
                (int) $match['entity_id'],
                (string) ($person->drive_folder_relative ?? ''),
                (string) ($person->drive_folder_confidence ?? 'high'),
                $match
            ) ?? $person;
        }
        $confidence = $personForDoc->drive_folder_confidence ?: $person->drive_folder_confidence;
        if (($match['confidence'] ?? null) === 'not_found' || ($match['confidence'] ?? null) === 'ambiguous') {
            $confidence = $match['confidence'];
        }

        if ($size <= 0 || ($maxBytes > 0 && $size > $maxBytes)) {
            $status = DocumentMigrationDocument::STATUS_SKIPPED;
            $error = $size <= 0 ? 'empty file' : 'file exceeds max size';
        } elseif (in_array($match['confidence'] ?? '', ['ambiguous', 'not_found'], true) || ! $match['entity_id']) {
            $status = DocumentMigrationDocument::STATUS_AMBIGUOUS;
            $error = $match['reason'] ?? 'Laravel entity missing for this file';
        } elseif (! $classification['certain']) {
            $status = DocumentMigrationDocument::STATUS_AMBIGUOUS;
            $error = 'document type/destination uncertain';
        } else {
            $entity = $this->resolveEntity($match['entity_type'], $match['entity_id']);
            if (! $entity) {
                $status = DocumentMigrationDocument::STATUS_AMBIGUOUS;
                $error = 'Laravel entity missing';
            } elseif ($this->softFilenameDuplicate($entity, (string) $file['original_filename'], $size)) {
                // Dry-scan uses filename+size only (fast). Content-hash duplicate
                // detection runs again at import time via ChartFilingService.
                $status = DocumentMigrationDocument::STATUS_ALREADY_EXISTS;
                $error = 'same filename+size already on chart';
            } else {
                $status = DocumentMigrationDocument::STATUS_READY;
            }
        }

        try {
            DocumentMigrationDocument::create([
                'migration_run_id' => $run->id,
                'migration_person_id' => $personForDoc->id,
                'entity_type' => $entityType,
                'entity_id' => $match['entity_id'],
                'laravel_entity_type' => $match['entity_type'],
                'laravel_entity_id' => $match['entity_id'],
                'source_excel_row' => $personForDoc->source_excel_row,
                'drive_relative_path' => $relativePath,
                'drive_file_id' => $file['drive_file_id'] ?? null,
                'original_filename' => $file['original_filename'],
                'file_extension' => $file['file_extension'] ?? null,
                'file_size' => $size,
                'file_hash' => $hash,
                'drive_modified_at' => $file['drive_modified_at'] ?? null,
                'detected_document_type' => $classification['type'],
                'intended_folder' => $classification['folder'],
                'intended_destination' => $classification['destination'],
                'match_confidence' => $confidence,
                'status' => $status,
                'error_message' => $error,
            ]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            $existing = DocumentMigrationDocument::query()
                ->where('migration_run_id', $run->id)
                ->where(function ($q) use ($relativePath, $hash) {
                    $q->where('drive_relative_path', $relativePath);
                    if ($hash) {
                        $q->orWhere('file_hash', $hash);
                    }
                })
                ->first();

            return $existing?->status ?: DocumentMigrationDocument::STATUS_ALREADY_EXISTS;
        }

        return $status;
    }

    protected function softFilenameDuplicate($entity, string $originalFilename, int $size): bool
    {
        return Document::withoutGlobalScopes()
            ->where('documentable_type', $entity->getMorphClass())
            ->where('documentable_id', $entity->getKey())
            ->where('original_filename', $originalFilename)
            ->where(function ($q) use ($size) {
                $q->where('file_size', $size)->orWhereNull('file_size');
            })
            ->exists();
    }

    protected function alreadyImportedHash(?string $hash, ?string $entityType, ?int $entityId): bool
    {
        if (! $hash || ! $entityType || ! $entityId) {
            return false;
        }

        return DocumentMigrationDocument::query()
            ->where('file_hash', $hash)
            ->where('laravel_entity_type', $entityType)
            ->where('laravel_entity_id', $entityId)
            ->where('status', DocumentMigrationDocument::STATUS_IMPORTED)
            ->exists();
    }

    protected function resolveEntity(?string $type, ?int $id): Client|Employee|Intake|null
    {
        if (! $type || ! $id) {
            return null;
        }

        return match ($type) {
            Client::class, 'Client' => Client::withoutGlobalScopes()->find($id),
            Employee::class, 'Employee' => Employee::withoutGlobalScopes()->find($id),
            Intake::class, 'Intake' => Intake::withoutGlobalScopes()->find($id),
            default => null,
        };
    }

    public function buildSummary(DocumentMigrationRun $run): array
    {
        $run->loadMissing('people');
        $prior = is_array($run->summary) ? $run->summary : [];

        return [
            'total_excel_records' => $run->people_processed,
            'records_matched_to_laravel' => $run->people_matched,
            'records_missing_from_laravel' => $run->people_missing,
            'drive_folders_found' => $run->folders_found,
            'folders_not_found' => $run->folders_not_found,
            'ambiguous_matches' => $run->folders_ambiguous + $run->people()->where('laravel_match_confidence', 'ambiguous')->count(),
            'total_drive_documents_discovered' => $run->documents_discovered,
            'already_existing_documents' => $run->documents_already_exists,
            'documents_ready_to_import' => $run->documents_ready,
            'documents_requiring_review' => $run->documents_review,
            'documents_imported' => $run->documents_imported,
            'documents_failed' => $run->documents_failed,
            'people_selection_mode' => $prior['people_selection_mode'] ?? 'all',
            'selected_person_keys' => $prior['selected_person_keys'] ?? [],
            'selected_person_count' => $prior['selected_person_count'] ?? 0,
            'people_before_selection_filter' => $prior['people_before_selection_filter'] ?? $run->people_processed,
            'excel_assignments' => $prior['excel_assignments'] ?? [],
            'excel_assignments_count' => $prior['excel_assignments_count'] ?? count($prior['excel_assignments'] ?? []),
            'assignment_sync' => $prior['assignment_sync'] ?? null,
            'field_extract' => $prior['field_extract'] ?? null,
        ];
    }

    /**
     * Staff force-promote an AMBIGUOUS / SKIPPED / DISCOVERED / FAILED row to READY
     * so it can be imported on the next Import & auto-fill pass.
     */
    public function markDocumentReady(DocumentMigrationDocument $doc, ?string $type = null, ?string $folder = null): DocumentMigrationDocument
    {
        $allowed = [
            DocumentMigrationDocument::STATUS_AMBIGUOUS,
            DocumentMigrationDocument::STATUS_SKIPPED,
            DocumentMigrationDocument::STATUS_DISCOVERED,
            DocumentMigrationDocument::STATUS_FAILED,
        ];
        if (! in_array($doc->status, $allowed, true)) {
            throw new \InvalidArgumentException('Only review/failed documents can be marked READY.');
        }
        if (! $doc->laravel_entity_id || ! $doc->laravel_entity_type) {
            throw new \InvalidArgumentException('This file has no matched Valora person — fix the person match first.');
        }

        if ($type !== null && $type !== '') {
            $doc->detected_document_type = $type;
        }
        if ($folder !== null && $folder !== '') {
            $doc->intended_folder = $folder;
            $labels = \App\Services\ClientDocumentsExportService::FOLDER_LABELS;
            $doc->intended_destination = $labels[$folder] ?? $doc->intended_destination;
        }

        if (! $doc->detected_document_type || ! $doc->intended_folder) {
            $classification = app(DocumentMigrationClassifier::class)->classify(
                (string) $doc->original_filename,
                (string) $doc->drive_relative_path,
                (string) ($doc->entity_type ?: 'client')
            );
            $doc->detected_document_type = $doc->detected_document_type ?: ($classification['type'] ?? 'Correspondence');
            $doc->intended_folder = $doc->intended_folder ?: ($classification['folder'] ?? 'general');
            $doc->intended_destination = $doc->intended_destination ?: ($classification['destination'] ?? null);
        }

        $doc->status = DocumentMigrationDocument::STATUS_READY;
        $doc->error_message = null;
        $doc->match_confidence = $doc->match_confidence ?: 'staff';
        $doc->save();

        return $doc->fresh(['person']);
    }

    /**
     * Bulk promote AMBIGUOUS/SKIPPED/DISCOVERED/FAILED docs to READY.
     *
     * @param  list<int>  $documentIds
     * @return array{ready: int, skipped: int, errors: list<string>}
     */
    public function markDocumentsReadyBulk(DocumentMigrationRun $run, array $documentIds): array
    {
        $ready = 0;
        $skipped = 0;
        $errors = [];
        $ids = array_values(array_unique(array_map('intval', $documentIds)));

        $docs = $run->documents()->whereIn('id', $ids)->get();
        foreach ($docs as $doc) {
            try {
                $this->markDocumentReady($doc);
                $ready++;
            } catch (\InvalidArgumentException $e) {
                $skipped++;
                $errors[] = $doc->original_filename.': '.$e->getMessage();
            }
        }

        return compact('ready', 'skipped', 'errors');
    }

    /**
     * Import only READY documents synchronously (tests / CLI).
     */
    public function importReady(DocumentMigrationRun $run, User $actor): DocumentMigrationRun
    {
        $this->assertLocalEnvironmentAllowed();

        if ($run->status === 'failed') {
            throw new \InvalidArgumentException('Cannot import a failed migration run.');
        }

        $ready = $run->documents()->where('status', DocumentMigrationDocument::STATUS_READY)->orderBy('id')->get();
        $ids = $ready->pluck('id')->all();
        $this->beginImportRun($run, count($ids), 1);

        $this->importChunk($run->id, $actor, $ids, 1, 1);

        return $run->fresh(['people', 'documents']);
    }

    /**
     * Split READY documents into parallel chunk jobs. Returns number of chunks dispatched.
     */
    public function queueImportChunks(DocumentMigrationRun $run, User $actor): int
    {
        $this->assertLocalEnvironmentAllowed();

        if ($run->status === 'failed') {
            throw new \InvalidArgumentException('Cannot import a failed migration run.');
        }

        $ids = $run->documents()
            ->where('status', DocumentMigrationDocument::STATUS_READY)
            ->orderBy('id')
            ->pluck('id');

        if ($ids->isEmpty()) {
            $this->finalizeImport($run->fresh(), $actor);

            return 0;
        }

        $chunkSize = max(1, (int) config('document_migration.import_chunk_size', 25));
        $chunks = $ids->chunk($chunkSize)->values();
        $chunkTotal = $chunks->count();

        $this->beginImportRun($run, $ids->count(), $chunkTotal);

        foreach ($chunks as $index => $chunk) {
            ImportDocumentMigrationChunkJob::dispatch(
                $run->id,
                $actor->id,
                $chunk->values()->all(),
                $index + 1,
                $chunkTotal
            );
        }

        return $chunkTotal;
    }

    protected function beginImportRun(DocumentMigrationRun $run, int $totalFiles, int $chunkTotal): void
    {
        $summary = $run->summary ?? [];
        $summary['import_total'] = $totalFiles;
        $summary['import_chunks_total'] = $chunkTotal;
        $summary['import_chunks_pending'] = $chunkTotal;

        $run->forceFill([
            'mode' => 'import',
            'status' => 'running',
            'started_at' => $run->started_at ?: now(),
            'completed_at' => null,
            'error_message' => null,
            'summary' => $summary,
            'progress_percent' => 5,
            'progress_stage' => 'import',
            'progress_message' => sprintf(
                'Importing %d READY document(s) across %d parallel chunk(s)…',
                $totalFiles,
                $chunkTotal
            ),
        ])->save();
        $run->setProgress('import', 'Starting import of '.$totalFiles.' document(s) in '.$chunkTotal.' chunk(s)', 5, [
            'stage' => 'import',
            'message' => "Queued {$chunkTotal} chunk job(s) for {$totalFiles} files — run multiple queue:work for speed",
        ]);
    }

    /**
     * @param  list<int>  $documentIds
     */
    public function importChunk(int $runId, User $actor, array $documentIds, int $chunkIndex = 1, int $chunkTotal = 1): void
    {
        $run = DocumentMigrationRun::query()->findOrFail($runId);
        $this->assertLocalEnvironmentAllowed();

        foreach ($documentIds as $documentId) {
            if ($run->fresh()?->cancel_requested_at) {
                break;
            }

            $row = DocumentMigrationDocument::query()->find($documentId);
            if (! $row || $row->migration_run_id !== $run->id) {
                continue;
            }

            try {
                $this->importOne($run, $row, $actor);
            } catch (\Throwable $e) {
                Log::warning('Import one document failed — continuing chunk', [
                    'run_id' => $runId,
                    'document_id' => $documentId,
                    'error' => $e->getMessage(),
                ]);
                $row->forceFill([
                    'status' => DocumentMigrationDocument::STATUS_FAILED,
                    'error_message' => Str::limit($e->getMessage(), 500),
                ])->save();
            }

            $run->refresh();
            $importTotal = max(1, (int) (($run->summary['import_total'] ?? 0) ?: 1));
            $remaining = $run->documents()->where('status', DocumentMigrationDocument::STATUS_READY)->count();
            $done = max(0, $importTotal - $remaining);
            $run->refreshCounters();
            $run->setProgress(
                'import',
                "Imported file {$done} of {$importTotal}: {$row->original_filename}",
                min(95, 5 + (int) floor(($done / $importTotal) * 90)),
                [
                    'stage' => 'import',
                    'message' => "Chunk {$chunkIndex}/{$chunkTotal}: {$row->original_filename} → {$row->fresh()->status}",
                ]
            );
        }

        $this->markImportChunkFinished($runId, $actor);
    }

    /**
     * Record a failed import chunk but still decrement pending so the run can finalize.
     */
    public function markImportChunkFailed(
        int $runId,
        int $actorId,
        int $chunkIndex,
        int $chunkTotal,
        string $error
    ): void {
        DB::transaction(function () use ($runId, $chunkIndex, $error) {
            /** @var DocumentMigrationRun|null $run */
            $run = DocumentMigrationRun::query()->lockForUpdate()->find($runId);
            if (! $run || $run->status === 'completed') {
                return;
            }

            $summary = $run->summary ?? [];
            $summary['import_chunks_failed'] = ((int) ($summary['import_chunks_failed'] ?? 0)) + 1;
            $summary['import_last_error'] = Str::limit($error, 500);
            $summary['import_last_failed_chunk'] = $chunkIndex;
            $run->forceFill(['summary' => $summary])->save();
        });

        $actor = User::query()->find($actorId);
        if ($actor) {
            $this->markImportChunkFinished($runId, $actor);
        } else {
            // Still decrement pending without finalize actor — use initiator if present.
            $run = DocumentMigrationRun::query()->find($runId);
            if ($run?->initiator) {
                $this->markImportChunkFinished($runId, $run->initiator);
            }
        }
    }

    protected function markImportChunkFinished(int $runId, User $actor): void
    {
        $shouldFinalize = false;

        DB::transaction(function () use ($runId, &$shouldFinalize) {
            /** @var DocumentMigrationRun|null $run */
            $run = DocumentMigrationRun::query()->lockForUpdate()->find($runId);
            if (! $run || $run->status === 'completed') {
                return;
            }

            $summary = $run->summary ?? [];
            $pending = max(0, ((int) ($summary['import_chunks_pending'] ?? 1)) - 1);
            $summary['import_chunks_pending'] = $pending;
            $run->forceFill(['summary' => $summary])->save();

            $shouldFinalize = $pending <= 0;
        });

        if ($shouldFinalize) {
            $this->finalizeImport(DocumentMigrationRun::query()->findOrFail($runId), $actor);
        }
    }

    public function finalizeImport(DocumentMigrationRun $run, User $actor): DocumentMigrationRun
    {
        $run->refreshCounters();
        $prior = $run->summary ?? [];
        $summary = $this->buildSummary($run);
        $summary['reconciliation'] = $this->reconcile($run);
        $summary['import_total'] = $prior['import_total'] ?? $run->documents_imported;
        $summary['import_chunks_pending'] = 0;
        if (isset($prior['import_chunks_failed'])) {
            $summary['import_chunks_failed'] = (int) $prior['import_chunks_failed'];
        }
        if (! empty($prior['import_last_error'])) {
            $summary['import_last_error'] = $prior['import_last_error'];
        }
        if (isset($prior['import_last_failed_chunk'])) {
            $summary['import_last_failed_chunk'] = $prior['import_last_failed_chunk'];
        }

        $importMsg = sprintf(
            'Imported %d · already on file %d · failed %d',
            $run->documents_imported,
            $run->documents_already_exists,
            $run->documents_failed
        );

        AuditLogQueryService::log($actor, 'Document migration import completed', $run, [
            'run_id' => $run->id,
            'imported' => $run->documents_imported,
            'failed' => $run->documents_failed,
            'skipped' => $run->documents_skipped,
        ], $this->resolveOrganizationId($run->organization_id, $actor));

        // Keep status=running until form fill finishes so the UI keeps watching and
        // the worker continues into ProcessDocumentMigrationFieldExtractJob.
        $applyMode = (string) ($prior['client_sync_apply_mode']
            ?? $prior['field_extract']['apply_mode']
            ?? 'fill_empty');
        if (! in_array($applyMode, ['extract_only', 'fill_empty', 'overwrite'], true)) {
            $applyMode = 'fill_empty';
        }
        // Preserve client-sync markers through import summary rebuild.
        foreach (['origin', 'client_sync', 'client_sync_review', 'client_sync_review_selection', 'source_client_ids', 'include_caregivers', 'client_sync_apply_mode', 'auto_import_after_dry_scan'] as $key) {
            if (array_key_exists($key, $prior)) {
                $summary[$key] = $prior[$key];
            }
        }

        $this->applyClientSyncReviewProfilePhoto($run->fresh(), $prior, $applyMode);

        $queued = $this->queuePostImportFieldExtract(
            $run->fresh(),
            $actor,
            $summary,
            $importMsg,
            null,
            $applyMode !== 'extract_only',
            $applyMode
        );
        if (! $queued) {
            $run->forceFill([
                'status' => 'completed',
                'completed_at' => now(),
                'summary' => $summary,
                'progress_percent' => 100,
                'progress_stage' => 'completed',
                'progress_message' => 'Import complete',
            ])->save();
            $run->setProgress('completed', 'Import complete', 100, [
                'stage' => 'completed',
                'message' => $importMsg,
            ]);
        }

        return $run->fresh();
    }

    /**
     * Queue AI form-field extract + empty-fill for all matched people on the run.
     * Returns true when a job was queued (run stays "running" until that job finishes).
     *
     * @param  list<int>|null  $personIds
     * @param  'extract_only'|'fill_empty'|'overwrite'  $applyMode
     */
    public function queuePostImportFieldExtract(
        DocumentMigrationRun $run,
        User $actor,
        ?array $summary = null,
        ?string $importMsg = null,
        ?array $personIds = null,
        bool $autoApplyEmpties = true,
        string $applyMode = 'fill_empty',
        ?bool $skipAi = null
    ): bool {
        if (! $this->isLocalEnvironmentAllowed()) {
            return false;
        }

        // Feature tests use sync queue + sqlite; skip automatic GPT extract there.
        if (app()->runningUnitTests() && ! (bool) config('document_migration.field_extract_in_tests', false)) {
            return false;
        }

        $applyMode = $this->normalizeApplyMode($applyMode, $autoApplyEmpties);

        $query = $run->people()
            ->whereIn('laravel_match_confidence', ['exact', 'high'])
            ->whereNotNull('laravel_entity_id');
        if ($personIds) {
            $query->whereIn('id', $personIds);
        }
        if (! $query->exists()) {
            return false;
        }

        $summary = $summary ?? ($run->summary ?? []);
        $skipAi = $skipAi ?? (bool) ($summary['field_extract']['skip_ai'] ?? false);
        $queuedAt = now()->toIso8601String();
        $uniqueToken = ($skipAi ? 'skip' : 'ai').'-'.now()->format('YmdHis').'-'.Str::lower(Str::random(4));
        $summary['field_extract'] = [
            'status' => 'queued',
            'queued_at' => $queuedAt,
            'apply_mode' => $applyMode,
            'skip_ai' => $skipAi,
            'unique_token' => $uniqueToken,
            'initiated_by' => $actor->id,
        ];
        $run->forceFill([
            'status' => 'running',
            'mode' => 'import',
            'completed_at' => null,
            'summary' => $summary,
            'progress_stage' => 'field_extract',
            'progress_message' => $skipAi
                ? 'Import complete — filling forms (regex only, AI skipped)…'
                : 'Import complete — filling forms from uploaded PDFs…',
            'progress_percent' => 96,
        ])->save();
        $run->setProgress('field_extract', 'Import complete — filling forms from uploaded PDFs…', 96, [
            'stage' => 'field_extract',
            'message' => ($importMsg ?: 'Import finished').' · starting automatic form fill'
                .($skipAi ? ' (regex only)' : ''),
        ]);

        // afterCommit: import chunk transaction may still be open when finalize runs.
        ProcessDocumentMigrationFieldExtractJob::dispatch(
            $run->id,
            $actor->id,
            $personIds,
            $applyMode !== 'extract_only',
            $applyMode,
            $uniqueToken
        )->afterCommit();

        Log::info('Queued post-import field extract', [
            'run_id' => $run->id,
            'actor_id' => $actor->id,
            'apply_mode' => $applyMode,
            'skip_ai' => $skipAi,
            'person_filter' => $personIds !== null ? count($personIds) : null,
        ]);

        return true;
    }

    /**
     * Re-queue field extract only for people parked as openai_quota.
     *
     * @return int Chunks dispatched
     */
    public function queueRetryOpenAiQuotaPeople(DocumentMigrationRun $run, User $actor, string $applyMode = 'fill_empty', bool $skipAi = false): int
    {
        $ids = $run->people()
            ->where('field_extract_status', 'openai_quota')
            ->whereIn('laravel_match_confidence', ['exact', 'high'])
            ->whereNotNull('laravel_entity_id')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        if ($ids === []) {
            return 0;
        }

        app(\App\Services\Ai\OpenAiService::class)->clearQuotaExhausted();

        $summary = $run->summary ?? [];
        $summary['field_extract'] = array_merge($summary['field_extract'] ?? [], [
            'skip_ai' => $skipAi,
            'retry_openai_quota_at' => now()->toIso8601String(),
            'openai_quota_at' => null,
            'openai_quota_cleared_at' => now()->toIso8601String(),
        ]);
        $run->forceFill(['summary' => $summary])->save();

        return $this->queueFieldExtractChunks(
            $run,
            $actor,
            $ids,
            $applyMode,
            $skipAi
                ? 'Retrying OpenAI-quota people with regex-only extract…'
                : 'Retrying OpenAI-quota people after credits restored…',
            $applyMode
        );
    }

    /**
     * Apply fill_empty for people with proposed/partial extracts (no re-download).
     *
     * @return array{people: int, applied: int, skipped: int}
     */
    public function applyProposedFieldFills(DocumentMigrationRun $run, User $actor): array
    {
        $ids = $run->people()
            ->whereIn('field_extract_status', ['proposed', 'partial'])
            ->whereNotNull('laravel_entity_id')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        if ($ids === []) {
            return ['people' => 0, 'applied' => 0, 'skipped' => 0];
        }

        return $this->applyFieldFills($run, $actor, $ids);
    }

    /**
     * Split matched people into parallel field-extract chunk jobs.
     * Returns number of chunks dispatched (0 when nothing to do / already finalized).
     *
     * @param  list<int>|null  $personIds
     * @param  'extract_only'|'fill_empty'|'overwrite'|bool  $applyModeOrAuto
     */
    public function queueFieldExtractChunks(
        DocumentMigrationRun $run,
        User $actor,
        ?array $personIds = null,
        bool|string $applyModeOrAuto = true,
        ?string $progressHint = null,
        string $applyMode = 'fill_empty'
    ): int {
        $this->assertLocalEnvironmentAllowed();

        if (is_string($applyModeOrAuto) && in_array($applyModeOrAuto, ['extract_only', 'fill_empty', 'overwrite'], true)) {
            $applyMode = $applyModeOrAuto;
        } elseif (is_bool($applyModeOrAuto)) {
            $applyMode = $this->normalizeApplyMode($applyMode, $applyModeOrAuto);
        } else {
            $applyMode = $this->normalizeApplyMode($applyMode, true);
        }

        $query = $run->people()
            ->whereIn('laravel_match_confidence', ['exact', 'high'])
            ->whereNotNull('laravel_entity_id')
            ->orderBy('id');
        if ($personIds) {
            $query->whereIn('id', $personIds);
        }

        $ids = $query->pluck('id');
        if ($ids->isEmpty()) {
            $this->markFieldExtractFinished($run, 'Import complete · form fill: no matched people', [
                'status' => 'completed',
                'people' => 0,
                'applied' => 0,
                'proposed' => 0,
                'needs_ai' => 0,
                'openai_quota' => 0,
                'none' => 0,
                'skipped' => 0,
            ]);

            return 0;
        }

        $chunkSize = max(1, (int) config('document_migration.field_extract_chunk_size', 5));
        $chunks = $ids->chunk($chunkSize)->values();
        $chunkTotal = $chunks->count();

        $summary = $run->summary ?? [];
        $skipAi = (bool) ($summary['field_extract']['skip_ai'] ?? false);
        $summary['field_extract'] = [
            'status' => 'running',
            'queued_at' => $summary['field_extract']['queued_at'] ?? now()->toIso8601String(),
            'started_at' => now()->toIso8601String(),
            'apply_mode' => $applyMode,
            'skip_ai' => $skipAi,
            'initiated_by' => $actor->id,
            'chunks_total' => $chunkTotal,
            'chunks_pending' => $chunkTotal,
            'chunks_failed' => 0,
            'person_failures' => 0,
            'people' => 0,
            'proposed' => 0,
            'needs_ai' => 0,
            'openai_quota' => 0,
            'none' => 0,
            'applied' => 0,
            'skipped' => 0,
            'people_total' => $ids->count(),
        ];

        $run->forceFill([
            'status' => 'running',
            'mode' => 'import',
            'completed_at' => null,
            'error_message' => null,
            'summary' => $summary,
            'progress_stage' => 'field_extract',
            'progress_message' => sprintf(
                'Filling forms for %d people across %d chunk(s)…',
                $ids->count(),
                $chunkTotal
            ),
            'progress_percent' => 97,
        ])->save();
        $run->setProgress('field_extract', 'Filling chart forms from Drive PDFs…', 97, [
            'stage' => 'field_extract',
            'message' => $progressHint
                ?: "Queued {$chunkTotal} form-fill chunk(s) for {$ids->count()} people — run multiple queue:work for speed",
        ]);

        foreach ($chunks as $index => $chunk) {
            ProcessDocumentMigrationFieldExtractChunkJob::dispatch(
                $run->id,
                $actor->id,
                $chunk->values()->all(),
                $index + 1,
                $chunkTotal,
                $applyMode !== 'extract_only',
                $applyMode
            );
        }

        return $chunkTotal;
    }

    /**
     * Extract + optionally apply fills for one person chunk, then decrement pending.
     *
     * @param  list<int>  $personIds
     */
    /**
     * @param  'extract_only'|'fill_empty'|'overwrite'|bool  $applyModeOrAuto
     */
    public function processFieldExtractChunk(
        int $runId,
        User $actor,
        array $personIds,
        int $chunkIndex = 1,
        int $chunkTotal = 1,
        bool|string $applyModeOrAuto = true,
        string $applyMode = 'fill_empty'
    ): void {
        $run = DocumentMigrationRun::query()->findOrFail($runId);
        $this->assertLocalEnvironmentAllowed();

        if (is_string($applyModeOrAuto) && in_array($applyModeOrAuto, ['extract_only', 'fill_empty', 'overwrite'], true)) {
            $applyMode = $applyModeOrAuto;
        } elseif (is_bool($applyModeOrAuto)) {
            $applyMode = $this->normalizeApplyMode($applyMode, $applyModeOrAuto);
        } else {
            $applyMode = $this->normalizeApplyMode(
                (string) ($run->summary['field_extract']['apply_mode'] ?? $applyMode),
                true
            );
        }

        if ($run->cancel_requested_at) {
            $this->markFieldExtractChunkFinished($runId, [
                'people' => 0,
                'proposed' => 0,
                'needs_ai' => 0,
                'openai_quota' => 0,
                'none' => 0,
                'applied' => 0,
                'skipped' => 0,
                'person_failures' => 0,
            ], $chunkIndex, $chunkTotal, cancelled: true);

            return;
        }

        try {
            $result = $this->reExtractFieldsForRun($run, $actor, $personIds, $applyMode !== 'extract_only', $applyMode);
        } catch (\Throwable $e) {
            // Never break the whole migration — record this chunk and continue.
            Log::warning('Field extract chunk error — marking failed chunk and continuing run', [
                'run_id' => $runId,
                'chunk' => $chunkIndex.'/'.$chunkTotal,
                'error' => $e->getMessage(),
            ]);
            $this->markFieldExtractChunkFailed($runId, $chunkIndex, $chunkTotal, $e->getMessage());

            return;
        }

        $this->markFieldExtractChunkFinished($runId, $result, $chunkIndex, $chunkTotal);

        $run->refresh();
        $fe = $run->summary['field_extract'] ?? [];
        $pending = (int) ($fe['chunks_pending'] ?? 0);
        $doneChunks = max(0, (int) ($fe['chunks_total'] ?? $chunkTotal) - $pending);
        $totalChunks = max(1, (int) ($fe['chunks_total'] ?? $chunkTotal));
        $pct = 97 + (int) floor(($doneChunks / $totalChunks) * 3);
        $run->setProgress(
            'field_extract',
            sprintf('Form fill · %d of %d chunks done (%d pending)…', $doneChunks, $totalChunks, $pending),
            min(99, $pct),
            [
                'stage' => 'field_extract',
                'message' => sprintf(
                    'Last finished chunk %d/%d · %d people this chunk · %d chunks still queued',
                    (int) ($fe['last_chunk'] ?? $chunkIndex),
                    $totalChunks,
                    $result['people'] ?? 0,
                    $pending
                ),
            ]
        );
    }

    /**
     * @param  array{people?: int, proposed?: int, needs_ai?: int, openai_quota?: int, none?: int, applied?: int, skipped?: int}  $result
     */
    public function markFieldExtractChunkFinished(
        int $runId,
        array $result,
        int $chunkIndex = 1,
        int $chunkTotal = 1,
        bool $cancelled = false
    ): void {
        $shouldFinalize = false;
        $finalSummary = null;

        DB::transaction(function () use ($runId, $result, $chunkIndex, $chunkTotal, $cancelled, &$shouldFinalize, &$finalSummary) {
            /** @var DocumentMigrationRun|null $run */
            $run = DocumentMigrationRun::query()->lockForUpdate()->find($runId);
            if (! $run) {
                return;
            }

            $fe = $run->summary['field_extract'] ?? [];
            if (in_array($fe['status'] ?? '', ['completed', 'skipped'], true)) {
                return;
            }

            $pending = max(0, ((int) ($fe['chunks_pending'] ?? 1)) - 1);
            foreach (['people', 'proposed', 'needs_ai', 'openai_quota', 'none', 'applied', 'skipped', 'person_failures'] as $key) {
                $fe[$key] = ((int) ($fe[$key] ?? 0)) + ((int) ($result[$key] ?? 0));
            }
            $fe['chunks_pending'] = $pending;
            $fe['chunks_total'] = (int) ($fe['chunks_total'] ?? $chunkTotal);
            $fe['status'] = 'running';
            $fe['last_chunk'] = $chunkIndex;
            if (((int) ($result['openai_quota'] ?? 0)) > 0 && empty($fe['openai_quota_at'])) {
                $fe['openai_quota_at'] = now()->toIso8601String();
            }

            $summary = $run->summary ?? [];
            $summary['field_extract'] = $fe;
            $run->forceFill(['summary' => $summary])->save();

            $shouldFinalize = $pending <= 0 || $cancelled;
            $finalSummary = $fe;
        });

        if (! $shouldFinalize || $finalSummary === null) {
            return;
        }

        $run = DocumentMigrationRun::query()->findOrFail($runId);
        $applied = (int) ($finalSummary['applied'] ?? 0);
        $people = (int) ($finalSummary['people'] ?? 0);
        $failedChunks = (int) ($finalSummary['chunks_failed'] ?? 0);
        $personFailures = (int) ($finalSummary['person_failures'] ?? 0);
        $applyMode = (string) ($finalSummary['apply_mode'] ?? 'fill_empty');

        $conflictsRemaining = (int) $run->people()
            ->get()
            ->sum(fn (DocumentMigrationPerson $p) => count($p->field_conflicts ?? []));

        $msg = sprintf('Form fill complete · %d filled, %d people scanned', $applied, $people);
        if (((int) ($finalSummary['openai_quota'] ?? 0)) > 0) {
            $msg .= ' · OpenAI credits empty';
        }
        if ($failedChunks > 0) {
            $msg .= sprintf(' · %d chunk(s) reported errors', $failedChunks);
        }
        if ($personFailures > 0) {
            $msg .= sprintf(' · %d person(s) failed (others continued)', $personFailures);
        }
        if ($conflictsRemaining > 0 && $applyMode !== 'overwrite') {
            $msg .= sprintf(' · %d conflict(s) awaiting decision', $conflictsRemaining);
        }
        if ($cancelled) {
            $msg = 'Form fill cancelled';
        }

        // Partial person/chunk failures never fail the whole run — only manual stop cancels.
        $this->markFieldExtractFinished($run, $msg, array_merge($finalSummary, [
            'status' => 'completed',
            'chunks_pending' => 0,
            'conflicts_remaining' => $conflictsRemaining,
            'awaiting_overwrite_decision' => $conflictsRemaining > 0 && $applyMode !== 'overwrite' && ! $cancelled,
            'error' => $failedChunks > 0 || $personFailures > 0
                ? ($finalSummary['last_error'] ?? 'Some people/chunks reported errors; others completed')
                : null,
        ]));
    }

    public function markFieldExtractChunkFailed(int $runId, int $chunkIndex, int $chunkTotal, string $error): void
    {
        DB::transaction(function () use ($runId, $chunkIndex, $error) {
            /** @var DocumentMigrationRun|null $run */
            $run = DocumentMigrationRun::query()->lockForUpdate()->find($runId);
            if (! $run) {
                return;
            }

            $fe = $run->summary['field_extract'] ?? [];
            if (in_array($fe['status'] ?? '', ['completed', 'skipped'], true)) {
                return;
            }

            $fe['chunks_failed'] = ((int) ($fe['chunks_failed'] ?? 0)) + 1;
            $fe['last_error'] = $error;
            $fe['last_failed_chunk'] = $chunkIndex;
            $summary = $run->summary ?? [];
            $summary['field_extract'] = $fe;
            $run->forceFill(['summary' => $summary])->save();
        });

        // Still decrement pending so the run can finish.
        $this->markFieldExtractChunkFinished($runId, [
            'people' => 0,
            'proposed' => 0,
            'needs_ai' => 0,
            'openai_quota' => 0,
            'none' => 0,
            'applied' => 0,
            'skipped' => 0,
        ], $chunkIndex, $chunkTotal);
    }

    /**
     * @param  array<string, mixed>  $fieldExtract
     */
    public function markFieldExtractFinished(DocumentMigrationRun $run, string $message, array $fieldExtract): void
    {
        $run->refresh();
        $existing = $run->summary['field_extract']['status'] ?? null;
        if (($fieldExtract['status'] ?? '') === 'failed' && in_array($existing, ['completed', 'skipped'], true)) {
            return;
        }

        $summary = $run->summary ?? [];
        $merged = array_merge($summary['field_extract'] ?? [], $fieldExtract, [
            'finished_at' => now()->toIso8601String(),
        ]);
        // Drop null error keys so completed summaries stay clean.
        if (($merged['error'] ?? null) === null) {
            unset($merged['error']);
        }
        $summary['field_extract'] = $merged;

        $run->forceFill([
            'status' => 'completed',
            'completed_at' => now(),
            'summary' => $summary,
            'progress_stage' => 'completed',
            'progress_message' => $message,
            'progress_percent' => 100,
        ])->save();
        $run->setProgress('completed', $message, 100, [
            'stage' => 'completed',
            'message' => $message,
        ]);
    }

    protected function importOne(DocumentMigrationRun $run, DocumentMigrationDocument $row, User $actor): void
    {
        try {
            DB::transaction(function () use ($run, $row, $actor) {
                $row = DocumentMigrationDocument::query()->whereKey($row->id)->lockForUpdate()->first();
                if (! $row || $row->status !== DocumentMigrationDocument::STATUS_READY) {
                    return;
                }

                $entity = $this->resolveEntity($row->laravel_entity_type, $row->laravel_entity_id);
                if (! $entity) {
                    $row->forceFill([
                        'status' => DocumentMigrationDocument::STATUS_FAILED,
                        'error_message' => 'Laravel entity not found',
                    ])->save();

                    return;
                }

                try {
                    $absolute = $this->materializer->absolutePath($run, $row);
                } catch (\Throwable $e) {
                    $row->forceFill([
                        'status' => DocumentMigrationDocument::STATUS_FAILED,
                        'error_message' => 'Source file missing: '.$e->getMessage(),
                    ])->save();

                    return;
                }
                if (! is_file($absolute)) {
                    $row->forceFill([
                        'status' => DocumentMigrationDocument::STATUS_FAILED,
                        'error_message' => 'Source file missing on disk',
                    ])->save();

                    return;
                }

                $bytes = file_get_contents($absolute);
                if ($bytes === false) {
                    $row->forceFill([
                        'status' => DocumentMigrationDocument::STATUS_FAILED,
                        'error_message' => 'Unable to read source file',
                    ])->save();

                    return;
                }

                $hash = hash('sha256', $bytes);
                if ($row->file_hash !== $hash) {
                    $row->forceFill(['file_hash' => $hash])->save();
                }

                if (($entity instanceof Client || $entity instanceof Employee) && $this->chartFiling->findDuplicate($entity, $bytes)) {
                    $row->forceFill([
                        'status' => DocumentMigrationDocument::STATUS_ALREADY_EXISTS,
                        'error_message' => 'Duplicate content on chart',
                    ])->save();

                    return;
                }

                if ($this->alreadyImportedHash($hash, $row->laravel_entity_type, $row->laravel_entity_id)) {
                    $row->forceFill([
                        'status' => DocumentMigrationDocument::STATUS_ALREADY_EXISTS,
                        'error_message' => 'Already imported in a prior migration',
                    ])->save();

                    return;
                }

                $this->documentStorage->assertCanAttachTo($actor, $entity);

                $document = $this->documentStorage->storeFromPath(
                    $absolute,
                    $entity,
                    $row->original_filename,
                    $row->intended_destination ?: 'General',
                    $row->detected_document_type,
                    $row->intended_folder,
                    $actor->id
                );

                // ID docs fill the chart avatar when the person still has no photo.
                if (($entity instanceof Client || $entity instanceof Employee)
                    && $this->documentStorage->isIdDocument(
                        $row->detected_document_type,
                        $document->name,
                        $row->original_filename
                    )) {
                    $this->documentStorage->applyProfilePhotoFromDocument($entity, $document, overwrite: false);
                }

                $row->forceFill([
                    'status' => DocumentMigrationDocument::STATUS_IMPORTED,
                    'imported_document_id' => $document->id,
                    'error_message' => null,
                ])->save();
            });
        } catch (\Throwable $e) {
            Log::warning('Document migration import row failed', [
                'run_id' => $run->id,
                'manifest_id' => $row->id,
                'error' => $e->getMessage(),
            ]);
            $row->forceFill([
                'status' => DocumentMigrationDocument::STATUS_FAILED,
                'error_message' => 'Import failed',
            ])->save();
        }
    }

    /**
     * Chart review sync: apply the staff-picked profile document as the avatar.
     *
     * @param  array<string, mixed>  $priorSummary
     */
    protected function applyClientSyncReviewProfilePhoto(
        DocumentMigrationRun $run,
        array $priorSummary,
        string $applyMode
    ): void {
        $profileId = (int) data_get($priorSummary, 'client_sync_review_selection.profile_document_id', 0);
        if ($profileId <= 0) {
            return;
        }

        $row = $run->documents()->whereKey($profileId)->first();
        if (! $row) {
            return;
        }

        $entity = $this->resolveEntity($row->laravel_entity_type, $row->laravel_entity_id);
        if (! ($entity instanceof Client || $entity instanceof Employee)) {
            return;
        }

        $document = $row->imported_document_id
            ? Document::query()->find($row->imported_document_id)
            : null;

        // already_exists rows often have no imported_document_id — resolve the chart file by name.
        if (! $document) {
            $document = Document::withoutGlobalScopes()
                ->where('documentable_type', $entity->getMorphClass())
                ->where('documentable_id', $entity->getKey())
                ->where('original_filename', (string) $row->original_filename)
                ->orderByDesc('id')
                ->first();
        }

        // Force refill when the chart has a broken photo_path (file missing).
        $overwrite = $applyMode === 'overwrite' || ! $this->documentStorage->hasUsableProfilePhoto($entity);

        if ($document) {
            $this->documentStorage->applyProfilePhotoFromDocument($entity, $document, overwrite: $overwrite);

            return;
        }

        // Last resort: derive from the Drive/local source file for this migration row.
        try {
            $hydrated = $this->materializer->hydrateFiles($run, [[
                'drive_relative_path' => (string) $row->drive_relative_path,
                'drive_file_id' => $row->drive_file_id,
                'original_filename' => (string) $row->original_filename,
                'file_size' => (int) ($row->file_size ?? 0),
            ]]);
            $absolute = (string) ($hydrated[0]['absolute_path'] ?? '');
            if ($absolute !== '' && is_file($absolute)) {
                $this->documentStorage->applyProfilePhoto($entity, $absolute, overwrite: $overwrite);
            }
        } catch (\Throwable $e) {
            Log::warning('Client sync profile photo from Drive source failed', [
                'run_id' => $run->id,
                'document_id' => $row->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function reconcile(DocumentMigrationRun $run): array
    {
        $rows = [];
        foreach ($run->people()->with('documents')->orderBy('id')->get() as $person) {
            $expectedMissing = (int) $person->missing_docs_count;
            $imported = $person->documents->where('status', DocumentMigrationDocument::STATUS_IMPORTED)->count();
            $skippedOrReviewed = $person->documents->whereIn('status', [
                DocumentMigrationDocument::STATUS_SKIPPED,
                DocumentMigrationDocument::STATUS_AMBIGUOUS,
            ])->count();
            $failed = $person->documents->where('status', DocumentMigrationDocument::STATUS_FAILED)->count();

            $outcome = match (true) {
                $person->drive_folder_confidence === 'not_found' => 'no_drive_folder',
                in_array($person->laravel_match_confidence, ['ambiguous', 'not_found'], true)
                    || $person->drive_folder_confidence === 'ambiguous' => 'ambiguous_identity',
                $failed > 0 => 'failed_document',
                $expectedMissing > 0 && $imported + $skippedOrReviewed < $expectedMissing => 'partially_migrated',
                $imported > 0 && $imported + $skippedOrReviewed >= $expectedMissing => 'fully_migrated',
                $person->documents->where('status', DocumentMigrationDocument::STATUS_SKIPPED)->count() > 0
                    && $imported === 0 => 'manually_skipped',
                $person->drive_docs_count === 0 && in_array($person->drive_folder_confidence, ['exact', 'high'], true) => 'fully_migrated',
                default => $person->needs_review ? 'ambiguous_identity' : 'fully_migrated',
            };

            $rows[] = [
                'person' => $person->displayName(),
                'excel_key' => $person->excel_key,
                'outcome' => $outcome,
                'expected_missing' => $expectedMissing,
                'imported' => $imported,
                'reviewed_or_skipped' => $skippedOrReviewed,
                'failed' => $failed,
            ];
        }

        return $rows;
    }
}
