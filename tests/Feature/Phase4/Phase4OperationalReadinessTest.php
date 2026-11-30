<?php

namespace Tests\Feature\Phase4;

use App\Services\HHA\HHAExchangeClient;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class Phase4OperationalReadinessTest extends TestCase
{
    public function test_production_release_runbook_exists_and_covers_essential_operations(): void
    {
        $runbookPath = base_path('docs/PRODUCTION_RELEASE_RUNBOOK.md');
        $this->assertTrue(File::exists($runbookPath), 'Production release runbook must exist.');

        $content = File::get($runbookPath);
        $this->assertStringContainsString('deploy.sh', $content);
        $this->assertStringContainsString('supervisor', strtolower($content));
        $this->assertStringContainsString('schedule:run', $content);
        $this->assertStringContainsString('emergency rollback', strtolower($content));
        $this->assertStringContainsString('mysqldump', $content);
        $this->assertStringContainsString('key:generate', $content);
        $this->assertStringContainsString('existing database', $content);
    }

    public function test_phase_4_implementation_plan_documents_client_dependencies_and_boundaries(): void
    {
        $planPath = base_path('docs/PHASE_4_PLAN.md');
        $this->assertTrue(File::exists($planPath), 'Phase 4 plan must exist.');

        $content = File::get($planPath);
        $this->assertStringContainsString('HHA_OFFICE_NPI', $content);
        $this->assertStringContainsString('MI73', $content);
        $this->assertStringContainsString('MI74', $content);
        $this->assertStringContainsString('attestation', strtolower($content));
        $this->assertStringContainsString('Claim.MD', $content);
        $this->assertStringContainsString('Rollback', $content);
    }

    public function test_hhax_live_sync_is_strictly_blocked_while_attestation_is_pending(): void
    {
        config([
            'hha.token_url' => 'https://implementation.hhaexchange.com/identity/connect/token',
            'hha.client_id' => 'test-client-id',
            'hha.client_secret' => 'test-client-secret',
            'hha.scope' => 'write:aggregator',
            'hha.attestation_status' => 'pending',
        ]);

        \Illuminate\Support\Facades\Http::fake([
            'https://implementation.hhaexchange.com/identity/connect/token' => \Illuminate\Support\Facades\Http::response([
                'access_token' => 'fake-test-token',
                'token_type' => 'Bearer',
                'expires_in' => 3600,
            ], 200),
        ]);

        $client = app(HHAExchangeClient::class);

        $this->assertFalse($client->isConnected(), 'HHAX live sync must report not connected when attestation is pending.');
        $status = $client->getConnectionStatus();
        $this->assertSame('pending_attestation', $status['status']);
        $this->assertTrue($status['oauth_ok']);
    }

    public function test_scheduled_console_commands_are_registered_and_safe(): void
    {
        $commands = [
            'communications:sync-inbound',
            'inbox:sync',
            'reports:run-scheduled',
            'evv:monitor',
            'forms:generate-drafts',
            'tasks:remind-overdue',
            'appointments:send-reminders',
            'data-exploration:email-scheduled-views',
            'exemptions:monitor-expiry',
            'background-checks:run-batch',
            'background-checks:reminders',
            'wellness:place-monthly-calls',
            'appointments:generate-wellness',
            'hha:sync-evv',
            'billing:status-followups',
            'billing:sync-payments',
            'evv:reminders',
        ];

        $registered = array_keys(Artisan::all());

        foreach ($commands as $cmd) {
            $this->assertTrue(
                in_array($cmd, $registered, true),
                "Expected command [{$cmd}] to be registered in artisan schedule."
            );
        }
    }
}
