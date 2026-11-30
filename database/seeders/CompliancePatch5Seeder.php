<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Compliance stage 2d — fix the "Missing / pending" chip filter.
 *
 * The per-row `late` flag is still true for the 24 past-cutoff clients (only the
 * aggregate KPI was zeroed in stage 1). The pending filter was
 * `!r.received && !r.late`, which excluded every one of those 24 → the chip
 * showed "No records". Per the brief, late rolls INTO Missing/Pending, so the
 * filter must ignore `late` entirely: `ok = !r.received`.
 *
 * Backs up to *.bak-stage2d, anchored + idempotent.
 */
class CompliancePatch5Seeder extends Seeder
{
    public function run(): void
    {
        $view = base_path('resources/views/pages/compliance/index.blade.php');
        if (! is_file($view)) {
            $this->command?->warn('CompliancePatch5 skipped: view missing.');

            return;
        }
        $src = file_get_contents($view);
        $bak = $view.'.bak-stage2d';
        if (! is_file($bak)) {
            file_put_contents($bak, $src);
        }

        $search = 'ok = !r.received && !r.late;';
        $replace = 'ok = !r.received;';

        if (strpos($src, $search) !== false) {
            $src = str_replace($search, $replace, $src);
            file_put_contents($view, $src);
            $this->command?->info('CompliancePatch5 — pending filter fixed (ignores late).');
        } else {
            $this->command?->warn('CompliancePatch5 — anchor not found, no change.');
        }
    }
}
