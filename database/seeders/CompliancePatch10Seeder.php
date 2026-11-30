<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Round-3 Document Hub / Monthly Compliance tweaks:
 *  A) Split the cycle picker into a Month box + a Year box (default current).
 *  B) Add a "Search all documents" button in the top-right corner.
 *  C) Hide the duplicate Upload/Search buttons inside the "Where documents live"
 *     card (one Upload button only, in the corner).
 *  D) Rename root state showBrowse -> showSearchModal.
 *  E) Turn the browse list into a centered pop-up search modal.
 *  F) Render each missing-document category as a clean single-column list.
 *
 * Anchored + idempotent; backs up to .bak-round3.
 */
class CompliancePatch10Seeder extends Seeder
{
    public function run(): void
    {
        $view = base_path('resources/views/pages/compliance/index.blade.php');
        if (! is_file($view)) {
            $this->command?->warn('CompliancePatch10 skipped: view missing.');

            return;
        }
        $src = file_get_contents($view);
        $bak = $view.'.bak-round3';
        if (! is_file($bak)) {
            file_put_contents($bak, $src);
        }

        // ---- A) picker split -----------------------------------------------
        $pickerSearch = <<<'HTML'
<select onchange="if(this.value){window.location='{{ route('compliance') }}?period='+this.value}" class="border border-[#cbd5e1] rounded-lg px-3 py-1.5 text-[13px] font-bold text-[#0f172a] bg-white text-center cursor-pointer focus:outline-none focus:border-[#2563eb]">
@for($__y = now()->year - 2; $__y <= now()->year + 2; $__y++)
@for($__m = 1; $__m <= 12; $__m++)
<option value="{{ sprintf('%04d-%02d', $__y, $__m) }}" {{ $periodValue === sprintf('%04d-%02d', $__y, $__m) ? 'selected' : '' }}>{{ \Illuminate\Support\Carbon::create($__y, $__m, 1)->format('F Y') }}</option>
@endfor
@endfor
</select>
HTML;

        $pickerReplace = <<<'HTML'
<span class="inline-flex items-center gap-1.5">
<select id="cyc-month" onchange="complianceCycleGo()" class="border border-[#cbd5e1] rounded-lg px-3 py-1.5 text-[13px] font-bold text-[#0f172a] bg-white text-center cursor-pointer focus:outline-none focus:border-[#2563eb]">
@for($__m = 1; $__m <= 12; $__m++)
<option value="{{ sprintf('%02d', $__m) }}" {{ substr($periodValue, 5, 2) === sprintf('%02d', $__m) ? 'selected' : '' }}>{{ \Illuminate\Support\Carbon::create(2000, $__m, 1)->format('F') }}</option>
@endfor
</select>
<select id="cyc-year" onchange="complianceCycleGo()" class="border border-[#cbd5e1] rounded-lg px-3 py-1.5 text-[13px] font-bold text-[#0f172a] bg-white text-center cursor-pointer focus:outline-none focus:border-[#2563eb]">
@for($__y = now()->year - 2; $__y <= now()->year + 3; $__y++)
<option value="{{ $__y }}" {{ (int) substr($periodValue, 0, 4) === $__y ? 'selected' : '' }}>{{ $__y }}</option>
@endfor
</select>
</span>
<script>function complianceCycleGo(){var m=document.getElementById('cyc-month').value;var y=document.getElementById('cyc-year').value;if(m&&y){window.location='{{ route('compliance') }}?period='+y+'-'+m;}}</script>
HTML;

        // ---- B) corner Search button ---------------------------------------
        $cornerSearch = <<<'HTML'
<button type="button" @click="tab='hub'; showSearchModal = true" class="px-5 py-2.5 bg-white border border-[#e2e8f0] text-[#475569] rounded-xl text-[12px] font-bold hover:bg-[#f8fafc] flex items-center gap-2">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                            Search all documents
                        </button>
                        <button @click="showUploadModal = true" class="px-5 py-2.5 bg-[#2563eb] text-white rounded-xl text-[12px] font-bold shadow-lg shadow-blue-100 hover:bg-[#1d4ed8] flex items-center gap-2">
HTML;

        // ---- E) search modal wrapper + panel -------------------------------
        $modalOverlay = '<div x-show="showSearchModal" x-cloak @keydown.escape.window="showSearchModal=false" class="fixed inset-0 z-[999] flex items-start justify-center p-4 pt-14 bg-gray-900/50 backdrop-blur-sm" @click.self="showSearchModal=false">';

        $modalPanel = '<div id="doc-search" x-data="documentHub(@js($hubDocuments))" class="w-full max-w-4xl bg-white border border-[#e2e8f0] rounded-2xl p-5 max-h-[85vh] overflow-y-auto shadow-2xl relative">'
            .'<button type="button" @click="showSearchModal=false" class="absolute top-4 right-5 text-gray-400 hover:text-gray-600 text-2xl leading-none z-10">&times;</button>';

        $map = [
            $pickerSearch => $pickerReplace,

            // B — add Search button before corner Upload Document.
            '<button @click="showUploadModal = true" class="px-5 py-2.5 bg-[#2563eb] text-white rounded-xl text-[12px] font-bold shadow-lg shadow-blue-100 hover:bg-[#1d4ed8] flex items-center gap-2">' => $cornerSearch,

            // C — hide the card's duplicate button row.
            '<div class="flex flex-wrap gap-2 mt-auto">' => '<div class="hidden">',

            // D — rename root state.
            'showBrowse: false,' => 'showSearchModal: false,',

            // E — browse list becomes a modal.
            '<div x-show="showBrowse" x-cloak>' => $modalOverlay,
            '<div id="doc-search" x-data="documentHub(@js($hubDocuments))" class="bg-white border border-[#e2e8f0] rounded-2xl p-5">' => $modalPanel,

            // F — single-column list for each missing-doc category.
            'class="grid sm:grid-cols-2 gap-x-6 pb-2"' => 'class="pb-2 space-y-0.5"',
        ];

        $applied = 0;
        $missed = [];
        foreach ($map as $search => $replace) {
            if (strpos($src, $search) !== false) {
                $src = str_replace($search, $replace, $src);
                $applied++;
            } else {
                $missed[] = substr($search, 0, 30);
            }
        }
        file_put_contents($view, $src);

        $msg = "CompliancePatch10 — {$applied}/".count($map).' applied';
        if ($missed) {
            $msg .= ' (MISSED: '.implode(' | ', $missed).')';
        }
        $this->command?->info($msg);
    }
}
