<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Follow-up to ClaimLifecycleGateSeeder: its Edit 1 (@foreach -> @forelse) applied
 * but Edit 2 missed on a whitespace mismatch, leaving @forelse ... @endforeach
 * unbalanced. This closes the lifecycle loop correctly as @empty + placeholder +
 * @endforelse. Anchor uses the real indentation (16 spaces before </ol>).
 */
class ClaimLifecycleGateFixSeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $f = base_path('resources/views/pages/billing-claims-audit/show.blade.php');
        $s = file_get_contents($f);

        if (str_contains($s, '@endforelse')) {
            $this->command?->info('Loop already closed with @endforelse — nothing to do.');

            return;
        }

        $search = "@endforeach\n                </ol>";
        $replace = "@empty\n                <li class=\"text-[12px] text-[#94a3b8]\">Not submitted yet — the submission &amp; payment lifecycle appears here once the claim is billed.</li>\n                @endforelse\n                </ol>";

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
