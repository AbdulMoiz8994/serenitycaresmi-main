<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Schedule;
use App\Models\Status;
use App\Services\HHA\HHAPhase1DummyData;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Creates the obviously-fake rows that HHAeXchange Phase 1 sandbox scenarios
 * 2-001..10-001 must use, so real caregiver/client data is never sent to HHAX.
 *
 * Additive and idempotent. Writes with model events switched off so nothing
 * (activity log, notifications, HHA sync, claims) can fire on create.
 */
class HhaPhase1PrepareCommand extends Command
{
    protected $signature = 'hha:phase1-prepare
        {--dry-run : Show what would be created or updated and write nothing}';

    protected $description = 'Create the 5 HHAX QA dummy clients, 1 dummy caregiver and 2 completed dummy visits for Phase 1 sandbox testing';

    /** @var list<array{type: string, id: int|string|null, label: string, action: string}> */
    protected array $rows = [];

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');

        $org = Organization::query()->orderBy('id')->first();
        if (! $org) {
            $this->error('No organization exists in this database. hha:phase1-prepare never creates one. Set up the agency first, then re-run.');

            return self::FAILURE;
        }

        $location = Location::query()->where('is_active', true)->orderBy('id')->first()
            ?? Location::query()->orderBy('id')->first();

        $conflicts = $this->findConflicts($org);
        if ($conflicts !== []) {
            foreach ($conflicts as $conflict) {
                $this->error($conflict);
            }
            $this->error('Nothing was written. These rows already exist but are not marked as HHAX Phase 1 dummies, so this command will not touch them.');

            return self::FAILURE;
        }

        $this->rows = [];

        $apply = function () use ($org, $location, $dry): array {
            $clients = $this->prepareClients($org, $location, $dry);
            $employee = $this->prepareCaregiver($org, $location, $dry);
            $schedules = $this->prepareSchedules($org, $location, $employee, $clients, $dry);

            return [$clients, $employee, $schedules];
        };

        // Events off: no LogsActivity row, observer, notification or HHA sync can run.
        $run = fn () => Model::withoutEvents($apply);

        [$clients, $employee, $schedules] = $dry ? $run() : DB::transaction($run);

        $this->line($dry ? 'DRY RUN - nothing was written.' : 'Prepared HHAX Phase 1 dummy data.');
        $this->line('Organization: #'.$org->id.' (existing, not modified)');
        $this->line('Location: '.($location ? '#'.$location->id.' '.$location->name.' (existing, not modified)' : 'none found (dummy rows get no location)'));
        $this->newLine();
        $this->table(['Type', 'ID', 'Row', 'Action'], array_map(
            fn (array $row) => [$row['type'], $row['id'] ?? '-', $row['label'], $row['action']],
            $this->rows,
        ));

        if ($dry) {
            $this->newLine();
            $this->line('Run again without --dry-run to create these rows.');

            return self::SUCCESS;
        }

        $this->printFollowUp($employee, $schedules);

        return self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    protected function findConflicts(Organization $org): array
    {
        $conflicts = [];

        foreach (HHAPhase1DummyData::memberIds() as $memberId) {
            $existing = Client::withoutGlobalScopes()
                ->where('organization_id', $org->id)
                ->where('member_id', $memberId)
                ->first();

            if ($existing && ! HHAPhase1DummyData::isDummyClient($existing)) {
                $conflicts[] = "Client #{$existing->id} already uses member id {$memberId} but is not an HHAX QA dummy.";
            }
        }

        $employee = Employee::withoutGlobalScopes()
            ->where('organization_id', $org->id)
            ->where('email', HHAPhase1DummyData::CAREGIVER_EMAIL)
            ->first();

        if ($employee && ! HHAPhase1DummyData::isDummyEmployee($employee)) {
            $conflicts[] = "Employee #{$employee->id} uses the dummy caregiver email but is not marked as an HHAX dummy.";
        }

        return $conflicts;
    }

    /**
     * Only set when an existing location was found: office_location is NOT NULL with a
     * database default, and location_id stays null rather than inventing a location.
     *
     * @return array<string, mixed>
     */
    protected function locationColumns(?Location $location): array
    {
        return $location ? ['location_id' => $location->id, 'office_location' => $location->name] : [];
    }

    /**
     * @return array<string, Client> keyed by member id (unsaved models in dry-run)
     */
    protected function prepareClients(Organization $org, ?Location $location, bool $dry): array
    {
        $statusId = Status::query()
            ->whereRaw('LOWER(entity_type) = ?', ['client'])
            ->where('name', 'Discharged')
            ->value('id');

        $clients = [];

        foreach (HHAPhase1DummyData::patients() as $patient) {
            $attributes = array_merge(HHAPhase1DummyData::clientColumns($patient), [
                'organization_id' => $org->id,
                // Not 'Active': keeps dummy members out of the monthly eligibility
                // re-check (which sends member ids to the clearinghouse).
                'status' => 'Discharged',
                'status_id' => $statusId,
                'mco_name' => HHAPhase1DummyData::CLIENT_MARKER,
            ], $this->locationColumns($location));

            $client = Client::withoutGlobalScopes()
                ->where('organization_id', $org->id)
                ->where('member_id', $patient['member_id'])
                ->first() ?? new Client;

            $action = $client->exists ? 'unchanged' : 'create';
            $client->forceFill($attributes);
            if ($client->exists && $client->isDirty()) {
                $action = 'update';
            }

            if (! $dry && ($action !== 'unchanged')) {
                $client->save();
            }

            $this->rows[] = [
                'type' => 'Client',
                'id' => $client->id,
                'label' => $patient['first_name'].' '.$patient['last_name'].' (member '.$patient['member_id'].')',
                'action' => $action,
            ];

            $clients[$patient['member_id']] = $client;
        }

        return $clients;
    }

    protected function prepareCaregiver(Organization $org, ?Location $location, bool $dry): Employee
    {
        $employee = Employee::withoutGlobalScopes()
            ->where('organization_id', $org->id)
            ->where('email', HHAPhase1DummyData::CAREGIVER_EMAIL)
            ->first() ?? new Employee;

        $attributes = array_merge(HHAPhase1DummyData::caregiverColumns(), [
            'organization_id' => $org->id,
        ], $this->locationColumns($location));

        $metadata = is_array($employee->metadata) ? $employee->metadata : [];
        $attributes['metadata'] = array_merge($metadata, [HHAPhase1DummyData::MARKER => true]);

        $action = $employee->exists ? 'unchanged' : 'create';
        $employee->forceFill($attributes);
        if ($employee->exists && $employee->isDirty()) {
            $action = 'update';
        }

        if (! $dry && $action !== 'unchanged') {
            $employee->save();
        }

        $this->rows[] = [
            'type' => 'Caregiver',
            'id' => $employee->id,
            'label' => $employee->first_name.' '.$employee->last_name.' ('.$employee->email.')',
            'action' => $action,
        ];

        return $employee;
    }

    /**
     * @param  array<string, Client>  $clients
     * @return list<Schedule>
     */
    protected function prepareSchedules(Organization $org, ?Location $location, Employee $employee, array $clients, bool $dry): array
    {
        $plan = [
            ['key' => 'visit-1', 'member_id' => '911111111', 'days_ago' => 3],
            ['key' => 'visit-2', 'member_id' => '922222222', 'days_ago' => 2],
        ];

        $schedules = [];

        foreach ($plan as $visit) {
            $client = $clients[$visit['member_id']];

            $schedule = null;
            if ($employee->exists && $client->exists) {
                $schedule = Schedule::withoutGlobalScopes()
                    ->where('organization_id', $org->id)
                    ->where('employee_id', $employee->id)
                    ->where('client_id', $client->id)
                    ->where('metadata->hhax_phase1_key', $visit['key'])
                    ->first();
            }

            $action = 'unchanged';

            if (! $schedule) {
                $action = 'create';
                $date = now()->subDays($visit['days_ago'])->toDateString();
                $schedule = (new Schedule)->forceFill([
                    'organization_id' => $org->id,
                    'location_id' => $location?->id,
                    'client_id' => $client->id,
                    'employee_id' => $employee->id,
                    'title' => 'HHAX Phase 1 QA visit',
                    'event_type' => Schedule::EVENT_CARE_VISIT,
                    'date' => $date,
                    'start_time' => '09:00:00',
                    'end_time' => '13:00:00',
                    'start_at' => $date.' 09:00:00',
                    'end_at' => $date.' 13:00:00',
                    'timezone' => config('app.timezone', 'UTC'),
                    'actual_clock_in' => $date.' 09:00:00',
                    'actual_clock_out' => $date.' 13:00:00',
                    'total_hours' => 4.00,
                    'status' => Schedule::STATUS_COMPLETED,
                    // false keeps the hourly hha:sync-evv job from picking these up.
                    'evv_status' => false,
                    'clock_in_latitude' => 42.3314,
                    'clock_in_longitude' => -83.0458,
                    'clock_out_latitude' => 42.3314,
                    'clock_out_longitude' => -83.0458,
                    'metadata' => [
                        HHAPhase1DummyData::MARKER => true,
                        'hhax_phase1_key' => $visit['key'],
                    ],
                ]);

                if (! $dry) {
                    $schedule->save();
                }
            }

            $this->rows[] = [
                'type' => 'Visit',
                'id' => $schedule->id,
                'label' => $visit['key'].' '.($schedule->date?->toDateString() ?? '').' 09:00-13:00 for member '.$visit['member_id'],
                'action' => $action,
            ];

            $schedules[] = $schedule;
        }

        return $schedules;
    }

    /**
     * @param  list<Schedule>  $schedules
     */
    protected function printFollowUp(Employee $employee, array $schedules): void
    {
        [$visitOne, $visitTwo] = $schedules;

        $this->newLine();
        $this->info('Run the scenarios in this order, one command at a time. Only the dummy rows above are used:');
        $this->line("  php artisan hha:phase1-test 2-001 --employee-id={$employee->id}");
        $this->line("  php artisan hha:phase1-test 3-001 --employee-id={$employee->id}");
        $this->line("  php artisan hha:phase1-test 4-001 --schedule-id={$visitOne->id}");
        $this->line('  php artisan hha:phase1-test 4-002 --transaction-id=<transaction id printed by 4-001>');
        $this->line("  php artisan hha:phase1-test 5-001 --schedule-id={$visitTwo->id}");
        $this->line('  php artisan hha:phase1-test 5-002 --transaction-id=<transaction id printed by 5-001>');
        $this->line("  php artisan hha:phase1-test 6-001 --schedule-id={$visitOne->id}");
        $this->line("  php artisan hha:phase1-test 7-001 --schedule-id={$visitTwo->id} --evvmsid=<evvmsid printed by 5-002>");
        $this->line('  php artisan hha:phase1-test 8-001 --evvmsid=<evvmsid printed by 5-002>');
        $this->line("  php artisan hha:phase1-test 9-001 --employee-id={$employee->id}");
        $this->line("  php artisan hha:phase1-test 10-001 --employee-id={$employee->id}");
        $this->newLine();
        $this->line('When HHAX has signed off: php artisan hha:phase1-cleanup --dry-run, then php artisan hha:phase1-cleanup');
    }
}
