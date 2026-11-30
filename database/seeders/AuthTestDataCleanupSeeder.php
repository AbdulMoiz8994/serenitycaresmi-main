<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Remove the sample ClientRequest rows created while testing the Authorization
 * feature. Scoped tightly to the two test clients + the templates used in
 * testing + a recent created_at, so pre-existing demo data (CountyFax,
 * MedicalNeeds, LiveInExemption, dated Aug 1-2) is never touched. Logs every
 * row before deleting.
 */
class AuthTestDataCleanupSeeder extends Seeder
{
    public function run(): void
    {
        $targets = \App\Models\ClientRequest::where(function ($q) {
            $q->where('client_id', 154)->whereIn('template', ['PriorAuthRequest', 'Note']);
        })->orWhere(function ($q) {
            $q->where('client_id', 116)->whereIn('template', ['TimeTaskRequest', 'Reassessment']);
        })->whereDate('created_at', '>=', '2026-08-10')->get();

        foreach ($targets as $t) {
            $note = substr(preg_replace('/\s+/', ' ', (string) $t->notes), 0, 70);
            $this->command?->info("DEL #{$t->id} c{$t->client_id} {$t->template}/{$t->status} :: {$note}");
        }

        $ids = $targets->pluck('id')->all();
        $n = count($ids);
        if ($n) {
            \App\Models\ClientRequest::whereIn('id', $ids)->delete();
        }
        $this->command?->info("Removed {$n} test ClientRequest record(s).");
    }
}
