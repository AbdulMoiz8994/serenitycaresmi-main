<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Revert the ClaimLifecycle gate. The gate keyed off $claim->submitted_at, but
 * that column (and status / paid_at / eob_status) is NULL on every billing row —
 * the displayed status is computed elsewhere — so the gate wrongly hid the payment
 * lifecycle on ALL claims, including paid ones. Restore the original @foreach so
 * every claim shows its lifecycle_events again (baseline). The underlying
 * finding (a draft claim carrying a paid timeline in seed data) is left for the
 * team, since the correct discriminator needs their model knowledge.
 */
class ClaimLifecycleRevertSeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $f = base_path('resources/views/pages/billing-claims-audit/show.blade.php');
        $s = file_get_contents($f);

        if (! str_contains($s, '@forelse(($claim->submitted_at')) {
            $this->command?->info('Already reverted — nothing to do.');

            return;
        }

        // 1. @forelse gate -> original @foreach.
        $s = $this->rep(
            $s,
            '@forelse(($claim->submitted_at ? ($claim->lifecycle_events ?? []) : []) as $event)',
            '@foreach($claim->lifecycle_events ?? [] as $event)'
        );

        // 2. @empty + placeholder + @endforelse -> original @endforeach.
        $search = "@empty\n                <li class=\"text-[12px] text-[#94a3b8]\">Not submitted yet — the submission &amp; payment lifecycle appears here once the claim is billed.</li>\n                @endforelse\n                </ol>";
        $replace = "@endforeach\n                </ol>";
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
