<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Phase-1 item 4: make the client Document Checklist reflect documents on file.
 *
 * The checklist was a purely manual tick-off (clients.document_checklist), so
 * demo clients read "0/7 on file" even with real documents in their folders.
 * This injects auto-detection into the checklist partial: an item is marked
 * checked when the client already has a document whose name/type matches it
 * (layered on top of any manual ticks). Grace -> 6/7 (missing only the PA letter).
 */
class DocChecklistAutodetectSeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $f = base_path('resources/views/partials/document-checklist.blade.php');
        $s = file_get_contents($f);

        if (str_contains($s, '$__autoKw')) {
            $this->command?->info('Auto-detect already present — nothing to do.');

            return;
        }

        $auto = <<<'PHPSRC'
// Auto-detect: also check an item when the client already has a matching document on file.
    $__docBlobs = $client->documents->map(fn ($d) => strtolower(trim(($d->name ?? '').' '.($d->type ?? ''))))->all();
    $__autoKw = [
        'enrollment-application' => ['enroll', 'application', 'champs'],
        'prior-authorization-letter' => ['prior auth', 'authorization letter', 'pa letter', 'approval notice'],
        'ssn' => ['ssn', 'social security'],
        'physician-order-medical' => ['physician', 'medical need', 'medical_need', 'physician order', 'doctor order'],
        'plan-of-care-assessment' => ['plan of care', 'care plan', 'care_plan', 'assessment'],
        'insurance-mco-card' => ['insurance', 'mco', 'medicaid card', 'medicare card'],
        'id' => ['state id', 'identification', 'driver license', 'driver', 'passport'],
    ];
    foreach ($checklistItems as $__it) {
        $__k = $__it['key'];
        if (! empty($initialChecked[$__k])) {
            continue;
        }
        foreach (($__autoKw[$__k] ?? []) as $__needle) {
            if ($__needle === '') {
                continue;
            }
            foreach ($__docBlobs as $__blob) {
                if (str_contains($__blob, $__needle)) {
                    $initialChecked[$__k] = true;
                    continue 3;
                }
            }
        }
    }

PHPSRC;

        $s = $this->rep(
            $s,
            '$totalCount = count($checklistItems);',
            $auto.'$totalCount = count($checklistItems);'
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
