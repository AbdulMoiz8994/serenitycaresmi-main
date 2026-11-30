<?php

namespace Tests\Feature;

use App\Jobs\ImportDocumentMigrationDocumentsJob;
use App\Jobs\ProcessDocumentMigrationDryScanJob;
use App\Models\DocumentMigrationRun;
use App\Models\User;
use App\Services\ClientDriveSync\ClientDriveSyncService;
use App\Services\DocumentMigration\DocumentMigrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ClientDriveSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_build_people_rows_from_clients_without_excel(): void
    {
        $org = $this->createOrganization();
        $client = $this->createClient($org->id, [
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'member_id' => 'MED999',
            'dob' => '1950-04-12',
        ]);
        $cg = $this->createEmployee($org->id, [
            'first_name' => 'Pat',
            'last_name' => 'Helper',
        ]);
        $client->employees()->attach($cg->id);

        $rows = app(ClientDriveSyncService::class)->buildPeopleRows(
            collect([$client->fresh(['caregiverAssignments.employee', 'employees'])]),
            true
        );

        $this->assertCount(2, $rows);
        $this->assertSame('client', $rows[0]['entity_type']);
        $this->assertSame($client->id, $rows[0]['laravel_entity_id']);
        $this->assertSame('exact', $rows[0]['laravel_match_confidence']);
        $this->assertSame('caregiver', $rows[1]['entity_type']);
        $this->assertSame($cg->id, $rows[1]['laravel_entity_id']);
    }

    public function test_start_queues_dry_scan_and_preserves_apply_mode(): void
    {
        Queue::fake();
        Cache::flush();

        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $client = $this->createClient($org->id, [
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'member_id' => 'MED999',
            'dob' => '1950-04-12',
        ]);

        $drive = storage_path('framework/testing/client-sync-drive');
        @mkdir($drive.DIRECTORY_SEPARATOR.'Jane Example', 0777, true);
        file_put_contents($drive.DIRECTORY_SEPARATOR.'Jane Example'.DIRECTORY_SEPARATOR.'Prior_Authorization.pdf', '%PDF-1.4 test');

        config([
            'document_migration.allowed_environments' => ['local', 'testing'],
            'document_migration.local_root' => $drive,
            'document_migration.drive_source_default' => 'local',
        ]);

        $run = app(ClientDriveSyncService::class)->start(
            [$client->id],
            $admin,
            'local',
            $drive,
            false,
            'overwrite',
            false
        );

        $this->assertSame('client_sync', $run->mode);
        $this->assertTrue((bool) data_get($run->summary, 'client_sync'));
        $this->assertSame('overwrite', data_get($run->summary, 'client_sync_apply_mode'));
        $this->assertSame('clients-sync', $run->excel_filename);

        $cached = Cache::get('doc_mig_people_'.$run->id);
        $this->assertIsArray($cached);
        $this->assertCount(1, $cached);
        $this->assertSame('Jane', $cached[0]['first_name']);

        Queue::assertPushed(ProcessDocumentMigrationDryScanJob::class, fn ($job) => $job->runId === $run->id);
    }

    public function test_client_sync_finalize_auto_queues_import(): void
    {
        Queue::fake();
        Cache::flush();

        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $client = $this->createClient($org->id, [
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'member_id' => 'MED999',
            'dob' => '1950-04-12',
        ]);

        $drive = storage_path('framework/testing/client-sync-drive-2');
        @mkdir($drive.DIRECTORY_SEPARATOR.'Jane Example', 0777, true);
        file_put_contents($drive.DIRECTORY_SEPARATOR.'Jane Example'.DIRECTORY_SEPARATOR.'Prior_Authorization.pdf', '%PDF-1.4 test');

        config([
            'document_migration.allowed_environments' => ['local', 'testing'],
            'document_migration.local_root' => $drive,
            'document_migration.drive_source_default' => 'local',
            'document_migration.field_extract_in_tests' => false,
        ]);

        $run = app(ClientDriveSyncService::class)->start(
            [$client->id],
            $admin,
            'local',
            $drive,
            false,
            'fill_empty',
            false
        );

        // Process scan+match inline (job was faked).
        app(DocumentMigrationService::class)->runSynchronousDryScan($run->fresh(), $admin);

        $run->refresh();
        $this->assertTrue((bool) data_get($run->summary, 'client_sync'));
        $this->assertSame('running', $run->status);
        $this->assertSame('import_queued', $run->progress_stage);
        $this->assertGreaterThanOrEqual(1, (int) $run->documents_ready);

        Queue::assertPushed(ImportDocumentMigrationDocumentsJob::class, fn ($job) => $job->runId === $run->id);
    }

    public function test_http_start_endpoint_accepts_selected_clients(): void
    {
        Queue::fake();

        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $client = $this->createClient($org->id, [
            'first_name' => 'Jane',
            'last_name' => 'Example',
        ]);

        $drive = storage_path('framework/testing/client-sync-http');
        @mkdir($drive, 0777, true);

        config([
            'document_migration.allowed_environments' => ['local', 'testing'],
            'document_migration.local_root' => $drive,
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->postJson(route('clients.sync.start'), [
                'client_ids' => [$client->id],
                'drive_source' => 'local',
                'local_root' => $drive,
                'include_caregivers' => false,
                'apply_mode' => 'fill_empty',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertDatabaseHas('document_migration_runs', [
            'mode' => 'client_sync',
            'excel_filename' => 'clients-sync',
        ]);
    }

    public function test_my_active_toast_links_client_sync_to_clients_page(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

        DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'clients-sync',
            'mode' => 'client_sync',
            'status' => 'completed',
            'drive_root' => '/tmp',
            'drive_source' => 'local',
            'progress_stage' => 'completed',
            'progress_message' => 'Form fill complete',
            'progress_percent' => 100,
            'summary' => [
                'origin' => 'client_sync',
                'client_sync' => true,
                'field_extract' => [
                    'status' => 'completed',
                    'awaiting_overwrite_decision' => true,
                    'conflicts_remaining' => 3,
                ],
            ],
            'started_at' => now()->subMinute(),
            'completed_at' => now(),
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->getJson(route('settings.document-migration.my-active'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonFragment([
                'client_sync' => true,
                'awaiting_overwrite_decision' => true,
                'conflicts_remaining' => 3,
            ])
            ->assertJsonFragment([
                'url' => route('clients.index', ['drive_sync_run' => DocumentMigrationRun::query()->latest('id')->value('id')]),
            ]);
    }

    public function test_http_decide_dismisses_overwrite_for_client_sync(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

        config([
            'document_migration.allowed_environments' => ['local', 'testing'],
        ]);

        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'clients-sync',
            'mode' => 'client_sync',
            'status' => 'completed',
            'drive_root' => '/tmp',
            'drive_source' => 'local',
            'summary' => [
                'origin' => 'client_sync',
                'client_sync' => true,
                'field_extract' => [
                    'awaiting_overwrite_decision' => true,
                    'conflicts_remaining' => 2,
                ],
            ],
            'started_at' => now(),
            'completed_at' => now(),
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->postJson(route('clients.sync.decide', $run), ['apply_mode' => 'dismiss_overwrite'])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $run->refresh();
        $this->assertFalse((bool) data_get($run->summary, 'field_extract.awaiting_overwrite_decision'));
    }

    public function test_active_endpoint_returns_running_client_sync(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

        config([
            'document_migration.allowed_environments' => ['local', 'testing'],
        ]);

        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'clients-sync',
            'mode' => 'client_sync',
            'status' => 'running',
            'drive_root' => '/tmp',
            'drive_source' => 'local',
            'progress_stage' => 'drive',
            'progress_message' => 'Indexing Drive tree…',
            'progress_percent' => 28,
            'summary' => ['origin' => 'client_sync', 'client_sync' => true],
            'started_at' => now(),
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->getJson(route('clients.sync.active'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('run.id', $run->id)
            ->assertJsonPath('run.state', 'running')
            ->assertJsonPath('run.progress.progress_percent', 28);
    }

    public function test_http_stop_endpoint_cancels_client_sync_run(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

        config([
            'document_migration.allowed_environments' => ['local', 'testing'],
        ]);

        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'clients-sync',
            'mode' => 'client_sync',
            'status' => 'running',
            'drive_root' => '/tmp',
            'drive_source' => 'local',
            'progress_stage' => 'drive',
            'progress_message' => 'Indexing Drive tree…',
            'progress_percent' => 25,
            'summary' => ['origin' => 'client_sync', 'client_sync' => true],
            'started_at' => now(),
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->postJson(route('clients.sync.stop', $run))
            ->assertOk()
            ->assertJsonPath('ok', true);

        $run->refresh();
        $this->assertNotNull($run->cancel_requested_at);
        $this->assertSame('cancelling', $run->progress_stage);
        $this->assertStringContainsString('Stop requested', (string) $run->progress_message);
    }

    public function test_review_mode_finalize_does_not_auto_import(): void
    {
        Queue::fake();
        Cache::flush();

        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $client = $this->createClient($org->id, [
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'member_id' => 'MED999',
            'dob' => '1950-04-12',
        ]);

        $drive = storage_path('framework/testing/client-sync-review');
        @mkdir($drive.DIRECTORY_SEPARATOR.'Jane Example', 0777, true);
        file_put_contents($drive.DIRECTORY_SEPARATOR.'Jane Example'.DIRECTORY_SEPARATOR.'Prior_Authorization.pdf', '%PDF-1.4 test');

        config([
            'document_migration.allowed_environments' => ['local', 'testing'],
            'document_migration.local_root' => $drive,
            'document_migration.drive_source_default' => 'local',
            'document_migration.field_extract_in_tests' => false,
        ]);

        $run = app(ClientDriveSyncService::class)->start(
            [$client->id],
            $admin,
            'local',
            $drive,
            false,
            'fill_empty',
            false,
            true
        );

        $this->assertTrue((bool) data_get($run->summary, 'client_sync_review'));
        $this->assertFalse((bool) data_get($run->summary, 'auto_import_after_dry_scan'));

        app(DocumentMigrationService::class)->runSynchronousDryScan($run->fresh(), $admin);

        $run->refresh();
        $this->assertSame('completed', $run->status);
        $this->assertSame('awaiting_review', $run->progress_stage);
        $this->assertGreaterThanOrEqual(1, (int) $run->documents()->count());

        Queue::assertNotPushed(ImportDocumentMigrationDocumentsJob::class);
    }

    public function test_progress_includes_documents_and_after_id(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

        config([
            'document_migration.allowed_environments' => ['local', 'testing'],
        ]);

        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'clients-sync-review',
            'mode' => 'client_sync',
            'status' => 'running',
            'drive_root' => '/tmp',
            'drive_source' => 'local',
            'progress_stage' => 'drive',
            'progress_message' => 'Matching…',
            'progress_percent' => 40,
            'summary' => [
                'origin' => 'client_sync',
                'client_sync' => true,
                'client_sync_review' => true,
            ],
            'started_at' => now(),
        ]);

        $first = \App\Models\DocumentMigrationDocument::create([
            'migration_run_id' => $run->id,
            'entity_type' => 'client',
            'original_filename' => 'ID_Front.pdf',
            'drive_relative_path' => 'Jane Example/ID_Front.pdf',
            'detected_document_type' => 'State ID',
            'status' => 'ready',
        ]);
        $second = \App\Models\DocumentMigrationDocument::create([
            'migration_run_id' => $run->id,
            'entity_type' => 'client',
            'original_filename' => 'Auth.pdf',
            'drive_relative_path' => 'Jane Example/Auth.pdf',
            'detected_document_type' => 'Prior Authorization',
            'status' => 'ready',
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->getJson(route('clients.sync.progress', $run))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('progress.client_sync_review', true)
            ->assertJsonCount(2, 'progress.documents');

        $this->actingAsWithTwoFactor($admin)
            ->getJson(route('clients.sync.progress', ['run' => $run->id, 'after_id' => $first->id]))
            ->assertOk()
            ->assertJsonCount(1, 'progress.documents')
            ->assertJsonPath('progress.documents.0.id', $second->id)
            ->assertJsonPath('progress.documents.0.preview_url', route('clients.sync.document.preview', [
                'run' => $run->id,
                'document' => $second->id,
            ]));
    }

    public function test_progress_names_caregiver_docs_even_when_hung_on_client_person(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $client = $this->createClient($org->id, ['first_name' => 'Jamila', 'last_name' => 'Ismael']);
        $cg = $this->createEmployee($org->id, ['first_name' => 'Amal', 'last_name' => 'Khalil']);

        config(['document_migration.allowed_environments' => ['local', 'testing']]);

        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'clients-sync-review',
            'mode' => 'client_sync',
            'status' => 'completed',
            'drive_root' => '/tmp',
            'drive_source' => 'local',
            'progress_stage' => 'awaiting_review',
            'progress_message' => 'Review',
            'progress_percent' => 100,
            'summary' => [
                'origin' => 'client_sync',
                'client_sync' => true,
                'client_sync_review' => true,
            ],
            'started_at' => now(),
            'completed_at' => now(),
        ]);

        $clientPerson = \App\Models\DocumentMigrationPerson::create([
            'migration_run_id' => $run->id,
            'entity_type' => 'client',
            'excel_key' => 'CL-'.$client->id,
            'first_name' => $client->first_name,
            'last_name' => $client->last_name,
            'laravel_entity_type' => \App\Models\Client::class,
            'laravel_entity_id' => $client->id,
            'laravel_match_confidence' => 'exact',
            'person_status' => 'matched',
        ]);

        \App\Models\DocumentMigrationDocument::create([
            'migration_run_id' => $run->id,
            'migration_person_id' => $clientPerson->id,
            'entity_type' => 'caregiver',
            'laravel_entity_type' => \App\Models\Employee::class,
            'laravel_entity_id' => $cg->id,
            'original_filename' => 'Amal Khalil ID.pdf',
            'drive_relative_path' => 'Jamila Ismael/Amal Khalil ID.pdf',
            'detected_document_type' => 'ID',
            'status' => 'already_exists',
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->getJson(route('clients.sync.progress', $run))
            ->assertOk()
            ->assertJsonPath('progress.documents.0.entity_type', 'caregiver')
            ->assertJsonPath('progress.documents.0.person_name', 'Amal Khalil');
    }

    public function test_preview_streams_local_file_for_review_run(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

        $drive = storage_path('framework/testing/client-sync-preview');
        $folder = $drive.DIRECTORY_SEPARATOR.'Jane Example';
        @mkdir($folder, 0777, true);
        $path = $folder.DIRECTORY_SEPARATOR.'ID_Front.pdf';
        file_put_contents($path, '%PDF-1.4 preview');

        config([
            'document_migration.allowed_environments' => ['local', 'testing'],
        ]);

        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'clients-sync-review',
            'mode' => 'client_sync',
            'status' => 'completed',
            'drive_root' => $drive,
            'drive_source' => 'local',
            'progress_stage' => 'awaiting_review',
            'progress_percent' => 100,
            'summary' => [
                'origin' => 'client_sync',
                'client_sync' => true,
                'client_sync_review' => true,
            ],
            'started_at' => now(),
            'completed_at' => now(),
        ]);

        $doc = \App\Models\DocumentMigrationDocument::create([
            'migration_run_id' => $run->id,
            'entity_type' => 'client',
            'original_filename' => 'ID_Front.pdf',
            'drive_relative_path' => 'Jane Example/ID_Front.pdf',
            'detected_document_type' => 'State ID',
            'status' => 'ready',
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->get(route('clients.sync.document.preview', ['run' => $run->id, 'document' => $doc->id]))
            ->assertOk()
            ->assertHeader('content-disposition');
    }

    public function test_confirm_imports_only_selected_upload_ids(): void
    {
        Queue::fake();
        Cache::flush();

        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $client = $this->createClient($org->id, [
            'first_name' => 'Jane',
            'last_name' => 'Example',
        ]);

        config([
            'document_migration.allowed_environments' => ['local', 'testing'],
        ]);

        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'clients-sync-review',
            'mode' => 'client_sync',
            'status' => 'completed',
            'drive_root' => '/tmp',
            'drive_source' => 'local',
            'progress_stage' => 'awaiting_review',
            'progress_percent' => 100,
            'summary' => [
                'origin' => 'client_sync',
                'client_sync' => true,
                'client_sync_review' => true,
                'auto_import_after_dry_scan' => false,
                'source_client_ids' => [$client->id],
                'client_sync_apply_mode' => 'fill_empty',
            ],
            'started_at' => now(),
            'completed_at' => now(),
        ]);

        $keep = \App\Models\DocumentMigrationDocument::create([
            'migration_run_id' => $run->id,
            'entity_type' => 'client',
            'laravel_entity_type' => \App\Models\Client::class,
            'laravel_entity_id' => $client->id,
            'original_filename' => 'Keep.pdf',
            'drive_relative_path' => 'Jane Example/Keep.pdf',
            'status' => 'ready',
        ]);
        $skip = \App\Models\DocumentMigrationDocument::create([
            'migration_run_id' => $run->id,
            'entity_type' => 'client',
            'laravel_entity_type' => \App\Models\Client::class,
            'laravel_entity_id' => $client->id,
            'original_filename' => 'Skip.pdf',
            'drive_relative_path' => 'Jane Example/Skip.pdf',
            'status' => 'ready',
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->postJson(route('clients.sync.confirm', $run), [
                'document_upload_ids' => [$keep->id],
                'demographics_document_ids' => [$keep->id],
                'apply_mode' => 'fill_empty',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $keep->refresh();
        $skip->refresh();
        $run->refresh();

        $this->assertSame('ready', $keep->status);
        $this->assertSame('skipped', $skip->status);
        $this->assertSame('running', $run->status);
        $this->assertSame('import_queued', $run->progress_stage);

        Queue::assertPushed(ImportDocumentMigrationDocumentsJob::class, fn ($job) => $job->runId === $run->id);
    }

    public function test_abandon_clears_awaiting_review_for_fresh_start(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

        config([
            'document_migration.allowed_environments' => ['local', 'testing'],
        ]);

        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'clients-sync-review',
            'mode' => 'client_sync',
            'status' => 'completed',
            'drive_root' => '/tmp',
            'drive_source' => 'local',
            'progress_stage' => 'awaiting_review',
            'progress_percent' => 100,
            'summary' => [
                'origin' => 'client_sync',
                'client_sync' => true,
                'client_sync_review' => true,
                'auto_import_after_dry_scan' => false,
            ],
            'started_at' => now(),
            'completed_at' => now(),
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->postJson(route('clients.sync.abandon', $run))
            ->assertOk()
            ->assertJsonPath('ok', true);

        $run->refresh();
        $this->assertSame('cancelled', $run->status);
        $this->assertSame('abandoned', $run->progress_stage);
        $this->assertTrue((bool) data_get($run->summary, 'client_sync_abandoned'));

        $this->actingAsWithTwoFactor($admin)
            ->getJson(route('clients.sync.active'))
            ->assertOk()
            ->assertJsonPath('run', null);
    }

    public function test_http_start_accepts_review_mode(): void
    {
        Queue::fake();

        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $client = $this->createClient($org->id, [
            'first_name' => 'Jane',
            'last_name' => 'Example',
        ]);

        $drive = storage_path('framework/testing/client-sync-http-review');
        @mkdir($drive, 0777, true);

        config([
            'document_migration.allowed_environments' => ['local', 'testing'],
            'document_migration.local_root' => $drive,
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->postJson(route('clients.sync.start'), [
                'client_ids' => [$client->id],
                'drive_source' => 'local',
                'local_root' => $drive,
                'include_caregivers' => false,
                'apply_mode' => 'fill_empty',
                'review_mode' => true,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $run = DocumentMigrationRun::query()->latest('id')->first();
        $this->assertTrue((bool) data_get($run->summary, 'client_sync_review'));
        $this->assertFalse((bool) data_get($run->summary, 'auto_import_after_dry_scan'));
    }

    public function test_settings_migration_index_hides_client_sync_runs(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

        DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'clients-sync',
            'mode' => 'client_sync',
            'status' => 'completed',
            'drive_root' => '/tmp',
            'drive_source' => 'local',
            'summary' => ['origin' => 'client_sync', 'client_sync' => true],
            'started_at' => now(),
            'completed_at' => now(),
        ]);

        DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'real-excel.xlsx',
            'mode' => 'dry_run',
            'status' => 'completed',
            'drive_root' => '/tmp',
            'drive_source' => 'local',
            'summary' => [],
            'started_at' => now(),
            'completed_at' => now(),
        ]);

        // Active Settings migration control still prefers Excel runs; unified history
        // may list Clients selection syncs (clients-sync) with an origin label.
        $this->actingAsWithTwoFactor($admin)
            ->get(route('settings.document-migration'))
            ->assertOk()
            ->assertSee('real-excel.xlsx')
            ->assertSee('Clients selection');
    }
}
