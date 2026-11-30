@extends('layouts.app')

@section('content')
@php
    $initialRunsPayload = $initialRuns->getCollection()->map(function ($r) {
        return [
            'id' => $r->id,
            'source' => $r->source,
            'source_label' => $r->sourceLabel(),
            'mode' => $r->mode,
            'scope' => $r->scope,
            'status' => $r->status,
            'candidates' => $r->candidates,
            'with_id' => $r->with_id,
            'updated' => $r->updated,
            'no_image' => $r->no_image,
            'file_missing' => $r->file_missing ?? 0,
            'skipped_back_only' => $r->skipped_back_only,
            'no_id' => $r->no_id,
            'items_count' => $r->items_count,
            'started_at' => optional($r->started_at)->toIso8601String(),
            'finished_at' => optional($r->finished_at)->toIso8601String(),
            'created_at' => optional($r->created_at)->toIso8601String(),
            'user' => $r->user ? [
                'id' => $r->user->id,
                'name' => trim((string) ($r->user->name ?? '')) ?: $r->user->email,
            ] : null,
        ];
    })->values();
@endphp

<div class="space-y-5 font-['Outfit',sans-serif]"
     x-data="idPhotoAgentUi(@js([
         'runUrl' => route('staff.id-photo-agent.run'),
         'historyUrl' => route('staff.id-photo-agent.history'),
         'runShowUrl' => url('/staff/id-photo-agent/runs'),
         'csrf' => csrf_token(),
         'clientTabs' => $clientTabs,
         'caregiverTabs' => $caregiverTabs,
         'defaultClientTabs' => $defaultClientTabs,
         'defaultCaregiverTabs' => $defaultCaregiverTabs,
         'initialTab' => $activeTab,
         'initialRuns' => $initialRunsPayload,
         'historyMeta' => [
             'current_page' => $initialRuns->currentPage(),
             'last_page' => $initialRuns->lastPage(),
             'total' => $initialRuns->total(),
         ],
     ]))">

    <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div class="min-w-0">
            <p class="text-[12px] font-bold text-[#64748b]">
                <a href="{{ route('staff.index', ['tab' => 'agents']) }}" class="hover:text-[#E569B6] hover:underline">Staff &amp; AI Agents</a>
                <span class="text-[#cbd5e1]"> / </span>
                ID Photo
            </p>
            <h1 class="text-[28px] font-extrabold text-[#0F172A] tracking-tight leading-tight mt-1">ID Photo agent</h1>
            <p class="text-[13px] text-[#64748b] mt-1.5 max-w-xl">
                Serenity Cares-owned tool — finds front IDs on charts, sets profile icons, and keeps an audit of every run.
            </p>
        </div>
        <div class="inline-flex rounded-xl border border-[#e2e8f0] bg-[#f8fafc] p-1 shrink-0">
            <button type="button" @click="tab = 'run'"
                :class="tab === 'run' ? 'bg-white shadow-sm text-[#E569B6]' : 'text-[#64748b] hover:text-[#334155]'"
                class="px-4 py-2 rounded-[10px] text-sm font-bold transition">Run</button>
            <button type="button" @click="openHistory()"
                :class="tab === 'history' ? 'bg-white shadow-sm text-[#E569B6]' : 'text-[#64748b] hover:text-[#334155]'"
                class="px-4 py-2 rounded-[10px] text-sm font-bold transition">
                History
                <span class="ml-1 text-[11px] font-black text-[#94a3b8]" x-text="'(' + historyMeta.total + ')'"></span>
            </button>
        </div>
    </div>

    @include('pages.staff-ai-agents.partials.subtabs', [
        'tab' => 'agents',
        'agentCount' => $agentCount,
        'staffCount' => $staffCount,
    ])

    {{-- ─── RUN TAB ─────────────────────────────────────────────── --}}
    <div x-show="tab === 'run'" x-cloak class="space-y-5">
        <div class="rounded-2xl border border-[#dbe6ff] bg-gradient-to-br from-[#f3f8ff] to-white px-5 py-4">
            <p class="text-sm font-semibold text-[#1e293b] leading-relaxed">
                Status filters match the <span class="font-black">Clients</span> and <span class="font-black">Caregivers</span> lists
                (default: Pending + Approved / Onboarding + Active). Back of ID is never used.
            </p>
        </div>

        {{-- Prominent processing state (staff-visible while request runs) --}}
        <div x-show="busy" x-cloak x-ref="processingBanner"
             class="rounded-2xl border-2 border-[#E569B6] bg-[#eff4ff] shadow-md overflow-hidden"
             role="status" aria-live="polite">
            <div class="px-5 py-5 flex items-start gap-4">
                <div class="shrink-0 w-12 h-12 rounded-full bg-[#E569B6] text-white flex items-center justify-center">
                    <svg class="w-6 h-6 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/>
                        <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
                    </svg>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-base font-black text-[#C94A9A]" x-text="busyTitle"></p>
                    <p class="text-sm font-semibold text-[#33564d] mt-1" x-text="busyHint"></p>
                    <p class="text-xs font-bold text-[#E569B6] mt-2 tabular-nums">
                        Elapsed <span x-text="elapsedLabel"></span>
                    </p>
                </div>
            </div>
            <div class="h-2 bg-[#c7d7ee] overflow-hidden">
                <div class="h-full w-1/3 bg-[#E569B6] rounded-r-full id-photo-progress-bar"></div>
            </div>
        </div>

        <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm overflow-hidden"
             :class="busy && 'ring-2 ring-[#E569B6]/25'">
            <div class="px-5 py-4 border-b border-[#eef2f9] flex items-center justify-between gap-3"
                 :class="busy && 'bg-[#eff4ff]/60'">
                <div>
                    <h2 class="text-base font-black text-[#0f172a]">Filters</h2>
                    <p class="text-xs text-[#94a3b8] mt-0.5 font-semibold">Scoped to your organization · empty photos only</p>
                </div>
                <span x-show="busy" x-cloak class="inline-flex items-center gap-2 text-xs font-black uppercase tracking-wide text-[#E569B6]">
                    <span class="relative flex h-2.5 w-2.5">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-[#E569B6] opacity-60"></span>
                        <span class="relative inline-flex rounded-full h-2.5 w-2.5 bg-[#E569B6]"></span>
                    </span>
                    Processing
                </span>
            </div>

            <div class="px-5 py-5 space-y-5" :class="busy && 'opacity-50 pointer-events-none'">
                <div>
                    <label class="block text-xs font-black text-[#64748b] uppercase tracking-wide mb-2">Who</label>
                    <div class="flex flex-wrap gap-2">
                        <template x-for="opt in [{v:'both',l:'Clients + caregivers'},{v:'clients',l:'Clients only'},{v:'caregivers',l:'Caregivers only'}]" :key="opt.v">
                            <button type="button" @click="scope = opt.v"
                                :class="scope === opt.v ? 'border-[#E569B6] bg-[#eff4ff] text-[#E569B6]' : 'border-[#e2e8f0] text-[#475569] hover:border-[#c7d7ee]'"
                                class="px-3 py-2 rounded-[9px] border text-sm font-semibold transition" x-text="opt.l"></button>
                        </template>
                    </div>
                </div>

                <div x-show="scope !== 'caregivers'" class="space-y-2">
                    <p class="text-xs font-black text-[#64748b] uppercase tracking-wide">Client status <span class="font-semibold normal-case text-[#94a3b8]">(same tabs as Clients list)</span></p>
                    <div class="flex flex-wrap gap-1 border-b border-[#e2e8f0] pb-1">
                        <template x-for="opt in clientTabList" :key="'c-'+opt.key">
                            <button type="button" @click="toggleClientTab(opt.key)"
                                class="px-3 py-2 text-sm font-semibold transition border-b-2 -mb-px"
                                :class="isClientTabOn(opt.key) ? 'border-[#E569B6] text-[#0f172a]' : 'border-transparent text-[#64748b] hover:text-[#334155]'"
                                x-text="opt.label"></button>
                        </template>
                    </div>
                </div>

                <div x-show="scope !== 'clients'" class="space-y-2">
                    <p class="text-xs font-black text-[#64748b] uppercase tracking-wide">Caregiver status <span class="font-semibold normal-case text-[#94a3b8]">(same tabs as Caregivers list)</span></p>
                    <div class="flex flex-wrap gap-1 border-b border-[#e2e8f0] pb-1">
                        <template x-for="opt in caregiverTabList" :key="'g-'+opt.key">
                            <button type="button" @click="toggleCaregiverTab(opt.key)"
                                class="px-3 py-2 text-sm font-semibold transition border-b-2 -mb-px"
                                :class="isCaregiverTabOn(opt.key) ? 'border-[#E569B6] text-[#0f172a]' : 'border-transparent text-[#64748b] hover:text-[#334155]'"
                                x-text="opt.label"></button>
                        </template>
                    </div>
                </div>
            </div>

            <div class="px-5 py-4 border-t border-[#eef2f9] bg-[#f8fafc] flex flex-wrap items-center gap-3"
                 :class="busy && 'opacity-80'">
                <button type="button" @click="confirmStart('run')" :disabled="busy"
                    class="inline-flex items-center gap-1.5 px-5 py-2.5 rounded-[9px] bg-[#E569B6] text-white text-sm font-bold hover:bg-[#C94A9A] disabled:cursor-not-allowed disabled:opacity-80"
                    :class="busy && busyMode === 'run' && 'ring-4 ring-[#E569B6]/30'">
                    <svg x-show="busy && busyMode === 'run'" x-cloak class="w-4 h-4 animate-spin" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                    <span x-text="busy && busyMode === 'run' ? 'Running…' : 'Run'"></span>
                </button>
                <p class="text-xs font-semibold text-[#94a3b8]">Sets profile photos from front IDs for charts that still need one.</p>
            </div>
        </div>

        <div x-show="error" x-cloak class="rounded-xl border border-[#fecaca] bg-[#fef2f2] px-4 py-3 text-sm font-bold text-[#b91c1c]" x-text="error"></div>

        <div x-show="successMessage && !busy" x-cloak x-transition
             class="rounded-xl border border-[#d1fadf] bg-[#ecfdf3] px-4 py-3 flex items-start justify-between gap-3">
            <div class="flex items-start gap-3 min-w-0">
                <span class="mt-0.5 inline-flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-[#12b76a] text-white">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                </span>
                <div class="min-w-0">
                    <p class="text-sm font-black text-[#067647]">Done</p>
                    <p class="text-sm font-semibold text-[#067647]/90 mt-0.5" x-text="successMessage"></p>
                </div>
            </div>
            <button type="button" @click="successMessage = ''" class="text-[#067647]/60 hover:text-[#067647] text-lg leading-none shrink-0">&times;</button>
        </div>

        {{-- Live result panel (hidden while a new run is in progress) --}}
        <div x-show="latestRun && !busy" x-cloak x-transition class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-[#eef2f9] flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-black text-[#0f172a]">
                        <span x-text="latestRun && latestRun.status === 'queued' ? 'Queued' : 'Run result'"></span>
                        <span class="text-[#94a3b8] font-bold text-sm" x-text="latestRun ? ' · #' + latestRun.id : ''"></span>
                    </h2>
                    <p class="text-xs text-[#94a3b8] mt-0.5 font-semibold" x-text="latestRun ? (latestRun.source_label + (latestRun.user ? ' · ' + latestRun.user.name : '')) : ''"></p>
                </div>
                <button type="button" @click="tab = 'history'; openRun(latestRun)" class="text-xs font-bold text-[#E569B6] hover:underline">View in History</button>
            </div>
            <div class="flex flex-wrap gap-1.5 px-4 py-3 border-b border-[#eef2f9] bg-[#f8fafc]" x-show="latestRun && latestRun.status !== 'queued'">
                <template x-for="card in resultTabs(latestRun)" :key="'live-' + card.key">
                    <button type="button" @click="resultFilter = card.key"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold border transition"
                        :class="resultFilter === card.key
                            ? 'bg-[#E569B6] text-white border-[#E569B6] shadow-sm'
                            : 'bg-white text-[#475569] border-[#e2e8f0] hover:border-[#E569B6]/40'">
                        <span x-text="card.label"></span>
                        <span class="min-w-[1.25rem] text-center px-1 py-0.5 rounded-md text-[10px] font-black"
                            :class="resultFilter === card.key ? 'bg-white/20 text-white' : 'bg-[#f1f5f9] text-[#64748b]'"
                            x-text="card.value"></span>
                    </button>
                </template>
            </div>
            <div class="px-5 py-3 border-t border-[#eef2f9] bg-[#f8fafc]" x-show="latestRun && latestRun.status === 'queued'">
                <p class="text-sm font-semibold text-[#475569]">Job queued. Open History after the worker finishes to see per-person results.</p>
            </div>
            <div x-show="latestRun && latestRun.items && latestRun.items.length" class="max-h-[420px] overflow-y-auto divide-y divide-[#f1f5f9]">
                <template x-for="item in filteredItems(latestRun)" :key="item.id || (item.subject_type + '-' + item.subject_id + '-' + item.outcome)">
                    <div class="px-5 py-3 flex items-start gap-3 hover:bg-[#f8fafc]">
                        <span class="mt-0.5 shrink-0 w-2 h-2 rounded-full" :class="outcomeDot(item.outcome)"></span>
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
                                <a :href="item.chart_url" class="text-sm font-bold text-[#E569B6] hover:underline" x-text="item.subject_name"></a>
                                <span class="text-[11px] font-semibold text-[#94a3b8]" x-text="item.chart_kind + ' #' + item.subject_id"></span>
                                <span class="text-[11px] font-bold px-1.5 py-0.5 rounded-md" :class="outcomePill(item.outcome)" x-text="item.outcome_label"></span>
                            </div>
                            <p class="text-xs text-[#64748b] mt-0.5 font-medium" x-text="item.detail || item.document_name || ''"></p>
                        </div>
                    </div>
                </template>
                <p x-show="!filteredItems(latestRun).length" class="px-5 py-8 text-center text-xs font-semibold text-[#94a3b8]">No people in this tab.</p>
            </div>
        </div>
    </div>

    {{-- ─── HISTORY TAB ─────────────────────────────────────────── --}}
    <div x-show="tab === 'history'" x-cloak class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="text-sm font-semibold text-[#64748b]">Manual catch-ups, queued jobs, and automatic Scan ID / upload events.</p>
            <button type="button" @click="loadHistory()" :disabled="historyLoading"
                class="text-xs font-bold text-[#E569B6] hover:underline disabled:opacity-50">Refresh</button>
        </div>

        <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm overflow-hidden">
            <div x-show="historyLoading && !runs.length" class="px-5 py-10 text-center text-sm font-semibold text-[#94a3b8]">Loading history…</div>
            <div x-show="!historyLoading && !runs.length" class="px-5 py-10 text-center text-sm font-semibold text-[#94a3b8]">No runs yet. Use Run on the Run tab.</div>

            <div class="divide-y divide-[#f1f5f9]">
                <template x-for="run in runs" :key="run.id">
                    <div>
                        <button type="button" @click="toggleRun(run)"
                            class="w-full text-left px-5 py-4 hover:bg-[#f8fafc] flex items-start gap-3 transition">
                            <span class="mt-1.5 w-2.5 h-2.5 rounded-full shrink-0" :class="statusDot(run.status)"></span>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                    <span class="text-sm font-black text-[#0f172a]" x-text="'#' + run.id"></span>
                                    <span class="text-[11px] font-bold px-1.5 py-0.5 rounded-md bg-[#eff4ff] text-[#E569B6]" x-text="run.source_label"></span>
                                    <span class="text-[11px] font-bold px-1.5 py-0.5 rounded-md bg-[#f1f5f9] text-[#475569]" x-text="run.mode === 'dry_run' ? 'Preview' : 'Run'"></span>
                                    <span class="text-[11px] font-semibold text-[#94a3b8]" x-text="formatWhen(run.finished_at || run.created_at)"></span>
                                </div>
                                <p class="text-xs text-[#64748b] mt-1 font-semibold">
                                    <span x-text="run.user ? run.user.name : 'System'"></span>
                                    · <span x-text="run.scope"></span>
                                    · updated <span x-text="run.updated"></span>
                                    · items <span x-text="run.items_count"></span>
                                </p>
                            </div>
                            <svg class="w-4 h-4 text-[#94a3b8] shrink-0 mt-1 transition" :class="expandedId === run.id && 'rotate-180'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="6 9 12 15 18 9"/></svg>
                        </button>

                        <div x-show="expandedId === run.id" x-cloak class="border-t border-[#eef2f9] bg-[#fafbfc]">
                            <div x-show="detailLoading === run.id" class="px-5 py-6 text-sm font-semibold text-[#94a3b8]">Loading people…</div>
                            <div x-show="detailLoading !== run.id && detailCache[run.id]" class="flex flex-wrap gap-1.5 px-4 py-3 border-b border-[#eef2f9]">
                                <template x-for="card in resultTabs(detailCache[run.id] || run)" :key="run.id + '-tab-' + card.key">
                                    <button type="button" @click="historyFilter = card.key"
                                        class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-[11px] font-bold border transition"
                                        :class="historyFilter === card.key
                                            ? 'bg-[#E569B6] text-white border-[#E569B6]'
                                            : 'bg-white text-[#475569] border-[#e2e8f0] hover:border-[#E569B6]/40'">
                                        <span x-text="card.label"></span>
                                        <span class="min-w-[1.1rem] text-center px-1 rounded text-[10px] font-black"
                                            :class="historyFilter === card.key ? 'bg-white/20' : 'bg-[#f1f5f9] text-[#64748b]'"
                                            x-text="card.value"></span>
                                    </button>
                                </template>
                            </div>
                            <div class="max-h-[360px] overflow-y-auto divide-y divide-[#eef2f9]" x-show="detailCache[run.id] && detailCache[run.id].items">
                                <template x-for="item in filteredItems(detailCache[run.id], historyFilter)" :key="item.id">
                                    <div class="px-5 py-3 flex items-start gap-3">
                                        <span class="mt-0.5 shrink-0 w-2 h-2 rounded-full" :class="outcomeDot(item.outcome)"></span>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-baseline gap-x-2">
                                                <a :href="item.chart_url" class="text-sm font-bold text-[#E569B6] hover:underline" x-text="item.subject_name"></a>
                                                <span class="text-[11px] font-semibold text-[#94a3b8]" x-text="item.chart_kind + (item.subject_status ? ' · ' + item.subject_status : '')"></span>
                                                <span class="text-[11px] font-bold px-1.5 py-0.5 rounded-md" :class="outcomePill(item.outcome)" x-text="item.outcome_label"></span>
                                            </div>
                                            <p class="text-xs text-[#64748b] mt-0.5 font-medium" x-text="[item.document_name, item.detail].filter(Boolean).join(' — ')"></p>
                                        </div>
                                    </div>
                                </template>
                                <p x-show="detailCache[run.id] && !filteredItems(detailCache[run.id], historyFilter).length" class="px-5 py-4 text-xs font-semibold text-[#94a3b8]">No people in this tab.</p>
                            </div>
                        </div>
                    </div>
                </template>
            </div>

            <div class="px-5 py-3 border-t border-[#eef2f9] flex items-center justify-between" x-show="historyMeta.last_page > 1">
                <button type="button" @click="loadHistory(historyMeta.current_page - 1)" :disabled="historyMeta.current_page <= 1 || historyLoading"
                    class="text-xs font-bold text-[#E569B6] disabled:opacity-40">Previous</button>
                <span class="text-xs font-semibold text-[#94a3b8]" x-text="'Page ' + historyMeta.current_page + ' of ' + historyMeta.last_page"></span>
                <button type="button" @click="loadHistory(historyMeta.current_page + 1)" :disabled="historyMeta.current_page >= historyMeta.last_page || historyLoading"
                    class="text-xs font-bold text-[#E569B6] disabled:opacity-40">Next</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<style>
@keyframes idPhotoProgress {
    0% { transform: translateX(-100%); }
    100% { transform: translateX(400%); }
}
.id-photo-progress-bar {
    animation: idPhotoProgress 1.4s ease-in-out infinite;
}
</style>
<script>
function idPhotoAgentUi(cfg) {
    return {
        tab: cfg.initialTab || 'run',
        scope: 'both',
        clientTabList: Object.entries(cfg.clientTabs || {}).map(([key, label]) => ({ key, label })),
        caregiverTabList: Object.entries(cfg.caregiverTabs || {}).map(([key, label]) => ({ key, label })),
        selectedClientTabs: [...(cfg.defaultClientTabs || ['pending', 'active'])],
        selectedCaregiverTabs: [...(cfg.defaultCaregiverTabs || ['Pending', 'Active'])],
        busy: false,
        busyMode: null,
        busyTitle: '',
        busyHint: '',
        elapsedSec: 0,
        _elapsedTimer: null,
        error: '',
        successMessage: '',
        latestRun: null,
        resultFilter: 'updated',
        runs: cfg.initialRuns || [],
        historyMeta: cfg.historyMeta || { current_page: 1, last_page: 1, total: 0 },
        historyLoading: false,
        expandedId: null,
        detailLoading: null,
        detailCache: {},
        historyFilter: 'updated',

        get elapsedLabel() {
            const s = this.elapsedSec || 0;
            const m = Math.floor(s / 60);
            const r = s % 60;
            return m > 0 ? (m + 'm ' + String(r).padStart(2, '0') + 's') : (r + 's');
        },

        isClientTabOn(key) {
            if (key === 'all') return this.selectedClientTabs.length === 1 && this.selectedClientTabs[0] === 'all';
            return this.selectedClientTabs.includes(key) && !this.selectedClientTabs.includes('all');
        },
        isCaregiverTabOn(key) {
            if (key === 'all') return this.selectedCaregiverTabs.length === 1 && this.selectedCaregiverTabs[0] === 'all';
            return this.selectedCaregiverTabs.includes(key) && !this.selectedCaregiverTabs.includes('all');
        },
        toggleClientTab(key) {
            if (key === 'all') {
                this.selectedClientTabs = ['all'];
                return;
            }
            let next = this.selectedClientTabs.filter(t => t !== 'all');
            const i = next.indexOf(key);
            if (i >= 0) next.splice(i, 1);
            else next.push(key);
            if (!next.length) next = [...(cfg.defaultClientTabs || ['pending', 'active'])];
            this.selectedClientTabs = next;
        },
        toggleCaregiverTab(key) {
            if (key === 'all') {
                this.selectedCaregiverTabs = ['all'];
                return;
            }
            let next = this.selectedCaregiverTabs.filter(t => t !== 'all');
            const i = next.indexOf(key);
            if (i >= 0) next.splice(i, 1);
            else next.push(key);
            if (!next.length) next = [...(cfg.defaultCaregiverTabs || ['Pending', 'Active'])];
            this.selectedCaregiverTabs = next;
        },

        beginBusy(mode) {
            this.busy = true;
            this.busyMode = mode;
            this.elapsedSec = 0;
            this.error = '';
            this.successMessage = '';
            this.busyTitle = 'Running…';
            this.busyHint = 'Looking for front IDs on matching charts and setting profile photos. This can take a minute — keep this tab open.';
            if (this._elapsedTimer) clearInterval(this._elapsedTimer);
            this._elapsedTimer = setInterval(() => { this.elapsedSec += 1; }, 1000);
            this.$nextTick(() => {
                this.$refs.processingBanner?.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            });
        },

        endBusy() {
            this.busy = false;
            this.busyMode = null;
            if (this._elapsedTimer) {
                clearInterval(this._elapsedTimer);
                this._elapsedTimer = null;
            }
        },

        notifyToast(message, type = 'success') {
            if (! message) return;
            if (window.toastr && typeof window.toastr[type] === 'function') {
                window.toastr[type](message);
                return;
            }
            // Fallback if Vite bundle hasn't exposed toastr yet
            if (window.toastr && typeof window.toastr.success === 'function') {
                window.toastr.success(message);
            }
        },

        resultTabs(run) {
            if (!run) return [];
            const items = run.items || [];
            const count = (keys) => items.filter(i => keys.includes(i.outcome)).length;
            const updatedN = run.updated ?? count(['updated', 'would_update']);
            const missingN = run.file_missing ?? count(['file_missing']);
            const cannotN = run.no_image ?? count(['no_image']);
            const noIdN = run.no_id ?? count(['no_id']);
            const backN = run.skipped_back_only ?? count(['back_id_only']);
            const tabs = [
                { key: 'updated', label: 'Photo set', value: updatedN },
                { key: 'file_missing', label: 'File missing', value: missingN },
                { key: 'no_image', label: 'Cannot read', value: cannotN },
                { key: 'no_id', label: 'No ID', value: noIdN },
            ];
            if (backN > 0) tabs.push({ key: 'back_id_only', label: 'Back ID only', value: backN });
            tabs.push({ key: 'all', label: 'All', value: items.length || (run.items_count ?? 0) });
            return tabs;
        },

        filteredItems(run, filter = null) {
            const items = (run && run.items) || [];
            const f = filter || this.resultFilter || 'all';
            if (f === 'all') return items;
            if (f === 'updated') {
                return items.filter(i => i.outcome === 'updated' || i.outcome === 'would_update');
            }
            return items.filter(i => i.outcome === f);
        },

        pickDefaultFilter(run) {
            const tabs = this.resultTabs(run);
            const preferred = ['updated', 'file_missing', 'no_image', 'no_id', 'back_id_only', 'all'];
            for (const key of preferred) {
                const t = tabs.find(x => x.key === key);
                if (t && t.value > 0) return key;
            }
            return 'all';
        },

        outcomeDot(o) {
            return ({
                updated: 'bg-[#12b76a]',
                would_update: 'bg-[#E569B6]',
                no_image: 'bg-[#f79009]',
                file_missing: 'bg-[#f04438]',
                back_id_only: 'bg-[#94a3b8]',
                no_id: 'bg-[#cbd5e1]',
                failed: 'bg-[#f04438]',
            })[o] || 'bg-[#cbd5e1]';
        },
        outcomePill(o) {
            return ({
                updated: 'bg-[#ecfdf3] text-[#067647]',
                would_update: 'bg-[#eff4ff] text-[#E569B6]',
                no_image: 'bg-[#fffbeb] text-[#b54708]',
                file_missing: 'bg-[#fef3f2] text-[#b42318]',
                back_id_only: 'bg-[#f1f5f9] text-[#475569]',
                no_id: 'bg-[#f8fafc] text-[#64748b]',
                failed: 'bg-[#fef3f2] text-[#b42318]',
            })[o] || 'bg-[#f1f5f9] text-[#475569]';
        },
        statusDot(s) {
            return ({ completed: 'bg-[#12b76a]', queued: 'bg-[#E569B6]', running: 'bg-[#f79009]', failed: 'bg-[#f04438]' })[s] || 'bg-[#94a3b8]';
        },
        formatWhen(iso) {
            if (!iso) return '';
            try { return new Date(iso).toLocaleString(); } catch (e) { return iso; }
        },

        async confirmStart(mode) {
            const options = {
                title: 'Run ID Photo agent?',
                message: 'Set profile photos from front IDs for charts that match your filters and still need a photo. Back of ID is never used.',
                confirmLabel: 'Run',
                cancelLabel: 'Cancel',
                variant: 'primary',
            };
            let ok = true;
            if (typeof window.appConfirm === 'function') ok = await window.appConfirm(options);
            if (ok) await this.start(mode || 'run');
        },

        async start(mode) {
            this.beginBusy(mode);
            try {
                const body = {
                    mode,
                    scope: this.scope,
                    client_tabs: this.selectedClientTabs,
                    caregiver_tabs: this.selectedCaregiverTabs,
                };
                const res = await fetch(cfg.runUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': cfg.csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify(body),
                });
                const data = await res.json();
                if (!res.ok || !data.ok) throw new Error(data.message || (data.errors && Object.values(data.errors).flat()[0]) || 'Run failed');
                this.latestRun = data.run;
                if (data.run.items) this.detailCache[data.run.id] = data.run;
                this.resultFilter = this.pickDefaultFilter(data.run);
                this.successMessage = data.message || 'Process finished.';
                this.notifyToast(this.successMessage, data.queued ? 'info' : 'success');
                await this.loadHistory(1, false);
                this.$nextTick(() => {
                    // Keep the success banner in view after the processing panel disappears
                    window.scrollTo({ top: Math.max(0, (window.scrollY || 0) - 40), behavior: 'smooth' });
                });
            } catch (e) {
                this.error = e.message || 'Something went wrong.';
                this.notifyToast(this.error, 'error');
            } finally {
                this.endBusy();
            }
        },

        async openHistory() {
            this.tab = 'history';
            if (!this.runs.length) await this.loadHistory();
        },

        async loadHistory(page, showSpinner = true) {
            if (showSpinner) this.historyLoading = true;
            try {
                const url = cfg.historyUrl + '?page=' + (page || this.historyMeta.current_page || 1);
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                if (!data.ok) throw new Error('Could not load history');
                this.runs = data.runs || [];
                this.historyMeta = data.meta || this.historyMeta;
            } catch (e) {
                this.error = e.message || 'History failed to load.';
            } finally {
                this.historyLoading = false;
            }
        },

        async toggleRun(run) {
            if (this.expandedId === run.id) { this.expandedId = null; return; }
            this.expandedId = run.id;
            this.historyFilter = this.pickDefaultFilter(this.detailCache[run.id] || run);
            await this.openRun(run);
        },

        async openRun(run) {
            if (!run) return;
            if (this.detailCache[run.id]?.items) {
                this.historyFilter = this.pickDefaultFilter(this.detailCache[run.id]);
                return;
            }
            this.detailLoading = run.id;
            try {
                const res = await fetch(cfg.runShowUrl + '/' + run.id, { headers: { 'Accept': 'application/json' } });
                const data = await res.json();
                if (data.ok) {
                    this.detailCache[run.id] = data.run;
                    this.historyFilter = this.pickDefaultFilter(data.run);
                }
            } finally {
                this.detailLoading = null;
            }
        },
    };
}
</script>
@endpush
@endsection
{{-- end content --}}
