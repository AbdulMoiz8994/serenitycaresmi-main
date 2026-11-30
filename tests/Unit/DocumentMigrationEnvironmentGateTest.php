<?php

namespace Tests\Unit;

use App\Services\DocumentMigration\DocumentMigrationService;
use Tests\TestCase;

class DocumentMigrationEnvironmentGateTest extends TestCase
{
    public function test_local_environment_is_allowed_by_default(): void
    {
        app()->detectEnvironment(fn () => 'local');
        config(['document_migration.allow_non_local' => false]);

        $this->assertTrue(app(DocumentMigrationService::class)->isLocalEnvironmentAllowed());
    }

    public function test_production_is_blocked_without_explicit_allow(): void
    {
        app()->detectEnvironment(fn () => 'production');
        config([
            'document_migration.allow_non_local' => false,
            'document_migration.allowed_environments' => ['local', 'testing'],
        ]);

        $this->assertFalse(app(DocumentMigrationService::class)->isLocalEnvironmentAllowed());

        $this->expectException(\RuntimeException::class);
        app(DocumentMigrationService::class)->assertLocalEnvironmentAllowed();
    }

    public function test_production_can_be_explicitly_allowed_for_cutover(): void
    {
        app()->detectEnvironment(fn () => 'production');
        config(['document_migration.allow_non_local' => true]);

        $this->assertTrue(app(DocumentMigrationService::class)->isLocalEnvironmentAllowed());
    }
}
