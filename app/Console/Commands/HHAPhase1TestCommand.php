<?php

namespace App\Console\Commands;

use App\Services\HHA\HHAPhase1TestService;
use Illuminate\Console\Command;

class HHAPhase1TestCommand extends Command
{
    protected $signature = 'hha:phase1-test
        {scenario? : Scenario id (1-001 … 10-001). Omit to list scenarios.}
        {--employee-id= : REQUIRED for 2-001, 3-001, 9-001, 10-001. Use the dummy caregiver id printed by hha:phase1-prepare}
        {--schedule-id= : REQUIRED for 4-001, 5-001, 6-001, 7-001. Use a dummy visit id printed by hha:phase1-prepare}
        {--allow-real-data : Allow a real caregiver/visit (default off). Only with the owner approval; real people go to the HHAX test system}
        {--transaction-id= : Transaction id for 4-002 / 5-002}
        {--evvmsid= : EVVMSID for 7-001 / 8-001}
        {--reason-code=1 : Missed/edit reason code from MI import specs}
        {--action-code=1 : Missed/edit action code from MI import specs}';

    protected $description = 'Run HHAeXchange Third-Party EVV API Phase 1 test scenarios (Tests 1-001 through 10-001). Run hha:phase1-prepare first: scenarios 2-001..10-001 refuse to use real caregiver/client data.';

    public function handle(HHAPhase1TestService $phase1): int
    {
        $scenario = $this->argument('scenario');

        if (! $scenario) {
            $this->info('HHAeXchange Phase 1 scenarios:');
            foreach ($phase1->supportedScenarios() as $id) {
                $this->line('  '.$id);
            }
            $this->newLine();
            $this->line('Example: php artisan hha:phase1-test 1-001');
            $this->line('For 2-001 .. 10-001 run php artisan hha:phase1-prepare first and use the ids it prints.');
            $this->line('Postman auth: POST {token_url} as x-www-form-urlencoded with grant_type=client_credentials, client_id, client_secret, scope=write:aggregator');

            return self::SUCCESS;
        }

        if ($this->option('allow-real-data')) {
            $this->warn('--allow-real-data: real caregiver/client data may be sent to the HHAX test system.');
        }

        try {
            $result = $phase1->run((string) $scenario, [
                'employee_id' => $this->option('employee-id'),
                'schedule_id' => $this->option('schedule-id'),
                'transaction_id' => $this->option('transaction-id'),
                'evvmsid' => $this->option('evvmsid'),
                'reason_code' => $this->option('reason-code'),
                'action_code' => $this->option('action-code'),
                'allow_real_data' => (bool) $this->option('allow-real-data'),
            ]);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($result['success']) {
            $this->info('['.$result['scenario'].'] '.$result['message']);
        } else {
            $this->error('['.$result['scenario'].'] '.$result['message']);
        }

        if (! empty($result['details'])) {
            $this->line(json_encode($result['details'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }

        return $result['success'] ? self::SUCCESS : self::FAILURE;
    }
}
