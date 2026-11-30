<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Phase-3 item 8: fix the contradictory "Monthly batch — not configured" pill.
 *
 * The Background Checks page shows a greyed, disabled "Monthly batch — not
 * configured" chip directly above an emerald banner that says the SAM.gov + OIG
 * batch runs automatically every month. Make the chip agree with the banner:
 * relabel it as auto/scheduled and give it a positive (not disabled) style.
 */
class BgCheckBatchStateSeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $f = base_path('resources/views/pages/background-checks/index.blade.php');
        $s = file_get_contents($f);

        // 1. Positive style instead of greyed/disabled.
        $s = $this->rep(
            $s,
            'bg-[#f1f5f9] border border-[#e2e8f0] text-[#94a3b8] rounded-xl text-[12px] font-bold flex items-center gap-2 cursor-not-allowed',
            'bg-emerald-50 border border-emerald-200 text-emerald-700 rounded-xl text-[12px] font-bold flex items-center gap-2'
        );

        // 2. Title that matches the "runs monthly" banner.
        $s = $this->rep(
            $s,
            'title="Available once SAM.gov + OIG LEIE credentials are connected in Settings"',
            'title="SAM.gov + OIG LEIE batch runs automatically on the 1st of each month"'
        );

        // 3. Label that reads as configured, not broken.
        $s = $this->rep(
            $s,
            'Monthly batch — not configured',
            'Monthly batch — auto (1st of month)'
        );

        file_put_contents($f, $s);

        $this->command?->info("Applied {$this->applied} change(s).");
        if ($this->missed) {
            $this->command?->warn('MISSED '.count($this->missed).':');
            foreach ($this->missed as $m) {
                $this->command?->warn('   - '.$m);
            }
        }
    }

    private function rep(string $haystack, string $search, string $replace): string
    {
        if (strpos($haystack, $search) !== false) {
            $this->applied++;

            return str_replace($search, $replace, $haystack);
        }
        $this->missed[] = substr($search, 0, 60);

        return $haystack;
    }
}
