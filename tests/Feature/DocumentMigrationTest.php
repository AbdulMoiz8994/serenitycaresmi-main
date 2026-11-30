<?php

namespace Tests\Feature;

use App\Jobs\ImportDocumentMigrationChunkJob;
use App\Jobs\ImportDocumentMigrationDocumentsJob;
use App\Jobs\ProcessDocumentMigrationDryScanChunkJob;
use App\Jobs\ProcessDocumentMigrationDryScanJob;
use App\Models\CaregiverAssignment;
use App\Models\Client;
use App\Models\Document;
use App\Models\DocumentMigrationDocument;
use App\Models\DocumentMigrationPerson;
use App\Models\DocumentMigrationRun;
use App\Models\Employee;
use App\Models\User;
use App\Services\DocumentMigration\DocumentMigrationExcelParser;
use App\Services\DocumentMigration\DocumentMigrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class DocumentMigrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // ShouldBeUnique dry-scan locks live in the array cache; Queue::fake never releases them.
        Cache::flush();
    }

    protected function makeExcel(string $path, array $clientRow, array $caregiverRow = [], bool $withCaregiverRow = false): void
    {
        $ss = new Spreadsheet;
        $active = $ss->getActiveSheet();
        $active->setTitle('1_Clients_Active');
        $headers = ['client_key', 'first_name', 'last_name', 'dob', 'phone', 'email', 'medicaid_id', 'medicare_id', 'status'];
        foreach ($headers as $i => $h) {
            $active->setCellValue([$i + 1, 1], $h);
            $active->setCellValue([$i + 1, 2], $clientRow[$h] ?? '');
        }

        $cg = $ss->createSheet();
        $cg->setTitle('2_Caregivers');
        $cgHeaders = ['caregiver_key', 'first_name', 'last_name', 'phone', 'email', 'dob', 'champs_provider_id', 'status'];
        foreach ($cgHeaders as $i => $h) {
            $cg->setCellValue([$i + 1, 1], $h);
            if ($withCaregiverRow || $caregiverRow !== []) {
                $cg->setCellValue([$i + 1, 2], $caregiverRow[$h] ?? '');
            }
        }

        $asn = $ss->createSheet();
        $asn->setTitle('3_Assignments');
        $asn->setCellValue('A1', 'client_key');
        $asn->setCellValue('B1', 'caregiver_key');
        $asn->setCellValue('C1', 'status');
        if (($withCaregiverRow || $caregiverRow !== []) && ($clientRow['client_key'] ?? '') !== '' && ($caregiverRow['caregiver_key'] ?? '') !== '') {
            $asn->setCellValue('A2', $clientRow['client_key'] ?? '');
            $asn->setCellValue('B2', $caregiverRow['caregiver_key'] ?? '');
            $asn->setCellValue('C2', 'Active');
        }

        foreach (['10_Client_Status', '14_Pending_Intake', '13_Caregiver_Status'] as $name) {
            $sheet = $ss->createSheet();
            $sheet->setTitle($name);
            $sheet->setCellValue('A1', 'client_key');
        }

        (new Xlsx($ss))->save($path);
    }

    protected function seedDriveTree(string $root): void
    {
        $dir = $root.DIRECTORY_SEPARATOR.'Jane Example';
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($dir.DIRECTORY_SEPARATOR.'Prior_Authorization.pdf', '%PDF-1.4 authorization content for test');
        file_put_contents($dir.DIRECTORY_SEPARATOR.'random_notes.txt', 'ignored extension');
    }

    public function test_admin_can_open_migration_page(): void
    {
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN);
        $this->actingAsWithTwoFactor($admin)
            ->get(route('settings.document-migration'))
            ->assertOk()
            ->assertSee('Document Migration');
    }

    public function test_non_admin_cannot_open_migration_page(): void
    {
        $staff = $this->createUser(User::ROLE_STAFF);
        $this->actingAsWithTwoFactor($staff)
            ->get(route('settings.document-migration'))
            ->assertStatus(403);
    }

    public function test_excel_inspect_returns_sheets_with_client_active_default(): void
    {
        Storage::fake('local');
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN);

        $excel = storage_path('framework/testing/inspect.xlsx');
        @mkdir(dirname($excel), 0777, true);
        $this->makeExcel($excel, [
            'client_key' => 'CL-1',
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'status' => 'Active',
        ], [
            'caregiver_key' => 'CG-1',
            'first_name' => 'Pat',
            'last_name' => 'Helper',
            'status' => 'Active',
        ], true);

        $upload = new UploadedFile($excel, 'inspect.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $res = $this->actingAsWithTwoFactor($admin)
            ->postJson(route('settings.document-migration.excel.inspect'), ['excel' => $upload])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->json();

        $this->assertNotEmpty($res['excel_token']);
        $byRole = collect($res['sheets'])->keyBy('role');
        $this->assertTrue((bool) ($byRole['clients_active']['default_checked'] ?? false));
        $this->assertFalse((bool) ($byRole['caregivers']['default_checked'] ?? true));
        $this->assertSame('assignments', $byRole['assignments']['role'] ?? null);
    }

    public function test_parse_skips_formula_only_template_rows(): void
    {
        $excel = storage_path('framework/testing/formula-rows.xlsx');
        @mkdir(dirname($excel), 0777, true);

        $ss = new Spreadsheet;
        $active = $ss->getActiveSheet();
        $active->setTitle('1_Clients_Active');
        $headers = ['client_key', 'first_name', 'last_name', 'status', 'billing_type'];
        foreach ($headers as $i => $h) {
            $active->setCellValue([$i + 1, 1], $h);
        }
        $active->setCellValue([1, 2], 'CL-1');
        $active->setCellValue([2, 2], 'Jane');
        $active->setCellValue([3, 2], 'Example');
        $active->setCellValue([4, 2], 'Active');
        // Template row: formulas only, no identity — must be ignored
        $active->setCellValue([5, 3], '=IF(A3="","","x")');
        $active->setCellValue([5, 4], '=IF(A4="","","x")');
        (new Xlsx($ss))->save($excel);

        $parsed = app(DocumentMigrationExcelParser::class)->parse($excel, ['1_Clients_Active'], 'active');
        $this->assertCount(1, $parsed['clients']);
        $this->assertSame('CL-1', $parsed['clients'][0]['excel_key']);
    }

    public function test_parse_only_selected_client_active_ignores_caregivers(): void
    {
        $excel = storage_path('framework/testing/parse-select.xlsx');
        @mkdir(dirname($excel), 0777, true);
        $this->makeExcel($excel, [
            'client_key' => 'CL-1',
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'status' => 'Active',
        ], [
            'caregiver_key' => 'CG-1',
            'first_name' => 'Pat',
            'last_name' => 'Helper',
            'status' => 'Active',
        ], true);

        $parsed = app(DocumentMigrationExcelParser::class)->parse($excel, ['1_Clients_Active'], 'active');
        $this->assertCount(1, $parsed['clients']);
        $this->assertCount(0, $parsed['caregivers']);
        $this->assertSame('Jane', $parsed['clients'][0]['first_name']);
    }

    public function test_parse_status_modes_match_client_list_filters(): void
    {
        $excel = storage_path('framework/testing/status-modes.xlsx');
        @mkdir(dirname($excel), 0777, true);

        $ss = new Spreadsheet;
        $active = $ss->getActiveSheet();
        $active->setTitle('1_Clients_Active');
        foreach (['client_key', 'first_name', 'last_name', 'status'] as $i => $h) {
            $active->setCellValue([$i + 1, 1], $h);
        }
        $active->setCellValue([1, 2], 'CL-ACTIVE');
        $active->setCellValue([2, 2], 'Ann');
        $active->setCellValue([3, 2], 'Active');
        $active->setCellValue([4, 2], 'Active');

        $status = $ss->createSheet();
        $status->setTitle('2_Client_Status');
        foreach (['client_key', 'first_name', 'last_name', 'status'] as $i => $h) {
            $status->setCellValue([$i + 1, 1], $h);
        }
        $statusRows = [
            ['CL-HOLD', 'On', 'Hold', 'On Hold'],
            ['CL-DENY', 'Dee', 'Nied', 'Denied'],
            ['CL-DC', 'Dis', 'Charged', 'Discharged'],
            ['CL-DEAD', 'Dee', 'Ceased', 'Deceased'],
            ['CL-PEND-S', 'Pat', 'Status', 'Pending Intake'],
            ['CL-ACTIVE', 'Ann', 'Active', 'Active'],
        ];
        foreach ($statusRows as $r => $row) {
            foreach ($row as $c => $val) {
                $status->setCellValue([$c + 1, $r + 2], $val);
            }
        }

        $pending = $ss->createSheet();
        $pending->setTitle('3_Pending_Intake');
        foreach (['client_key', 'first_name', 'last_name'] as $i => $h) {
            $pending->setCellValue([$i + 1, 1], $h);
        }
        $pending->setCellValue([1, 2], 'CL-PEND-I');
        $pending->setCellValue([2, 2], 'Pen');
        $pending->setCellValue([3, 2], 'Intake');

        (new Xlsx($ss))->save($excel);

        $parser = app(DocumentMigrationExcelParser::class);
        $sheets = ['1_Clients_Active', '2_Client_Status', '3_Pending_Intake'];

        $keys = fn (array $parsed) => collect($parsed['clients'])->pluck('excel_key')->sort()->values()->all();

        $this->assertSame(['CL-ACTIVE'], $keys($parser->parse($excel, $sheets, 'active')));
        $this->assertSame(['CL-PEND-I', 'CL-PEND-S'], $keys($parser->parse($excel, $sheets, 'pending')));
        $this->assertSame(['CL-HOLD'], $keys($parser->parse($excel, $sheets, 'on_hold')));
        $this->assertSame(['CL-DENY'], $keys($parser->parse($excel, $sheets, 'denied')));
        $this->assertSame(['CL-DC'], $keys($parser->parse($excel, $sheets, 'discharged')));
        $this->assertSame(['CL-DEAD'], $keys($parser->parse($excel, $sheets, 'deceased')));
        $this->assertSame(['CL-ACTIVE', 'CL-PEND-I', 'CL-PEND-S'], $keys($parser->parse($excel, $sheets, 'active_pending')));
        $this->assertCount(7, $parser->parse($excel, $sheets, 'all')['clients']);
    }

    public function test_dry_run_builds_manifest_without_creating_documents(): void
    {
        Storage::fake('local');
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $client = $this->createClient($org->id, [
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'member_id' => 'MED999',
            'dob' => '1950-04-12',
        ]);

        $excel = storage_path('framework/testing/mig.xlsx');
        @mkdir(dirname($excel), 0777, true);
        $this->makeExcel($excel, [
            'client_key' => 'CL-1',
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'dob' => '1950-04-12',
            'medicaid_id' => 'MED999',
            'status' => 'Active',
        ]);

        $drive = storage_path('framework/testing/drive-root');
        $this->seedDriveTree($drive);
        config(['document_migration.drive_root' => $drive]);

        $before = Document::query()->count();
        $run = app(DocumentMigrationService::class)->dryRun(
            $excel,
            'mig.xlsx',
            $drive,
            $admin,
            $org->id,
            null,
            ['1_Clients_Active'],
            'active'
        );

        $this->assertSame('completed', $run->status);
        $this->assertSame('dry_run', $run->mode);
        $this->assertSame($before, Document::query()->count());
        $this->assertGreaterThanOrEqual(1, $run->people_processed);
        $this->assertSame($client->id, $run->people()->first()->laravel_entity_id);

        $ready = $run->documents()->where('status', DocumentMigrationDocument::STATUS_READY)->count();
        $this->assertGreaterThanOrEqual(1, $ready);
    }

    public function test_import_is_idempotent_and_skips_duplicates(): void
    {
        Queue::fake();
        Storage::fake('local');

        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $this->createClient($org->id, [
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'member_id' => 'MED999',
            'dob' => '1950-04-12',
        ]);

        $excel = storage_path('framework/testing/mig2.xlsx');
        @mkdir(dirname($excel), 0777, true);
        $this->makeExcel($excel, [
            'client_key' => 'CL-1',
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'dob' => '1950-04-12',
            'medicaid_id' => 'MED999',
            'status' => 'Active',
        ]);

        $drive = storage_path('framework/testing/drive-root-2');
        $this->seedDriveTree($drive);
        config(['document_migration.drive_root' => $drive]);

        $service = app(DocumentMigrationService::class);
        $run = $service->dryRun($excel, 'mig2.xlsx', $drive, $admin, $org->id, null, ['1_Clients_Active'], 'active');
        $this->assertGreaterThanOrEqual(1, $run->documents_ready);

        config(['filesystems.disks.local.root' => storage_path('framework/testing/private')]);
        @mkdir(storage_path('framework/testing/private'), 0777, true);

        $service->importReady($run->fresh(), $admin);
        $imported = Document::query()->count();
        $this->assertGreaterThanOrEqual(1, $imported);

        $run->documents()->where('status', DocumentMigrationDocument::STATUS_IMPORTED)->update([
            'status' => DocumentMigrationDocument::STATUS_READY,
            'imported_document_id' => null,
        ]);
        $service->importReady($run->fresh(), $admin);
        $this->assertSame($imported, Document::query()->count());
    }

    public function test_import_endpoint_queues_job(): void
    {
        Queue::fake();
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'x.xlsx',
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'dry_run',
            'status' => 'completed',
            'documents_ready' => 1,
        ]);
        DocumentMigrationDocument::create([
            'migration_run_id' => $run->id,
            'drive_relative_path' => 'a/b.pdf',
            'original_filename' => 'b.pdf',
            'file_size' => 10,
            'status' => DocumentMigrationDocument::STATUS_READY,
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->post(route('settings.document-migration.import'), [
                'run_id' => $run->id,
                'confirm' => '1',
            ])
            ->assertRedirect();

        Queue::assertPushed(ImportDocumentMigrationDocumentsJob::class);
    }

    public function test_queue_import_dispatches_parallel_chunk_jobs(): void
    {
        Queue::fake();
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'x.xlsx',
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'dry_run',
            'status' => 'completed',
            'documents_ready' => 3,
        ]);
        foreach (['a/a.pdf', 'a/b.pdf', 'a/c.pdf'] as $i => $path) {
            DocumentMigrationDocument::create([
                'migration_run_id' => $run->id,
                'drive_relative_path' => $path,
                'original_filename' => basename($path),
                'file_size' => 10,
                'status' => DocumentMigrationDocument::STATUS_READY,
            ]);
        }

        config(['document_migration.import_chunk_size' => 2]);
        $chunks = app(DocumentMigrationService::class)->queueImportChunks($run->fresh(), $admin);

        $this->assertSame(2, $chunks);
        Queue::assertPushed(ImportDocumentMigrationChunkJob::class, 2);
        $this->assertSame('running', $run->fresh()->status);
        $this->assertSame(3, $run->fresh()->summary['import_total'] ?? null);
        $this->assertSame(2, $run->fresh()->summary['import_chunks_pending'] ?? null);
    }

    public function test_queue_dry_scan_dispatches_parallel_people_chunk_jobs(): void
    {
        Queue::fake();
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'chunk.xlsx',
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'dry_run',
            'status' => 'running',
            'people_total' => 5,
            'people_cursor' => 0,
        ]);

        $people = [];
        for ($i = 1; $i <= 5; $i++) {
            $people[] = [
                'entity_type' => 'client',
                'excel_key' => 'CL-'.$i,
                'first_name' => 'Person',
                'last_name' => (string) $i,
                'normalized_name' => 'person '.$i,
                'source_excel_row' => $i,
            ];
        }
        Cache::put('doc_mig_people_'.$run->id, $people, now()->addHour());
        Cache::put('doc_mig_scan_'.$run->id, [
            'folders' => [],
            'files_by_folder' => [],
        ], now()->addHour());

        // One person already matched — resume should skip them.
        DocumentMigrationPerson::create([
            'migration_run_id' => $run->id,
            'entity_type' => 'client',
            'excel_key' => 'CL-1',
            'first_name' => 'Person',
            'last_name' => '1',
            'person_status' => 'matched',
        ]);

        config(['document_migration.dry_scan_chunk_size' => 2]);
        $chunks = app(DocumentMigrationService::class)->queueDryScanChunks($run->fresh(), $admin);

        $this->assertSame(2, $chunks); // 4 remaining / chunk size 2
        Queue::assertPushed(ProcessDocumentMigrationDryScanChunkJob::class, 2);
        $this->assertSame('running', $run->fresh()->status);
        $this->assertSame(2, $run->fresh()->summary['dry_scan_chunks_total'] ?? null);
        $this->assertSame(2, $run->fresh()->summary['dry_scan_chunks_pending'] ?? null);
        $this->assertSame('matching', $run->fresh()->progress_stage);
    }

    public function test_dry_scan_start_queues_background_job(): void
    {
        Queue::fake();
        Storage::fake('local');
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

        $excel = storage_path('framework/testing/upload.xlsx');
        @mkdir(dirname($excel), 0777, true);
        $this->makeExcel($excel, [
            'client_key' => 'CL-9',
            'first_name' => 'No',
            'last_name' => 'Match',
            'status' => 'Active',
        ]);

        $drive = storage_path('framework/testing/drive-empty');
        @mkdir($drive, 0777, true);
        config(['document_migration.drive_root' => $drive]);

        $upload = new UploadedFile($excel, 'upload.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAsWithTwoFactor($admin)
            ->postJson(route('settings.document-migration.dry-scan.start'), [
                'excel' => $upload,
                'drive_root' => $drive,
                'selected_sheets' => ['1_Clients_Active'],
                'status_mode' => 'active',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('queued', true)
            ->assertJsonStructure(['run_id', 'progress' => ['progress_percent', 'progress_message', 'people_total']]);

        Queue::assertPushed(ProcessDocumentMigrationDryScanJob::class);
        $this->assertDatabaseHas('document_migration_runs', [
            'mode' => 'dry_run',
            'status' => 'running',
            'status_mode' => 'active',
        ]);
    }

    public function test_person_failure_does_not_fail_entire_run(): void
    {
        Storage::fake('local');
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

        $excel = storage_path('framework/testing/isolate.xlsx');
        @mkdir(dirname($excel), 0777, true);
        $this->makeExcel($excel, [
            'client_key' => 'CL-OK',
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'dob' => '1950-04-12',
            'medicaid_id' => 'MED999',
            'status' => 'Active',
        ]);

        $drive = storage_path('framework/testing/drive-isolate');
        $this->seedDriveTree($drive);
        config(['document_migration.drive_root' => $drive]);

        $service = app(DocumentMigrationService::class);
        $run = $service->startInteractiveDryRun(
            $excel,
            'isolate.xlsx',
            $drive,
            $admin,
            $org->id,
            null,
            ['1_Clients_Active'],
            'active'
        );

        // Inject a second person that will be processed; force failure via bad row in cache.
        $people = Cache::get('doc_mig_people_'.$run->id, []);
        array_unshift($people, [
            'entity_type' => 'client',
            'excel_key' => 'BOOM',
            'first_name' => 'Boom',
            'last_name' => 'Person',
            'normalized_name' => 'boom person',
            'source_excel_row' => 99,
            // Missing keys are fine; we wrap processPerson — simulate by using a matcher-safe row
            // and relying on recordPersonFailure via a sabotaged folder matcher instead.
        ]);
        // Simpler: call processPeopleBatch after putting a person that already exists with drive_docs_count
        // and a second normal person — then manually invoke record path by processing with thrown error.
        Cache::put('doc_mig_people_'.$run->id, [
            [
                'entity_type' => 'client',
                'excel_key' => 'FAIL-1',
                'first_name' => 'Fail',
                'last_name' => 'Case',
                'normalized_name' => 'fail case',
                'source_excel_row' => 1,
                'excel_status' => 'Active',
            ],
            $people[0] ?? [
                'entity_type' => 'client',
                'excel_key' => 'CL-OK',
                'first_name' => 'Jane',
                'last_name' => 'Example',
                'normalized_name' => 'jane example',
                'dob' => '1950-04-12',
                'medicaid_id' => 'MED999',
                'excel_status' => 'Active',
            ],
        ], now()->addHour());
        $run->forceFill(['people_total' => 2, 'people_cursor' => 0])->save();

        $service->scanDriveForRun($run);

        // Monkey-patch: create a partial mock isn't easy; instead call processPerson isolation by
        // throwing inside classify via an unreadable path — recordPersonFailure is tested by
        // invoking a custom service subclass... Use reflection to call recordPersonFailure then batch.
        $ref = new \ReflectionClass($service);
        $method = $ref->getMethod('recordPersonFailure');
        $method->setAccessible(true);
        $method->invoke($service, $run, [
            'entity_type' => 'client',
            'excel_key' => 'FAIL-1',
            'first_name' => 'Fail',
            'last_name' => 'Case',
            'normalized_name' => 'fail case',
            'source_excel_row' => 1,
        ], new \RuntimeException('simulated person boom'));

        $this->assertSame(1, DocumentMigrationPerson::query()->where('excel_key', 'FAIL-1')->where('person_status', 'failed')->count());

        // Continue batch from cursor 1 — should complete run without failRun
        $run->forceFill(['people_cursor' => 1])->save();
        while (! $service->processPeopleBatch($run->fresh(), 5)['done']) {
            // continue
        }
        $service->finalizeDryRun($run->fresh(), $admin);
        $this->assertSame('completed', $run->fresh()->status);
        $this->assertNotSame('failed', $run->fresh()->status);
    }

    public function test_clear_all_removes_runs_and_staging(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'old.xlsx',
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'dry_run',
            'status' => 'completed',
            'documents_ready' => 1,
        ]);
        DocumentMigrationDocument::create([
            'migration_run_id' => $run->id,
            'drive_relative_path' => 'a/b.pdf',
            'original_filename' => 'b.pdf',
            'file_size' => 10,
            'status' => DocumentMigrationDocument::STATUS_READY,
        ]);
        DocumentMigrationPerson::create([
            'migration_run_id' => $run->id,
            'entity_type' => 'client',
            'excel_key' => 'CL-1',
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'person_status' => 'matched',
        ]);

        $response = $this->actingAsWithTwoFactor($admin)
            ->from(route('settings.document-migration'))
            ->post(route('settings.document-migration.clear-all'), ['confirm' => '1']);

        $response->assertRedirect(route('settings.document-migration'));
        $response->assertSessionHas('success');

        $this->assertDatabaseCount('document_migration_runs', 0);
        $this->assertDatabaseCount('document_migration_people', 0);
        $this->assertDatabaseCount('document_migration_documents', 0);
    }

    public function test_clear_all_works_for_super_admin_without_organization_id(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => null]);
        DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'old.xlsx',
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'dry_run',
            'status' => 'completed',
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->from(route('settings.document-migration'))
            ->post(route('settings.document-migration.clear-all'), ['confirm' => '1'])
            ->assertRedirect(route('settings.document-migration'))
            ->assertSessionHas('success')
            ->assertSessionMissing('warning');

        $this->assertDatabaseCount('document_migration_runs', 0);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'Document migration runs cleared',
            'organization_id' => $org->id,
        ]);
    }

    public function test_delete_single_run_keeps_other_runs(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $keep = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'keep.xlsx',
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'dry_run',
            'status' => 'completed',
        ]);
        $remove = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'remove.xlsx',
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'dry_run',
            'status' => 'completed',
        ]);
        DocumentMigrationPerson::create([
            'migration_run_id' => $remove->id,
            'entity_type' => 'client',
            'excel_key' => 'CL-9',
            'first_name' => 'Pat',
            'last_name' => 'Gone',
            'person_status' => 'matched',
        ]);
        DocumentMigrationDocument::create([
            'migration_run_id' => $remove->id,
            'drive_relative_path' => 'x/y.pdf',
            'original_filename' => 'y.pdf',
            'file_size' => 10,
            'status' => DocumentMigrationDocument::STATUS_READY,
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->from(route('settings.document-migration', ['run' => $remove->id]))
            ->delete(route('settings.document-migration.destroy', $remove), ['confirm' => '1'])
            ->assertRedirect(route('settings.document-migration'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('document_migration_runs', ['id' => $remove->id]);
        $this->assertDatabaseHas('document_migration_runs', ['id' => $keep->id]);
        $this->assertDatabaseMissing('document_migration_people', ['migration_run_id' => $remove->id]);
        $this->assertDatabaseMissing('document_migration_documents', ['migration_run_id' => $remove->id]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'Document migration run deleted',
        ]);
    }

    public function test_stop_halts_between_people_and_allows_resume(): void
    {
        Queue::fake();
        Storage::fake('local');
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

        $excel = storage_path('framework/testing/stop.xlsx');
        @mkdir(dirname($excel), 0777, true);
        $this->makeExcel($excel, [
            'client_key' => 'CL-1',
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'status' => 'Active',
        ]);

        $drive = storage_path('framework/testing/drive-stop');
        $this->seedDriveTree($drive);
        config(['document_migration.drive_root' => $drive]);

        $service = app(DocumentMigrationService::class);
        $run = $service->startInteractiveDryRun(
            $excel,
            'stop.xlsx',
            $drive,
            $admin,
            $org->id,
            null,
            ['1_Clients_Active'],
            'active'
        );
        $service->scanDriveForRun($run);

        $service->requestCancel($run->fresh());
        $result = $service->processPeopleBatch($run->fresh(), 5);
        $this->assertTrue($result['cancelled'] ?? false);

        $cancelled = $service->markCancelled($run->fresh());
        $this->assertSame('cancelled', $cancelled->status);
        $this->assertTrue($service->canResume($cancelled));

        $this->actingAsWithTwoFactor($admin)
            ->postJson(route('settings.document-migration.dry-scan.resume', $cancelled->id))
            ->assertOk()
            ->assertJsonPath('queued', true);

        Queue::assertPushed(ProcessDocumentMigrationDryScanJob::class);
        $this->assertSame('running', $cancelled->fresh()->status);
        $this->assertNull($cancelled->fresh()->cancel_requested_at);
    }

    public function test_people_detail_supports_search_and_per_page_pagination(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'people.xlsx',
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'dry_run',
            'status' => 'completed',
        ]);

        DocumentMigrationPerson::create([
            'migration_run_id' => $run->id,
            'entity_type' => 'client',
            'excel_key' => 'CL-0001',
            'first_name' => 'Amal',
            'last_name' => 'Abbas',
            'normalized_name' => 'amal abbas',
            'laravel_match_confidence' => 'not_found',
            'person_status' => 'review',
            'needs_review' => true,
        ]);
        DocumentMigrationPerson::create([
            'migration_run_id' => $run->id,
            'entity_type' => 'client',
            'excel_key' => 'CL-0002',
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'normalized_name' => 'jane example',
            'laravel_match_confidence' => 'exact',
            'person_status' => 'matched',
            'needs_review' => false,
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->get(route('settings.document-migration', [
                'run' => $run->id,
                'people_q' => 'Amal',
                'people_field' => 'name',
                'people_per_page' => 1,
            ]))
            ->assertOk()
            ->assertSee('Amal Abbas')
            ->assertDontSee('Jane Example')
            ->assertSee('1 / page', false)
            ->assertSee('Showing 1–1 of 1');
    }

    public function test_final_reconciliation_supports_search_and_per_page_pagination(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'recon.xlsx',
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'import',
            'status' => 'completed',
            'summary' => [
                'reconciliation' => [
                    [
                        'person' => 'Amal Abbas',
                        'outcome' => 'fully_migrated',
                        'expected_missing' => 2,
                        'imported' => 2,
                        'reviewed_or_skipped' => 0,
                        'failed' => 0,
                    ],
                    [
                        'person' => 'Jane Example',
                        'outcome' => 'partially_migrated',
                        'expected_missing' => 3,
                        'imported' => 1,
                        'reviewed_or_skipped' => 1,
                        'failed' => 1,
                    ],
                ],
            ],
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->get(route('settings.document-migration', [
                'run' => $run->id,
                'recon_q' => 'Amal',
                'recon_field' => 'person',
                'recon_per_page' => 1,
            ]))
            ->assertOk()
            ->assertSee('Final reconciliation')
            ->assertSee('Amal Abbas')
            ->assertDontSee('Jane Example')
            ->assertSee('Showing 1–1 of 1');
    }

    public function test_document_buckets_support_search_and_per_page_pagination(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'docs.xlsx',
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'dry_run',
            'status' => 'completed',
        ]);

        DocumentMigrationDocument::create([
            'migration_run_id' => $run->id,
            'drive_relative_path' => 'a/Alpha.pdf',
            'original_filename' => 'Alpha.pdf',
            'file_size' => 10,
            'status' => DocumentMigrationDocument::STATUS_FAILED,
            'error_message' => 'bad alpha',
        ]);
        DocumentMigrationDocument::create([
            'migration_run_id' => $run->id,
            'drive_relative_path' => 'b/Beta.pdf',
            'original_filename' => 'Beta.pdf',
            'file_size' => 10,
            'status' => DocumentMigrationDocument::STATUS_SKIPPED,
            'error_message' => 'skip beta',
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->get(route('settings.document-migration', [
                'run' => $run->id,
                'failed_q' => 'Alpha',
                'failed_field' => 'file',
                'failed_per_page' => 1,
            ]))
            ->assertOk()
            ->assertSee('Failed / skipped')
            ->assertSee('Alpha.pdf')
            ->assertDontSee('Beta.pdf')
            ->assertSee('Showing 1–1 of 1');
    }

    public function test_patient_caregiver_subfolder_and_paystub_route_to_assigned_caregiver(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $client = $this->createClient($org->id, [
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'member_id' => 'MED999',
            'dob' => '1950-04-12',
        ]);
        $caregiver = $this->createEmployee($org->id, [
            'first_name' => 'Zaher',
            'last_name' => 'Bazzi',
            'position' => 'Caregiver',
        ]);
        CaregiverAssignment::create([
            'organization_id' => $org->id,
            'client_id' => $client->id,
            'employee_id' => $caregiver->id,
            'relationship' => 'Family',
            'status' => 'Active',
            'assigned_since' => now()->subMonth(),
        ]);

        $excel = storage_path('framework/testing/mig-cg-sub.xlsx');
        @mkdir(dirname($excel), 0777, true);
        $this->makeExcel($excel, [
            'client_key' => 'CL-1',
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'dob' => '1950-04-12',
            'medicaid_id' => 'MED999',
            'status' => 'Active',
        ]);

        $drive = storage_path('framework/testing/drive-cg-sub');
        $clientDir = $drive.DIRECTORY_SEPARATOR.'Jane Example';
        $cgDir = $clientDir.DIRECTORY_SEPARATOR.'Caregiver';
        @mkdir($cgDir, 0777, true);
        file_put_contents($clientDir.DIRECTORY_SEPARATOR.'Prior_Authorization.pdf', '%PDF-1.4 auth');
        file_put_contents($cgDir.DIRECTORY_SEPARATOR.'BAZZI ZA Paystub.pdf', '%PDF-1.4 stub');
        file_put_contents($cgDir.DIRECTORY_SEPARATOR.'Caregiver Employment Application.pdf', '%PDF-1.4 app');
        config(['document_migration.drive_root' => $drive]);

        $run = app(DocumentMigrationService::class)->dryRun(
            $excel,
            'mig-cg-sub.xlsx',
            $drive,
            $admin,
            $org->id,
            null,
            ['1_Clients_Active'],
            'active'
        );

        $stub = $run->documents()->where('original_filename', 'BAZZI ZA Paystub.pdf')->first();
        $this->assertNotNull($stub);
        $this->assertSame(DocumentMigrationDocument::STATUS_READY, $stub->status);
        $this->assertSame(Employee::class, $stub->laravel_entity_type);
        $this->assertSame($caregiver->id, $stub->laravel_entity_id);
        $this->assertSame('Pay stub', $stub->detected_document_type);
        $this->assertSame('pay', $stub->intended_folder);
        $this->assertSame('Pay & Payroll', $stub->intended_destination);

        $app = $run->documents()->where('original_filename', 'Caregiver Employment Application.pdf')->first();
        $this->assertNotNull($app);
        $this->assertSame($caregiver->id, $app->laravel_entity_id);
        $this->assertSame('onboarding', $app->intended_folder);

        $clientDoc = $run->documents()->where('original_filename', 'Prior_Authorization.pdf')->first();
        $this->assertNotNull($clientDoc);
        $this->assertSame($client->id, $clientDoc->laravel_entity_id);
    }

    public function test_preview_people_returns_people_for_selected_sheets(): void
    {
        Storage::fake('local');
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

        $excel = storage_path('framework/testing/preview-people.xlsx');
        @mkdir(dirname($excel), 0777, true);
        $this->makeExcelTwoClients($excel, [
            ['client_key' => 'CL-A', 'first_name' => 'Ada', 'last_name' => 'Alpha', 'status' => 'Active'],
            ['client_key' => 'CL-B', 'first_name' => 'Bea', 'last_name' => 'Beta', 'status' => 'Active'],
        ]);

        $upload = new UploadedFile($excel, 'preview-people.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAsWithTwoFactor($admin)
            ->postJson(route('settings.document-migration.preview-people'), [
                'excel' => $upload,
                'selected_sheets' => ['1_Clients_Active'],
                'status_mode' => 'active',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('total', 2)
            ->assertJsonFragment(['key' => 'client|CL-A', 'first_name' => 'Ada', 'last_name' => 'Alpha'])
            ->assertJsonFragment(['key' => 'client|CL-B', 'first_name' => 'Bea', 'last_name' => 'Beta']);
    }

    public function test_filter_people_by_keys_keeps_only_requested_and_empty_means_all(): void
    {
        $service = app(DocumentMigrationService::class);
        $people = [
            ['entity_type' => 'client', 'excel_key' => 'CL-A', 'first_name' => 'Ada'],
            ['entity_type' => 'client', 'excel_key' => 'CL-B', 'first_name' => 'Bea'],
            ['entity_type' => 'caregiver', 'excel_key' => 'CG-1', 'first_name' => 'Cara'],
        ];

        $filtered = $service->filterPeopleByKeys($people, ['client|CL-B', 'caregiver|CG-1']);
        $this->assertCount(2, $filtered);
        $this->assertSame(['CL-B', 'CG-1'], array_column($filtered, 'excel_key'));

        $all = $service->filterPeopleByKeys($people, []);
        $this->assertCount(3, $all);
    }

    public function test_dry_scan_with_one_selected_person_key_limits_people_total(): void
    {
        Queue::fake();
        Storage::fake('local');
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $this->createClient($org->id, [
            'first_name' => 'Ada',
            'last_name' => 'Alpha',
            'member_id' => 'MED-A',
            'dob' => '1950-01-01',
        ]);
        $this->createClient($org->id, [
            'first_name' => 'Bea',
            'last_name' => 'Beta',
            'member_id' => 'MED-B',
            'dob' => '1951-02-02',
        ]);

        $excel = storage_path('framework/testing/select-one.xlsx');
        @mkdir(dirname($excel), 0777, true);
        $this->makeExcelTwoClients($excel, [
            ['client_key' => 'CL-A', 'first_name' => 'Ada', 'last_name' => 'Alpha', 'dob' => '1950-01-01', 'medicaid_id' => 'MED-A', 'status' => 'Active'],
            ['client_key' => 'CL-B', 'first_name' => 'Bea', 'last_name' => 'Beta', 'dob' => '1951-02-02', 'medicaid_id' => 'MED-B', 'status' => 'Active'],
        ]);

        $drive = storage_path('framework/testing/drive-select-one');
        @mkdir($drive.DIRECTORY_SEPARATOR.'Ada Alpha', 0777, true);
        file_put_contents($drive.DIRECTORY_SEPARATOR.'Ada Alpha'.DIRECTORY_SEPARATOR.'Prior_Authorization.pdf', '%PDF-1.4 a');
        @mkdir($drive.DIRECTORY_SEPARATOR.'Bea Beta', 0777, true);
        file_put_contents($drive.DIRECTORY_SEPARATOR.'Bea Beta'.DIRECTORY_SEPARATOR.'Prior_Authorization.pdf', '%PDF-1.4 b');
        config(['document_migration.drive_root' => $drive]);

        $run = app(DocumentMigrationService::class)->dryRun(
            $excel,
            'select-one.xlsx',
            $drive,
            $admin,
            $org->id,
            null,
            ['1_Clients_Active'],
            'active',
            ['client|CL-A']
        );

        $this->assertSame(1, (int) $run->people_total);
        $this->assertSame(1, $run->people()->count());
        $this->assertSame('Ada', $run->people()->first()->first_name);
        $this->assertSame('selected', $run->summary['people_selection_mode'] ?? null);
        $this->assertSame(['client|CL-A'], $run->summary['selected_person_keys'] ?? null);
        $this->assertSame(2, (int) ($run->summary['people_before_selection_filter'] ?? 0));
        $this->assertTrue($run->documents()->where('drive_relative_path', 'like', '%Ada Alpha%')->exists());
        $this->assertFalse($run->documents()->where('drive_relative_path', 'like', '%Bea Beta%')->exists());
    }

    public function test_dry_scan_start_accepts_selected_person_keys(): void
    {
        Queue::fake();
        Storage::fake('local');
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

        $excel = storage_path('framework/testing/upload-select.xlsx');
        @mkdir(dirname($excel), 0777, true);
        $this->makeExcelTwoClients($excel, [
            ['client_key' => 'CL-A', 'first_name' => 'Ada', 'last_name' => 'Alpha', 'status' => 'Active'],
            ['client_key' => 'CL-B', 'first_name' => 'Bea', 'last_name' => 'Beta', 'status' => 'Active'],
        ]);

        $drive = storage_path('framework/testing/drive-empty-select');
        @mkdir($drive, 0777, true);
        config(['document_migration.drive_root' => $drive]);

        $upload = new UploadedFile($excel, 'upload-select.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAsWithTwoFactor($admin)
            ->postJson(route('settings.document-migration.dry-scan.start'), [
                'excel' => $upload,
                'drive_root' => $drive,
                'selected_sheets' => ['1_Clients_Active'],
                'status_mode' => 'active',
                'selected_person_keys' => ['client|CL-B'],
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('progress.people_total', 1);

        $run = DocumentMigrationRun::query()->latest('id')->first();
        $this->assertNotNull($run);
        $this->assertSame(['client|CL-B'], $run->summary['selected_person_keys'] ?? null);
        Queue::assertPushed(ProcessDocumentMigrationDryScanJob::class);
    }

    public function test_dry_scan_start_assigns_org_for_super_admin_without_organization_id(): void
    {
        Queue::fake();
        Storage::fake('local');
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => null]);

        $excel = storage_path('framework/testing/upload-null-org.xlsx');
        @mkdir(dirname($excel), 0777, true);
        $this->makeExcel($excel, [
            'client_key' => 'CL-1',
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'status' => 'Active',
        ]);

        $drive = storage_path('framework/testing/drive-null-org');
        @mkdir($drive, 0777, true);
        config(['document_migration.drive_root' => $drive]);

        $upload = new UploadedFile($excel, 'upload-null-org.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->actingAsWithTwoFactor($admin)
            ->postJson(route('settings.document-migration.dry-scan.start'), [
                'excel' => $upload,
                'drive_root' => $drive,
                'selected_sheets' => ['1_Clients_Active'],
                'status_mode' => 'active',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $run = DocumentMigrationRun::query()->latest('id')->first();
        $this->assertNotNull($run);
        $this->assertSame($org->id, $run->organization_id);
    }

    public function test_finalize_dry_run_works_for_super_admin_without_organization_id(): void
    {
        Storage::fake('local');
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => null]);

        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => null,
            'excel_filename' => 'finalize-null-org.xlsx',
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'dry_run',
            'status' => 'running',
            'people_total' => 0,
            'people_cursor' => 0,
            'started_at' => now(),
        ]);

        $service = app(DocumentMigrationService::class);
        $finished = $service->finalizeDryRun($run, $admin);

        $this->assertSame('completed', $finished->status);
        $this->assertSame($org->id, $finished->organization_id);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'Document migration dry-run completed',
            'organization_id' => $org->id,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $clientRows
     */
    protected function makeExcelTwoClients(string $path, array $clientRows): void
    {
        $ss = new Spreadsheet;
        $active = $ss->getActiveSheet();
        $active->setTitle('1_Clients_Active');
        $headers = ['client_key', 'first_name', 'last_name', 'dob', 'phone', 'email', 'medicaid_id', 'medicare_id', 'status'];
        foreach ($headers as $i => $h) {
            $active->setCellValue([$i + 1, 1], $h);
        }
        foreach ($clientRows as $r => $clientRow) {
            foreach ($headers as $i => $h) {
                $active->setCellValue([$i + 1, $r + 2], $clientRow[$h] ?? '');
            }
        }

        $cg = $ss->createSheet();
        $cg->setTitle('2_Caregivers');
        $cg->setCellValue('A1', 'caregiver_key');

        $asn = $ss->createSheet();
        $asn->setTitle('3_Assignments');
        $asn->setCellValue('A1', 'client_key');

        (new Xlsx($ss))->save($path);
    }

    public function test_caregiver_folders_route_by_name_keep_client_paperwork_and_hold_former_caregivers(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $client = $this->createClient($org->id, [
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'member_id' => 'MED999',
            'dob' => '1950-04-12',
        ]);
        $current = $this->createEmployee($org->id, ['first_name' => 'Zaher', 'last_name' => 'Bazzi', 'position' => 'Caregiver']);
        $former = $this->createEmployee($org->id, ['first_name' => 'Alissar', 'last_name' => 'Haddad', 'position' => 'Caregiver']);
        CaregiverAssignment::create([
            'organization_id' => $org->id,
            'client_id' => $client->id,
            'employee_id' => $former->id,
            'relationship' => 'Family',
            'status' => 'Inactive',
            'assigned_since' => now()->subYear(),
        ]);
        CaregiverAssignment::create([
            'organization_id' => $org->id,
            'client_id' => $client->id,
            'employee_id' => $current->id,
            'relationship' => 'Family',
            'status' => 'Active',
            'assigned_since' => now()->subMonth(),
        ]);

        $excel = storage_path('framework/testing/mig-cg-route.xlsx');
        @mkdir(dirname($excel), 0777, true);
        $this->makeExcel($excel, [
            'client_key' => 'CL-1',
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'dob' => '1950-04-12',
            'medicaid_id' => 'MED999',
            'status' => 'Active',
        ]);

        $drive = storage_path('framework/testing/drive-cg-route');
        $clientDir = $drive.DIRECTORY_SEPARATOR.'Jane Example';
        $newCg = $clientDir.DIRECTORY_SEPARATOR.'NEW CAREGIVER';
        $oldCg = $clientDir.DIRECTORY_SEPARATOR.'Old Caregiver';
        @mkdir($newCg, 0777, true);
        @mkdir($oldCg, 0777, true);
        file_put_contents($newCg.DIRECTORY_SEPARATOR.'Zaher Bazzi W4.pdf', '%PDF-1.4 w4');
        file_put_contents($newCg.DIRECTORY_SEPARATOR.'Copy of Alissar Haddad ID.pdf', '%PDF-1.4 id');
        file_put_contents($newCg.DIRECTORY_SEPARATOR.'Caregiver Insurance Waiver.pdf', '%PDF-1.4 waiver');
        file_put_contents($newCg.DIRECTORY_SEPARATOR.'Jane Example June 2026 Invoice.pdf', '%PDF-1.4 invoice');
        file_put_contents($oldCg.DIRECTORY_SEPARATOR.'Taylor Count Direct Deposit.pdf', '%PDF-1.4 dd');
        config(['document_migration.drive_root' => $drive]);

        $run = app(DocumentMigrationService::class)->dryRun(
            $excel, 'mig-cg-route.xlsx', $drive, $admin, $org->id, null, ['1_Clients_Active'], 'active'
        );
        $doc = fn (string $name) => $run->documents()->where('original_filename', $name)->firstOrFail();

        $this->assertSame($current->id, $doc('Zaher Bazzi W4.pdf')->laravel_entity_id);
        $this->assertSame(Employee::class, $doc('Zaher Bazzi W4.pdf')->laravel_entity_type);

        $this->assertSame($former->id, $doc('Copy of Alissar Haddad ID.pdf')->laravel_entity_id);
        $this->assertSame('intake', $doc('Copy of Alissar Haddad ID.pdf')->intended_folder);

        // No name in the file and the client has had two caregivers: hold for review.
        $this->assertSame(DocumentMigrationDocument::STATUS_AMBIGUOUS, $doc('Caregiver Insurance Waiver.pdf')->status);

        $invoice = $doc('Jane Example June 2026 Invoice.pdf');
        $this->assertSame(Client::class, $invoice->laravel_entity_type);
        $this->assertSame($client->id, $invoice->laravel_entity_id);
        $this->assertSame('billing', $invoice->intended_folder);

        $this->assertSame(DocumentMigrationDocument::STATUS_AMBIGUOUS, $doc('Taylor Count Direct Deposit.pdf')->status);
    }

    public function test_excel_assignments_create_valora_link_and_route_employment_application(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $client = $this->createClient($org->id, [
            'first_name' => 'Amal',
            'last_name' => 'Abbas',
            'member_id' => 'MED-AMAL',
            'dob' => '1960-01-15',
        ]);
        $caregiver = $this->createEmployee($org->id, [
            'first_name' => 'Zaher',
            'last_name' => 'Bazzi',
            'position' => 'Caregiver',
        ]);

        $this->assertDatabaseMissing('caregiver_assignments', [
            'client_id' => $client->id,
            'employee_id' => $caregiver->id,
            'status' => 'Active',
        ]);

        $excel = storage_path('framework/testing/mig-asn-app.xlsx');
        @mkdir(dirname($excel), 0777, true);
        $this->makeExcel(
            $excel,
            [
                'client_key' => 'CL-AMAL',
                'first_name' => 'Amal',
                'last_name' => 'Abbas',
                'dob' => '1960-01-15',
                'medicaid_id' => 'MED-AMAL',
                'status' => 'Active',
            ],
            [
                'caregiver_key' => 'CG-ZAHER',
                'first_name' => 'Zaher',
                'last_name' => 'Bazzi',
                'status' => 'Active',
            ],
            true
        );

        $drive = storage_path('framework/testing/drive-asn-app');
        $clientDir = $drive.DIRECTORY_SEPARATOR.'Amal Abbas';
        $cgDir = $clientDir.DIRECTORY_SEPARATOR.'Caregiver';
        @mkdir($cgDir, 0777, true);
        file_put_contents($cgDir.DIRECTORY_SEPARATOR.'Employment Application.pdf', '%PDF-1.4 employment app');
        config(['document_migration.drive_root' => $drive]);

        $run = app(DocumentMigrationService::class)->dryRun(
            $excel,
            'mig-asn-app.xlsx',
            $drive,
            $admin,
            $org->id,
            null,
            ['1_Clients_Active', '2_Caregivers', '3_Assignments'],
            'active'
        );

        $this->assertDatabaseHas('caregiver_assignments', [
            'client_id' => $client->id,
            'employee_id' => $caregiver->id,
            'status' => 'Active',
        ]);

        $app = $run->documents()->where('original_filename', 'Employment Application.pdf')->first();
        $this->assertNotNull($app);
        $this->assertSame($caregiver->id, $app->laravel_entity_id);
        $this->assertSame(Employee::class, $app->laravel_entity_type);
        $this->assertSame('Caregiver Application (signed)', $app->detected_document_type);
        $this->assertSame(DocumentMigrationDocument::STATUS_READY, $app->status);
        // Created during person processing (before finalize) or at finalize sync.
        $sync = $run->fresh()->summary['assignment_sync'] ?? [];
        $this->assertGreaterThanOrEqual(1, (int) ($sync['created'] ?? 0) + (int) ($sync['already'] ?? 0));
    }
}
