<?php

namespace Tests\Feature;

use App\Jobs\ProcessDocumentMigrationDryScanJob;
use App\Jobs\ProcessDocumentMigrationFieldExtractJob;
use App\Models\CareDetail;
use App\Models\CaregiverAssignment;
use App\Models\Client;
use App\Models\Contact;
use App\Models\DocumentMigrationPerson;
use App\Models\DocumentMigrationRun;
use App\Models\Employee;
use App\Models\User;
use App\Services\Ai\ClaudeService;
use App\Services\Ai\OpenAiService;
use App\Services\DocumentMigration\ChartFieldApplyService;
use App\Services\DocumentMigration\DriveDocumentFieldExtractor;
use App\Services\DocumentMigration\DriveFieldExtractOrchestrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\MaxAttemptsExceededException;
use Tests\TestCase;

class DocumentMigrationChartFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mock(OpenAiService::class, function ($mock) {
            $mock->shouldReceive('isConfigured')->andReturn(false);
            $mock->shouldReceive('isQuotaExhausted')->andReturn(false);
            $mock->shouldReceive('lastError')->andReturn(null);
        });
        $this->mock(ClaudeService::class, function ($mock) {
            $mock->shouldReceive('isConfigured')->andReturn(false);
        });
    }

    public function test_client_application_fills_empty_fields_and_keeps_conflicts(): void
    {
        [$admin, $client, $person] = $this->matchedClient(['city' => 'Lansing', 'medical_conditions' => null]);
        $this->process($person, 'Jane Example Client Application.pdf', 'client-application.txt');

        $fills = collect($person->fresh()->field_fills);
        $this->assertTrue($fills->contains(fn ($row) => ($row['path'] ?? '') === 'client.phone'));
        $this->assertTrue(collect($person->field_conflicts)->contains(fn ($row) => ($row['path'] ?? '') === 'client.city'));

        app(ChartFieldApplyService::class)->applyForPerson($person->fresh(), $admin);

        $client->refresh();
        $this->assertSame('3135550148', $client->phone);
        $this->assertSame('Lansing', $client->city);
        $this->assertSame('Wayne', $client->county);
        $this->assertSame('Female', $client->gender);
        $this->assertSame('9000000001', $client->member_id);
        $this->assertSame('1EG4TE5MK72', $client->medicare_id);
        $this->assertSame('Osteoarthritis', $client->medical_conditions);
        $this->assertSame('Doctor referral', $client->referral_source);
        $this->assertSame('Ada Quinn', $client->referred_by);

        $client->load('contacts');
        $pcp = $client->contacts->first(fn ($c) => $c->type === Contact::TYPE_PCP);
        $this->assertNotNull($pcp);
        $this->assertSame('Ada Quinn', $pcp->name);
        $this->assertSame('3135550177', $pcp->phone);
        $this->assertStringNotContainsString('PCP:', (string) $client->medical_conditions);

        $emergency = $client->contacts->first(fn ($c) => str_contains(strtolower((string) ($c->pivot->role ?? '')), 'emergency'));
        $this->assertNotNull($emergency);
        $this->assertSame('Sam Example', $emergency->name);

        $provenance = $person->fresh()->field_provenance;
        $this->assertNotEmpty($provenance);
        $this->assertSame('auto', $provenance[0]['mode']);
        $this->assertSame('regex', $provenance[0]['method']);
        $this->assertSame($person->migration_run_id, $provenance[0]['migration_run_id']);
    }

    public function test_time_and_task_creates_care_detail_and_does_not_touch_medical_conditions(): void
    {
        [$admin, $client, $person] = $this->matchedClient([
            'medical_conditions' => 'Existing hypertension',
        ]);
        $this->process($person, 'Jane Example Time and Task Sheet.pdf', 'time-and-task.txt');
        app(ChartFieldApplyService::class)->applyForPerson($person->fresh(), $admin);

        $client->refresh();
        $this->assertSame('Existing hypertension', $client->medical_conditions);
        $this->assertNull($client->hra_date_received);

        $detail = CareDetail::query()->where('client_id', $client->id)->first();
        $this->assertNotNull($detail);
        $this->assertSame('DHS', $detail->program);
        $this->assertEquals(12.0, (float) $detail->monthly_hours);
        $this->assertSame('2026-03-01', $detail->start_date->toDateString());
        $this->assertNull($detail->billing_code);
        $this->assertNotEmpty($detail->task_schedule);
        $this->assertSame(1, CareDetail::query()->where('client_id', $client->id)->count());

        $this->process($person->fresh(), 'Jane Example Time and Task Sheet.pdf', 'time-and-task.txt');
        app(ChartFieldApplyService::class)->applyForPerson($person->fresh(), $admin);
        $this->assertSame(1, CareDetail::query()->where('client_id', $client->id)->count());
        $this->assertSame('Existing hypertension', $client->fresh()->medical_conditions);
    }

    public function test_mich_authorization_uses_program_record(): void
    {
        [$admin, $client, $person] = $this->matchedClient(['medical_conditions' => 'Existing hypertension']);
        $this->process($person, 'Jane Example Prior Authorization.pdf', 'mich-authorization.txt');
        app(ChartFieldApplyService::class)->applyForPerson($person->fresh(), $admin);

        $detail = CareDetail::query()->where('client_id', $client->id)->first();
        $this->assertNotNull($detail);
        $this->assertSame('MICH', $detail->program);
        $this->assertSame('T1019', $detail->billing_code);
        $this->assertSame('DY251216154146', $detail->authorization_number);
        $this->assertSame('2026-04-01', $detail->start_date->toDateString());
        $this->assertSame('2026-09-30', $detail->end_date->toDateString());
        $this->assertSame('Existing hypertension', $client->fresh()->medical_conditions);
    }

    public function test_caregiver_application_populates_profile_and_home_phone(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $employee = $this->createEmployee($org->id, [
            'first_name' => 'Pat',
            'last_name' => 'Helper',
            'phone' => null,
            'county' => null,
            'email' => null,
        ]);
        $person = $this->person($admin, $employee, 'caregiver', $org->id);
        $this->process($person, 'Pat Helper Caregiver Application Form.pdf', 'caregiver-application.txt', 'caregiver');
        app(ChartFieldApplyService::class)->applyForPerson($person->fresh(), $admin);

        $employee->refresh();
        $this->assertSame('2485550191', $employee->phone);
        $this->assertSame('Oakland', $employee->county);
        $this->assertSame('Female', $employee->gender);
        $this->assertSame('pat.helper@example.com', $employee->email);
        $this->assertSame('2485550101', $employee->application_details['home_phone'] ?? null);
    }

    public function test_live_in_updates_the_single_assignment_and_does_not_guess_from_the_title(): void
    {
        [$admin, $client, $person] = $this->matchedClient();
        $employee = $this->createEmployee($client->organization_id, [
            'first_name' => 'Pat',
            'last_name' => 'Helper',
        ]);
        $assignment = CaregiverAssignment::create([
            'organization_id' => $client->organization_id,
            'client_id' => $client->id,
            'employee_id' => $employee->id,
            'status' => 'Active',
            'live_in' => false,
            'assigned_since' => '2026-01-01',
        ]);

        $titleOnly = app(DriveDocumentFieldExtractor::class)->extract(
            $this->copyFixture('live-in-title-only.txt', 'title-only.pdf'),
            'Live-In Attestation'
        );
        $this->assertArrayNotHasKey('lives_with_caregiver', $titleOnly['fields']);

        $this->process($person, 'Jane Example Live in Caregiver Attestation Form.pdf', 'live-in-yes.txt');
        app(ChartFieldApplyService::class)->applyForPerson($person->fresh(), $admin);

        // The column defaults to false, which is an existing value, so Yes is a conflict
        // until staff choose the PDF. Relationship is empty and can fill immediately.
        $this->assertFalse((bool) $client->fresh()->lives_with_caregiver);
        $this->assertFalse((bool) $assignment->fresh()->live_in);
        $this->assertTrue(collect($person->fresh()->field_conflicts)->contains(
            fn ($row) => ($row['path'] ?? '') === 'client.lives_with_caregiver'
        ));

        app(ChartFieldApplyService::class)->applyForPerson(
            $person->fresh(),
            $admin,
            null,
            ['client.lives_with_caregiver']
        );

        $this->assertTrue((bool) $client->fresh()->lives_with_caregiver);
        $this->assertTrue((bool) $assignment->fresh()->live_in);
        $this->assertSame('Spouse', $assignment->fresh()->relationship);
    }

    public function test_caregiver_form_is_not_applied_to_the_client(): void
    {
        [$admin, $client, $person] = $this->matchedClient(['phone' => null]);
        $this->process($person, 'Caregiver Application Form.pdf', 'caregiver-application.txt');

        $this->assertSame([], $person->fresh()->field_fills ?? []);
        app(ChartFieldApplyService::class)->applyForPerson($person->fresh(), $admin);
        $this->assertNull($client->fresh()->phone);
    }

    public function test_county_is_not_inferred_from_city_or_zip(): void
    {
        $path = $this->copyFixture('no-county.txt', 'no-county.pdf');
        $result = app(DriveDocumentFieldExtractor::class)->extract($path, 'Client Application (signed)');

        $this->assertArrayNotHasKey('county', $result['fields']);
        $this->assertSame('Detroit', $result['fields']['city'] ?? null);
    }

    public function test_unreadable_pdf_is_review_not_success(): void
    {
        [$admin, $client, $person] = $this->matchedClient();
        unset($admin, $client);
        $root = $this->driveRoot();
        file_put_contents($root.DIRECTORY_SEPARATOR.'Jane Example Client Application.pdf', "%PDF-1.4\n");

        app(DriveFieldExtractOrchestrator::class)->process(
            $person,
            $this->match($person),
            [[
                'drive_relative_path' => 'Jane Example Client Application.pdf',
                'original_filename' => 'Jane Example Client Application.pdf',
                'file_size' => 40,
            ]],
            $root,
            'client'
        );

        $person->refresh();
        $this->assertSame('needs_ai', $person->field_extract_status);
        $this->assertTrue($person->needs_review);
        $this->assertStringContainsString('unreadable_document', (string) $person->review_reason);
        $this->assertSame([], $person->field_fills ?? []);
    }

    public function test_ambiguous_identity_does_not_apply_fields(): void
    {
        [$admin, $client, $person] = $this->matchedClient(['phone' => null]);
        $person->forceFill(['laravel_match_confidence' => 'ambiguous'])->save();
        $this->process($person, 'Jane Example Client Application.pdf', 'client-application.txt');

        $this->assertSame('none', $person->fresh()->field_extract_status);
        $this->assertSame([], $person->fresh()->field_fills ?? []);
        $this->assertNull($client->fresh()->phone);
        unset($admin);
    }

    public function test_low_confidence_ai_is_held_for_review(): void
    {
        [$admin, $client, $person] = $this->matchedClient(['phone' => null]);
        $root = $this->driveRoot();
        $name = 'Jane Example Client Application.pdf';
        file_put_contents($root.DIRECTORY_SEPARATOR.$name, 'placeholder');

        $extractor = \Mockery::mock(DriveDocumentFieldExtractor::class);
        $extractor->shouldReceive('aiConfigured')->andReturn(true);
        $extractor->shouldReceive('extract')->andReturn([
            'fields' => ['phone' => '3135550148'],
            'confidence' => ['phone' => 0.4],
            'method' => 'openai_text',
            'document_type' => 'Client Application (signed)',
        ]);
        $this->app->instance(DriveDocumentFieldExtractor::class, $extractor);

        app(DriveFieldExtractOrchestrator::class)->process(
            $person,
            $this->match($person),
            [[
                'drive_relative_path' => $name,
                'original_filename' => $name,
                'file_size' => 20,
            ]],
            $root,
            'client'
        );

        $person->refresh();
        $this->assertSame([], $person->field_fills ?? []);
        $this->assertTrue(collect($person->field_conflicts)->contains(fn ($row) => ($row['reason'] ?? '') === 'low_confidence'));
        $this->assertTrue($person->needs_review);
        $this->assertStringContainsString('low_confidence', (string) $person->review_reason);

        app(ChartFieldApplyService::class)->applyForPerson($person, $admin);
        $this->assertNull($client->fresh()->phone);
        unset($admin);
    }

    public function test_invalid_destination_is_not_saved(): void
    {
        [$admin, $client, $person] = $this->matchedClient(['phone' => null]);
        $person->forceFill([
            'field_extract_status' => 'proposed',
            'field_fills' => [[
                'key' => 'phone',
                'path' => 'client.not_a_column',
                'proposed' => '3135550148',
                'current' => null,
                'document_type' => 'Client Application (signed)',
                'method' => 'regex',
            ]],
        ])->save();

        $result = app(ChartFieldApplyService::class)->applyForPerson($person->fresh(), $admin);
        $this->assertSame(0, $result['applied']);
        $this->assertSame(1, $result['skipped']);
        $this->assertNull($client->fresh()->phone);
    }

    public function test_missing_documents_leave_the_chart_untouched(): void
    {
        [$admin, $client, $person] = $this->matchedClient(['phone' => '3135550000']);
        app(DriveFieldExtractOrchestrator::class)->process($person, $this->match($person), [], $this->driveRoot(), 'client');

        $this->assertSame('none', $person->fresh()->field_extract_status);
        $this->assertSame('3135550000', $client->fresh()->phone);
        unset($admin);
    }

    public function test_deprecated_dry_scan_routes_are_blocked_outside_local(): void
    {
        app()->detectEnvironment(fn () => 'production');
        config([
            'document_migration.allow_non_local' => false,
            'document_migration.allowed_environments' => ['local', 'testing'],
        ]);

        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'x.xlsx',
            'drive_root' => $this->driveRoot(),
            'mode' => 'dry_run',
            'status' => 'running',
        ]);

        $this->actingAsWithTwoFactor($admin)
            ->postJson(route('settings.document-migration.dry-scan.drive', $run))
            ->assertStatus(403);

        $this->actingAsWithTwoFactor($admin)
            ->postJson(route('settings.document-migration.dry-scan.batch', $run))
            ->assertStatus(403);

        $this->actingAsWithTwoFactor($admin)
            ->postJson(route('settings.document-migration.dry-scan.finalize', $run))
            ->assertStatus(403);
    }

    public function test_queue_failure_marks_the_run_failed_without_deleting_it(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'x.xlsx',
            'drive_root' => $this->driveRoot(),
            'mode' => 'dry_run',
            'status' => 'running',
        ]);

        $job = new ProcessDocumentMigrationDryScanJob($run->id, $admin->id);
        $job->failed(new \RuntimeException('queue worker stopped'));

        $run->refresh();
        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('queue worker stopped', (string) $run->error_message);
        $this->assertNotNull(DocumentMigrationRun::query()->find($run->id));
    }

    public function test_field_extract_ignores_max_attempts_race_and_keeps_completed_result(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'x.xlsx',
            'drive_root' => $this->driveRoot(),
            'mode' => 'import',
            'status' => 'running',
            'progress_stage' => 'field_extract',
            'summary' => [
                'field_extract' => ['status' => 'queued'],
            ],
        ]);

        $job = new ProcessDocumentMigrationFieldExtractJob($run->id, $admin->id);
        $job->failed(MaxAttemptsExceededException::forJob(
            new class
            {
                public function resolveName(): string
                {
                    return ProcessDocumentMigrationFieldExtractJob::class;
                }
            }
        ));

        $run->refresh();
        $this->assertSame('running', $run->status);
        $this->assertSame('queued', $run->summary['field_extract']['status'] ?? null);

        $service = app(\App\Services\DocumentMigration\DocumentMigrationService::class);
        $service->markFieldExtractFinished($run->fresh(), 'Import complete · form fill: 1 filled, 1 people scanned', [
            'status' => 'completed',
            'applied' => 1,
            'people' => 1,
        ]);

        $run->refresh();
        $this->assertSame('completed', $run->status);
        $this->assertSame('completed', $run->summary['field_extract']['status'] ?? null);

        // A late failure callback must not wipe a successful fill.
        $job->failed(new \RuntimeException('late failure'));
        $run->refresh();
        $this->assertSame('completed', $run->summary['field_extract']['status'] ?? null);
        $this->assertSame(1, $run->summary['field_extract']['applied'] ?? null);
    }

    public function test_field_extract_is_split_into_person_chunks(): void
    {
        config(['document_migration.field_extract_chunk_size' => 2]);
        config(['document_migration.field_extract_in_tests' => true]);
        config(['queue.default' => 'sync']);

        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'x.xlsx',
            'drive_root' => $this->driveRoot(),
            'mode' => 'import',
            'status' => 'completed',
        ]);

        foreach (['Ada', 'Ben', 'Cara', 'Drew', 'Eve'] as $first) {
            $client = $this->createClient($org->id, [
                'first_name' => $first,
                'last_name' => 'Example',
                'dob' => '1960-01-01',
            ]);
            DocumentMigrationPerson::create([
                'migration_run_id' => $run->id,
                'entity_type' => 'client',
                'excel_key' => 'excel:'.$first,
                'first_name' => $first,
                'last_name' => 'Example',
                'normalized_name' => mb_strtolower($first.' example'),
                'laravel_entity_type' => Client::class,
                'laravel_entity_id' => $client->id,
                'laravel_match_method' => 'name_dob',
                'laravel_match_confidence' => 'exact',
                'person_status' => 'matched',
                'drive_docs_count' => 0,
                'existing_docs_count' => 0,
                'missing_docs_count' => 0,
                'field_extract_status' => 'none',
            ]);
        }

        $service = app(\App\Services\DocumentMigration\DocumentMigrationService::class);
        $chunks = $service->queueFieldExtractChunks($run->fresh(), $admin, null, true);

        $this->assertSame(3, $chunks); // 5 people / chunk size 2 → 3 chunks

        // Sync queue already ran the chunk jobs during dispatch.
        $run->refresh();
        $fe = $run->summary['field_extract'] ?? [];
        $this->assertSame('completed', $fe['status'] ?? null);
        $this->assertSame(0, (int) ($fe['chunks_pending'] ?? -1));
        $this->assertSame(3, (int) ($fe['chunks_total'] ?? 0));
        $this->assertSame(5, (int) ($fe['people'] ?? 0));
        $this->assertSame('completed', $run->status);
    }

    public function test_dry_scan_ignores_max_attempts_race(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'x.xlsx',
            'drive_root' => $this->driveRoot(),
            'mode' => 'dry_run',
            'status' => 'running',
        ]);

        $job = new ProcessDocumentMigrationDryScanJob($run->id, $admin->id);
        $job->failed(MaxAttemptsExceededException::forJob(
            new class
            {
                public function resolveName(): string
                {
                    return ProcessDocumentMigrationDryScanJob::class;
                }
            }
        ));

        $run->refresh();
        $this->assertSame('running', $run->status);
        $this->assertNull($run->error_message);
    }

    /**
     * @param  array<string, mixed>  $clientAttributes
     * @return array{0: User, 1: Client, 2: DocumentMigrationPerson}
     */
    protected function matchedClient(array $clientAttributes = []): array
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $client = $this->createClient($org->id, array_merge([
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'dob' => '1950-04-12',
            'phone' => null,
            'city' => null,
            'county' => null,
            'gender' => null,
            'member_id' => null,
            'email' => null,
        ], $clientAttributes));

        return [$admin, $client, $this->person($admin, $client, 'client', $org->id)];
    }

    protected function person(User $admin, Client|Employee $entity, string $entityType, int $organizationId): DocumentMigrationPerson
    {
        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $organizationId,
            'excel_filename' => 'fixture.xlsx',
            'drive_root' => $this->driveRoot(),
            'mode' => 'dry_run',
            'status' => 'completed',
        ]);

        return DocumentMigrationPerson::create([
            'migration_run_id' => $run->id,
            'entity_type' => $entityType,
            'excel_key' => 'FX-1',
            'first_name' => $entity->first_name,
            'last_name' => $entity->last_name,
            'normalized_name' => strtolower($entity->first_name.' '.$entity->last_name),
            'laravel_entity_type' => $entity::class,
            'laravel_entity_id' => $entity->id,
            'laravel_match_method' => 'test',
            'laravel_match_confidence' => 'high',
            'person_status' => 'matched',
            'field_extract_status' => 'none',
        ]);
    }

    protected function process(DocumentMigrationPerson $person, string $filename, string $fixture, string $classifyAs = 'client'): void
    {
        $relative = $this->placeFixture($filename, $fixture);
        app(DriveFieldExtractOrchestrator::class)->process(
            $person,
            $this->match($person),
            [[
                'drive_relative_path' => $relative,
                'original_filename' => $filename,
                'file_size' => 500,
            ]],
            $this->driveRoot(),
            $classifyAs
        );
    }

    /**
     * @return array{entity_type: string, entity_id: int, method: string, confidence: string, reason: null}
     */
    protected function match(DocumentMigrationPerson $person): array
    {
        return [
            'entity_type' => (string) $person->laravel_entity_type,
            'entity_id' => (int) $person->laravel_entity_id,
            'method' => 'test',
            'confidence' => (string) $person->laravel_match_confidence,
            'reason' => null,
        ];
    }

    protected function placeFixture(string $filename, string $fixture): string
    {
        $root = $this->driveRoot();
        if (! is_dir($root)) {
            mkdir($root, 0777, true);
        }
        $body = (string) file_get_contents(base_path('tests/Fixtures/document-migration/'.$fixture));
        file_put_contents($root.DIRECTORY_SEPARATOR.$filename, $body);

        return $filename;
    }

    protected function copyFixture(string $fixture, string $filename): string
    {
        $this->placeFixture($filename, $fixture);

        return $this->driveRoot().DIRECTORY_SEPARATOR.$filename;
    }

    protected function driveRoot(): string
    {
        return storage_path('framework/testing/doc-mig-fixtures');
    }
}
