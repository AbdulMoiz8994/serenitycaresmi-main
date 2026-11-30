<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Compliance stage 2a — replace the fixed 3-month preset buttons on the cycle
 * row with a wide-open month + year dropdown (any month, past or future),
 * defaulting to the currently-viewed cycle. The ← / → arrows stay.
 */
class CompliancePickerSeeder extends Seeder
{
    public function run(): void
    {
        $view = base_path('resources/views/pages/compliance/index.blade.php');
        if (! is_file($view)) {
            $this->command?->warn('CompliancePicker skipped: view missing.');

            return;
        }
        $src = file_get_contents($view);
        $bak = $view.'.bak-picker';
        if (! is_file($bak)) {
            file_put_contents($bak, $src);
        }

        $labelSpan = '<span class="border border-[#cbd5e1] rounded-lg px-3 py-1.5 text-[13px] font-bold text-[#0f172a] min-w-[116px] text-center">{{ $cycleLabel }}</span>';

        $dropdown = '<select onchange="if(this.value){window.location=\'{{ route(\'compliance\') }}?period=\'+this.value}" '
            .'class="border border-[#cbd5e1] rounded-lg px-3 py-1.5 text-[13px] font-bold text-[#0f172a] bg-white text-center cursor-pointer focus:outline-none focus:border-[#2563eb]">'
            ."\n"
            .'@for($__y = now()->year - 2; $__y <= now()->year + 2; $__y++)'
            ."\n"
            .'@for($__m = 1; $__m <= 12; $__m++)'
            ."\n"
            .'<option value="{{ sprintf(\'%04d-%02d\', $__y, $__m) }}" {{ $periodValue === sprintf(\'%04d-%02d\', $__y, $__m) ? \'selected\' : \'\' }}>{{ \Illuminate\Support\Carbon::create($__y, $__m, 1)->format(\'F Y\') }}</option>'
            ."\n"
            .'@endfor'
            ."\n"
            .'@endfor'
            ."\n"
            .'</select>';

        $applied = [];
        if (strpos($src, $labelSpan) !== false) {
            $src = str_replace($labelSpan, $dropdown, $src);
            $applied[] = 'dropdown';
        } else {
            $applied[] = 'dropdown-MISSED';
        }

        // Neutralise the preset month buttons (the dropdown replaces them).
        if (strpos($src, '@foreach($periodOptions as $opt)') !== false) {
            $src = str_replace('@foreach($periodOptions as $opt)', '@foreach([] as $opt)', $src);
            $applied[] = 'presets-off';
        } else {
            $applied[] = 'presets-MISSED';
        }

        file_put_contents($view, $src);
        $this->command?->info('CompliancePicker — '.implode(', ', $applied));
    }
}
