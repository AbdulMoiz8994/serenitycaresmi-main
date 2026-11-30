<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * QA finding: a not-yet-submitted claim showed a completed payment lifecycle.
 *
 * On the claim detail page, the Payment Lifecycle panel renders the stored
 * $claim->lifecycle_events. For a draft / "Ready To Bill" claim (submitted_at is
 * null), that stored timeline still listed "submitted to Availity / EOB paid in
 * full / reconciled" as completed — contradicting the "Submit to Availity" button
 * and "EOB not on file yet" right above it, and with dates that predate the
 * service period.
 *
 * Display-only fix (touches NO billed/paid amounts): gate the events on
 * $claim->submitted_at and switch to @forelse, so an unsubmitted claim shows a
 * clear "not submitted yet" placeholder while submitted claims are unchanged.
 */
class ClaimLifecycleGateSeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $f = base_path('resources/views/pages/billing-claims-audit/show.blade.php');
        $s = file_get_contents($f);

        if (str_contains($s, '@forelse(($claim->submitted_at')) {
            $this->command?->info('Lifecycle gate already present — nothing to do.');

            return;
        }

        // 1. Gate the events on submitted_at; convert @foreach -> @forelse.
        $s = $this->rep(
            $s,
            '@foreach($claim->lifecycle_events ?? [] as $event)',
            '@forelse(($claim->submitted_at ? ($claim->lifecycle_events ?? []) : []) as $event)'
        );

        // 2. Close as @forelse with a placeholder for the empty (unsubmitted) case.
        //    Anchored on the lifecycle @endforeach (uniquely followed by </ol>).
        $s = $this->rep(
            $s,
            "@endforeach\n        </ol>",
            "@empty\n                <li class=\"text-[12px] text-[#94a3b8]\">Not submitted yet — the submission &amp; payment lifecycle appears here once the claim is billed.</li>\n            @endforelse\n        </ol>"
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
