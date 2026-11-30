<?php

namespace App\Console\Commands;

use App\Services\Evv\EvvReminderService;
use Illuminate\Console\Command;

/**
 * EVV reminders for non-exempt caregivers: app notification -> text next day ->
 * AI check-in call 3-4 days in, near the end of the week. Program-aware (monthly
 * hours / days per week / set days). Texts and calls go out only when
 * services.evv_reminders.live is on; otherwise they're logged as staged.
 */
class EvvRemindersCommand extends Command
{
    protected $signature = 'evv:reminders {--dry : Show what would happen without sending or saving}';

    protected $description = 'Send EVV reminders (app, text, AI call) to non-exempt caregivers';

    public function handle(EvvReminderService $svc): int
    {
        $r = $svc->run(null, (bool) $this->option('dry'));
        foreach ($r['actions'] as $a) {
            $this->line($a);
        }
        $this->info(sprintf('%s pairs checked (%d exempt) · %d new · %d resolved · app %d · text %d · call %d%s',
            $r['pairs'], $r['exempt'], $r['new'], $r['resolved'], $r['app'], $r['text'], $r['call'],
            $svc->live() ? '' : ' · texts/calls staged (EVV_REMINDERS_LIVE off)'));

        return self::SUCCESS;
    }
}
