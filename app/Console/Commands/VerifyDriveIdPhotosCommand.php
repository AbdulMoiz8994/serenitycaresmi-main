<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\DocumentMigrationPerson;
use App\Models\DocumentMigrationRun;
use App\Models\Employee;
use App\Models\User;
use App\Services\DocumentMigration\ChartFieldApplyService;
use App\Services\DocumentMigration\DocumentMigrationFileMaterializer;
use App\Services\DocumentMigration\DocumentMigrationGoogleDriveClient;
use App\Services\DocumentMigration\DocumentMigrationService;
use App\Services\DocumentMigration\DriveFieldExtractOrchestrator;
use Illuminate\Console\Command;

/**
 * Targeted Google Drive check: pull a client's Patient Folder (+ caregiver
 * subfolder files), run field extract (including profile photo from ID),
 * optionally apply empty chart fills. Used to verify the client ID→photo ask.
 */
class VerifyDriveIdPhotosCommand extends Command
{
    protected $signature = 'charts:verify-drive-id-photos
                            {--clients=1,3,4,5,6 : Comma-separated client ids (default Amal + 4 active peers)}
                            {--clear-photos : Clear photo_path first so Drive must refill avatars}
                            {--apply : Apply proposed empty field fills after extract}
                            {--import-ids : Also import ID files onto the chart Documents tab}';

    protected $description = 'Re-pull ID/docs from Google Drive for sample clients+caregivers and verify profile photos + field extract';

    public function handle(
        DocumentMigrationService $migration,
        DocumentMigrationGoogleDriveClient $google,
        DocumentMigrationFileMaterializer $materializer,
        DriveFieldExtractOrchestrator $orchestrator,
        ChartFieldApplyService $fieldApply,
    ): int {
        try {
            $migration->assertLocalEnvironmentAllowed();
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $verify = $google->verify();
        if (! ($verify['ok'] ?? false)) {
            $this->error($verify['message'] ?? 'Google Drive not connected.');

            return self::FAILURE;
        }
        $this->info('Drive OK: '.($verify['folder_name'] ?? 'Patient Folder'));

        $rootId = $google->folderId();
        $clientIds = collect(explode(',', (string) $this->option('clients')))
            ->map(fn ($v) => (int) trim($v))
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($clientIds === []) {
            $this->error('No client ids given.');

            return self::FAILURE;
        }

        $actor = User::query()->where('email', 'data_dev@vc.com')->first()
            ?? User::query()->where('role', User::ROLE_SUPER_ADMIN)->first();
        if (! $actor) {
            $this->error('No super-admin / data_dev user to act as.');

            return self::FAILURE;
        }

        $run = DocumentMigrationRun::query()->create([
            'organization_id' => $actor->organization_id,
            'initiated_by' => $actor->id,
            'mode' => 'dry_run',
            'status' => 'completed',
            'drive_source' => 'google_api',
            'drive_root' => 'gdrive://'.$rootId,
            'progress_stage' => 'verify_id_photos',
            'progress_message' => 'Targeted Drive ID photo verification',
            'people_total' => count($clientIds),
            'completed_at' => now(),
            'summary' => ['verify' => true, 'clients' => $clientIds],
        ]);

        $rows = [];
        foreach ($clientIds as $clientId) {
            $client = Client::withoutGlobalScopes()->find($clientId);
            if (! $client) {
                $rows[] = [$clientId, '—', 'missing client', '—', '—', '—'];
                continue;
            }

            $caregiver = $client->employees()
                ->withoutGlobalScopes()
                ->where('position', 'Caregiver')
                ->where('employees.status', 'Active')
                ->orderBy('employees.id')
                ->first();

            if ($this->option('clear-photos')) {
                $client->update(['photo_path' => null]);
                if ($caregiver) {
                    $caregiver->update(['photo_path' => null]);
                }
            }

            $folderName = trim($client->first_name.' '.$client->last_name);
            $this->line("→ {$folderName} (client #{$client->id})");

            try {
                $folderId = $google->findChildFolderId($rootId, $folderName);
                if (! $folderId) {
                    // Try basename of a prior migration folder path.
                    $prior = DocumentMigrationPerson::query()
                        ->where('laravel_entity_type', Client::class)
                        ->where('laravel_entity_id', $client->id)
                        ->whereNotNull('drive_folder_relative')
                        ->orderByDesc('id')
                        ->value('drive_folder_relative');
                    if (is_string($prior) && $prior !== '') {
                        $folderName = basename(str_replace('\\', '/', $prior));
                        $folderId = $google->findChildFolderId($rootId, $folderName);
                    }
                }
                if (! $folderId) {
                    $rows[] = [$client->id, $folderName, 'Drive folder not found', '—', $caregiver?->id ?? '—', '—'];
                    continue;
                }

                $this->info("  Scanning Drive folder…");
                $scan = $google->scan($folderId);
                $files = [];
                foreach ($scan['files_by_folder'] ?? [] as $list) {
                    foreach ($list as $file) {
                        $files[] = $file;
                    }
                }
                // Prefix relative paths with Patient Folder/<name> for classifier context.
                $prefix = 'Patient Folder/'.$folderName;
                $files = array_map(function (array $f) use ($prefix) {
                    $rel = (string) ($f['drive_relative_path'] ?? '');
                    $f['drive_relative_path'] = $prefix.($rel !== '' ? '/'.$rel : '');
                    $f['folder_relative'] = $prefix;

                    return $f;
                }, $files);

                $files = $materializer->hydrateFiles($run, $files);
                $hydrated = count(array_filter($files, fn ($f) => ! empty($f['absolute_path'])));
                $this->info("  Files: ".count($files)." · hydrated: {$hydrated}");

                // Split client-root vs caregiver-subfolder files (same rule as DocumentMigrationService).
                $clientFiles = [];
                $byCaregiver = [];
                foreach ($files as $file) {
                    $rel = (string) ($file['drive_relative_path'] ?? '');
                    $segment = $migration->caregiverSubfolder($prefix, $rel);
                    if ($segment === null) {
                        $clientFiles[] = $file;
                    } else {
                        $byCaregiver[$segment][] = $file;
                    }
                }

                $clientBefore = $client->fresh()->photo_path;
                $person = $this->stubPerson($run, 'client', $client, $prefix, count($clientFiles));
                $orchestrator->process(
                    $person,
                    [
                        'entity_type' => Client::class,
                        'entity_id' => $client->id,
                        'method' => 'verify',
                        'confidence' => 'exact',
                        'reason' => null,
                    ],
                    $clientFiles,
                    (string) $run->drive_root,
                    'client'
                );

                if ($this->option('apply') && in_array($person->fresh()->field_extract_status, ['proposed', 'partial'], true)) {
                    $fieldApply->applyForPerson($person->fresh(), $actor);
                }

                if ($this->option('import-ids')) {
                    $this->importIdFiles($actor, $client, $clientFiles);
                }

                $clientAfter = $client->fresh()->photo_path;
                $clientPhoto = $clientAfter ? ($clientBefore ? 'kept' : 'SET') : 'missing';

                $cgPhoto = '—';
                $cgLabel = '—';
                if ($caregiver) {
                    $cgLabel = $caregiver->id.' '.$caregiver->first_name.' '.$caregiver->last_name;
                    $cgFiles = [];
                    // Prefer subfolder matching caregiver last/first name; else all caregiver files.
                    foreach ($byCaregiver as $segment => $list) {
                        $hay = mb_strtolower($segment);
                        $match = str_contains($hay, mb_strtolower($caregiver->last_name))
                            || str_contains($hay, mb_strtolower($caregiver->first_name));
                        if ($match || count($byCaregiver) === 1) {
                            $cgFiles = array_merge($cgFiles, $list);
                        }
                    }
                    if ($cgFiles === [] && $byCaregiver !== []) {
                        $cgFiles = array_merge(...array_values($byCaregiver));
                    }

                    $cgBefore = $caregiver->fresh()->photo_path;
                    $cgPerson = $this->stubPerson($run, 'caregiver', $caregiver, $prefix, count($cgFiles));
                    $orchestrator->process(
                        $cgPerson,
                        [
                            'entity_type' => Employee::class,
                            'entity_id' => $caregiver->id,
                            'method' => 'verify',
                            'confidence' => 'exact',
                            'reason' => null,
                        ],
                        $cgFiles,
                        (string) $run->drive_root,
                        'caregiver'
                    );
                    if ($this->option('apply') && in_array($cgPerson->fresh()->field_extract_status, ['proposed', 'partial'], true)) {
                        $fieldApply->applyForPerson($cgPerson->fresh(), $actor);
                    }
                    if ($this->option('import-ids')) {
                        $this->importIdFiles($actor, $caregiver, $cgFiles);
                    }
                    $cgAfter = $caregiver->fresh()->photo_path;
                    $cgPhoto = $cgAfter ? ($cgBefore ? 'kept' : 'SET') : 'missing';
                }

                $fe = $person->fresh()->field_extract_status;
                $rows[] = [
                    $client->id,
                    $folderName,
                    $clientPhoto.' · fe='.$fe,
                    count($clientFiles),
                    $cgLabel,
                    $cgPhoto.' · files='.($caregiver ? count($cgFiles ?? []) : 0),
                ];
            } catch (\Throwable $e) {
                $this->error('  '.$e->getMessage());
                $rows[] = [$client->id, $folderName, 'ERROR: '.$e->getMessage(), '—', $caregiver?->id ?? '—', '—'];
            }
        }

        $this->newLine();
        $this->table(
            ['Client #', 'Name', 'Client photo / extract', 'Client files', 'Caregiver', 'CG photo'],
            $rows
        );
        $this->info('Verification run #'.$run->id.' (google_api cache under document-migration-drive-cache/run_'.$run->id.')');

        return self::SUCCESS;
    }

    protected function stubPerson(
        DocumentMigrationRun $run,
        string $entityType,
        Client|Employee $entity,
        string $folder,
        int $docCount
    ): DocumentMigrationPerson {
        return DocumentMigrationPerson::query()->create([
            'migration_run_id' => $run->id,
            'entity_type' => $entityType,
            'first_name' => $entity->first_name,
            'last_name' => $entity->last_name,
            'normalized_name' => mb_strtolower(trim($entity->first_name.' '.$entity->last_name)),
            'laravel_entity_type' => $entity->getMorphClass(),
            'laravel_entity_id' => $entity->id,
            'laravel_match_method' => 'verify',
            'laravel_match_confidence' => 'exact',
            'drive_folder_relative' => $folder,
            'drive_folder_confidence' => 'exact',
            'drive_docs_count' => $docCount,
            'person_status' => 'matched',
            'field_extract_status' => 'none',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $files
     */
    protected function importIdFiles(
        User $actor,
        Client|Employee $entity,
        array $files
    ): void {
        $storage = app(\App\Services\DocumentStorageService::class);
        foreach ($files as $file) {
            $name = (string) ($file['original_filename'] ?? '');
            if (! $storage->isIdDocument(null, $name, $name)) {
                continue;
            }
            if (preg_match('/\bback\s*id\b/i', $name)) {
                continue;
            }
            $absolute = (string) ($file['absolute_path'] ?? '');
            if ($absolute === '' || ! is_file($absolute)) {
                continue;
            }
            try {
                $storage->assertCanAttachTo($actor, $entity);
                $doc = $storage->storeFromPath(
                    $absolute,
                    $entity,
                    $name,
                    'Intake & Identity',
                    'ID',
                    'intake',
                    $actor->id
                );
                $storage->applyProfilePhotoFromDocument($entity, $doc, overwrite: false);
            } catch (\Throwable $e) {
                $this->warn('  import skip '.$name.': '.$e->getMessage());
            }
        }
    }
}
