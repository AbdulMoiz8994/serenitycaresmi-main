<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Employee;
use App\Models\PayRecord;
use App\Models\Schedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Populate the Visit Scheduling board + the calendar's "Care visits" layer with a
 * realistic week of EVV care visits so the drag-and-drop board isn't empty and the
 * clock-in / clock-out / no-show workflow is demonstrable.
 *
 * Anchored to the demo's "today" (Aug 16 2026):
 *   - earlier this week  -> Completed, with EVV actual_clock_in/out captured
 *   - one earlier visit  -> No Show (caregiver didn't clock in)
 *   - today              -> one visit Clocked In (in progress, no clock-out yet)
 *   - later this week+    -> Scheduled (upcoming)
 *
 * Uses real client<->caregiver pairs drawn from pay records so the board reflects
 * actual working relationships. Idempotent: clears its own prior demo visits first.
 */
class CareVisitScheduleSeeder extends Seeder
{
    public function run(): void
    {
        $orgId = Client::query()
            ->whereNotNull('organization_id')
            ->selectRaw('organization_id, COUNT(*) as c')
            ->groupBy('organization_id')
            ->orderByDesc('c')
            ->value('organization_id');

        if ($orgId === null) {
            $this->command?->warn('CareVisitSchedule skipped: no clients found.');

            return;
        }

        $staffId = User::where('email', 'staff@serenitycaresmi.com')->value('id')
            ?? User::where('organization_id', $orgId)->value('id');

        // Real, linked client<->caregiver pairs (one visit route per caregiver).
        $pairs = PayRecord::query()
            ->where('organization_id', $orgId)
            ->whereNotNull('employee_id')
            ->whereNotNull('client_id')
            ->orderBy('id')
            ->get(['employee_id', 'client_id'])
            ->unique('employee_id')
            ->values();

        // Fallback: pair the first caregivers with the first clients if no pay data.
        if ($pairs->isEmpty()) {
            $emps = Employee::where('organization_id', $orgId)->orderBy('id')->limit(8)->get();
            $clis = Client::where('organization_id', $orgId)->orderBy('id')->limit(8)->get();
            $pairs = $emps->values()->map(fn ($e, $i) => (object) [
                'employee_id' => $e->id,
                'client_id' => optional($clis[$i] ?? $clis->first())->id,
            ]);
        }

        $pairs = $pairs->take(8)->values();

        // Name lookups for titles.
        $clients = Client::whereIn('id', $pairs->pluck('client_id'))->get()->keyBy('id');
        $employees = Employee::whereIn('id', $pairs->pluck('employee_id'))->get()->keyBy('id');

        // Idempotent reset — remove only visits this seeder created.
        Schedule::query()
            ->where('event_type', Schedule::EVENT_CARE_VISIT)
            ->where('metadata', 'like', '%care-visit-demo%')
            ->get()
            ->each(fn ($s) => method_exists($s, 'forceDelete') ? $s->forceDelete() : $s->delete());

        $today = Carbon::create(2026, 8, 16); // demo "today" (Sunday)

        // Visit-day templates: offset from Mon Aug 10, start hour, duration hours.
        // Spread each caregiver across a past visit, (some) today, and an upcoming one.
        $dates = [
            '2026-08-10', '2026-08-11', '2026-08-12', '2026-08-13', '2026-08-14',
            '2026-08-15', '2026-08-16', '2026-08-17', '2026-08-18', '2026-08-19',
            '2026-08-20', '2026-08-21',
        ];

        $created = 0;
        $noShowAssigned = false;
        $clockedInAssigned = false;

        foreach ($pairs as $i => $pair) {
            $clientName = $this->personName($clients->get($pair->client_id));
            // Three visits per caregiver, spread across the fortnight.
            $picks = [$i % 5, ($i % 3) + 6, ($i % 4) + 8];

            foreach (array_unique($picks) as $slot) {
                $date = $dates[$slot] ?? $dates[0];
                $startHour = 8 + (($i + $slot) % 5); // 8:00–12:00 starts
                $start = Carbon::parse($date)->setTime($startHour, 0);
                $end = $start->copy()->addHours(2);
                $dateOnly = $start->toDateString();

                $status = Schedule::STATUS_SCHEDULED;
                $clockIn = null;
                $clockOut = null;
                $evv = false;
                $notes = null;

                if ($start->lt($today)) {
                    // Past visit — completed with EVV, unless we tag one as a no-show.
                    if (! $noShowAssigned && $i === 2) {
                        $status = Schedule::STATUS_NO_SHOW;
                        $notes = ['summary' => 'No answer at the door; two call attempts, no response. Supervisor + family notified. Rescheduled.'];
                        $noShowAssigned = true;
                    } else {
                        $status = Schedule::STATUS_COMPLETED;
                        $clockIn = $start->copy()->addMinutes(3);
                        $clockOut = $end->copy()->addMinutes(4);
                        $evv = true;
                        $notes = ['summary' => 'Personal care + light housekeeping completed. Client stable, no concerns. Meds reminder given.'];
                    }
                } elseif ($dateOnly === $today->toDateString() && ! $clockedInAssigned) {
                    // One live, in-progress visit for today.
                    $status = Schedule::STATUS_CLOCKED_IN;
                    $clockIn = $start->copy()->addMinutes(2);
                    $evv = true;
                    $clockedInAssigned = true;
                }

                $visit = new Schedule;
                $visit->organization_id = $orgId;
                $visit->event_type = Schedule::EVENT_CARE_VISIT;
                $visit->client_id = $pair->client_id;
                $visit->employee_id = $pair->employee_id;
                $visit->title = 'Care visit — '.$clientName;
                $visit->date = $dateOnly;
                $visit->start_at = $start;
                $visit->end_at = $end;
                $visit->all_day = false;
                $visit->status = $status;
                $visit->evv_status = $evv;
                $visit->actual_clock_in = $clockIn;
                $visit->actual_clock_out = $clockOut;
                $visit->visit_notes = $notes;
                $visit->created_by = $staffId;
                $visit->metadata = ['seeded' => 'care-visit-demo'];
                $visit->save();
                $created++;
            }
        }

        $this->command?->info("CareVisitSchedule — seeded {$created} care visits across "
            .$pairs->count().' caregivers (Completed w/ EVV, 1 No Show, 1 Clocked In, upcoming Scheduled).');
    }

    protected function personName($model): string
    {
        if (! $model) {
            return 'Client';
        }
        $name = trim((string) ($model->first_name ?? '').' '.(string) ($model->last_name ?? ''));

        return $name !== '' ? $name : ('Client #'.$model->id);
    }
}
