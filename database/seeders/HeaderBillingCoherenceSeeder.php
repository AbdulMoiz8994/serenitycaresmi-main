<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * QA finding: reconcile the client-chart header "Billing" card with the Billing
 * History tab.
 *
 * The header card was driven only by $client->claimAudits, so a client like Grace
 * — who has a monthly bill ($client->billings) but no claim-audit record — showed
 * "No claims yet" in the header while the Billing History tab showed "$25 total
 * billed · 1 invoice". Add a billings fallback: when there are no claim audits but
 * there IS a bill, show the billed amount (matching the tab). Clients that DO have
 * claim audits are completely unchanged.
 */
class HeaderBillingCoherenceSeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $f = base_path('resources/views/pages/clients/show.blade.php');
        $s = file_get_contents($f);

        if (str_contains($s, '$client->billings->count() ?')) {
            $this->command?->info('Billings fallback already present — nothing to do.');

            return;
        }

        $search = <<<'S'
.' billed' : 'No claims yet'))
S;
        $replace = <<<'R'
.' billed' : ($client->billings->count() ? '$'.number_format($client->billings->sum('total_amount'), 2).' billed' : 'No claims yet')))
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
