<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\Schedule;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Creates a monthly "Wellness call" appointment for every live-in (EVV-exempt)
 * client, since their service hours are verified by that call instead of by
 * clock-in/out. Idempotent: one wellness appointment per client per month.
 *
 * This is the SCHEDULING side (a calendar appointment with an optional SMS
 * reminder). The separate `wellness:place-monthly-calls` command is the AI
 * call-placement side; the two are complementary.
 */
class GenerateWellnessAppointmentsCommand extends Command
{
    protected $signature = 'appointments:generate-wellness
        {--org= : Only generate for one organization ID}
        {--period= : Period as YYYY-MM (defaults to the current month)}';

    protected $description = 'Create a monthly wellness-call appointment for each live-in (EVV-exempt) client.';

    public function handle(): int
    {
        $period = $this->option('period')
            ? Carbon::createFromFormat('!Y-m', (string) $this->option('period'))
            : now();
        $monthStart = $period->copy()->startOfMonth();
        $monthEnd = $period->copy()->endOfMonth();
        $target = $monthStart->copy()->addDays(6); // first week of the month

        $created = 0;
        $skipped = 0;

        Client::query()
            ->when($this->option('org'), fn ($q) => $q->where('organization_id', (int) $this->option('org')))
            ->with(['careDetails'])
            ->chunkById(100, function ($clients) use (&$created, &$skipped, $monthStart, $monthEnd, $target) {
                foreach ($clients as $client) {
                    if (! $client->isEvvExempt()) {
                        continue;
                    }

                    $exists = Schedule::query()
                        ->where('client_id', $client->id)
                        ->where('event_type', Schedule::EVENT_WELLNESS_CALL)
                        ->whereBetween('date', [$monthStart->toDateString(), $monthEnd->toDateString()])
                        ->exists();

                    if ($exists) {
                        $skipped++;

                        continue;
                    }

                    // Stagger: a caregiver serving several live-in clients must not get two
                    // calls at the same time. Take the first free 30-minute slot
                    // (10:00–16:00) on the target day for this caregiver and client.
                    $caregiverId = $client->primary_caregiver?->id;
                    $slotStart = $target->copy()->setTime(10, 0);
                    for ($i = 0; $i < 12; $i++) {
                        $candidate = $target->copy()->setTime(10, 0)->addMinutes(30 * $i);
                        if (! Schedule::conflictFor($caregiverId, $client->id, $candidate, $candidate->copy()->addMinutes(30))) {
                            $slotStart = $candidate;
                            break;
                        }
                    }

                    Schedule::forceCreate([
                        'organization_id' => $client->organization_id,
                        'client_id' => $client->id,
                        'employee_id' => $caregiverId,
                        'title' => 'Monthly wellness call',
                        'event_type' => Schedule::EVENT_WELLNESS_CALL,
                        'date' => $target->toDateString(),
                        'start_time' => $slotStart->format('H:i:s'),
                        'end_time' => $slotStart->copy()->addMinutes(30)->format('H:i:s'),
                        'status' => Schedule::STATUS_SCHEDULED,
                        'reminder_enabled' => true,
                        'reminder_recipient' => Schedule::REMINDER_CLIENT,
                        'description' => 'Auto-generated monthly wellness check for live-in (EVV-exempt) client.',
                        'metadata' => ['automation' => 'wellness-appointment'],
                        'created_by' => null,
                    ]);

                    $created++;
                }
            });

        $this->info(sprintf(
            'Wellness appointments for %s — %d created, %d already existed.',
            $monthStart->format('M Y'),
            $created,
            $skipped,
        ));

        return self::SUCCESS;
    }
}