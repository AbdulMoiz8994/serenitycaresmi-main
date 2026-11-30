<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Enable the reassessment modal's "Send & log" button even when there is no
 * coordinator/email on file (parity with the Prior Auth and Time & Task modals).
 * Removes the disabled guard and the greyed-out class conditional.
 */
class AuthReassessButtonSeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $ab = base_path('resources/views/pages/clients/tabs/authorization.blade.php');
        $a = file_get_contents($ab);

        $a = $this->rep($a, '@if(!$reassessCoord || !$reassessCoord->email) disabled @endif', '');

        $a = $this->rep($a,
            '{{ (!$reassessCoord || !$reassessCoord->email) ? \'bg-[#cbd5e1] cursor-not-allowed\' : \'bg-[#2563eb] hover:bg-[#1d4ed8]\' }}',
            'bg-[#2563eb] hover:bg-[#1d4ed8]');

        file_put_contents($ab, $a);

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
        $this->missed[] = substr($search, 0, 50);

        return $haystack;
    }
}
