<?php

namespace Tests\Unit;

use App\Jobs\ProcessDocumentMigrationFieldExtractJob;
use App\Models\Client;
use App\Models\DocumentMigrationDocument;
use App\Models\DocumentMigrationPerson;
use App\Models\DocumentMigrationRun;
use App\Models\User;
use App\Services\Ai\OpenAiService;
use App\Services\DocumentMigration\DocumentMigrationGoogleDriveClient;
use App\Services\DocumentMigration\DocumentMigrationService;
use App\Services\DocumentMigration\DriveDocumentFieldExtractor;
use App\Services\DocumentMigration\DriveFieldExtractOrchestrator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use ReflectionMethod;
use Tests\TestCase;

class DocumentMigrationOptimizeTest extends TestCase
{
    use RefreshDatabase;

    public function test_drive_with_retries_retries_then_succeeds(): void
    {
        config([
            'document_migration.google.max_retries' => 3,
            'document_migration.google.retry_base_ms' => 1,
        ]);

        $client = app(DocumentMigrationGoogleDriveClient::class);
        $attempts = 0;

        $result = $client->withRetries(function () use (&$attempts) {
            $attempts++;
            if ($attempts < 3) {
                throw new \RuntimeException('retryable:timed out', 408);
            }

            return 'ok';
        }, 'test');

        $this->assertSame('ok', $result);
        $this->assertSame(3, $attempts);
    }

    public function test_drive_with_retries_stops_on_non_retryable(): void
    {
        config([
            'document_migration.google.max_retries' => 4,
            'document_migration.google.retry_base_ms' => 1,
        ]);

        $client = app(DocumentMigrationGoogleDriveClient::class);
        $attempts = 0;

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('fatal');

        try {
            $client->withRetries(function () use (&$attempts) {
                $attempts++;
                throw new \RuntimeException('fatal', 400);
            }, 'test');
        } finally {
            $this->assertSame(1, $attempts);
        }
    }

    public function test_review_reason_clips_long_messages(): void
    {
        $long = str_repeat('x', DocumentMigrationPerson::REVIEW_REASON_MAX + 50);
        $clipped = DocumentMigrationPerson::clipReviewReason($long);

        $this->assertNotNull($clipped);
        $this->assertLessThanOrEqual(DocumentMigrationPerson::REVIEW_REASON_MAX, mb_strlen($clipped));
        $this->assertStringEndsWith('…', $clipped);

        $appended = DocumentMigrationPerson::appendReviewReason(str_repeat('a', 1800), str_repeat('b', 500));
        $this->assertLessThanOrEqual(DocumentMigrationPerson::REVIEW_REASON_MAX, mb_strlen($appended));
    }

    public function test_skip_ai_uses_regex_only_without_openai(): void
    {
        $extractor = app(DriveDocumentFieldExtractor::class);
        $extractor->skipAi = true;

        $path = storage_path('framework/testing/skip-ai-regex.txt');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, "Client Name: Jane Example\nPhone: (313) 555-0148\nCity: Detroit\n");

        $result = $extractor->extract($path, 'Client Application (signed)');

        $this->assertNotSame('openai_quota', $result['method']);
        $this->assertNotSame('needs_ai', $result['method']);
        $this->assertNotSame('openai_text', $result['method']);
        $this->assertNotSame('openai_vision', $result['method']);
    }

    public function test_bulk_mark_ready_promotes_ambiguous_docs(): void
    {
        [$admin, $run, $docs] = $this->seedAmbiguousDocs();

        $result = app(DocumentMigrationService::class)->markDocumentsReadyBulk(
            $run,
            $docs->pluck('id')->all()
        );

        $this->assertSame(2, $result['ready']);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame(
            DocumentMigrationDocument::STATUS_READY,
            $docs[0]->fresh()->status
        );
        unset($admin);
    }

    public function test_queue_retry_openai_quota_filters_status(): void
    {
        Queue::fake();

        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $client = $this->createClient($org->id, ['first_name' => 'Jane', 'last_name' => 'Quota']);
        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'q.xlsx',
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'import',
            'status' => 'completed',
            'summary' => ['field_extract' => ['status' => 'completed']],
        ]);

        $quota = DocumentMigrationPerson::create([
            'migration_run_id' => $run->id,
            'entity_type' => 'client',
            'excel_key' => 'Q-1',
            'first_name' => 'Jane',
            'last_name' => 'Quota',
            'normalized_name' => 'jane quota',
            'laravel_entity_type' => Client::class,
            'laravel_entity_id' => $client->id,
            'laravel_match_method' => 'test',
            'laravel_match_confidence' => 'high',
            'person_status' => 'matched',
            'field_extract_status' => 'openai_quota',
        ]);
        DocumentMigrationPerson::create([
            'migration_run_id' => $run->id,
            'entity_type' => 'client',
            'excel_key' => 'Q-2',
            'first_name' => 'Other',
            'last_name' => 'Person',
            'normalized_name' => 'other person',
            'laravel_entity_type' => Client::class,
            'laravel_entity_id' => $client->id,
            'laravel_match_method' => 'test',
            'laravel_match_confidence' => 'high',
            'person_status' => 'matched',
            'field_extract_status' => 'proposed',
        ]);

        config(['document_migration.field_extract_chunk_size' => 5]);

        $chunks = app(DocumentMigrationService::class)->queueRetryOpenAiQuotaPeople(
            $run,
            $admin,
            'fill_empty',
            false
        );

        $this->assertSame(1, $chunks);
        $run->refresh();
        $this->assertFalse((bool) ($run->summary['field_extract']['skip_ai'] ?? true));
        $this->assertSame(1, (int) ($run->summary['field_extract']['people_total'] ?? 0));
        $this->assertSame($quota->id, $run->people()->where('field_extract_status', 'openai_quota')->value('id'));
    }

    public function test_mark_ready_bulk_http_endpoint(): void
    {
        [$admin, $run, $docs] = $this->seedAmbiguousDocs();

        $response = $this->actingAsWithTwoFactor($admin)->post(route('settings.document-migration.mark-ready-bulk'), [
            'run_id' => $run->id,
            'document_ids' => $docs->pluck('id')->all(),
        ]);

        $response->assertRedirect(route('settings.document-migration', ['run' => $run->id, 'dm_tab' => 'ready']));
        $this->assertSame(DocumentMigrationDocument::STATUS_READY, $docs[0]->fresh()->status);
        $this->assertSame(DocumentMigrationDocument::STATUS_READY, $docs[1]->fresh()->status);
    }

    public function test_regex_first_skips_openai_when_text_fields_found(): void
    {
        config(['document_migration.field_extract_regex_first' => true]);

        $openAi = \Mockery::mock(OpenAiService::class)->makePartial();
        $openAi->shouldReceive('isConfigured')->andReturn(true);
        $openAi->shouldReceive('isQuotaExhausted')->andReturn(false);
        $openAi->shouldReceive('json')->never();
        $this->app->instance(OpenAiService::class, $openAi);

        $extractor = app(DriveDocumentFieldExtractor::class);
        // Plain-text bytes with a .pdf extension — extractText reads these as fixtures.
        $path = storage_path('framework/testing/regex-first.pdf');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0777, true);
        }
        file_put_contents($path, str_repeat("Phone: (313) 555-0148\nCity: Detroit\nCounty: Wayne\n", 5));

        $result = $extractor->extract($path, 'Client Application (signed)');

        $this->assertSame('regex', $result['method']);
        $this->assertNotEmpty($result['fields']);
    }

    public function test_shared_openai_quota_short_circuits_second_call(): void
    {
        Cache::flush();
        $service = app(OpenAiService::class);
        $service->markQuotaExhausted('quota test');

        $this->assertTrue($service->isQuotaExhausted());
        Http::fake();
        $out = $service->json([
            ['role' => 'user', 'content' => 'hi'],
        ]);
        $this->assertSame([], $out);
        Http::assertNothingSent();

        $service->clearQuotaExhausted();
        $this->assertFalse(Cache::has(OpenAiService::QUOTA_CACHE_KEY));
    }

    public function test_failed_google_token_refresh_is_not_cached(): void
    {
        Cache::flush();
        config([
            'document_migration.google.client_id' => 'test-client',
            'document_migration.google.client_secret' => 'secret',
            'document_migration.google.refresh_token' => 'bad-refresh',
            'document_migration.google.timeout' => 5,
        ]);

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400),
        ]);

        $client = app(DocumentMigrationGoogleDriveClient::class);
        $this->assertNull($client->accessToken());
        $this->assertNull($client->accessToken());

        Http::assertSentCount(2);
    }

    public function test_import_chunk_failure_still_finalizes_pending(): void
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'imp.xlsx',
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'import',
            'status' => 'running',
            'summary' => [
                'import_chunks_pending' => 1,
                'import_total' => 1,
            ],
        ]);

        app(DocumentMigrationService::class)->markImportChunkFailed(
            $run->id,
            $admin->id,
            1,
            1,
            'simulated chunk boom'
        );

        $run->refresh();
        $this->assertSame(0, (int) ($run->summary['import_chunks_pending'] ?? -1));
        $this->assertSame(1, (int) ($run->summary['import_chunks_failed'] ?? 0));
    }

    public function test_field_extract_unique_id_includes_token(): void
    {
        $a = new ProcessDocumentMigrationFieldExtractJob(1, 2, null, true, 'fill_empty', 'skip-1');
        $b = new ProcessDocumentMigrationFieldExtractJob(1, 2, null, true, 'fill_empty', 'ai-2');

        $this->assertNotSame($a->uniqueId(), $b->uniqueId());
        $this->assertStringContainsString('skip-1', $a->uniqueId());
    }

    public function test_people_search_terms_include_name_and_medicaid(): void
    {
        $client = app(DocumentMigrationGoogleDriveClient::class);
        $terms = $client->peopleSearchTerms([
            [
                'first_name' => 'Latollar',
                'last_name' => 'Madkin',
                'medicaid_id' => '22047861',
                'excel_key' => 'CL-666',
            ],
        ]);

        $this->assertContains('Latollar Madkin', $terms);
        $this->assertContains('22047861', $terms);
        $this->assertNotContains('CL-666', $terms);
    }

    public function test_scan_for_people_searches_instead_of_full_tree(): void
    {
        Cache::flush();
        $cacheDir = storage_path('framework/testing/drive-scoped-'.uniqid());
        @mkdir($cacheDir, 0777, true);

        config([
            'document_migration.google.client_id' => 'test-client',
            'document_migration.google.client_secret' => 'secret',
            'document_migration.google.refresh_token' => 'refresh',
            'document_migration.google.timeout' => 5,
            'document_migration.google.cache_path' => $cacheDir,
            'document_migration.google.tree_cache_ttl_seconds' => 3600,
            'document_migration.google.list_max_parallel' => 2,
            'document_migration.allowed_extensions' => ['pdf'],
        ]);

        Http::fake(function (\Illuminate\Http\Client\Request $request) {
            $url = $request->url();
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'tok'], 200);
            }
            // Folder search
            if (str_contains($url, 'name contains')) {
                return Http::response([
                    'files' => [[
                        'id' => 'person-folder',
                        'name' => 'Jane Example',
                        'mimeType' => 'application/vnd.google-apps.folder',
                    ]],
                    'nextPageToken' => null,
                ], 200);
            }
            // Meta with parents for relative path
            if (preg_match('#/drive/v3/files/person-folder#', $url)) {
                return Http::response([
                    'id' => 'person-folder',
                    'name' => 'Jane Example',
                    'mimeType' => 'application/vnd.google-apps.folder',
                    'parents' => ['ROOT'],
                ], 200);
            }
            // list children of person folder
            return Http::response([
                'files' => [[
                    'id' => 'pdf-1',
                    'name' => 'ID.pdf',
                    'mimeType' => 'application/pdf',
                    'size' => 20,
                ]],
                'nextPageToken' => null,
            ], 200);
        });

        $client = app(DocumentMigrationGoogleDriveClient::class);
        $client->clearTreeCache('ROOT');

        $scopedFlags = [];
        $scan = $client->scanForPeople('ROOT', [
            ['first_name' => 'Jane', 'last_name' => 'Example', 'medicaid_id' => 'MED1'],
        ], function (array $stats) use (&$scopedFlags) {
            if (! empty($stats['scoped'])) {
                $scopedFlags[] = true;
            }

            return true;
        }, true);

        $this->assertNotEmpty($scopedFlags);
        $this->assertTrue((bool) ($scan['scoped'] ?? false));
        $this->assertNotEmpty($scan['folders'] ?? []);
        $this->assertGreaterThanOrEqual(1, count($scan['files_by_folder']['Jane Example'] ?? $scan['files_by_folder'][''] ?? []));
    }

    public function test_list_children_for_folders_batches_two_folders(): void
    {
        Cache::flush();
        config([
            'document_migration.google.client_id' => 'test-client',
            'document_migration.google.client_secret' => 'secret',
            'document_migration.google.refresh_token' => 'refresh',
            'document_migration.google.timeout' => 5,
        ]);

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'tok'], 200),
            'www.googleapis.com/drive/v3/files*' => Http::sequence()
                ->push(['files' => [['id' => 'f1', 'name' => 'a.pdf', 'mimeType' => 'application/pdf', 'size' => 10]], 'nextPageToken' => null])
                ->push(['files' => [['id' => 'f2', 'name' => 'b.pdf', 'mimeType' => 'application/pdf', 'size' => 20]], 'nextPageToken' => null]),
        ]);

        $client = app(DocumentMigrationGoogleDriveClient::class);
        $listed = $client->listChildrenForFolders(['folder-a', 'folder-b']);

        $this->assertCount(1, $listed['folder-a'] ?? []);
        $this->assertCount(1, $listed['folder-b'] ?? []);
        $this->assertSame('a.pdf', $listed['folder-a'][0]['name'] ?? null);
        $this->assertSame('b.pdf', $listed['folder-b'][0]['name'] ?? null);
    }

    public function test_drive_tree_cache_reused_until_force_refresh(): void
    {
        Cache::flush();
        $cacheDir = storage_path('framework/testing/drive-tree-cache-'.uniqid());
        @mkdir($cacheDir, 0777, true);

        config([
            'document_migration.google.client_id' => 'test-client',
            'document_migration.google.client_secret' => 'secret',
            'document_migration.google.refresh_token' => 'refresh',
            'document_migration.google.timeout' => 5,
            'document_migration.google.cache_path' => $cacheDir,
            'document_migration.google.tree_cache_ttl_seconds' => 3600,
            'document_migration.google.list_max_parallel' => 2,
            'document_migration.allowed_extensions' => ['pdf'],
        ]);

        Http::fake(function (\Illuminate\Http\Client\Request $request) {
            $url = $request->url();
            if (str_contains($url, 'oauth2.googleapis.com/token')) {
                return Http::response(['access_token' => 'tok'], 200);
            }
            // Meta for root folder id
            if (preg_match('#/drive/v3/files/ROOT(\?|$)#', $url)) {
                return Http::response([
                    'id' => 'ROOT',
                    'name' => 'Migration Root',
                    'mimeType' => 'application/vnd.google-apps.folder',
                ], 200);
            }
            // listChildren
            return Http::response([
                'files' => [
                    [
                        'id' => 'file-1',
                        'name' => 'doc.pdf',
                        'mimeType' => 'application/pdf',
                        'size' => 12,
                    ],
                ],
                'nextPageToken' => null,
            ], 200);
        });

        $client = app(DocumentMigrationGoogleDriveClient::class);
        $client->clearTreeCache('ROOT');

        $fromCacheFlags = [];
        $first = $client->scan('ROOT', function (array $stats) use (&$fromCacheFlags) {
            $fromCacheFlags[] = (bool) ($stats['from_cache'] ?? false);

            return true;
        });
        $this->assertSame('gdrive://ROOT', $first['root'] ?? null);
        $this->assertNotEmpty($first['files_by_folder'][''] ?? []);
        $this->assertContains(false, $fromCacheFlags);

        $fromCacheFlags = [];
        $second = $client->scan('ROOT', function (array $stats) use (&$fromCacheFlags) {
            $fromCacheFlags[] = (bool) ($stats['from_cache'] ?? false);

            return true;
        });
        $this->assertSame($first['folders'], $second['folders']);
        $this->assertSame($first['files_by_folder'], $second['files_by_folder']);
        $this->assertSame([true], $fromCacheFlags);

        $fromCacheFlags = [];
        $forced = $client->scan('ROOT', function (array $stats) use (&$fromCacheFlags) {
            $fromCacheFlags[] = (bool) ($stats['from_cache'] ?? false);

            return true;
        }, true);
        $this->assertNotEmpty($forced['files_by_folder'][''] ?? []);
        $this->assertContains(false, $fromCacheFlags);

        $client->clearTreeCache('ROOT');
        @rmdir($cacheDir);
    }

    public function test_ai_confidence_threshold_comes_from_config(): void
    {
        config(['document_migration.field_extract_ai_min_confidence' => 0.95]);

        $orch = app(DriveFieldExtractOrchestrator::class);
        $method = new ReflectionMethod($orch, 'holdUncertainAi');
        $method->setAccessible(true);

        $part = [
            'fills' => [
                ['key' => 'phone', 'path' => 'client.phone', 'proposed' => '3135550148'],
            ],
            'conflicts' => [],
            'skipped' => [],
        ];
        $out = $method->invoke($orch, $part, 'openai_text', ['phone' => 0.90]);

        $this->assertSame([], $out['fills']);
        $this->assertCount(1, $out['conflicts']);
        $this->assertSame('low_confidence', $out['conflicts'][0]['reason'] ?? null);
    }

    public function test_pick_top_files_keeps_close_second_skips_far_second(): void
    {
        config([
            'document_migration.field_extract_max_files_per_type' => 2,
            'document_migration.field_extract_multi_file_score_gap' => 50_000,
        ]);

        $orch = app(DriveFieldExtractOrchestrator::class);
        $closeFiles = [
            [
                'drive_relative_path' => 'Jane/Client Application signed.pdf',
                'original_filename' => 'Client Application signed.pdf',
                'file_size' => 100_000,
            ],
            [
                'drive_relative_path' => 'Jane/Client Application signed copy.pdf',
                'original_filename' => 'Client Application signed copy.pdf',
                'file_size' => 95_000,
            ],
        ];

        $top = $orch->pickTopFilesPerType($closeFiles, 'client');
        $this->assertArrayHasKey('Client Application (signed)', $top);
        $this->assertCount(2, $top['Client Application (signed)']);

        $farFiles = [
            [
                'drive_relative_path' => 'Jane/Client Application updated.pdf',
                'original_filename' => 'Client Application updated.pdf',
                'file_size' => 100_000,
            ],
            [
                'drive_relative_path' => 'Jane/Client Application signed.pdf',
                'original_filename' => 'Client Application signed.pdf',
                'file_size' => 10_000,
            ],
        ];
        config(['document_migration.field_extract_multi_file_score_gap' => 50_000]);
        $topFar = $orch->pickTopFilesPerType($farFiles, 'client');
        $this->assertCount(1, $topFar['Client Application (signed)'] ?? []);
    }

    /**
     * @return array{0: User, 1: DocumentMigrationRun, 2: \Illuminate\Support\Collection<int, DocumentMigrationDocument>}
     */
    protected function seedAmbiguousDocs(): array
    {
        $org = $this->createOrganization();
        $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
        $client = $this->createClient($org->id, ['first_name' => 'Jane', 'last_name' => 'Ready']);
        $run = DocumentMigrationRun::create([
            'initiated_by' => $admin->id,
            'organization_id' => $org->id,
            'excel_filename' => 'a.xlsx',
            'drive_root' => storage_path('framework/testing'),
            'mode' => 'dry_run',
            'status' => 'completed',
        ]);
        $person = DocumentMigrationPerson::create([
            'migration_run_id' => $run->id,
            'entity_type' => 'client',
            'excel_key' => 'A-1',
            'first_name' => 'Jane',
            'last_name' => 'Ready',
            'normalized_name' => 'jane ready',
            'laravel_entity_type' => Client::class,
            'laravel_entity_id' => $client->id,
            'laravel_match_method' => 'test',
            'laravel_match_confidence' => 'high',
            'person_status' => 'matched',
        ]);

        $docs = collect([
            DocumentMigrationDocument::create([
                'migration_run_id' => $run->id,
                'migration_person_id' => $person->id,
                'entity_type' => 'client',
                'original_filename' => 'id-card.jpg',
                'drive_relative_path' => 'Jane Ready/id-card.jpg',
                'file_hash' => 'hash1',
                'file_size' => 10,
                'status' => DocumentMigrationDocument::STATUS_AMBIGUOUS,
                'laravel_entity_type' => Client::class,
                'laravel_entity_id' => $client->id,
                'detected_document_type' => 'Photo ID',
                'intended_folder' => 'identification',
            ]),
            DocumentMigrationDocument::create([
                'migration_run_id' => $run->id,
                'migration_person_id' => $person->id,
                'entity_type' => 'client',
                'original_filename' => 'misc.pdf',
                'drive_relative_path' => 'Jane Ready/misc.pdf',
                'file_hash' => 'hash2',
                'file_size' => 20,
                'status' => DocumentMigrationDocument::STATUS_AMBIGUOUS,
                'laravel_entity_type' => Client::class,
                'laravel_entity_id' => $client->id,
                'detected_document_type' => 'Correspondence',
                'intended_folder' => 'general',
            ]),
        ]);

        return [$admin, $run, $docs];
    }
}
