<?php

namespace App\Console\Commands;

use App\Services\Evv\LiveInExemptionService;
use Illuminate\Console\Command;

/** AI follow-up on live-in exemption requests with no answer at 7 and 14 days. */
class LiveInFollowUpsCommand extends Command
{
    protected $signature = 'livein:followups {--dry : List without staging anything}';

    protected $description = 'Follow up on live-in exemption requests with no reply after 7 and 14 days';

    public function handle(LiveInExemptionService $svc): int
    {
        $done = $svc->autoFollowUps((bool) $this->option('dry'));
        foreach ($done as $d) {
            $this->line(($this->option('dry') ? 'Would follow up: ' : 'Followed up: ').$d);
        }
        $this->info(count($done).' follow-up'.(count($done) === 1 ? '' : 's').($this->option('dry') ? ' due' : ' staged').'.');

        return self::SUCCESS;
    }
}
