<?php

namespace Database\Seeders;

use App\Models\CareDetail;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * One-off demo fix: 59 of 123 authorizations had end_dates clustered in the
 * past, so the Service-Stop Risk report showed more than half of all clients as
 * "service stopped" while they were still being billed. This resets end_dates
 * to a realistic spread — ~80% current, ~10% expiring within 30 days, ~10%
 * recently expired — so the risk report reads sensibly. start_dates are left
 * alone, so every authorization still covers the recent billing months.
 *
 * Idempotent: dates are assigned deterministically by row index.
 */
class AuthorizationDatesRefreshSeeder extends Seeder
{
    public function run(): void
    {
        $details = CareDetail::query()->orderBy('id')->get()->values();
        $now = Carbon::now();
        $current = 0;
        $expiring = 0;
        $expired = 0;

        foreach ($details as $i => $cd) {
            $r = $i % 10;
            if ($r <= 7) {
                // Current / future — 45 to ~224 days out.
                $cd->end_date = $now->copy()->addDays(45 + (($i * 7) % 180))->toDateString();
                $current++;
            } elseif ($r === 8) {
                // Expiring within 30 days.
                $cd->end_date = $now->copy()->addDays(3 + (($i * 3) % 27))->toDateString();
                $expiring++;
            } else {
                // Recently expired — 2 to ~19 days ago.
                $cd->end_date = $now->copy()->subDays(2 + (($i * 2) % 18))->toDateString();
                $expired++;
            }
            $cd->save();
        }

        $this->command?->info("Refreshed {$details->count()} authorization end-dates — current={$current}, expiring≤30d={$expiring}, expired={$expired}.");
    }
}
