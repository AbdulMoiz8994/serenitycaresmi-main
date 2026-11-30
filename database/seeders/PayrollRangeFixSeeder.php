<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Follow-up to PayrollRangeSelectorSeeder. The main seeder's anchors for the
 * getIndexData() return array and the controller filterPayload used single
 * spaces, but the real source aligns the "=>" with padding, so four
 * replacements missed. This patches them with whitespace-free right-hand-side
 * anchors:
 *   - getIndexData return: summary / tabCounts / subtitle become range-aware,
 *     and a 'range' => $range entry is exposed to the view.
 *   - controller filterPayload: carry the ?range= query param through.
 *
 * Anchored + idempotent. Backs each file up to .bak-payrollrangefix.
 */
class PayrollRangeFixSeeder extends Seeder
{
    public function run(): void
    {
        // ---------------- service: range-aware getIndexData return ----------------
        $svc = base_path('app/Services/PayrollService.php');
        $svcMap = [
            // summary -> range-aware, and expose $range to the view
            '=> $this->summaryForPeriod($organizationId, $period),'
                => "=> \$range ? \$this->summaryForRange(\$organizationId, \$range) : \$this->summaryForPeriod(\$organizationId, \$period),\n                'range'         => \$range,",
            // tabCounts -> range-aware
            '=> $this->tabCounts($organizationId, $period),'
                => '=> $range ? $this->tabCountsForRange($organizationId, $range) : $this->tabCounts($organizationId, $period),',
            // subtitle -> range-aware
            '=> $this->buildSubtitle($organizationId, $period),'
                => '=> $range ? $this->buildRangeSubtitle($organizationId, $range) : $this->buildSubtitle($organizationId, $period),',
        ];
        $this->patch($svc, $svcMap, 'service');

        // ---------------- controller: carry range through filterPayload ----------------
        $ctl = base_path('app/Http/Controllers/PayrollController.php');
        $ctlMap = [
            "=> \$request->boolean('held'),"
                => "=> \$request->boolean('held'),\n            'range'          => \$request->query('range'),",
        ];
        $this->patch($ctl, $ctlMap, 'controller');
    }

    /**
     * @param  array<string,string>  $map
     */
    private function patch(string $file, array $map, string $label): void
    {
        if (! is_file($file)) {
            $this->command?->warn("MISSING [{$label}]: {$file}");

            return;
        }
        $src = file_get_contents($file);
        $bak = $file.'.bak-payrollrangefix';
        if (! is_file($bak)) {
            file_put_contents($bak, $src);
        }
        $applied = 0;
        $missed = [];
        foreach ($map as $s => $r) {
            if (strpos($src, $s) !== false) {
                $src = str_replace($s, $r, $src);
                $applied++;
            } else {
                $missed[] = substr($s, 0, 55);
            }
        }
        file_put_contents($file, $src);
        $msg = ucfirst($label)." \xe2\x80\x94 {$applied}/".count($map).' applied';
        if ($missed) {
            $msg .= "\n  MISSED:\n   - ".implode("\n   - ", $missed);
        }
        $this->command?->info($msg);
    }
}
