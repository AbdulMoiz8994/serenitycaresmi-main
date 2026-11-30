<?php

namespace Tests\Unit;

use App\Models\Client;
use App\Models\DocumentMigrationPerson;
use App\Models\DocumentMigrationRun;
use App\Models\User;
use App\Services\DocumentMigration\ChartFieldApplyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChartFieldApplyServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_apply_fills_empty_fields_and_leaves_conflicts(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $client = $this->createClient($org->id, [
            'phone' => null,
            'city' => 'Detroit',
            'member_id' => 'KEEP',
        ]);

        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 't.xlsx',
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'dry_run',
            'status' => 'completed',
        ]);

        $person = DocumentMigrationPerson::create([
            'migration_run_id' => $run->id,
            'entity_type' => 'client',
            'excel_key' => 'CL-1',
            'first_name' => $client->first_name,
            'last_name' => $client->last_name,
            'normalized_name' => strtolower($client->first_name.' '.$client->last_name),
            'laravel_entity_type' => Client::class,
            'laravel_entity_id' => $client->id,
            'laravel_match_confidence' => 'high',
            'field_extract_status' => 'proposed',
            'field_fills' => [[
                'key' => 'phone',
                'path' => 'client.phone',
                'proposed' => '3135559999',
                'current' => null,
                'document_type' => 'Client Application (signed)',
            ]],
            'field_conflicts' => [[
                'key' => 'member_id',
                'path' => 'client.member_id',
                'proposed' => 'NEW',
                'current' => 'KEEP',
                'document_type' => 'Client Application (signed)',
            ]],
        ]);

        $result = app(ChartFieldApplyService::class)->applyForPerson($person, $admin);

        $this->assertSame(1, $result['applied']);
        $this->assertSame('3135559999', $client->fresh()->phone);
        $this->assertSame('KEEP', $client->fresh()->member_id);
        $this->assertSame('partial', $person->fresh()->field_extract_status);
        $this->assertCount(1, $person->fresh()->field_conflicts);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $admin->id,
            'action' => 'Chart fields filled from Drive migration',
        ]);
    }

    public function test_conflict_use_pdf_overwrites(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $client = $this->createClient($org->id, [
            'member_id' => 'KEEP',
        ]);

        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 't.xlsx',
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'dry_run',
            'status' => 'completed',
        ]);

        $person = DocumentMigrationPerson::create([
            'migration_run_id' => $run->id,
            'entity_type' => 'client',
            'excel_key' => 'CL-1',
            'first_name' => $client->first_name,
            'last_name' => $client->last_name,
            'laravel_entity_type' => Client::class,
            'laravel_entity_id' => $client->id,
            'laravel_match_confidence' => 'high',
            'field_extract_status' => 'proposed',
            'field_fills' => [],
            'field_conflicts' => [[
                'key' => 'member_id',
                'path' => 'client.member_id',
                'proposed' => 'FROM_PDF',
                'current' => 'KEEP',
            ]],
        ]);

        app(ChartFieldApplyService::class)->applyForPerson($person, $admin, null, ['client.member_id']);

        $this->assertSame('FROM_PDF', $client->fresh()->member_id);
        $this->assertSame('applied', $person->fresh()->field_extract_status);
    }
}
