<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\Employee;
use App\Models\Schedule;
use App\Services\HHA\HHAPhase1DummyData;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Removes ONLY the rows hha:phase1-prepare created. A row is deleted only if it
 * carries the dummy marker AND matches the fixed fake identity (member id /
 * fake email). A dummy client or caregiver that has anything else attached to it
 * (a real visit, a billing row, ...) is left in place and reported.
 */
class HhaPhase1CleanupCommand extends Command
{
    protected $signature = 'hha:phase1-cleanup
        {--dry-run : List what would be deleted and delete nothing}
        {--force : Skip the confirmation question}';

    protected $description = 'Delete the HHAX Phase 1 dummy clients, caregiver and visits created by hha:phase1-prepare';

    public function handle(): int
    {
        $clients = Client::withoutGlobalScopes()
            ->whereIn('member_id', HHAPhase1DummyData::memberIds())
            ->get()
            ->filter(fn (Client $client) => HHAPhase1DummyData::isDummyClient($client))
            ->values();

        $employees = Employee::withoutGlobalScopes()
            ->where('email', HHAPhase1DummyData::CAREGIVER_EMAIL)
            ->get()
            ->filter(fn (Employee $employee) => HHAPhase1DummyData::isDummyEmployee($employee))
            ->values();

        $clientIds = $clients->pluck('id')->all();
        $employeeIds = $employees->pluck('id')->all();

        // Every schedule touching a dummy client/caregiver, including soft-deleted ones.
        $touching = Schedule::withoutGlobalScopes()
            ->where(fn ($q) => $q->whereIn('client_id', $clientIds)->orWhereIn('employee_id', $employeeIds))
            ->get();

        $dummySchedules = $touching->filter(fn (Schedule $s) => HHAPhase1DummyData::isDummySchedule($s) && $s->billing_id === null)->values();
        $foreignSchedules = $touching->reject(fn (Schedule $s) => $dummySchedules->contains('id', $s->id))->values();

        $blockedClientIds = $foreignSchedules->pluck('client_id')->intersect($clientIds)->unique()->all();
        $blockedEmployeeIds = $foreignSchedules->pluck('employee_id')->intersect($employeeIds)->unique()->all();

        $notes = [];
        foreach ($foreignSchedules as $schedule) {
            $notes[] = "Visit #{$schedule->id} is attached to a dummy row but is not an HHAX dummy visit - it is left alone and blocks its client/caregiver.";
        }

        foreach ($this->otherReferences('client_id', $clientIds) as $table => $ids) {
            $blockedClientIds = array_merge($blockedClientIds, $ids);
            $notes[] = "Table {$table} has rows for dummy client(s) ".implode(', ', $ids).' - left alone.';
        }
        foreach ($this->otherReferences('employee_id', $employeeIds) as $table => $ids) {
            $blockedEmployeeIds = array_merge($blockedEmployeeIds, $ids);
            $notes[] = "Table {$table} has rows for dummy caregiver(s) ".implode(', ', $ids).' - left alone.';
        }

        $deleteClients = $clients->reject(fn (Client $c) => in_array($c->id, $blockedClientIds, true))->values();
        $deleteEmployees = $employees->reject(fn (Employee $e) => in_array($e->id, $blockedEmployeeIds, true))->values();

        // A dummy visit may only go if both of its people are going too, or are already clean.
        $deleteSchedules = $dummySchedules;

        $rows = [];
        foreach ($deleteSchedules as $schedule) {
            $rows[] = ['Visit', $schedule->id, 'HHAX Phase 1 QA visit '.$schedule->date?->toDateString()];
        }
        foreach ($deleteClients as $client) {
            $rows[] = ['Client', $client->id, $client->first_name.' '.$client->last_name.' (member '.$client->member_id.')'];
        }
        foreach ($deleteEmployees as $employee) {
            $rows[] = ['Caregiver', $employee->id, $employee->first_name.' '.$employee->last_name.' ('.$employee->email.')'];
        }

        foreach ($notes as $note) {
            $this->warn($note);
        }

        if ($rows === []) {
            $this->info('No HHAX Phase 1 dummy rows found. Nothing to delete.');

            return self::SUCCESS;
        }

        $this->table(['Type', 'ID', 'Row'], $rows);

        if ($this->option('dry-run')) {
            $this->line('DRY RUN - nothing was deleted.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Delete these '.count($rows).' dummy rows? Real clients, caregivers and visits are not touched.', false)) {
            $this->line('Cancelled. Nothing was deleted.');

            return self::SUCCESS;
        }

        Model::withoutEvents(function () use ($deleteSchedules, $deleteClients, $deleteEmployees): void {
            DB::transaction(function () use ($deleteSchedules, $deleteClients, $deleteEmployees): void {
                foreach ($deleteSchedules as $schedule) {
                    $schedule->forceDelete();
                }
                foreach ($deleteClients as $client) {
                    $client->delete();
                }
                foreach ($deleteEmployees as $employee) {
                    $employee->delete();
                }
            });
        });

        $this->info('Deleted '.count($rows).' HHAX Phase 1 dummy rows.');

        return self::SUCCESS;
    }

    /**
     * Rows in any other table (besides schedules) that point at the dummy ids.
     * Deleting such a client/caregiver could cascade into real data, so it is blocked.
     *
     * @param  list<int>  $ids
     * @return array<string, list<int>> table => dummy ids referenced
     */
    protected function otherReferences(string $column, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $found = [];

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if ($table === 'schedules' || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            $referenced = DB::table($table)->whereIn($column, $ids)->distinct()->pluck($column)->map(fn ($id) => (int) $id)->all();
            if ($referenced !== []) {
                $found[$table] = $referenced;
            }
        }

        return $found;
    }
}
