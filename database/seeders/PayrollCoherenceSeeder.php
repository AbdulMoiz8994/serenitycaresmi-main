<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Payroll portal coherence fixes:
 *  1. Controller default cycle — land on the CURRENT month (where the live
 *     Ready / In-grace / Held pipeline actually is) instead of last month,
 *     which for this data is 100% Paid and gives the founder nothing to do.
 *  2. Controller guard — "Mark Processed" only makes sense once a caregiver is
 *     Ready (form verified + grace window cleared). Reject it for anything else.
 *  3. View — only render "Mark Processed" for Ready records. In-grace rows show
 *     a muted "Grace-locked" hint (the anti-fraud hold the banner says cannot be
 *     bypassed), and Pending / Awaiting-form rows show no pay action at all.
 *
 * Anchored + idempotent; single-line anchors (indentation-agnostic). Backs each
 * file up to .bak-payrollcoherence.
 */
class PayrollCoherenceSeeder extends Seeder
{
    public function run(): void
    {
        // ---------------- controller ----------------
        $ctl = base_path('app/Http/Controllers/PayrollController.php');
        $ctlMap = [
            // 1. default to the current cycle
            '$filters[\'period\'] = now()->subMonthNoOverflow()->format(\'Y-m\');'
                => '$filters[\'period\'] = now()->format(\'Y-m\');',
            // 2. only Ready caregivers can be marked processed
            '$payRecord->processed_payroll_at = now();'
                => "if (\$payRecord->status !== PayRecord::STATUS_READY) {\n            return back()->with('warning', 'Only caregivers whose grace window has cleared (status Ready) can be marked processed.');\n        }\n\n        \$payRecord->processed_payroll_at = now();",
        ];
        $this->patch($ctl, $ctlMap, 'controller');

        // ---------------- view ----------------
        $view = base_path('resources/views/pages/payroll/index.blade.php');
        $viewMap = [
            // 3a. gate the Mark Processed form to Ready records
            '<form method="POST" action="{{ route(\'payroll.mark-processed\', $record) }}" class="inline-flex">'
                => '@if($record->status === \App\Models\PayRecord::STATUS_READY)'."\n".'<form method="POST" action="{{ route(\'payroll.mark-processed\', $record) }}" class="inline-flex">',
            // 3b. close the Ready gate + add a grace-locked hint before the Hold button
            '<button type="button" @click="holdOpen = true" class="inline-flex items-center h-7 px-2.5 text-[11px] font-semibold text-[#b45309] bg-white border border-[#fde68a] rounded-lg hover:bg-[#fffbeb] transition">'
                => '@endif'."\n".'@if($record->status === \App\Models\PayRecord::STATUS_IN_GRACE)<span class="inline-flex items-center h-7 px-2.5 text-[11px] font-semibold text-[#94a3b8]" title="Anti-fraud grace window — pay is locked until it clears">Grace-locked</span>@endif'."\n".'<button type="button" @click="holdOpen = true" class="inline-flex items-center h-7 px-2.5 text-[11px] font-semibold text-[#b45309] bg-white border border-[#fde68a] rounded-lg hover:bg-[#fffbeb] transition">',
        ];
        $this->patch($view, $viewMap, 'view');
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
        $bak = $file.'.bak-payrollcoherence';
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
        $msg = ucfirst($label)." — {$applied}/".count($map).' applied';
        if ($missed) {
            $msg .= "\n  MISSED:\n   - ".implode("\n   - ", $missed);
        }
        $this->command?->info($msg);
    }
}
