<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Document Hub view rework:
 *  A) root x-data gains showBrowse / docName / open + an attachFor() method
 *  B) the upload modal's Document Name field binds to docName (so inline Attach
 *     can pre-fill it)
 *  C) the ICHAT needs-attention row is removed (Background Checks owns it) and a
 *     new full-width "Outstanding documents" section is added: 5 expandable
 *     missing-document categories, each listing the people, with a name that
 *     links to their chart/profile and an Attach button that opens the pre-filled
 *     upload modal
 *  D) the big "Browse all documents" list is hidden until "Search all documents"
 *     is clicked
 *
 * Anchored + idempotent; backs the view up to .bak-dochub2.
 */
class CompliancePatch7Seeder extends Seeder
{
    public function run(): void
    {
        $view = base_path('resources/views/pages/compliance/index.blade.php');
        if (! is_file($view)) {
            $this->command?->warn('CompliancePatch7 skipped: view missing.');

            return;
        }
        $src = file_get_contents($view);
        $bak = $view.'.bak-dochub2';
        if (! is_file($bak)) {
            file_put_contents($bak, $src);
        }

        $card = <<<'HTML'
<div class="bg-white border border-[#e2e8f0] rounded-2xl p-5" x-cloak x-show="tab==='hub'">
                <div class="flex items-center justify-between mb-3 flex-wrap gap-2">
                    <h4 class="text-[15px] font-bold text-[#0f172a]">Outstanding documents — needs attention</h4>
                    <span class="text-[11px] text-[#94a3b8]">Click a name to open their chart · Attach files it to their profile</span>
                </div>
                <div class="divide-y divide-[#f1f5f9]">
                    @foreach($missingDocs as $cat)
                        @if($cat['count'] === 0) @continue @endif
                        <div class="py-1">
                            <button type="button" @click="open === '{{ $cat['key'] }}' ? open = '' : open = '{{ $cat['key'] }}'" class="w-full flex items-center gap-3 py-2 -mx-2 px-2 rounded-lg hover:bg-gray-50/70 transition group">
                                <span class="text-[13px] font-bold text-[#334155] group-hover:text-[#2563eb]">{{ $cat['label'] }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $cat['tone'] === 'red' ? 'bg-red-50 text-red-700' : 'bg-amber-50 text-amber-700' }}">{{ $cat['count'] }}</span>
                                <span class="ml-auto text-[11px] text-[#94a3b8]" x-text="open === '{{ $cat['key'] }}' ? 'Hide' : 'View'"></span>
                                <svg class="w-4 h-4 text-[#cbd5e1] transition-transform" :class="open === '{{ $cat['key'] }}' ? 'rotate-90' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 5l7 7-7 7"/></svg>
                            </button>
                            <div x-show="open === '{{ $cat['key'] }}'" x-cloak class="grid sm:grid-cols-2 gap-x-6 pb-2">
                                @foreach($cat['people'] as $p)
                                    <div class="flex items-center gap-2 py-1.5 px-2 rounded-lg hover:bg-blue-50/60 transition group">
                                        <a href="{{ $p['url'] }}" class="flex-1 min-w-0 flex items-center gap-2">
                                            <span class="w-6 h-6 shrink-0 rounded-full bg-gradient-to-br from-slate-400 to-slate-600 text-white text-[9px] font-bold flex items-center justify-center">{{ strtoupper(mb_substr($p['name'], 0, 1)) }}</span>
                                            <span class="text-[12.5px] font-bold text-[#1e293b] group-hover:text-[#2563eb] group-hover:underline truncate">{{ $p['name'] }}</span>
                                            <span class="text-[10.5px] text-[#94a3b8] truncate hidden sm:inline">{{ $p['detail'] }}</span>
                                        </a>
                                        <button type="button" data-type="{{ $p['type'] }}" data-id="{{ $p['id'] }}" data-name="{{ $p['name'] }}" data-doc="{{ $cat['doc'] }}" @click="attachFor($event.currentTarget.dataset)" class="shrink-0 inline-flex items-center gap-1 px-2.5 py-1 rounded-md bg-[#2563eb] text-white text-[10.5px] font-bold hover:bg-[#1d4ed8] transition">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M12 4v16m8-8H4"/></svg>
                                            Attach
                                        </button>
                                    </div>
                                @endforeach
                                @if($cat['count'] > count($cat['people']))
                                    <p class="text-[11px] text-[#94a3b8] px-2 py-1">+ {{ $cat['count'] - count($cat['people']) }} more not shown</p>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Global document search --}}
HTML;

        $map = [
            // A1 — root state additions.
            '        showUploadModal: false,' =>
                "        showUploadModal: false,\n".
                "        showBrowse: false,\n".
                "        docName: '',\n".
                "        open: '{{ \$missingDocs[0]['key'] ?? '' }}',",

            // A2 — attachFor() method (opens the pre-filled upload modal).
            "selectSubject(s) { this.subjectId = String(s.id); this.subjectQuery = s.label + ' (#' + s.id + ')'; this.showSubjectOptions = false; }," =>
                "selectSubject(s) { this.subjectId = String(s.id); this.subjectQuery = s.label + ' (#' + s.id + ')'; this.showSubjectOptions = false; },\n".
                "        attachFor(ds) { this.subjectType = ds.type; this.subjectId = String(ds.id); this.subjectQuery = ds.name + ' (#' + ds.id + ')'; this.docName = ds.doc || ''; this.showSubjectOptions = false; this.showUploadModal = true; },",

            // B — bind the Document Name field so Attach can pre-fill it.
            '<input type="text" name="name" required placeholder="e.g. Drivers License, Medical Clearance"' =>
                '<input type="text" name="name" x-model="docName" required placeholder="e.g. Drivers License, Medical Clearance"',

            // C1 — remove the ICHAT needs-attention row.
            "['ICHAT expiring ≤30d', \$needsAttention['ichat_expiring'], 'amber', route('background-checks')]," => '',

            // C2 — inject the Outstanding-documents section before the browse list.
            '{{-- Global document search --}}' => $card,

            // D1a — wrap the browse list so it can be toggled.
            '<div id="doc-search" x-data="documentHub(@js($hubDocuments))" class="bg-white border border-[#e2e8f0] rounded-2xl p-5">' =>
                "<div x-show=\"showBrowse\" x-cloak>\n            <div id=\"doc-search\" x-data=\"documentHub(@js(\$hubDocuments))\" class=\"bg-white border border-[#e2e8f0] rounded-2xl p-5\">",

            // D1b — close the toggle wrapper before Critical Issues.
            '{{-- Critical Issues --}}' =>
                "</div>\n\n            {{-- Critical Issues --}}",

            // D2 — Search all documents now reveals the browse list + scrolls to it.
            '<a href="#doc-search" class="inline-flex items-center gap-1.5 px-4 py-2 bg-white border border-[#e2e8f0] text-[#475569] rounded-xl text-[12px] font-bold hover:bg-[#f8fafc]">' =>
                '<a href="#doc-search" @click.prevent="showBrowse = true; $nextTick(() => { const el = document.getElementById(\'doc-search\'); if (el) el.scrollIntoView({behavior:\'smooth\'}); })" class="inline-flex items-center gap-1.5 px-4 py-2 bg-white border border-[#e2e8f0] text-[#475569] rounded-xl text-[12px] font-bold hover:bg-[#f8fafc]">',
        ];

        $applied = 0;
        $missed = [];
        foreach ($map as $search => $replace) {
            if (strpos($src, $search) !== false) {
                $src = str_replace($search, $replace, $src);
                $applied++;
            } else {
                $missed[] = substr($search, 0, 28);
            }
        }
        file_put_contents($view, $src);

        $msg = "CompliancePatch7 — {$applied}/".count($map).' applied';
        if ($missed) {
            $msg .= ' (MISSED: '.implode(' | ', $missed).')';
        }
        $this->command?->info($msg);
    }
}
