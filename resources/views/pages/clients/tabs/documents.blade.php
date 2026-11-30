{{-- Documents --}}
@php
    $docCount = $client->documents->count();
    $docExportService = app(\App\Services\ClientDocumentsExportService::class);
    $groupedDocs = collect($docExportService->groupedDocuments($client));

    $folderMeta = [
        'intake' => ['name' => 'Intake & Identity', 'sub' => 'created at intake',
         'icon' => '<rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="9" cy="10" r="2"/><path d="M15 8h3M15 12h3M7 16h10"/>'],
        'eligibility' => ['name' => 'Eligibility', 'sub' => 'verification records',
         'icon' => '<path d="M9 12l2 2 4-4"/><circle cx="12" cy="12" r="9"/>'],
        'authorizations' => ['name' => 'Authorizations', 'sub' => 'PA letters',
         'icon' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>'],
        'compliance' => ['name' => 'Compliance Forms', 'sub' => 'one per month',
         'icon' => '<path d="M9 5h6M9 9h6M9 13h4"/><path d="M5 3h14a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1z"/>'],
        'forms' => ['name' => 'Forms', 'sub' => 'signed paperwork',
         'icon' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="13" y2="17"/>'],
        'billing' => ['name' => 'Billing — Claims & EOBs', 'sub' => 'claims and remittances',
         'icon' => '<rect x="3" y="5" width="18" height="14" rx="2"/><line x1="3" y1="10" x2="21" y2="10"/>'],
        'general' => ['name' => 'General', 'sub' => 'other documents',
         'icon' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>'],
    ];

    $folders = collect($folderMeta)->map(function ($meta, $key) use ($groupedDocs) {
        $items = $groupedDocs->where('folder', $key)->values();
        $latest = $items->first()['document'] ?? null;

        return array_merge($meta, [
            'key' => $key,
            'count' => $items->count(),
            'updated' => $latest?->created_at?->format('M j') ?? '—',
            'files' => $items->map(function ($row) {
                $document = $row['document'];

                return [
                    'document' => $document,
                    'name' => $document->name ?: $document->original_filename ?: basename($document->path),
                    'date' => $document->created_at?->format('M j, Y') ?? '—',
                    'source' => $document->category ?: 'Uploaded',
                ];
            })->all(),
        ]);
    })->filter(fn ($folder) => $folder['count'] > 0)->values()->all();

    $folderNames = array_column($folders, 'name');
    // All folder labels (including empty ones) for the upload modal's folder picker.
    $allFolderNames = array_values(array_map(fn ($m) => $m['name'], $folderMeta));
    // key => label, for the per-document "Move to folder" control.
    $moveOptions = array_map(fn ($m) => $m['name'], $folderMeta);
    $archivedDocs = $client->documents
        ->filter(fn ($d) => ! empty($d->archived_at))
        ->sortByDesc('archived_at')
        ->values();
@endphp

<div x-show="activeTab === 'documents'" x-cloak class="space-y-4"
     x-data="{ view: 'folders', openFolder: null, scanOpen: false, search: '',
               init() {
                   // Land directly in a folder when arrived at via ?folder=<key>
                   // (e.g. right after a scan/upload files into that folder).
                   const f = new URLSearchParams(window.location.search).get('folder');
                   if (f) { this.openFolder = f; this.view = 'detail'; }
               },
               matches(t) { return !this.search.trim() || (t || '').toLowerCase().includes(this.search.trim().toLowerCase()); } }"
     @open-scan.window="scanOpen = true">

    <div class="vx-doc-acts">
    <a href="{{ route('clients.documents.download-all', $client) }}" class="vx-btn"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v12M7 11l5 5 5-5M5 20h14"/></svg>Download all</a>
    <button type="button" @click="scanOpen = true" class="vx-btn vx-pri"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V4M7 9l5-5 5 5M5 20h14"/></svg>Scan / Upload</button>
</div>

@include('partials.forms-packet', ['fpType' => 'client', 'fpSubject' => $client])

@php
    $migrationGapDocs = \App\Models\DocumentMigrationDocument::query()
        ->where('laravel_entity_type', \App\Models\Client::class)
        ->where('laravel_entity_id', $client->id)
        ->whereIn('status', [
            \App\Models\DocumentMigrationDocument::STATUS_AMBIGUOUS,
            \App\Models\DocumentMigrationDocument::STATUS_SKIPPED,
            \App\Models\DocumentMigrationDocument::STATUS_DISCOVERED,
            \App\Models\DocumentMigrationDocument::STATUS_FAILED,
        ])
        ->with('run')
        ->orderByDesc('id')
        ->limit(25)
        ->get();
    $migrationGapRun = $migrationGapDocs->first()?->run;
@endphp
@if ($migrationGapDocs->isNotEmpty())
    <div class="rounded-[12px] border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
        <b>{{ $migrationGapDocs->count() }} Drive file{{ $migrationGapDocs->count() === 1 ? '' : 's' }} not imported</b>
        <span class="text-amber-800/90"> — ambiguous, skipped, or failed in
            @if ($migrationGapRun)
                <a href="{{ route('settings.document-migration', ['run' => $migrationGapRun->id, 'dm_tab' => 'review', 'review_q' => trim($client->first_name.' '.$client->last_name), 'review_field' => 'person']) }}" class="font-semibold underline">migration run #{{ $migrationGapRun->id }}</a>.
            @else
                a recent Drive migration.
            @endif
            Required documents stay Missing until staff mark those rows READY and import, or upload here.
        </span>
        <ul class="mt-2 space-y-1 text-[12.5px] text-amber-900/80">
            @foreach ($migrationGapDocs->take(8) as $gap)
                <li><span class="font-semibold">{{ $gap->original_filename }}</span> · {{ $gap->status }}@if($gap->error_message) — {{ \Illuminate\Support\Str::limit($gap->error_message, 80) }}@endif</li>
            @endforeach
            @if ($migrationGapDocs->count() > 8)
                <li>+{{ $migrationGapDocs->count() - 8 }} more…</li>
            @endif
        </ul>
    </div>
@endif

    @include('partials.document-checklist-v3')

{{-- Files: search, folders, all files — one card. Dragging a file over it opens Scan / Upload. --}}
<div class="vx-files" @dragenter.prevent="scanOpen = true" @dragover.prevent>

{{-- Toolbar --}}
<div class="vx-files-top"><span class="vxp-ic"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg></span><h3 class="vx-files-t">Files</h3>
        <div class="flex items-center gap-2.5">
            <div class="relative">
                <svg class="w-4 h-4 text-[#94a3b8] absolute left-3 top-1/2 -translate-y-1/2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
                <input type="text" x-model="search" placeholder="Search this client's documents…" class="w-[260px] pl-9 pr-3 py-2 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                <button type="button" x-show="search" x-cloak @click="search = ''" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-[#94a3b8] hover:text-[#475569]" title="Clear">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                </button>
            </div>
            <div class="inline-flex items-center gap-1 bg-card border border-card-border rounded-[10px] p-1">
                <button type="button" @click="view = 'folders'; openFolder = null" :class="view === 'folders' ? 'bg-white text-[#E569B6] shadow-sm' : 'text-[#64748b]'" class="inline-flex items-center gap-1.5 text-sm font-semibold px-3 py-1.5 rounded-[7px] transition">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></svg>Folders
                </button>
                <button type="button" @click="view = 'all'; openFolder = null" :class="view === 'all' ? 'bg-white text-[#E569B6] shadow-sm' : 'text-[#64748b]'" class="inline-flex items-center gap-1.5 text-sm font-semibold px-3 py-1.5 rounded-[7px] transition">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>All files
                </button>
            </div>
        </div>
    </div>

    {{-- ── Folder grid ─────────────────────────────────────────────────────── --}}
    <div x-show="view === 'folders' && !search.trim()" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        @foreach($folders as $f)
            <button type="button" @click="view = 'detail'; openFolder = '{{ $f['key'] }}'"
                class="text-left rounded-2xl border border-card-border bg-card p-5 hover:border-[#E569B6] hover:shadow-[0_4px_14px_rgba(229,105,182,0.10)] transition-all">
                <span class="w-11 h-11 rounded-xl bg-[#DFEEE9] text-[#E569B6] flex items-center justify-center mb-9">
                    <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $f['icon'] !!}</svg>
                </span>
                <div class="text-base font-bold text-[#0f172a] leading-tight">{{ $f['name'] }}</div>
                <div class="text-sm text-[#94a3b8] mt-1">{{ $f['count'] }} item{{ $f['count'] == 1 ? '' : 's' }} · updated {{ $f['updated'] }}</div>
            </button>
        @endforeach
    </div>

    {{-- ── Folder detail (one per folder, toggled by openFolder) ───────────── --}}
    @foreach($folders as $f)
        <div x-show="view === 'detail' && openFolder === '{{ $f['key'] }}' && !search.trim()" x-cloak class="space-y-4">
            {{-- Breadcrumb back --}}
            <div class="flex items-center gap-1.5 text-sm font-medium">
                <button type="button" @click="view = 'folders'; openFolder = null" class="text-[#E569B6] hover:text-[#C94A9A]">Documents</button>
                <span class="text-[#cbd5e1]">›</span>
                <span class="text-[#64748b]">{{ $f['name'] }}</span>
            </div>

            <x-ui.panel bodyClass="p-0">
                <div class="flex items-center justify-between px-5 pt-5 pb-4 flex-wrap gap-3">
                    <div class="flex items-center gap-3">
                        <span class="w-10 h-10 rounded-xl bg-[#DFEEE9] text-[#E569B6] flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $f['icon'] !!}</svg>
                        </span>
                        <div>
                            <h3 class="text-base font-bold text-[#0f172a] leading-tight">{{ $f['name'] }}</h3>
                            <p class="text-sm text-[#94a3b8] mt-0.5">{{ $f['count'] }} documents · {{ $f['sub'] }}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <x-ui.btn variant="outline" size="sm" :href="route('clients.documents.download-all', $client)">Download all</x-ui.btn>
                        <x-ui.btn variant="primary" size="sm" x-on:click="scanOpen = true">Add to folder</x-ui.btn>
                    </div>
                </div>
                <div class="w-full overflow-x-auto no-scrollbar">
                    <table class="w-full min-w-[640px] border-collapse">
                        <thead>
                            <tr class="border-y border-card-border bg-white/60">
                                @foreach(['Document','Date','Source','Actions'] as $col)
                                    <th class="px-5 py-2.5 text-left text-xs font-bold text-[#94a3b8] uppercase tracking-wider whitespace-nowrap">{{ $col }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-card-border">
                            @foreach($f['files'] as $file)
                                <tr class="hover:bg-white/50 transition-colors">
                                    <td class="px-5 py-3.5 text-sm font-semibold text-[#0f172a] whitespace-nowrap">{{ $file['name'] }}</td>
                                    <td class="px-5 py-3.5 text-sm text-[#64748b] whitespace-nowrap">{{ $file['date'] }}</td>
                                    <td class="px-5 py-3.5 text-sm text-[#64748b] whitespace-nowrap">{{ $file['source'] }}</td>
                                    <td class="px-5 py-3.5 whitespace-nowrap">
                                        <div class="flex items-center gap-3 text-sm font-semibold text-[#E569B6]">
                                            @if(!empty($file['document']))
                                                <a href="{{ route('documents.download', $file['document']->id) }}" target="_blank" class="hover:text-[#C94A9A]">View</a>
                                                <a href="{{ route('documents.download', $file['document']->id) }}" class="hover:text-[#C94A9A]">Download</a>
                                                <x-clients.doc-move :document="$file['document']" :current="$f['key']" :options="$moveOptions" />
                                                <form method="POST" action="{{ route('documents.archive', $file['document']->id) }}" class="inline"
                                                      @submit.prevent="$store.dialog.confirmSubmit($el, {
                                                          title: 'Archive this file?',
                                                          message: 'You can restore it from Archived below.',
                                                          confirmLabel: 'Archive',
                                                          variant: 'warning',
                                                      })">
                                                    @csrf
                                                    <button type="submit" class="text-[#b54708] hover:text-[#912018]">Remove</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                {{-- Add-to-folder action (opens the Scan / Upload dialog) --}}
                <div class="px-5 pb-5 pt-4">
                    <button type="button" @click="$dispatch('open-scan', { folder: @js($f['name']) })" class="w-full rounded-xl border-2 border-dashed border-[#9CCBBF] bg-[#F2F8F5] py-5 text-sm text-[#E569B6] hover:bg-[#E4F1EC] transition-colors">
                        <span class="font-semibold text-[#E569B6]">Scan or upload to this folder</span>
                    </button>
                </div>
            </x-ui.panel>
        </div>
    @endforeach

    {{-- ── All files (flat list) ──────────────────────────────────────────── --}}
    <div x-show="view === 'all' && !search.trim()" x-cloak>
        <x-ui.panel bodyClass="p-0">
            <div class="px-5 pt-5 pb-4">
                <h3 class="text-base font-bold text-[#0f172a]">All files</h3>
            </div>
            <div class="w-full overflow-x-auto no-scrollbar">
                <table class="w-full min-w-[640px] border-collapse">
                    <thead>
                        <tr class="border-y border-card-border bg-white/60">
                            @foreach(['Document','Folder','Date','Source','Actions'] as $col)
                                <th class="px-5 py-2.5 text-left text-xs font-bold text-[#94a3b8] uppercase tracking-wider whitespace-nowrap">{{ $col }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-card-border">
                        @foreach($folders as $f)
                            @foreach($f['files'] as $file)
                                <tr class="hover:bg-white/50 transition-colors">
                                    <td class="px-5 py-3 text-sm font-semibold text-[#0f172a] whitespace-nowrap">{{ $file['name'] }}</td>
                                    <td class="px-5 py-3 text-sm text-[#64748b] whitespace-nowrap">{{ $f['name'] }}</td>
                                    <td class="px-5 py-3 text-sm text-[#64748b] whitespace-nowrap">{{ $file['date'] }}</td>
                                    <td class="px-5 py-3 text-sm text-[#64748b] whitespace-nowrap">{{ $file['source'] }}</td>
                                    <td class="px-5 py-3 whitespace-nowrap">
                                        <div class="flex items-center gap-3 text-sm font-semibold text-[#E569B6]">
                                            @if(!empty($file['document']))
                                                <a href="{{ route('documents.download', $file['document']->id) }}" target="_blank" class="hover:text-[#C94A9A]">View</a>
                                                <a href="{{ route('documents.download', $file['document']->id) }}" class="hover:text-[#C94A9A]">Download</a>
                                                <x-clients.doc-move :document="$file['document']" :current="$f['key']" :options="$moveOptions" />
                                                <form method="POST" action="{{ route('documents.archive', $file['document']->id) }}" class="inline"
                                                      @submit.prevent="$store.dialog.confirmSubmit($el, {
                                                          title: 'Archive this file?',
                                                          message: 'You can restore it from Archived below.',
                                                          confirmLabel: 'Archive',
                                                          variant: 'warning',
                                                      })">
                                                    @csrf
                                                    <button type="submit" class="text-[#b54708] hover:text-[#912018]">Remove</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.panel>
    </div>

    {{-- ── Search results (live filter across every folder) ───────────────── --}}
    <div x-show="search.trim()" x-cloak>
        <x-ui.panel bodyClass="p-0">
            <div class="px-5 pt-5 pb-4 flex items-center justify-between">
                <div>
                    <h3 class="text-base font-bold text-[#0f172a]">Search results</h3>
                    <p class="text-sm text-[#94a3b8] mt-0.5">Matching “<span class="font-semibold text-[#475569]" x-text="search"></span>” across all folders.</p>
                </div>
                <button type="button" @click="search = ''" class="text-sm font-semibold text-[#E569B6] hover:text-[#C94A9A]">Clear</button>
            </div>
            <div class="w-full overflow-x-auto no-scrollbar">
                <table class="w-full min-w-[640px] border-collapse">
                    <thead>
                        <tr class="border-y border-card-border bg-white/60">
                            @foreach(['Document','Folder','Date','Source','Actions'] as $col)
                                <th class="px-5 py-2.5 text-left text-xs font-bold text-[#94a3b8] uppercase tracking-wider whitespace-nowrap">{{ $col }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-card-border">
                        @foreach($folders as $f)
                            @foreach($f['files'] as $file)
                                <tr class="hover:bg-white/50 transition-colors"
                                    x-show="matches('{{ addslashes($file['name'].' '.$f['name'].' '.$file['source']) }}')">
                                    <td class="px-5 py-3 text-sm font-semibold text-[#0f172a] whitespace-nowrap">{{ $file['name'] }}</td>
                                    <td class="px-5 py-3 text-sm text-[#64748b] whitespace-nowrap">{{ $f['name'] }}</td>
                                    <td class="px-5 py-3 text-sm text-[#64748b] whitespace-nowrap">{{ $file['date'] }}</td>
                                    <td class="px-5 py-3 text-sm text-[#64748b] whitespace-nowrap">{{ $file['source'] }}</td>
                                    <td class="px-5 py-3 whitespace-nowrap">
                                        <div class="flex items-center gap-3 text-sm font-semibold text-[#E569B6]">
                                            @if(!empty($file['document']))
                                                <a href="{{ route('documents.download', $file['document']->id) }}" target="_blank" class="hover:text-[#C94A9A]">View</a>
                                                <a href="{{ route('documents.download', $file['document']->id) }}" class="hover:text-[#C94A9A]">Download</a>
                                                <x-clients.doc-move :document="$file['document']" :current="$f['key']" :options="$moveOptions" />
                                                <form method="POST" action="{{ route('documents.archive', $file['document']->id) }}" class="inline"
                                                      @submit.prevent="$store.dialog.confirmSubmit($el, {
                                                          title: 'Archive this file?',
                                                          message: 'You can restore it from Archived below.',
                                                          confirmLabel: 'Archive',
                                                          variant: 'warning',
                                                      })">
                                                    @csrf
                                                    <button type="submit" class="text-[#b54708] hover:text-[#912018]">Remove</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{-- No-match empty state: shown when every row is filtered out --}}
            @php $allSearchText = collect($folders)->flatMap(fn($f)=>collect($f['files'])->map(fn($file)=>$file['name'].' '.$f['name'].' '.$file['source']))->values(); @endphp
            @if($allSearchText->isNotEmpty())
                <div x-show="![{{ $allSearchText->map(fn($t)=>"'".addslashes($t)."'")->implode(',') }}].some(t => matches(t))"
                     x-cloak class="px-5 py-12 text-center text-sm text-[#94a3b8] italic">
                    No documents match your search.
                </div>
            @endif
        </x-ui.panel>
    </div>

    @if($archivedDocs->isNotEmpty())
        <div x-data="{ open: false }" class="mt-2">
            <button type="button" @click="open = !open" class="flex items-center gap-2 text-xs font-bold text-[#94a3b8] hover:text-[#475569]">
                <svg class="w-3.5 h-3.5 transition-transform" :class="open ? 'rotate-90' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="9 18 15 12 9 6"/></svg>
                Archived ({{ $archivedDocs->count() }}) — wrong-slot uploads can be restored or left here
            </button>
            <div x-show="open" x-cloak class="mt-3 rounded-2xl border border-[#e2e8f0] bg-[#fafcff] overflow-hidden">
                <table class="w-full min-w-[560px] border-collapse">
                    <tbody class="divide-y divide-[#f1f5f9]">
                        @foreach($archivedDocs as $doc)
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

    <div class="vx-dropz" @click="scanOpen = true">Drop files here, or click to scan / upload</div>
</div>{{-- /vx-files --}}

{{-- ── Scan / Upload modal (real file pick → AI classify → real save) ──── --}}
    <template x-teleport="body">
        <div x-show="scanOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="scanOpen = false" @dragover.prevent @drop.prevent></div>
            <div class="relative w-full max-w-xl bg-white rounded-[20px] shadow-2xl overflow-hidden"
                 @click.stop
                 x-data="docScan({ recognizeUrl: '{{ route('ai.recognize-document') }}', clientName: @js($client->first_name.' '.$client->last_name) })"
                 @open-scan.window="if ($event.detail?.name) docName = $event.detail.name; if ($event.detail?.folder) folder = $event.detail.folder;">
                <form method="POST" action="{{ route('documents.store') }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="documentable_type" value="Client">
                    <input type="hidden" name="documentable_id" value="{{ $client->id }}">

                    <div class="px-7 py-5 border-b border-[#eef2f9] flex justify-between items-center">
                        <h3 class="text-lg font-bold text-[#0f172a]">Scan / Upload Document</h3>
                        <button type="button" @click="scanOpen = false" class="w-8 h-8 rounded-full border border-[#eef2f9] flex items-center justify-center text-[#94a3b8] hover:bg-[#f8fafc]">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                        </button>
                    </div>

                    <div class="p-7 space-y-4 max-h-[70vh] overflow-y-auto transition"
                         @dragover.prevent="over = true"
                         @dragenter.prevent="over = true"
                         @dragleave.prevent="over = false"
                         @drop.prevent="over = false; dropFile($event)"
                         :class="over ? 'ring-2 ring-inset ring-[#E569B6] bg-[#F5FAF8]' : ''">
                        {{-- File row --}}
                        <input type="file" name="file" x-ref="docFile" class="hidden" accept=".pdf,.jpg,.jpeg,.png,.webp,.doc,.docx,.gif" @change="pickFile($event)">
                        <div class="flex items-center justify-between gap-3 rounded-xl border border-card-border bg-card px-4 py-3">
                            <div class="flex items-center gap-3 min-w-0">
                                <span class="w-9 h-9 rounded-lg bg-[#DFEEE9] text-[#E569B6] flex items-center justify-center shrink-0">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                </span>
                                <div class="min-w-0">
                                    <div class="text-sm font-bold text-[#0f172a] truncate" x-text="fileName || 'No file selected'"></div>
                                    <div class="text-xs text-[#94a3b8]" x-text="fileMeta"></div>
                                </div>
                            </div>
                            <button type="button" @click="$refs.docFile.click()" class="inline-flex items-center gap-1.5 cursor-pointer text-sm font-semibold text-[#475569] border border-[#d8e2f0] rounded-[8px] px-3 py-1.5 hover:border-[#94a3b8]">
                                <span x-text="file ? 'Replace' : 'Choose file'"></span>
                            </button>
                        </div>

                        {{-- Reading / detected / states --}}
                        <div x-show="loading" x-cloak class="flex items-center gap-2.5 rounded-xl border border-[#CFE3DC] bg-[#EEF6F3] px-4 py-3">
                            <svg class="w-4 h-4 text-[#E569B6] animate-spin shrink-0" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-90" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.4 0 0 5.4 0 12h4z"/></svg>
                            <p class="text-sm text-[#E569B6] font-semibold">Reading the document…</p>
                        </div>

                        <div x-show="detected?.document_type" x-cloak class="flex items-start gap-2.5 rounded-xl border border-[#CFE3DC] bg-[#EEF6F3] px-4 py-3">
                            <svg class="w-4 h-4 text-[#E569B6] shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2a10 10 0 1 0 10 10A10 10 0 0 0 12 2z"/><path d="M12 8v4M12 16h.01"/></svg>
                            <div class="min-w-0">
                                <p class="text-sm text-[#E569B6]">Detected: <span class="font-bold text-[#C94A9A]" x-text="detected?.document_type"></span> <span x-show="detected?.confidence">— <span x-text="detected?.confidence"></span> confidence</span></p>
                                <p x-show="detected?.summary" class="text-xs text-[#E569B6] mt-0.5" x-text="detected?.summary"></p>
                            </div>
                        </div>

                        <p x-show="error" x-cloak x-text="error" class="text-sm font-semibold text-[#d92d20]"></p>

                        <div>
                            <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Document name <span class="text-[#dc2626]">*</span></label>
                            <input type="text" name="name" x-model="docName" required placeholder="e.g. Prior Authorization — Jane Doe" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                        </div>
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Suggested folder</label>
                                <div class="relative">
                                    <select name="category" x-model="folder" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6] appearance-none pr-9 cursor-pointer">
                                        @foreach($allFolderNames as $fn)<option>{{ $fn }}</option>@endforeach
                                    </select>
                                    <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Client</label>
                                <input type="text" value="{{ $client->first_name }} {{ $client->last_name }}" readonly class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-card text-sm text-[#64748b] outline-none cursor-not-allowed">
                            </div>
                        </div>
                        <div x-show="detected?.summary" x-cloak>
                            <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">AI reading <span class="font-normal normal-case text-[#cbd5e1]">(for review — verified by you)</span></label>
                            <textarea rows="2" x-model="notes" readonly class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-[#f8fafc] text-sm text-[#64748b] outline-none"></textarea>
                        </div>
                    </div>

                    <div class="px-7 py-4 border-t border-[#eef2f9] flex items-center justify-between">
                        <x-ui.btn variant="outline" type="button" x-on:click="scanOpen = false">Cancel</x-ui.btn>
                        <button type="submit" :disabled="!file"
                            :class="file ? 'bg-[#E569B6] hover:bg-[#C94A9A] text-white' : 'bg-[#e2e8f0] text-[#94a3b8] cursor-not-allowed'"
                            class="px-5 py-2 rounded-[9px] text-sm font-semibold transition-colors inline-flex items-center gap-2">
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
    // Scan/Upload modal: real file pick → Claude document recognition → pre-fill + real save.
    function docScan(cfg) {
        return {
            file: null, fileName: '', fileMeta: '',
            loading: false, error: '', detected: null, over: false,
            docName: '', notes: '', folder: 'General',
            pickFile(e) {
                const f = e.target.files && e.target.files[0];
                this.acceptFile(f);
            },
            dropFile(e) {
                const f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
                if (!f) return;
                // Put the dropped file into the hidden input so the form submits it,
                // then read it with the AI classifier exactly like a picked file.
                try {
                    const dt = new DataTransfer();
                    dt.items.add(f);
                    if (this.$refs.docFile) this.$refs.docFile.files = dt.files;
                } catch (err) { /* older browsers: user re-picks to attach */ }
                this.acceptFile(f);
            },
            acceptFile(f) {
                if (!f) return;
                this.file = f;
                this.fileName = f.name;
                this.fileMeta = Math.max(1, Math.round(f.size / 1024)) + ' KB';
                this.detected = null; this.error = '';
                this.docName = f.name.replace(/\.[^.]+$/, '');
                this.classify(f);
            },
            classify(f) {
                if (!/\.(pdf|jpe?g|png|webp)$/i.test(f.name)) { this.detected = { unsupported: true }; return; }
                this.loading = true; this.error = '';
                const fd = new FormData(); fd.append('file', f);
                fetch(cfg.recognizeUrl, {
                    method: 'POST', body: fd,
                    headers: {
                        'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').getAttribute('content'),
                        'Accept': 'application/json',
                    },
                })
                .then(async (r) => {
                    const b = await r.json().catch(() => ({}));
                    if (r.ok && b.ok) {
                        this.detected = b.result;
                        if (b.result.summary) this.notes = b.result.summary;
                        if (b.result.document_type && b.result.document_type !== 'Other') {
                            this.docName = b.result.document_type + ' — ' + cfg.clientName;
                            this.folder = this.suggestFolder(b.result.document_type);
                        }
                    } else if (r.status === 503) { this.detected = { unavailable: true }; }
                    else if (r.status === 422) { this.detected = { unsupported: true }; }
                    else { this.error = b.error || 'Could not classify this file.'; }
                })
                .catch(() => { this.error = 'Could not reach the classify service.'; })
                .finally(() => { this.loading = false; });
            },
            suggestFolder(type) {
                const m = {
                    'Prior Authorization': 'Authorizations', 'Approval Notice': 'Authorizations', 'Denial Notice': 'Authorizations',
                    'Medical Needs Form': 'Eligibility', 'DHS-390': 'Eligibility', 'MSA-4676': 'Eligibility', 'Assessment Notice': 'Eligibility',
                    'EOB': 'Billing — Claims & EOBs',
                };
                return m[type] || 'General';
            },
        };
    }
</script>
@endpush
@endonce