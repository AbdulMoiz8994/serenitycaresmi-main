<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Status;
use Illuminate\Database\Seeder;

/**
 * Follow-up to SafeCleanupSeeder: the discharge set the legacy `status` string
 * column but not `status_id`, and the app's status accessor prefers the Status
 * record. So the Census (queries the column) read the discharge while the
 * Clients page / Dashboard (read the accessor) did not — 118 vs 120. This
 * aligns status_id to the Discharged Status record for any client whose column
 * already says Discharged, so every page agrees.
 */
class StatusIdFixSeeder extends Seeder
{
    public function run(): void
    {
        $discharged = Status::query()
            ->whereRaw('LOWER(name) = ?', ['discharged'])
            ->orderByRaw("CASE WHEN entity_type = 'client' THEN 0 ELSE 1 END")
            ->first();

        if (! $discharged) {
            $this->command?->warn('No Discharged status found — nothing changed.');

            return;
        }

        $clients = Client::withoutGlobalScopes()->where('status', 'Discharged')->get();
        $fixed = 0;

        foreach ($clients as $client) {
            if ((int) $client->status_id !== (int) $discharged->id) {
                $client->status_id = $discharged->id;
                $client->save();
                $fixed++;
            }
        }

        $this->command?->info("StatusIdFix — aligned status_id on {$fixed} discharged client(s) (status #{$discharged->id}).");
    }
}
