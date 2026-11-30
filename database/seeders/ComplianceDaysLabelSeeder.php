<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Phase-1 item 3: resolve the "days missing" vs "Compliant" contradiction on the
 * Monthly Compliance table.
 *
 * The column header read "Days met" while cells read "3 days missing" next to a
 * green "Compliant" pill — three signals that fight each other. Rename the column
 * to "Visit days" and change "missing" -> "late", so "3 days late" sits coherently
 * beside "Compliant" (compliant overall, with some late visit days).
 */
class ComplianceDaysLabelSeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $f = base_path('resources/views/pages/compliance/index.blade.php');
        $s = file_get_contents($f);

        // 1. Column header: "Days met" -> "Visit days"
        $s = $this->rep(
            $s,
            '<th class="px-4 py-3.5 text-left">Days met</th>',
            '<th class="px-4 py-3.5 text-left">Visit days</th>'
        );

        // 2. Cell wording: "... + ' missing')" -> "... + ' late')"
        $s = $this->rep(
            $s,
            '(r.days_missing === 1 ? \'\' : \'s\') + \' missing\')',
            '(r.days_missing === 1 ? \'\' : \'s\') + \' late\')'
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
