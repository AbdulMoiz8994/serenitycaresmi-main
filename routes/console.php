<?php

use App\Jobs\GenerateMonthlyClaimsJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('communications:sync-inbound --google')->everyFifteenMinutes()->withoutOverlapping();
// RingCentral texts / faxes / voicemail / missed calls normally arrive by webhook
// within seconds; this poll is the safety net if a webhook is ever missed.
Schedule::command('communications:sync-inbound --ringcentral')->everyFiveMinutes()->withoutOverlapping();
// Keeps the RingCentral webhook subscription renewed (idempotent). Only runs once
// COMMUNICATIONS_WEBHOOK_SECRET is set.
Schedule::command('ringcentral:subscribe')->dailyAt('04:00')->withoutOverlapping()
    ->when(fn () => filled(config('communications.inbound.webhook_secret')));
// Inbox + Messages (Sep 30 2026): Gmail mirror, email follow-ups, conversation statuses.
Schedule::command('inbox:sync')->everyMinute()->withoutOverlapping()->runInBackground();
Schedule::command('reports:run-scheduled')->hourly()->withoutOverlapping();
Schedule::command('evv:monitor')->everyFifteenMinutes()->withoutOverlapping()->runInBackground();
Schedule::command('evv:suggest-fixes')->everyThirtyMinutes()->withoutOverlapping()->runInBackground();
Schedule::command('forms:generate-drafts')->dailyAt('05:00')->withoutOverlapping()->runInBackground();
Schedule::command('tasks:remind-overdue')->dailyAt('08:00')->withoutOverlapping();
// Day-before SMS reminders for scheduled appointments. Idempotent (reminder_sent_at
// guards re-sends); stages quietly until RingCentral is connected.
Schedule::command('appointments:send-reminders')->dailyAt('09:00')->withoutOverlapping();
Schedule::command('data-exploration:email-scheduled-views')->daily()->withoutOverlapping();
// Flag live-in exemptions whose 6-month renewal date has passed. Idempotent;
// logs a renewal reminder only — never auto-sends and never changes EVV/payroll.
Schedule::command('exemptions:monitor-expiry')->dailyAt('06:00')->withoutOverlapping();

// Monthly automation cycle (client review D2 / D4 / D10). All three commands
// are idempotent, so a missed or repeated run is safe. runInBackground keeps
// a long claim run or call batch from blocking the scheduler tick.
Schedule::job(new GenerateMonthlyClaimsJob)
    ->monthlyOn(1, '02:00')
    ->name('billing:generate-claims')
    ->withoutOverlapping();
Schedule::command('background-checks:run-batch')->monthlyOn(1, '03:00')->withoutOverlapping()->runInBackground();
// Daily background-check reminders: ICHAT renewal (30 days), flag review (7 days), missed monthly run.
Schedule::command('background-checks:reminders')->dailyAt('06:30')->withoutOverlapping();
Schedule::command('wellness:place-monthly-calls')->monthlyOn(2, '10:00')->withoutOverlapping()->runInBackground();
// Create the monthly wellness-call APPOINTMENT (calendar entry + reminder) for
// each live-in EVV-exempt client. Idempotent (one per client per month).
Schedule::command('appointments:generate-wellness')->monthlyOn(1, '01:30')->withoutOverlapping()->runInBackground();
Schedule::command('hha:sync-evv')->hourly()->withoutOverlapping()->runInBackground();
// Monthly coverage re-verification for active patients (Stedi). Guarded/no-op
// until Stedi is connected; flags anyone whose coverage stops confirming.
Schedule::command('eligibility:monthly-recheck')->monthlyOn(1, '04:00')->withoutOverlapping()->runInBackground();
// Billing & Claims: AI payment-status follow-up at 14 / 30 / 45 / 60 days after sending,
// and Claim.MD EOB + Plaid bank sync. Each is a no-op until its key is set.
Schedule::command('billing:status-followups')->dailyAt('09:15')->withoutOverlapping()->runInBackground();
Schedule::command('billing:sync-payments')->hourly()->withoutOverlapping()->runInBackground();
// EVV reminders for non-exempt caregivers (app -> text -> AI check-in call). Program-aware. Sep 2026.
Schedule::command('evv:reminders')->dailyAt('11:10')->withoutOverlapping()->runInBackground();
Schedule::command('evv:reminders')->dailyAt('19:10')->withoutOverlapping()->runInBackground();
// Live-in exemption requests: AI follow-up at 7 and 14 days with no answer (staged drafts). Sep 2026.
Schedule::command('livein:followups')->dailyAt('10:05')->withoutOverlapping()->runInBackground();
// Intake Tracker: re-fax the Medical Needs form every 2 days until it comes back (staged drafts until eFax is live).
Schedule::command('intake:refax-medical-needs')->weekdays()->at('09:05')->withoutOverlapping()->runInBackground();
