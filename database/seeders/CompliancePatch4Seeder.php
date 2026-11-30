<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Compliance stage 2c — final "no Late anywhere" cleanup on the progress-bar
 * legend and the filter chips, matching the header/card wording done in stage 1.
 *
 *  - Filter chips: drop the "Late" chip, rename "Pending" -> "Missing / pending".
 *  - Progress-bar legend: remove the amber "Late 0" item, rename "Pending" ->
 *    "Missing / pending".
 *
 * The filter JS needs no change: `pending` was `!r.received && !r.late`, and
 * `r.late` is always false now, so it already equals `!r.received`. The dead
 * `case 'late'` is left as unreachable no-op code (no chip/card emits 'late').
 *
 * Backs up to *.bak-stage2c, anchored + idempotent.
 */
class CompliancePatch4Seeder extends Seeder
{
    public function run(): void
    {
        $view = base_path('resources/views/pages/compliance/index.blade.php');
        if (! is_file($view)) {
            $this->command?->warn('CompliancePatch4 skipped: view missing.');

            return;
        }
        $src = file_get_contents($view);
        $bak = $view.'.bak-stage2c';
        if (! is_file($bak)) {
            file_put_contents($bak, $src);
        }

        $map = [
            // A — chip row: remove Late chip, relabel Pending.
            "[['All','all'],['Received','received'],['Pending','pending'],['Late','late'],['DHS','dhs'],['MICH','mich']]" =>
                "[['All','all'],['Received','received'],['Missing / pending','pending'],['DHS','dhs'],['MICH','mich']]",

            // B — legend: drop the amber "Late N" item entirely.
            '<span><span class="inline-block w-2.5 h-2.5 rounded bg-amber-500 mr-1.5 align-middle"></span>Late {{ $monthlyKpis[\'late\'] }}</span>' => '',

            // C — legend: relabel the grey "Pending N" item.
            "Pending {{ \$monthlyKpis['pending'] }}</span>" =>
                "Missing / pending {{ \$monthlyKpis['pending'] }}</span>",
        ];

        $applied = 0;
        $missed = [];
        foreach ($map as $search => $replace) {
            if (strpos($src, $search) !== false) {
                $src = str_replace($search, $replace, $src);
                $applied++;
            } else {
                $missed[] = substr($search, 0, 20);
            }
        }
        file_put_contents($view, $src);

        $msg = "CompliancePatch4 — {$applied}/".count($map).' applied';
        if ($missed) {
            $msg .= ' (missed: '.implode(' | ', $missed).')';
        }
        $this->command?->info($msg);
    }
}
