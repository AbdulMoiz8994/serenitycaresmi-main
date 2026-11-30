<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Phase-3 item 7: brand the error pages.
 *
 * The custom 403/404 pages pulled /images/logo/logo.svg, which is still the
 * starter template's TailAdmin logo — so hitting a bad route showed a "TailAdmin"
 * mark. Swap it for the same Serenity Cares wordmark the app chrome uses.
 */
class ErrorPageBrandingSeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $img = '<img src="/images/serenity-cares-logo.svg" alt="Serenity Cares" class="mx-auto h-12 w-auto mb-5">';
        $wordmark = '<div class="mb-5 flex flex-col items-center gap-3">'
            .'<img src="/images/serenity-cares-logo.svg" alt="Serenity Cares" class="h-14 w-14 rounded-full bg-white shadow-sm">'
            .'<div class="text-[22px] font-black tracking-tight leading-none uppercase">'
            .'<span class="text-[#0f172a]">Serenity</span><span class="text-[#E569B6]"> Cares</span></div></div>';

        foreach (['errors/404.blade.php', 'errors/403.blade.php'] as $rel) {
            $f = base_path('resources/views/'.$rel);
            if (! is_file($f)) {
                $this->missed[] = $rel.' (missing)';

                continue;
            }
            $s = file_get_contents($f);
            $s = $this->rep($s, $img, $wordmark);
            file_put_contents($f, $s);
        }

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
