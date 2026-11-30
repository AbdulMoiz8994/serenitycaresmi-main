<?php

namespace App\Services;

use App\Models\Schedule;
use App\Services\Integrations\RingCentralClient;
use Illuminate\Support\Carbon;

/**
 * Builds and sends (or stages) the day-before SMS reminder for a scheduled
 * appointment. Uses the existing RingCentral client. When RingCentral is not
 * connected yet, reminders are recorded as "staged" so the UI can show intent
 * and nothing is silently lost — they simply send once credentials are active.
 */
class AppointmentReminderService
{
    public function __construct(protected RingCentralClient $ringCentral) {}

    /**
     * @return list<array{role:string,name:string,phone:?string}>
     */
    public function recipients(Schedule $schedule): array
    {
        $want = $schedule->reminder_recipient ?: Schedule::REMINDER_CLIENT;
        $out = [];

        $client = $schedule->relationLoaded('client') ? $schedule->client : $schedule->client;
        $employee = $schedule->relationLoaded('employee') ? $schedule->employee : $schedule->employee;

        if (in_array($want, [Schedule::REMINDER_CLIENT, Schedule::REMINDER_BOTH], true) && $client) {
            $out[] = ['role' => 'client', 'name' => trim($client->first_name.' '.$client->last_name), 'phone' => $client->phone];
        }
        if (in_array($want, [Schedule::REMINDER_CAREGIVER, Schedule::REMINDER_BOTH], true) && $employee) {
            $out[] = ['role' => 'caregiver', 'name' => trim($employee->first_name.' '.$employee->last_name), 'phone' => $employee->phone];
        }

        return $out;
    }

    /**
     * @param  array{role:string,name:string,phone:?string}  $recipient
     */
    public function messageFor(Schedule $schedule, array $recipient): string
    {
        $when = $schedule->start_at ?? $schedule->date;
        $dateStr = $when ? $when->format('D, M j') : '';
        $timeStr = $schedule->start_at
            ? $schedule->start_at->format('g:i A')
            : ($schedule->start_time ? Carbon::parse($schedule->start_time)->format('g:i A') : '');
        $first = strtok((string) $recipient['name'], ' ') ?: 'there';

        return sprintf(
            'Hi %s, a reminder for your %s on %s%s. Please call us with any questions. — Supportive Solutions HomeCare',
            $first,
            strtolower($schedule->event_type_label),
            $dateStr,
            $timeStr ? ' at '.$timeStr : '',
        );
    }

    /**
     * Process one schedule's reminder. Returns a status string:
     * sent | partial | failed | staged | skipped_no_phone.
     */
    public function process(Schedule $schedule): string
    {
        $withPhone = array_values(array_filter(
            $this->recipients($schedule),
            fn (array $r) => filled($r['phone']),
        ));

        if ($withPhone === []) {
            $schedule->forceFill(['reminder_status' => 'skipped_no_phone', 'reminder_sent_at' => now()])->save();

            return 'skipped_no_phone';
        }

        // Not connected yet: stage (leave reminder_sent_at null so a later run can send).
        if (! $this->ringCentral->isConfigured()) {
            $schedule->forceFill(['reminder_status' => 'staged'])->save();

            return 'staged';
        }

        $sent = 0;
        $failed = 0;
        foreach ($withPhone as $r) {
            $result = $this->ringCentral->sendSms((string) $r['phone'], $this->messageFor($schedule, $r));
            ($result['success'] ?? false) ? $sent++ : $failed++;
        }

        $status = $failed === 0 ? 'sent' : ($sent > 0 ? 'partial' : 'failed');
        $schedule->forceFill(['reminder_status' => $status, 'reminder_sent_at' => now()])->save();

        return $status;
    }
}
