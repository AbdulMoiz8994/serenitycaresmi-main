<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Schedule;
use App\Models\Task;
use Carbon\Carbon;

/**
 * Keeps a client's Health Risk Assessment (MICH) reflected on the calendar and
 * the task board. Entering the "date received" schedules two things:
 *   1. the assessment itself on that date, and
 *   2. an "Assessment prep" the business day before (weekends roll back to Friday).
 *
 * Each gets BOTH a calendar event (Schedule) and a task (Task) — for the client
 * and, when one is assigned, the caregiver. Idempotent: re-saving a new date
 * moves the existing events/tasks rather than piling up duplicates; clearing the
 * date removes them.
 */
class HealthRiskAssessmentScheduler
{
    private const HRA_TITLE = 'Health Risk Assessment';

    private const PREP_TITLE = 'Health Risk Assessment — Prep';

    private const HRA_TITLE_DHS = 'Assessment';

    private const PREP_TITLE_DHS = 'Assessment — Prep';

    /**
     * Sync the HRA + prep calendar events and tasks to the client's current
     * hra_date_received. Pass a null date (or a client with none) to clear them.
     *
     * @return array{received: ?string, prep: ?string}
     */
    public function sync(Client $client): array
    {
        $received = $client->hra_date_received;

        if (! $received) {
            $this->clear($client);

            return ['received' => null, 'prep' => null];
        }

        $prep = $client->hraPrepDate();
        $employeeId = optional($client->active_assignment)->employee_id
            ?? optional($client->primary_caregiver)->id;

        // Program-aware wording: DHS home visits are just "Assessment"; MICH uses
        // the coordinator's "Health Risk Assessment".
        $isDhs = $client->program_label === 'DHS';
        $title = $isDhs ? self::HRA_TITLE_DHS : self::HRA_TITLE;
        $prepTitle = $isDhs ? self::PREP_TITLE_DHS : self::PREP_TITLE;
        $noun = $isDhs ? 'Assessment' : 'Health Risk Assessment';

        $this->upsertSchedule($client, $title, $received, 'hra', $employeeId,
            $isDhs ? 'DHS assessment — home visit with the Adult Services Worker.'
                   : 'MICH Health Risk Assessment — personal-care assessment with the coordinator.');
        $this->upsertSchedule($client, $prepTitle, $prep, 'hra_prep', $employeeId,
            "Prepare the client for the {$noun} (business day before).");

        $this->upsertTask($client, $title, $received, 'hra', $employeeId,
            "{$noun} scheduled for this date — confirm attendance and paperwork.");
        $this->upsertTask($client, $prepTitle, $prep, 'hra_prep', $employeeId,
            "Remind and prepare the client for tomorrow's {$noun}.");

        return [
            'received' => $received->format('Y-m-d'),
            'prep' => $prep?->format('Y-m-d'),
        ];
    }

    private function upsertSchedule(Client $client, string $title, ?Carbon $date, string $kind, ?int $employeeId, string $description): void
    {
        if (! $date) {
            return;
        }

        // Self-healing: keep one row, drop any duplicates (guards against a
        // double-submit / retry ever creating more than one of each event).
        // NOTE: Schedule soft-deletes; withoutGlobalScopes() also drops the
        // soft-delete scope, so filter out trashed rows explicitly.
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
            'event_type' => Schedule::EVENT_OTHER,
            'date' => $date->toDateString(),
            'all_day' => true,
            'status' => Schedule::STATUS_SCHEDULED,
            'metadata' => ['kind' => $kind, 'source' => 'hra'],
        ];

        if ($existing) {
            $existing->fill($attributes)->save();
        } else {
            $attributes['created_by'] = auth()->id();
            Schedule::create($attributes);
        }
    }

    private function upsertTask(Client $client, string $title, ?Carbon $date, string $kind, ?int $employeeId, string $description): void
    {
        if (! $date) {
            return;
        }

        // Self-healing: keep one row, drop any duplicates.
        $matches = Task::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->where('title', $title)
            ->where('source', Task::SOURCE_SYSTEM)
            ->orderBy('id')
            ->get();
        $existing = $matches->shift();
        $matches->each->delete();

        $attributes = [
            'organization_id' => $client->organization_id,
            'location_id' => $client->location_id,
            'title' => $title,
            'description' => $description,
            'priority' => Task::PRIORITY_MEDIUM,
            'due_date' => $date->toDateString(),
            'client_id' => $client->id,
            'employee_id' => $employeeId,
            'source' => Task::SOURCE_SYSTEM,
        ];

        if ($existing) {
            // Don't reopen a task the team already closed; just move its due date.
            $existing->fill([
                'due_date' => $date->toDateString(),
                'employee_id' => $employeeId,
                'description' => $description,
            ])->save();
        } else {
            $attributes['status'] = Task::STATUS_TODO;
            $attributes['assignee_type'] = Task::ASSIGNEE_USER;
            $attributes['created_by'] = auth()->id();
            Task::create($attributes);
        }
    }

    private function clear(Client $client): void
    {
        $titles = [self::HRA_TITLE, self::PREP_TITLE, self::HRA_TITLE_DHS, self::PREP_TITLE_DHS];

        Schedule::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('client_id', $client->id)
            ->whereIn('title', $titles)
            ->get()
            ->each->delete();

        Task::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->where('source', Task::SOURCE_SYSTEM)
            ->whereIn('title', $titles)
            ->get()
            ->each->delete();
    }
}
