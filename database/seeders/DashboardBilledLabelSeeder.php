<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Phase-1 item 5: reconcile the cross-page billing figures.
 *
 * The Dashboard "Billed (Jul)" tile shows the last COMPLETED cycle while the
 * Billing page shows the in-progress August cycle — both correct, but side by
 * side they read as drift. Relabel the tile "Billed · last cycle (Jul)" so it is
 * unmistakably the prior closed cycle, not the current month.
 */
class DashboardBilledLabelSeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $f = base_path('app/Http/Controllers/DashboardController.php');
        $s = file_get_contents($f);

        $search = <<<'S'
'label' => 'Billed (' . $financialPeriod->format('M') . ')',
S;
        $replace = <<<'R'
'label' => 'Billed · last cycle (' . $financialPeriod->format('M') . ')',
R;

        $s = $this->rep($s, $search, $replace);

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
