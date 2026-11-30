<?php

namespace App\Console\Commands;

use App\Services\ExemptionExpiryService;
use Illuminate\Console\Command;

class MonitorExemptionExpiryCommand extends Command
{
    protected $signature = 'exemptions:monitor-expiry';

    protected $description = 'Flag live-in caregiver exemptions whose 6-month renewal date has passed (logs a renewal reminder; sends nothing)';

    public function handle(ExemptionExpiryService $service): int
    {
        $logged = $service->sweep();

        $this->info($logged > 0
            ? "Flagged {$logged} newly-expired live-in exemption(s) for renewal."
            : 'No newly-expired live-in exemptions found.');

        return self::SUCCESS;
    }
}
