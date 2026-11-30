@php
    $c = $caregiver;
    $docChecklist = $documentChecklist ?? [];
    $docDone = collect($docChecklist)->where('checked', true)->count();
    $docTotal = count($docChecklist);

    $allDocs = $c->documents->sortByDesc('created_at')->values();
    $docs = $allDocs->whereNull('archived_at')->values();
    $archived = $allDocs->whereNotNull('archived_at')->values();

    // Caregiver-appropriate folders (mirrors the client documents setup).
    $folderMeta = [
        'intake' => ['name' => 'Intake & Identity', 'sub' => 'ID, licenses, SSN',
         'icon' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M15 8h3M15 12h3M7 16h10"/>'],
        'onboarding' => ['name' => 'Application & Onboarding', 'sub' => 'application & signed paperwork',
         'icon' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="13" y2="17"/>'],
        'background' => ['name' => 'Background Checks', 'sub' => 'CHAMPS, ICHAT, SAM, OIG',
         'icon' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/>'],
        'champs' => ['name' => 'CHAMPS & Enrollment', 'sub' => 'provider enrollment',
         'icon' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>'],
        'compliance' => ['name' => 'Compliance Forms', 'sub' => 'attestations & training',
         'icon' => '<path d="M9 5h6M9 9h6M9 13h4"/><path d="M5 3h14a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/>'],
        'pay' => ['name' => 'Pay & Payroll', 'sub' => 'W-4, direct deposit, stubs',
         'icon' => '<rect x="3" y="5" width="18" height="14" rx="2"/><line x1="3" y1="10" x2="21" y2="10"/>'],
        'general' => ['name' => 'General', 'sub' => 'other documents',
         'icon' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>'],
    ];

    $labelToKey = collect($folderMeta)->mapWithKeys(fn ($m, $k) => [strtolower($m['name']) => $k])->all();
    $folderKeyFor = function ($doc) use ($folderMeta, $labelToKey) {
        foreach ([strtolower((string) ($doc->folder ?? '')), strtolower((string) ($doc->category ?? ''))] as $v) {
            if ($v === '') continue;
            if (isset($folderMeta[$v])) return $v;
            if (isset($labelToKey[$v])) return $labelToKey[$v];
        }
        return 'general';
    };

    $grouped = $docs->groupBy($folderKeyFor);
    $folders = collect($folderMeta)->map(function ($meta, $key) use ($grouped) {
        $items = $grouped->get($key, collect());
        $latest = $items->first();
        return array_merge($meta, [
            'key' => $key,
            'count' => $items->count(),
            'updated' => $latest?->created_at?->format('M j') ?? '—',
            'files' => $items->map(fn ($d) => [
                'document' => $d,
                'name' => $d->name ?: $d->original_filename ?: basename((string) $d->path),
                'date' => $d->created_at?->format('M j, Y') ?? '—',
                'source' => $d->category ?: 'Uploaded',
            ])->all(),
        ]);
    })->filter(fn ($f) => $f['count'] > 0)->values()->all();

    $allFolderNames = array_values(array_map(fn ($m) => $m['name'], $folderMeta));
    $moveOptions = array_map(fn ($m) => $m['name'], $folderMeta);
    // Compact JSON once — Blade used to emit every file 3× (folder + all + search).
    $folderCardsJs = collect($folders)->map(fn ($f) => [
        'key' => $f['key'],
        'name' => $f['name'],
        'sub' => $f['sub'],
        'count' => $f['count'],
        'updated' => $f['updated'],
        'icon' => $f['icon'],
    ])->values()->all();
    $docFilesJs = collect($folders)->flatMap(fn ($f) => collect($f['files'])->map(fn ($file) => [
        'id' => $file['document']->id,
        'name' => $file['name'],
        'date' => $file['date'],
        'source' => $file['source'],
        'folder' => $f['key'],
        'folderName' => $f['name'],
        'url' => route('documents.download', $file['document']->id),
        'moveUrl' => route('documents.move', $file['document']->id),
    ]))->values()->all();
    $moveOptionsJs = $moveOptions;
@endphp

<div x-show="tab === 'documents'" x-cloak class="space-y-4"
     x-data="{
        view: 'folders', openFolder: null, scanOpen: false, search: '',
        folders: @js($folderCardsJs),
        files: @js($docFilesJs),
        moveOptions: @js($moveOptionsJs),
        csrf: @js(csrf_token()),
        matches(t) { return !this.search.trim() || (t || '').toLowerCase().includes(this.search.trim().toLowerCase()); },
        folderMeta() { return this.folders.find(f => f.key === this.openFolder) || null; },
        shownFiles() {
            const q = this.search.trim().toLowerCase();
            if (q) {
                return this.files.filter(f => (f.name + ' ' + f.folderName + ' ' + f.source).toLowerCase().includes(q));
            }
            if (this.view === 'detail' && this.openFolder) {
                return this.files.filter(f => f.folder === this.openFolder);
            }
            if (this.view === 'all') return this.files;
            return [];
        },
        showFolderCol() { return this.view === 'all' || !!this.search.trim(); },
     }"
     @open-scan.window="scanOpen = true">

    {{-- Action bar --}}
<div class="vcg-actbar">
<p>{{ $docs->count() }} {{ \Illuminate\Support\Str::plural('document', $docs->count()) }} on file{{ $docTotal ? ' · '.$docDone.' of '.$docTotal.' required' : '' }}</p>
<button type="button" @click="scanOpen = true" class="vcg-btn pri"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4M7 9l5-5 5 5M5 20h14"/></svg>Scan / Upload</button>
</div>

@include('partials.forms-packet', ['fpType' => 'caregiver', 'fpSubject' => $c])

    {{-- Required documents — same list as the client Documents tab --}}
@if($docTotal)
@php
$vxFolderFor = function ($label) {
    $l = strtolower($label);
    return match (true) {
        str_contains($l, 'w-4') || str_contains($l, 'deposit') => 'Pay & Payroll',
        str_contains($l, 'i-9') || str_contains($l, 'application') => 'Application & Onboarding',
        str_contains($l, 'msa') || str_contains($l, 'champs') => 'CHAMPS & Enrollment',
        str_contains($l, 'id') || str_contains($l, 'ssn') || str_contains($l, 'social') || str_contains($l, 'license') => 'Intake & Identity',
        default => 'General',
    };
};
@endphp
<div class="bg-white rounded-2xl border vcg-req" x-data="{ rqF: 'all' }">
<div class="vcg-ch"><span class="vxp-ic vxp-ic-a" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 11h6M9 15h4"/></svg></span><h3 class="text-base font-bold text-[#0f172a]" style="flex:1">Required documents</h3>
<div class="vcg-fchips"><button type="button" :class="rqF === 'all' && 'on'" @click="rqF = 'all'">All</button><button type="button" :class="rqF === 'missing' && 'on'" @click="rqF = 'missing'">Missing {{ $docTotal - $docDone }}</button><button type="button" :class="rqF === 'have' && 'on'" @click="rqF = 'have'">On file {{ $docDone }}</button></div>
<span class="vx-ring {{ $docDone === $docTotal ? 'is-done' : '' }}" style="--p:{{ round($docDone / $docTotal * 100) }}"><b>{{ $docDone }}/{{ $docTotal }}</b></span>
</div>
<div class="vcg-rq">
@foreach($docChecklist as $item)
<div class="vcg-rqrow {{ $item['checked'] ? 'ok' : 'miss' }}" x-show="rqF === 'all' || (rqF === 'missing' && {{ $item['checked'] ? 'false' : 'true' }}) || (rqF === 'have' && {{ $item['checked'] ? 'true' : 'false' }})">
<span class="vcg-rqi">@if($item['checked'])<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>@else<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 8v5M12 16.5h.01"/></svg>@endif</span>
<span class="vcg-rql"><b>{{ $item['label'] }}</b><small>{{ $item['checked'] ? 'On file' : 'Goes to '.$vxFolderFor($item['label']) }}</small></span>
@if($item['checked'])
<span class="vx-pill vx-t-green">On file</span>
@else
<span class="vx-pill vx-t-amber">Missing</span>
<button type="button" class="vcg-btn" @click="$dispatch('open-scan', { name: @js($item['label'].' — '.$c->name), folder: @js($vxFolderFor($item['label'])) }); scanOpen = true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4M7 9l5-5 5 5M5 20h14"/></svg>Upload</button>
@endif
</div>
@endforeach
</div>
</div>
@endif

{{-- Files --}}
<div class="bg-white rounded-2xl border vcg-files">
<div class="vcg-ch vcg-filesh"><span class="vxp-ic " aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7h6l2 2h10v10H3z"/></svg></span><h3 class="text-base font-bold text-[#0f172a]" style="flex:1">Files</h3>
{{-- Toolbar --}}
<div class="flex items-center justify-between gap-3 flex-wrap vcg-tools">
        <div class="flex items-center gap-2.5">
            <div class="relative">
                <svg class="w-4 h-4 text-[#94a3b8] absolute left-3 top-1/2 -translate-y-1/2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
                <input type="text" x-model="search" placeholder="Search this caregiver's documents…" class="w-[260px] pl-9 pr-3 py-2 rounded-[9px] border border-[#e2e8f0] bg-white text-sm outline-none focus:border-[#E569B6]">
                <button type="button" x-show="search" x-cloak @click="search = ''" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[#94a3b8] hover:text-[#475569]" title="Clear">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="inline-flex items-center gap-1 bg-[#f8fafc] border border-[#e2e8f0] rounded-[10px] p-1">
                <button type="button" @click="view = 'folders'; openFolder = null" :class="view === 'folders' ? 'bg-white text-[#E569B6] shadow-sm' : 'text-[#64748b]'" class="inline-flex items-center gap-1.5 text-sm font-semibold px-3 py-1.5 rounded-[7px] transition">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>Folders
                </button>
                <button type="button" @click="view = 'all'; openFolder = null" :class="view === 'all' ? 'bg-white text-[#E569B6] shadow-sm' : 'text-[#64748b]'" class="inline-flex items-center gap-1.5 text-sm font-semibold px-3 py-1.5 rounded-[7px] transition">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>All files
                </button>
            </div>
        </div>
    </div>
</div>{{-- /files header --}}

    <template x-if="files.length === 0">
        <div class="rounded-2xl border border-[#e2e8f0] bg-white p-10 text-center">
            <p class="text-sm font-semibold text-[#94a3b8]">No documents on file yet.</p>
            <button type="button" @click="scanOpen = true" class="mt-3 inline-flex items-center gap-1.5 bg-[#E569B6] text-white text-sm font-semibold rounded-[9px] px-3.5 py-2 hover:bg-[#C94A9A]">Scan / Upload the first document</button>
        </div>
    </template>

    <template x-if="files.length > 0">
        <div>
            {{-- Folder grid --}}
            <div x-show="view === 'folders' && !search.trim()" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <template x-for="f in folders" :key="f.key">
                    <button type="button" @click="view = 'detail'; openFolder = f.key"
                        class="text-left rounded-2xl border border-[#e2e8f0] bg-white p-5 hover:border-[#E569B6] hover:shadow-[0_4px_14px_rgba(229,105,182,0.08)] transition-all">
                        <span class="w-11 h-11 rounded-xl bg-[#DFEEE9] text-[#E569B6] flex items-center justify-center mb-9"
                              x-html="'<svg class=&quot;w-5 h-5&quot; viewBox=&quot;0 0 24 24&quot; fill=&quot;none&quot; stroke=&quot;currentColor&quot; stroke-width=&quot;2&quot; stroke-linecap=&quot;round&quot; stroke-linejoin=&quot;round&quot;>' + f.icon + '</svg>'"></span>
                        <div class="text-base font-bold text-[#0f172a] leading-tight" x-text="f.name"></div>
                        <div class="text-sm text-[#94a3b8] mt-1" x-text="f.count + (f.count === 1 ? ' item' : ' items') + ' · updated ' + f.updated"></div>
                    </button>
                </template>
            </div>

            {{-- Folder detail / all files / search — one table, filtered in JS --}}
            <div x-show="(view === 'detail' && openFolder && !search.trim()) || view === 'all' || search.trim()" x-cloak class="space-y-4">
                <div x-show="view === 'detail' && openFolder && !search.trim()" class="flex items-center gap-1.5 text-sm font-medium">
                    <button type="button" @click="view = 'folders'; openFolder = null" class="text-[#E569B6] hover:text-[#C94A9A]">Documents</button>
                    <span class="text-[#cbd5e1]">›</span>
                    <span class="text-[#64748b]" x-text="folderMeta()?.name"></span>
                </div>
                <div class="rounded-2xl border border-[#e2e8f0] bg-white overflow-hidden">
                    <div class="flex items-center justify-between px-5 pt-5 pb-4 flex-wrap gap-3">
                        <div>
                            <h3 class="text-base font-bold text-[#0f172a] leading-tight"
                                x-text="search.trim() ? 'Search results' : (view === 'all' ? 'All files' : (folderMeta()?.name || 'Files'))"></h3>
                            <p class="text-sm text-[#94a3b8] mt-0.5"
                               x-show="search.trim()"
                               x-text="'Matching “' + search + '” across all folders.'"></p>
                            <p class="text-sm text-[#94a3b8] mt-0.5"
                               x-show="!search.trim() && view === 'detail'"
                               x-text="(folderMeta()?.count || 0) + ' documents · ' + (folderMeta()?.sub || '')"></p>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" x-show="search.trim()" @click="search = ''" class="text-sm font-semibold text-[#E569B6] hover:text-[#C94A9A]">Clear</button>
                            <button type="button" x-show="view === 'detail' && !search.trim()"
                                    @click="$dispatch('open-scan', { folder: folderMeta()?.name })"
                                    class="inline-flex items-center gap-1.5 bg-[#E569B6] text-white text-sm font-semibold rounded-[9px] px-3.5 py-2 hover:bg-[#C94A9A]">Add to folder</button>
                        </div>
                    </div>
                    <div class="w-full overflow-x-auto no-scrollbar">
                        <table class="w-full min-w-[640px] border-collapse">
                            <thead><tr class="border-y border-[#eef2f9] bg-white/60">
                                <th class="px-5 py-2.5 text-left text-xs font-bold text-[#94a3b8] uppercase tracking-wider">Document</th>
                                <th x-show="showFolderCol()" class="px-5 py-2.5 text-left text-xs font-bold text-[#94a3b8] uppercase tracking-wider">Folder</th>
                                <th class="px-5 py-2.5 text-left text-xs font-bold text-[#94a3b8] uppercase tracking-wider">Date</th>
                                <th class="px-5 py-2.5 text-left text-xs font-bold text-[#94a3b8] uppercase tracking-wider">Source</th>
                                <th class="px-5 py-2.5 text-left text-xs font-bold text-[#94a3b8] uppercase tracking-wider">Actions</th>
                            </tr></thead>
                            <tbody class="divide-y divide-[#f1f5f9]">
                                <template x-for="file in shownFiles()" :key="file.id">
                                    <tr class="hover:bg-white/50 transition-colors">
                                        <td class="px-5 py-3 text-sm font-semibold text-[#0f172a] whitespace-nowrap" x-text="file.name"></td>
                                        <td x-show="showFolderCol()" class="px-5 py-3 text-sm text-[#64748b] whitespace-nowrap" x-text="file.folderName"></td>
                                        <td class="px-5 py-3 text-sm text-[#64748b] whitespace-nowrap" x-text="file.date"></td>
                                        <td class="px-5 py-3 text-sm text-[#64748b] whitespace-nowrap" x-text="file.source"></td>
                                        <td class="px-5 py-3 whitespace-nowrap">
                                            <div class="flex items-center gap-3 text-sm font-semibold text-[#E569B6]">
                                                <a :href="file.url" target="_blank" class="hover:text-[#C94A9A]">View</a>
                                                <a :href="file.url" class="hover:text-[#C94A9A]">Download</a>
                                                <form method="POST" :action="file.moveUrl" class="inline-flex items-center">
                                                    <input type="hidden" name="_token" :value="csrf">
                                                    <select name="folder" title="Move this document to another folder"
                                                        @change="if ($event.target.value && $event.target.value !== file.folder) { $el.form.submit(); } else { $event.target.value = file.folder; }"
                                                        class="text-xs font-semibold text-[#475569] bg-white border border-[#d8e2f0] rounded-[7px] pl-2 pr-6 py-1 outline-none focus:border-[#E569B6] cursor-pointer appearance-none">
                                                        <option value="" disabled>Move to…</option>
                                                        <template x-for="(label, key) in moveOptions" :key="key">
                                                            <option :value="key" :selected="key === file.folder" x-text="label"></option>
                                                        </template>
                                                    </select>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                    <div x-show="view === 'detail' && !search.trim()" class="px-5 pb-5 pt-4">
                        <button type="button" @click="$dispatch('open-scan', { folder: folderMeta()?.name })" class="w-full rounded-xl border-2 border-dashed border-[#b9d9cf] bg-[#F5F8F6] py-5 text-sm text-[#E569B6] hover:bg-[#e3edfb] transition-colors">
                            <span class="font-semibold text-[#E569B6]">Scan or upload to this folder</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>
<button type="button" class="vcg-drop" @click="scanOpen = true">Drop files here, or click to scan / upload</button>
</div>{{-- /files card --}}

    {{-- Archived --}}
    @if($archived->isNotEmpty())
        <div x-data="{ open: false }" class="mt-1">
            <button type="button" @click="open = !open" class="flex items-center gap-2 text-xs font-bold text-[#94a3b8] hover:text-[#475569]">
                <svg class="w-3.5 h-3.5 transition-transform" :class="open ? 'rotate-90' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
                Archived ({{ $archived->count() }})
            </button>
            <div x-show="open" x-cloak class="mt-3 rounded-2xl border border-[#e2e8f0] bg-[#fafcff] overflow-hidden">
                <table class="w-full min-w-[560px] border-collapse">
                    <tbody class="divide-y divide-[#f1f5f9]">
                        @foreach($archived as $doc)
                            <tr>
                                <td class="px-5 py-3 text-sm font-semibold text-[#64748b]">{{ $doc->name ?: $doc->original_filename ?: 'Document' }}</td>
                                <td class="px-5 py-3 text-sm text-[#94a3b8] whitespace-nowrap">Archived {{ $doc->archived_at?->format('M j, Y') ?? '' }}</td>
                                <td class="px-5 py-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-3">
                                        <a href="{{ route('documents.download', $doc->id) }}" target="_blank" class="text-xs font-bold text-[#E569B6] hover:text-[#C94A9A]">View</a>
                                        <form method="POST" action="{{ route('documents.restore', $doc->id) }}" class="inline">@csrf<button type="submit" class="text-xs font-bold text-[#0F766E] hover:underline">Restore</button></form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- Scan / Upload modal (real file pick → AI classify → real save) --}}
    <template x-teleport="body">
        <div x-show="scanOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="scanOpen = false"></div>
            <div class="relative w-full max-w-xl bg-white rounded-[20px] shadow-2xl overflow-hidden" @click.stop
                 x-data="docScan({ recognizeUrl: '{{ route('ai.recognize-document') }}', clientName: @js($c->first_name.' '.$c->last_name) })"
                 @open-scan.window="if ($event.detail?.name) docName = $event.detail.name; if ($event.detail?.folder) folder = $event.detail.folder;">
                <form method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="documentable_type" value="Employee">
                    <input type="hidden" name="documentable_id" value="{{ $c->id }}">

                    <div class="px-7 py-5 border-b border-[#eef2f9] flex justify-between items-center">
                        <h3 class="text-lg font-bold text-[#0f172a]">Scan / Upload Document</h3>
                        <button type="button" @click="scanOpen = false" class="w-8 h-8 rounded-full border border-[#eef2f9] flex items-center justify-center text-[#94a3b8] hover:bg-[#f8fafc]">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                        </button>
                    </div>

                    <div class="p-7 space-y-4 max-h-[70vh] overflow-y-auto transition"
                         @dragover.prevent="over = true" @dragenter.prevent="over = true" @dragleave.prevent="over = false" @drop.prevent="over = false; dropFile($event)"
                         :class="over ? 'ring-2 ring-inset ring-[#E569B6] bg-[#F5F8F6]' : ''">
                        <input type="file" name="file" x-ref="docFile" class="hidden" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.gif" @change="pickFile($event)">
                        <div class="flex items-center justify-between gap-3 rounded-xl border border-[#e2e8f0] bg-[#f8fafc] px-4 py-3">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="w-9 h-9 rounded-lg bg-[#DFEEE9] text-[#E569B6] flex items-center justify-center shrink-0"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg></span>
                                <div class="min-w-0">
                                    <div class="text-sm font-bold text-[#0f172a] truncate" x-text="fileName || 'No file selected'"></div>
                                    <div class="text-xs text-[#94a3b8]" x-text="fileMeta"></div>
                                </div>
                            </div>
                            <button type="button" @click="$refs.docFile.click()" class="inline-flex items-center gap-1.5 cursor-pointer text-sm font-semibold text-[#475569] border border-[#d8e2f0] rounded-[8px] px-3 py-1.5 hover:border-[#94a3b8]"><span x-text="file ? 'Replace' : 'Choose file'"></span></button>
                        </div>

                        <div x-show="loading" x-cloak class="flex items-center gap-2.5 rounded-xl border border-[#cfe5dd] bg-[#EEF6F3] px-4 py-3">
                            <svg class="w-4 h-4 text-[#E569B6] animate-spin shrink-0" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.4 0 0 5.4 0 12h4z"/></svg>
                            <p class="text-sm text-[#E569B6] font-semibold">Reading the document…</p>
                        </div>
                        <div x-show="detected?.document_type" x-cloak class="flex items-start gap-2.5 rounded-xl border border-[#cfe5dd] bg-[#EEF6F3] px-4 py-3">
                            <svg class="w-4 h-4 text-[#E569B6] shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2a10 10 0 1 0 10 10A10 10 0 0 0 12 2z"/><path d="M12 8v4M12 16h.01"/></svg>
                            <div class="min-w-0"><p class="text-sm text-[#E569B6]">Detected: <span class="font-bold text-[#C94A9A]" x-text="detected?.document_type"></span> <span x-show="detected?.confidence">— <span x-text="detected?.confidence"></span> confidence</span></p><p x-show="detected?.summary" class="text-xs text-[#E569B6] mt-0.5" x-text="detected?.summary"></p></div>
                        </div>
                        <p x-show="error" x-cloak x-text="error" class="text-sm font-semibold text-[#d92d20]"></p>

                        <div>
                            <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Document name <span class="text-[#dc2626]">*</span></label>
                            <input type="text" name="name" x-model="docName" required placeholder="e.g. TB test — {{ $c->name }}" class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] bg-white text-sm outline-none focus:border-[#E569B6]">
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Suggested folder</label>
                                <div class="relative">
                                    <select name="category" x-model="folder" class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] bg-white text-sm outline-none focus:border-[#E569B6] appearance-none pr-9 cursor-pointer">
                                        @foreach($allFolderNames as $fn)<option>{{ $fn }}</option>@endforeach
                                    </select>
                                    <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Caregiver</label>
                                <input type="text" value="{{ $c->first_name }} {{ $c->last_name }}" readonly class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] bg-[#f8fafc] text-sm text-[#64748b] outline-none cursor-not-allowed">
                            </div>
                        </div>
                        <div x-show="detected?.summary" x-cloak>
                            <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">AI reading <span class="font-normal normal-case text-[#cbd5e1]">(for review — verified by you)</span></label>
                            <textarea rows="2" x-model="notes" readonly class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] bg-[#f8fafc] text-sm text-[#64748b] outline-none"></textarea>
                        </div>
                    </div>

                    <div class="px-7 py-4 border-t border-[#eef2f9] flex items-center justify-between">
                        <button type="button" @click="scanOpen = false" class="px-4 py-2 rounded-[9px] border border-[#d8e2f0] text-[#475569] text-sm font-semibold hover:bg-[#f8fafc]">Cancel</button>
                        <button type="submit" :disabled="!file" :class="file ? 'bg-[#E569B6] hover:bg-[#C94A9A] text-white' : 'bg-[#e2e8f0] text-[#94a3b8] cursor-not-allowed'" class="px-5 py-2 rounded-[9px] text-sm font-semibold transition-colors inline-flex items-center gap-2">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                            Save document
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>
</div>

@once
@push('scripts')
<script>
    function docScan(cfg) {
        return {
            file: null, fileName: '', fileMeta: '',
            loading: false, error: '', detected: null, over: false,
            docName: '', notes: '', folder: 'General',
            pickFile(e) { this.acceptFile(e.target.files && e.target.files[0]); },
            dropFile(e) {
                const f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
                if (!f) return;
                try { const dt = new DataTransfer(); dt.items.add(f); if (this.$refs.docFile) this.$refs.docFile.files = dt.files; } catch (err) {}
                this.acceptFile(f);
            },
            acceptFile(f) {
                if (!f) return;
                this.file = f; this.fileName = f.name; this.fileMeta = Math.max(1, Math.round(f.size / 1024)) + ' KB';
                this.detected = null; this.error = ''; this.docName = f.name.replace(/\.[^.]+$/, '');
                this.classify(f);
            },
            classify(f) {
                if (!/\.(pdf|jpe?g|png|webp)$/i.test(f.name)) { this.detected = { unsupported: true }; return; }
                this.loading = true; this.error = '';
                const fd = new FormData(); fd.append('file', f);
                fetch(cfg.recognizeUrl, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').getAttribute('content'), 'Accept': 'application/json' } })
                .then(async (r) => {
                    const b = await r.json().catch(() => ({}));
                    if (r.ok && b.ok) {
                        this.detected = b.result;
                        if (b.result.summary) this.notes = b.result.summary;
                        if (b.result.document_type && b.result.document_type !== 'Other') { this.docName = b.result.document_type + ' — ' + cfg.clientName; this.folder = this.suggestFolder(b.result.document_type); }
                    } else if (r.status === 503) { this.detected = { unavailable: true }; }
                    else if (r.status === 422) { this.detected = { unsupported: true }; }
                    else { this.error = b.error || 'Could not classify this file.'; }
                })
                .catch(() => { this.error = 'Could not reach the classify service.'; })
                .finally(() => { this.loading = false; });
            },
            suggestFolder(type) {
                const m = {
                    'TB Test': 'Compliance Forms', 'CPR Certification': 'Compliance Forms', 'Training Certificate': 'Compliance Forms',
                    'Driver License': 'Intake & Identity', 'State ID': 'Intake & Identity', 'Social Security Card': 'Intake & Identity',
                    'W-4': 'Pay & Payroll', 'Direct Deposit': 'Pay & Payroll', 'Voided Check': 'Pay & Payroll',
                    'Background Check': 'Background Checks', 'ICHAT': 'Background Checks', 'OIG': 'Background Checks',
                };
                return m[type] || 'General';
            },
        };
    }
</script>
@endpush
@endonce