<?php

namespace App\Console\Commands;

use App\Models\Schedule;
use App\Services\AppointmentReminderService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendAppointmentRemindersCommand extends Command
{
    protected $signature = 'appointments:send-reminders
        {--date= : Target appointment date (YYYY-MM-DD). Defaults to tomorrow.}';

    protected $description = 'Send (or stage) day-before SMS reminders for scheduled appointments.';

    public function handle(AppointmentReminderService $service): int
    {
        $date = $this->option('date')
            ? Carbon::parse((string) $this->option('date'))->toDateString()
            : now()->addDay()->toDateString();

        $schedules = Schedule::query()
            ->where('reminder_enabled', true)
            ->whereNull('reminder_sent_at')
            ->where('status', Schedule::STATUS_SCHEDULED)
            ->whereDate('date', $date)
            ->with(['client', 'employee'])
            ->get();

        $counts = ['sent' => 0, 'partial' => 0, 'failed' => 0, 'staged' => 0, 'skipped_no_phone' => 0];

        foreach ($schedules as $schedule) {
            $status = $service->process($schedule);
            $counts[$status] = ($counts[$status] ?? 0) + 1;
        }

        $this->info(sprintf(
            'Appointment reminders for %s — %d sent, %d partial, %d failed, %d staged, %d without phone.',
            $date,
            $counts['sent'],
            $counts['partial'],
            $counts['failed'],
            $counts['staged'],
            $counts['skipped_no_phone'],
        ));

        return self::SUCCESS;
    }
}
