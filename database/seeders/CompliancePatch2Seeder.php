<?php

namespace Database\Seeders;

use App\Models\ComplianceForm;
use Illuminate\Database\Seeder;

/**
 * Compliance stage 2b — per-client table:
 *  - Days Met column shows "X days missing" when a client's form has non-worked
 *    days (kept neutral, not a red flag, per the brief), else "Met ✓".
 *  - The client name links straight to that client's profile (/clients/{id}).
 * Plus a payroll-safe seed: flag a few Aug forms with a couple excused days so
 * the annotation is visible (delivered hours untouched, saved quietly).
 */
class CompliancePatch2Seeder extends Seeder
{
    public function run(): void
    {
        $view = base_path('resources/views/pages/compliance/index.blade.php');
        if (is_file($view)) {
            $src = file_get_contents($view);
            $bak = $view.'.bak-stage2';
            if (! is_file($bak)) {
                file_put_contents($bak, $src);
            }
            $applied = [];

            $daysSearch = "x-text=\"r.received ? 'Met \u{2713}' : '\u{2014}'\"";
            $daysReplace = "x-text=\"r.received ? (r.days_missing > 0 ? (r.days_missing + ' day' + (r.days_missing === 1 ? '' : 's') + ' missing') : 'Met \u{2713}') : '\u{2014}'\"";
            if (strpos($src, $daysSearch) !== false) {
                $src = str_replace($daysSearch, $daysReplace, $src);
                $applied[] = 'days';
            } else {
                $applied[] = 'days-MISSED';
            }

            $cSearch = '<span class="text-[12.5px] font-bold text-[#1e293b]" x-text="r.client"></span>';
            $cReplace = '<a :href="\'/clients/\' + r.id" class="text-[12.5px] font-bold text-[#1e293b] hover:text-[#2563eb] hover:underline" x-text="r.client"></a>';
            if (strpos($src, $cSearch) !== false) {
                $src = str_replace($cSearch, $cReplace, $src);
                $applied[] = 'link';
            } else {
                $applied[] = 'link-MISSED';
            }

            file_put_contents($view, $src);
            $this->command?->info('Stage2 view — '.implode(', ', $applied));
        }

        // Payroll-safe missing-days examples on a few Aug forms.
        $forms = ComplianceForm::query()->where('period', '2026-08')->orderBy('id')->limit(4)->get();
        $seeded = 0;
        foreach ($forms as $i => $form) {
            $days = is_array($form->days) ? $form->days : [];
            if (! $days) {
                continue;
            }
            $target = 2 + ($i % 3); // 2..4 missing days
            $flagged = 0;
            foreach ($days as $k => $d) {
                if ($flagged >= $target) {
                    break;
                }
                if (($d['state'] ?? 'worked') === 'worked') {
                    $days[$k]['state'] = 'excused';
                    $flagged++;
                }
            }
            $form->days = $days;
            $form->saveQuietly();
            $seeded++;
        }
        $this->command?->info("Stage2 data — {$seeded} Aug forms flagged with missing days.");
    }
}
