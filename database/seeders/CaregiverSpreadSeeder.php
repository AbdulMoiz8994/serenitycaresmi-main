<?php

namespace Database\Seeders;

use App\Models\CaregiverAssignment;
use App\Models\Client;
use App\Models\Schedule;
use Illuminate\Database\Seeder;

/**
 * Phase-3 item 6: spread the duplicated caregiver seed data.
 *
 * 11 caregivers were all assigned to one client (Maria Hassan, #149), so the
 * registry's "Clients served" column read "Maria Hassan" over and over. Only one
 * of them (Aisha Khan) has any visits; the other 10 are visit-less registry
 * entries. Reassign those visit-less caregivers to distinct clients that
 * currently have no caregiver, so the book of business looks real. Visit-less =>
 * nothing to orphan; Grace (#154) and Triston (#116) are left unserved on
 * purpose (their "needs caregiver" state is intentional).
 */
class CaregiverSpreadSeeder extends Seeder
{
    public function run(): void
    {
        $mariaId = 149;
        $preserve = [149, 154, 116];

        // Visit-less caregivers currently assigned to Maria (keep the ones with visits).
        $dups = CaregiverAssignment::where('client_id', $mariaId)->get()
            ->filter(fn ($a) => Schedule::where('employee_id', $a->employee_id)->count() === 0)
            ->values();

        if ($dups->isEmpty()) {
            $this->command?->info('No visit-less duplicate assignments on Maria — nothing to do.');

            return;
        }

        // Target clients: active/pending with NO caregiver assignment at all.
        $served = CaregiverAssignment::query()->pluck('client_id')->unique()->all();
        $targets = Client::query()
            ->whereIn('status', ['Active', 'Pending'])
            ->whereNotIn('id', array_merge($preserve, $served))
            ->orderBy('id')
            ->limit($dups->count())
            ->get()
            ->values();

        $moved = 0;
        foreach ($dups as $i => $a) {
            if (! isset($targets[$i])) {
                break;
            }
            $a->client_id = $targets[$i]->id;
            $a->save();
            $moved++;
            $this->command?->info("Reassigned assignment #{$a->id} -> client #{$targets[$i]->id} ({$targets[$i]->first_name} {$targets[$i]->last_name})");
        }

        $this->command?->info("Reassigned {$moved} visit-less caregiver(s) off Maria Hassan.");
    }
}
