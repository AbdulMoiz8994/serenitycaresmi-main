<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Schedule;
use App\Models\Task;
use Carbon\Carbon;

/**
 * Keeps a client's scheduled reassessment (typically every 6 months) reflected
 * on the calendar and the task board. Setting the reassessment date schedules:
 *   1. the reassessment itself on that date, and
 *   2. a reminder the business day before (weekends roll back to Friday).
 *
 * Each gets BOTH a calendar event (Schedule) and a task (Task). Idempotent and
 * self-healing: re-saving a new date moves the existing events/tasks rather than
 * piling up duplicates; clearing the date removes them.
 */
class ReassessmentScheduler
{
    private const TITLE = 'Reassessment';

    private const REMINDER_TITLE = 'Reassessment reminder';

    /**
     * @return array{date: ?string, reminder: ?string}
     */
    public function sync(Client $client): array
    {
        $date = $client->reassessment_date;

        if (! $date) {
            $this->clear($client);

            return ['date' => null, 'reminder' => null];
        }

        $reminder = $client->reassessmentReminderDate();
        $employeeId = optional($client->active_assignment)->employee_id
            ?? optional($client->primary_caregiver)->id;

        $this->upsertSchedule($client, self::TITLE, $date, 'reassessment', $employeeId,
            'Scheduled reassessment — confirm attendance and paperwork.');
        $this->upsertSchedule($client, self::REMINDER_TITLE, $reminder, 'reassessment_reminder', $employeeId,
            'Remind the client / caregiver about tomorrow\'s reassessment.');

        $this->upsertTask($client, self::TITLE, $date, $employeeId,
            'Reassessment scheduled for this date — confirm attendance and documentation.');
        $this->upsertTask($client, self::REMINDER_TITLE, $reminder, $employeeId,
            'Remind and prepare the client for the upcoming reassessment.');

        return [
            'date' => $date->format('Y-m-d'),
            'reminder' => $reminder?->format('Y-m-d'),
        ];
    }

    private function upsertSchedule(Client $client, string $title, ?Carbon $date, string $kind, ?int $employeeId, string $description): void
    {
        if (! $date) {
            return;
        }

        // Self-healing: keep one row, drop duplicates. Schedule soft-deletes, and
        // withoutGlobalScopes() also drops that scope, so filter trashed explicitly.
        $matches = Schedule::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('client_id', $client->id)
            ->where('title', $title)
            ->orderBy('id')
            ->get();
        $existing = $matches->shift();
        $matches->each->delete();

        $attributes = [
            'client_id' => $client->id,
            'employee_id' => $employeeId,
            'organization_id' => $client->organization_id,
            'location_id' => $client->location_id,
            'title' => $title,
            'description' => $description,
            'event_type' => Schedule::EVENT_REASSESSMENT,
            'date' => $date->toDateString(),
            'all_day' => true,
            'status' => Schedule::STATUS_SCHEDULED,
            'metadata' => ['kind' => $kind, 'source' => 'reassessment'],
        ];

        if ($existing) {
            $existing->fill($attributes)->save();
        } else {
            $attributes['created_by'] = auth()->id();
            Schedule::create($attributes);
        }
    }

    private function upsertTask(Client $client, string $title, ?Carbon $date, ?int $employeeId, string $description): void
    {
        if (! $date) {
            return;
        }

        $matches = Task::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->where('title', $title)
            ->where('source', Task::SOURCE_SYSTEM)
            ->orderBy('id')
            ->get();
        $existing = $matches->shift();
        $matches->each->delete();

        if ($existing) {
            $existing->fill([
                'due_date' => $date->toDateString(),
                'employee_id' => $employeeId,
                'description' => $description,
            ])->save();
        } else {
            Task::create([
                'organization_id' => $client->organization_id,
                'location_id' => $client->location_id,
                'title' => $title,
                'description' => $description,
                'priority' => Task::PRIORITY_MEDIUM,
                'due_date' => $date->toDateString(),
                'client_id' => $client->id,
                'employee_id' => $employeeId,
                'source' => Task::SOURCE_SYSTEM,
                'status' => Task::STATUS_TODO,
                'assignee_type' => Task::ASSIGNEE_USER,
                'created_by' => auth()->id(),
            ]);
        }
    }

    private function clear(Client $client): void
    {
        Schedule::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('client_id', $client->id)
            ->whereIn('title', [self::TITLE, self::REMINDER_TITLE])
            ->get()
            ->each->delete();

        Task::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->where('source', Task::SOURCE_SYSTEM)
            ->whereIn('title', [self::TITLE, self::REMINDER_TITLE])
            ->get()
            ->each->delete();
    }
}
