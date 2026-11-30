<?php

namespace App\Services\ClientDriveSync;

use App\Jobs\ProcessDocumentMigrationDryScanJob;
use App\Models\CaregiverAssignment;
use App\Models\Client;
use App\Models\DocumentMigrationRun;
use App\Models\Employee;
use App\Models\User;
use App\Services\DocumentMigration\DocumentMigrationService;
use App\Support\DocumentMigrationNormalizer;
use Illuminate\Support\Facades\Cache;

/**
 * Clients-module Drive sync — no Excel.
 *
 * Seeds a DocumentMigrationRun from chart Client (+ optional caregiver) rows,
 * then reuses migration dry-scan → (list: auto-import READY; chart review: pause) → field extract/apply.
 */
class ClientDriveSyncService
{
    public function __construct(
        protected DocumentMigrationService $migration,
    ) {}

    public function isAllowed(): bool
    {
        return $this->migration->isLocalEnvironmentAllowed();
    }

    /**
     * @param  list<int>  $clientIds
     * @param  'fill_empty'|'overwrite'  $applyMode
     * @param  'google_api'|'desktop'|'local'  $driveSource
     */
    public function start(
        array $clientIds,
        User $actor,
        string $driveSource = 'google_api',
        ?string $driveRoot = null,
        bool $includeCaregivers = true,
        string $applyMode = 'fill_empty',
        bool $forceDriveReindex = false,
        bool $reviewMode = false
    ): DocumentMigrationRun {
        $this->migration->assertLocalEnvironmentAllowed();

        $clientIds = array_values(array_unique(array_filter(array_map('intval', $clientIds))));
        if ($clientIds === []) {
            throw new \InvalidArgumentException('Select at least one client.');
        }

        $applyMode = in_array($applyMode, ['fill_empty', 'overwrite'], true) ? $applyMode : 'fill_empty';
        $driveSource = $this->migration->normalizeDriveSource($driveSource);

        $drive = $this->migration->verifyDrive($driveRoot, $driveSource);
        if (! ($drive['ok'] ?? false)) {
            throw new \InvalidArgumentException($drive['message'] ?? 'Drive source is not available.');
        }

        $clients = Client::query()
            ->whereIn('id', $clientIds)
            ->with(['caregiverAssignments' => fn ($q) => $q->whereNull('ended_at')->with('employee')])
            ->get();

        if ($clients->isEmpty()) {
            throw new \InvalidArgumentException('None of the selected clients were found.');
        }

        $people = $this->buildPeopleRows($clients, $includeCaregivers);
        if ($people === []) {
            throw new \InvalidArgumentException('No people to sync from the selected clients.');
        }

        $organizationId = $this->migration->resolveOrganizationId(
            $actor->organization_id,
            $actor
        );

        if ($driveSource === 'google_api') {
            $folderId = $this->migration->resolveGoogleFolderId(
                str_starts_with(trim((string) $drive['path']), 'gdrive://')
                    ? substr(trim((string) $drive['path']), strlen('gdrive://'))
                    : (string) $drive['path']
            );
            $resolvedRoot = 'gdrive://'.$folderId;
        } else {
            $resolvedRoot = $this->migration->resolveFilesystemRoot((string) $drive['path'], $driveSource);
        }

        $run = DocumentMigrationRun::create([
            'initiated_by' => $actor->id,
            'organization_id' => $organizationId,
            'excel_filename' => $reviewMode ? 'clients-sync-review' : 'clients-sync',
            'excel_disk_path' => null,
            'selected_sheets' => null,
            'status_mode' => 'all',
            'drive_root' => $resolvedRoot,
            'drive_source' => $driveSource,
            'mode' => 'client_sync',
            'status' => 'running',
            'started_at' => now(),
            'cancel_requested_at' => null,
            'progress_percent' => 2,
            'progress_stage' => 'excel',
            'progress_message' => $reviewMode
                ? 'Preparing client Drive sync (review)…'
                : 'Preparing client Drive sync…',
            'progress_log' => [[
                'at' => now()->toIso8601String(),
                'stage' => 'clients',
                'message' => 'Client Drive sync started for '.count($clientIds).' client(s)'
                    .($includeCaregivers ? ' (+ caregivers)' : '')
                    .($reviewMode ? ' — review before import' : ''),
            ]],
            'summary' => [
                'origin' => 'client_sync',
                'client_sync' => true,
                'client_sync_review' => $reviewMode,
                'auto_import_after_dry_scan' => ! $reviewMode,
                'source_client_ids' => $clients->pluck('id')->values()->all(),
                'include_caregivers' => $includeCaregivers,
                'client_sync_apply_mode' => $applyMode,
                'force_drive_reindex' => $forceDriveReindex,
                'people_selection_mode' => 'selected',
                'selected_person_count' => count($people),
                'field_extract' => [
                    'apply_mode' => $applyMode,
                ],
            ],
            'people_total' => count($people),
            'people_cursor' => 0,
        ]);

        Cache::put($this->peopleCacheKey($run), $people, now()->addHours(12));
        Cache::put($this->assignmentCacheKey($run), [], now()->addHours(12));

        $run->setProgress('excel_done', 'Loaded '.count($people).' people from charts', 15, [
            'stage' => 'clients',
            'message' => $clients->count().' client(s), '.count($people).' people to match on Drive by name / ID',
        ]);

        ProcessDocumentMigrationDryScanJob::dispatch($run->id, $actor->id);

        return $run->fresh();
    }

    /**
     * After review-mode dry-scan: import selected docs, extract from demographics picks, apply profile photo.
     *
     * @param  list<int>  $demographicsDocumentIds
     * @param  list<int>  $documentUploadIds
     * @param  'fill_empty'|'overwrite'  $applyMode
     */
    public function confirmReview(
        DocumentMigrationRun $run,
        User $actor,
        ?int $profileDocumentId,
        array $demographicsDocumentIds,
        array $documentUploadIds,
        string $applyMode = 'fill_empty'
    ): DocumentMigrationRun {
        $this->migration->assertLocalEnvironmentAllowed();

        if (! (bool) data_get($run->summary, 'client_sync_review', false)) {
            throw new \InvalidArgumentException('This sync run is not in review mode.');
        }

        if ($run->status !== 'completed' || ($run->progress_stage ?? '') !== 'awaiting_review') {
            throw new \InvalidArgumentException('Sync is not waiting for document review yet.');
        }

        $applyMode = in_array($applyMode, ['fill_empty', 'overwrite'], true) ? $applyMode : 'fill_empty';

        $demographicsDocumentIds = array_values(array_unique(array_filter(array_map('intval', $demographicsDocumentIds))));
        $documentUploadIds = array_values(array_unique(array_filter(array_map('intval', $documentUploadIds))));
        $profileDocumentId = $profileDocumentId ? (int) $profileDocumentId : null;

        $importIds = array_values(array_unique(array_filter(array_merge(
            $documentUploadIds,
            $demographicsDocumentIds,
            $profileDocumentId ? [$profileDocumentId] : []
        ))));

        if ($importIds === []) {
            throw new \InvalidArgumentException('Select at least one document to import, fill, or use as a profile picture.');
        }

        $docs = $run->documents()->whereIn('id', $importIds)->get();
        if ($docs->count() !== count($importIds)) {
            throw new \InvalidArgumentException('One or more selected documents are not part of this sync run.');
        }

        // Promote ambiguous/discovered picks to READY so import accepts them.
        $run->documents()
            ->whereIn('id', $importIds)
            ->whereIn('status', [
                \App\Models\DocumentMigrationDocument::STATUS_AMBIGUOUS,
                \App\Models\DocumentMigrationDocument::STATUS_DISCOVERED,
            ])
            ->update(['status' => \App\Models\DocumentMigrationDocument::STATUS_READY]);

        // Skip READY docs staff did not select so queueImportChunks only imports picks.
        $run->documents()
            ->where('status', \App\Models\DocumentMigrationDocument::STATUS_READY)
            ->whereNotIn('id', $importIds)
            ->update([
                'status' => \App\Models\DocumentMigrationDocument::STATUS_SKIPPED,
                'error_message' => 'Not selected in chart review',
            ]);

        $summary = $run->summary ?? [];
        $summary['client_sync_review_selection'] = [
            'profile_document_id' => $profileDocumentId,
            'demographics_document_ids' => $demographicsDocumentIds,
            'document_upload_ids' => $documentUploadIds,
            'import_ids' => $importIds,
            'confirmed_at' => now()->toIso8601String(),
        ];
        $summary['client_sync_apply_mode'] = $applyMode;
        $summary['auto_import_after_dry_scan'] = true;
        $fe = is_array($summary['field_extract'] ?? null) ? $summary['field_extract'] : [];
        $fe['apply_mode'] = $applyMode;
        $summary['field_extract'] = $fe;

        $run->forceFill([
            'summary' => $summary,
            'status' => 'running',
            'completed_at' => null,
            'progress_stage' => 'import_queued',
            'progress_message' => 'Importing selected documents…',
            'progress_percent' => 92,
        ])->save();
        $run->refreshCounters();

        \App\Jobs\ImportDocumentMigrationDocumentsJob::dispatch($run->id, $actor->id);

        return $run->fresh();
    }

    /**
     * Completely abandon a chart review sync so staff can start over from scratch.
     * Cancels a running job when needed and clears awaiting_review / overwrite wait.
     */
    public function abandonReview(DocumentMigrationRun $run, User $actor): DocumentMigrationRun
    {
        $this->migration->assertLocalEnvironmentAllowed();

        if (! (bool) data_get($run->summary, 'client_sync', false) && $run->mode !== 'client_sync') {
            throw new \InvalidArgumentException('Not a client Drive sync run.');
        }

        if ($run->status === 'running') {
            try {
                $run = $this->migration->requestCancel($run, true);
            } catch (\Throwable) {
                // Still mark abandoned below even if cancel race already finished the run.
                $run->refresh();
            }
        }

        $summary = $run->summary ?? [];
        $summary['client_sync_abandoned'] = true;
        $summary['client_sync_abandoned_at'] = now()->toIso8601String();
        $summary['client_sync_abandoned_by'] = $actor->id;
        $fe = is_array($summary['field_extract'] ?? null) ? $summary['field_extract'] : [];
        $fe['awaiting_overwrite_decision'] = false;
        $summary['field_extract'] = $fe;

        $run->forceFill([
            'status' => 'cancelled',
            'cancel_requested_at' => $run->cancel_requested_at ?: now(),
            'completed_at' => now(),
            'summary' => $summary,
            'progress_stage' => 'abandoned',
            'progress_message' => 'Sync abandoned — start again when ready',
            'progress_percent' => 100,
            'error_message' => null,
        ])->save();

        return $run->fresh();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Client>  $clients
     * @return list<array<string, mixed>>
     */
    public function buildPeopleRows($clients, bool $includeCaregivers = true): array
    {
        $people = [];
        $seenCaregiverIds = [];

        foreach ($clients as $client) {
            $people[] = $this->clientToPersonRow($client);

            if (! $includeCaregivers) {
                continue;
            }

            foreach ($client->caregiverAssignments as $assignment) {
                /** @var CaregiverAssignment $assignment */
                $employee = $assignment->employee;
                if (! $employee instanceof Employee || isset($seenCaregiverIds[$employee->id])) {
                    continue;
                }
                $seenCaregiverIds[$employee->id] = true;
                $people[] = $this->employeeToPersonRow($employee);
            }

            // Also include pivot employees if assignments empty.
            if ($client->caregiverAssignments->isEmpty()) {
                foreach ($client->employees()->get() as $employee) {
                    if (isset($seenCaregiverIds[$employee->id])) {
                        continue;
                    }
                    $seenCaregiverIds[$employee->id] = true;
                    $people[] = $this->employeeToPersonRow($employee);
                }
            }
        }

        return $people;
    }

    /**
     * @return array<string, mixed>
     */
    protected function clientToPersonRow(Client $client): array
    {
        $first = trim((string) $client->first_name);
        $last = trim((string) $client->last_name);

        return [
            'entity_type' => 'client',
            'excel_key' => 'CL-'.$client->id,
            'source_sheet' => 'clients_sync',
            'source_excel_row' => null,
            'first_name' => $first,
            'last_name' => $last,
            'normalized_name' => DocumentMigrationNormalizer::name($first, $last),
            'dob' => DocumentMigrationNormalizer::dob($client->dob),
            'phone_normalized' => DocumentMigrationNormalizer::phone($client->phone ?? null),
            'email_normalized' => DocumentMigrationNormalizer::email($client->email ?? null),
            'medicaid_id' => DocumentMigrationNormalizer::id($client->member_id ?? null),
            'medicare_id' => DocumentMigrationNormalizer::id($client->medicare_id ?? null),
            'champs_provider_id' => null,
            'excel_status' => $client->statusRecord?->name ?? $client->status,
            // Pre-seed Laravel match so folder match + extract gate use chart IDs.
            'laravel_entity_type' => Client::class,
            'laravel_entity_id' => $client->id,
            'laravel_match_method' => 'client_sync',
            'laravel_match_confidence' => 'exact',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function employeeToPersonRow(Employee $employee): array
    {
        $first = trim((string) $employee->first_name);
        $last = trim((string) $employee->last_name);

        return [
            'entity_type' => 'caregiver',
            'excel_key' => 'CG-'.$employee->id,
            'source_sheet' => 'clients_sync_caregivers',
            'source_excel_row' => null,
            'first_name' => $first,
            'last_name' => $last,
            'normalized_name' => DocumentMigrationNormalizer::name($first, $last),
            'dob' => DocumentMigrationNormalizer::dob($employee->dob ?? null),
            'phone_normalized' => DocumentMigrationNormalizer::phone($employee->phone ?? null),
            'email_normalized' => DocumentMigrationNormalizer::email($employee->email ?? null),
            'medicaid_id' => null,
            'medicare_id' => null,
            'champs_provider_id' => DocumentMigrationNormalizer::id($employee->champs_provider_id ?? null),
            'excel_status' => null,
            'laravel_entity_type' => Employee::class,
            'laravel_entity_id' => $employee->id,
            'laravel_match_method' => 'client_sync',
            'laravel_match_confidence' => 'exact',
        ];
    }

    protected function peopleCacheKey(DocumentMigrationRun $run): string
    {
        return 'doc_mig_people_'.$run->id;
    }

    protected function assignmentCacheKey(DocumentMigrationRun $run): string
    {
        return 'doc_mig_assignments_'.$run->id;
    }
}
