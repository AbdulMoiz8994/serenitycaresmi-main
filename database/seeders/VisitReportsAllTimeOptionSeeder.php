<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Phase-2 follow-up: add an "All time" option to the Visit Reports date filter.
 *
 * The "Needs review" backlog tile now applies date_preset=all on click, but the
 * date dropdown only had Today / This week / Custom — so it displayed "Today"
 * while the table showed all-time rows. Adding the matching option makes the
 * filter state read honestly.
 */
class VisitReportsAllTimeOptionSeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $f = base_path('resources/views/pages/visit-reports/index.blade.php');
        $s = file_get_contents($f);

        if (str_contains($s, 'value="all"')) {
            $this->command?->info('All-time option already present — nothing to do.');

            return;
        }

        $search = <<<'S'
<option value="custom" @selected($filters['date_preset'] === 'custom')>Custom</option>
S;
        $replace = <<<'R'
<option value="all" @selected($filters['date_preset'] === 'all')>All time</option>
                        <option value="custom" @selected($filters['date_preset'] === 'custom')>Custom</option>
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
