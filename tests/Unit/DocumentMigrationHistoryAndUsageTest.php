<?php

namespace Tests\Unit;

use App\Models\DocumentMigrationDocument;
use App\Models\DocumentMigrationPerson;
use App\Models\DocumentMigrationRun;
use App\Models\OpenAiUsageLog;
use App\Models\User;
use App\Services\Ai\OpenAiService;
use App\Services\Ai\OpenAiUsageReporter;
use App\Services\DocumentMigration\DocumentMigrationHistoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DocumentMigrationHistoryAndUsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_openai_usage_is_logged_on_success(): void
    {
        Cache::flush();
        config(['services.openai.key' => 'sk-test']);

        Http::fake([
            'api.openai.com/*' => Http::response([
                'choices' => [
                    ['message' => ['content' => '{"ok":true}']],
                ],
                'usage' => [
                    'prompt_tokens' => 100,
                    'completion_tokens' => 20,
                    'total_tokens' => 120,
                ],
            ], 200),
        ]);

        $service = app(OpenAiService::class);
        $service->setUsageContext([
            'source' => 'document_migration',
            'purpose' => 'field_extract',
            'migration_run_id' => 99,
        ]);

        $out = $service->json([
            ['role' => 'user', 'content' => 'hi'],
        ]);

        $this->assertSame(['ok' => true], $out);
        $this->assertDatabaseHas('openai_usage_logs', [
            'source' => 'document_migration',
            'purpose' => 'field_extract',
            'migration_run_id' => 99,
            'prompt_tokens' => 100,
            'completion_tokens' => 20,
            'total_tokens' => 120,
            'success' => 1,
        ]);

        $log = OpenAiUsageLog::query()->first();
        $this->assertNotNull($log);
        $this->assertGreaterThan(0, (float) $log->estimated_cost_usd);
    }

    public function test_usage_reporter_estimates_remaining_from_prepaid(): void
    {
        config([
            'services.openai.key' => 'sk-test',
            'services.openai.prepaid_balance_usd' => 10,
        ]);

        OpenAiUsageLog::query()->create([
            'source' => 'document_migration',
            'purpose' => 'field_extract',
            'model' => 'gpt-4o',
            'prompt_tokens' => 1_000_000,
            'completion_tokens' => 0,
            'total_tokens' => 1_000_000,
            'estimated_cost_usd' => 2.5,
            'success' => true,
        ]);

        $snap = app(OpenAiUsageReporter::class)->snapshot();

        $this->assertTrue($snap['configured']);
        $this->assertSame(2.5, $snap['estimated_spend_usd']);
        $this->assertSame(10.0, $snap['prepaid_balance_usd']);
        $this->assertSame(7.5, $snap['estimated_remaining_usd']);
        $this->assertTrue($snap['balance_is_estimate']);
    }

    public function test_history_includes_client_sync_and_settings_origins(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

        $settings = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'clients.xlsx',
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'dry_run',
            'status' => 'completed',
            'summary' => ['origin' => 'settings'],
            'people_total' => 2,
            'people_processed' => 2,
            'people_matched' => 2,
            'documents_imported' => 1,
        ]);

        $clientSync = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => null,
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'client_sync',
            'status' => 'failed',
            'summary' => ['origin' => 'client_sync', 'client_sync' => true],
            'people_total' => 1,
            'people_processed' => 1,
            'error_message' => 'boom',
        ]);

        DocumentMigrationPerson::create([
            'migration_run_id' => $settings->id,
            'entity_type' => 'client',
            'first_name' => 'Ada',
            'last_name' => 'Lovelace',
            'person_status' => 'matched',
            'laravel_entity_id' => 1,
            'laravel_match_confidence' => 'exact',
            'field_extract_status' => 'applied',
            'field_fills' => [['path' => 'first_name', 'value' => 'Ada']],
            'field_conflicts' => [],
            'field_extract_sources' => [
                ['method' => 'profile_photo', 'document_type' => 'ID', 'fields' => 1],
            ],
        ]);

        DocumentMigrationPerson::create([
            'migration_run_id' => $settings->id,
            'entity_type' => 'client',
            'first_name' => 'Bea',
            'last_name' => 'Beta',
            'person_status' => 'matched',
            'laravel_entity_id' => 2,
            'laravel_match_confidence' => 'exact',
            'field_extract_status' => 'partial',
            'field_fills' => [],
            'field_conflicts' => [['path' => 'ssn', 'proposed' => '1', 'current' => '2']],
            'field_extract_sources' => [
                ['method' => 'profile_photo_failed', 'document_type' => 'ID', 'fields' => 0],
            ],
        ]);

        DocumentMigrationDocument::create([
            'migration_run_id' => $settings->id,
            'entity_type' => 'client',
            'drive_relative_path' => 'Ada Lovelace/bad.pdf',
            'original_filename' => 'bad.pdf',
            'status' => DocumentMigrationDocument::STATUS_FAILED,
            'error_message' => 'corrupted file',
        ]);

        $history = app(DocumentMigrationHistoryService::class);
        $all = $history->recentRuns(10);
        $this->assertCount(2, $all);
        $this->assertTrue($all->contains(fn ($r) => $r['id'] === $settings->id && $r['origin'] === 'settings'));
        $this->assertTrue($all->contains(fn ($r) => $r['id'] === $clientSync->id && $r['origin'] === 'client_sync'));

        $onlyClients = $history->recentRuns(10, 'client_sync');
        $this->assertCount(1, $onlyClients);
        $this->assertSame($clientSync->id, $onlyClients->first()['id']);
        $this->assertTrue($onlyClients->first()['failed_run']);

        $outcomes = $history->outcomeBuckets($settings->fresh());
        $this->assertSame(1, $outcomes['correctly_filled']);
        $this->assertSame(1, $outcomes['incorrect_or_conflict']);
        $this->assertSame(1, $outcomes['photo_ok']);
        $this->assertSame(1, $outcomes['photo_failed']);
        $this->assertGreaterThanOrEqual(1, $outcomes['docs_failed_or_corrupted']);
    }

    public function test_estimate_cost_uses_model_rates(): void
    {
        $cost = OpenAiUsageReporter::estimateCostUsd('gpt-4o', 1_000_000, 1_000_000);
        $this->assertEqualsWithDelta(12.5, $cost, 0.01);
    }
}
