<?php

namespace Database\Seeders;

use App\Models\ComplianceForm;
use Illuminate\Database\Seeder;

/**
 * READ-ONLY diagnostic. Reports, for period 2026-08:
 *  - how many ComplianceForm rows exist and their client_id span
 *  - which of them have a non-empty days array, and how many non-'worked' days
 *  - the day-item shape (keys of the first day) so we know the real state key
 * No writes. Safe to run repeatedly.
 */
class DiagComplianceSeeder extends Seeder
{
    public function run(): void
    {
        $period = '2026-08';
        $forms = ComplianceForm::query()->where('period', $period)->orderBy('client_id')->get();

        $this->command?->info("DIAG period={$period}: forms=".$forms->count());

        $clientIds = $forms->pluck('client_id')->filter()->unique()->values()->all();
        $this->command?->info('DIAG client_ids: '.implode(',', $clientIds));

        $withDays = 0;
        $withNonWorked = 0;
        $shape = null;
        $detail = [];
        foreach ($forms as $f) {
            $days = is_array($f->days) ? $f->days : [];
            if ($days) {
                $withDays++;
                if ($shape === null) {
                    $first = reset($days);
                    $shape = is_array($first) ? implode('|', array_keys($first)).' => '.json_encode($first) : gettype($first).':'.json_encode($first);
                }
                $nw = 0;
                foreach ($days as $d) {
                    $state = is_array($d) ? ($d['state'] ?? 'worked') : 'worked';
                    if ($state !== 'worked') {
                        $nw++;
                    }
                }
                if ($nw > 0) {
                    $withNonWorked++;
                    $detail[] = "cid{$f->client_id}:{$nw}";
                }
            }
        }

        $this->command?->info("DIAG withDays={$withDays} withNonWorked={$withNonWorked}");
        $this->command?->info('DIAG nonworked detail: '.(implode(' ', $detail) ?: 'none'));
        $this->command?->info('DIAG day-item shape: '.($shape ?? 'n/a'));
    }
}
