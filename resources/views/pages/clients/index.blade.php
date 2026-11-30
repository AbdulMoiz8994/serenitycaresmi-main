@extends('layouts.app')

@section('content')
@php
    $itDays = $itDays ?? [];
    $driveSync = $driveSync ?? [];
    $vxNoAuth = collect($rows)->where('auth_alert', 'none')->count();
    $vxDocOnly = collect($rows)->where('auth_alert', 'doc_only')->count();
    $vxReassess = collect($rows)->where('auth_alert', 'reassess')->count();
@endphp
<div class="max-w-full mx-auto pb-12"
     x-data="clientRegistry(@js($rows), @js($tabCounts), @js($itDays), @js($driveSync))"
     x-init="init()">

    {{-- Flash --}}
    @if(session('success'))
        <div x-data="{show:true}" x-show="show" x-transition class="mb-4 flex items-center justify-between gap-3 rounded-xl border border-[#d1fadf] bg-[#ecfdf3] px-4 py-3 text-sm font-semibold text-[#067647]">
            <span>{{ session('success') }}</span>
            <button @click="show=false" class="text-[#067647]/60 hover:text-[#067647]">&times;</button>
        </div>
    @endif

    {{-- ── Header ─────────────────────────────────────────────────────────── --}}
    <div class="flex flex-wrap items-start justify-between gap-4 mb-5">
        <div>
            <h1 class="text-2xl font-extrabold text-[#0F172A] tracking-tight leading-tight">Clients</h1>
            <p class="text-sm text-[#64748b] mt-1">
                {{ number_format($stats['active']) }} active
                · {{ number_format($stats['pending']) }} pending approval
                · {{ number_format($stats['recovery']) }} in recovery
                · {{ number_format($stats['discharged']) }} discharged
            </p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            @if(auth()->user()?->isAdmin())
                <x-ui.btn variant="outline" :href="route('settings.registry-import', ['type' => 'clients'])" icon='<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>'>Import</x-ui.btn>
            @endif
            <x-ui.btn variant="outline" :href="route('clients.export')" icon='<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>'>Export</x-ui.btn>
            <x-ui.btn variant="outline" :href="route('intakes.index')">New intake</x-ui.btn>
            <x-ui.btn variant="primary" :href="route('clients.create')" icon='<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>'>
                Add New Client
            </x-ui.btn>
        </div>
    </div>

    {{-- ── KPI stat cards ─────────────────────────────────────────────────── --}}
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-3 mb-5">
        <button type="button" class="text-left" @click="tab = 'active'; kpiFilter = 'all'; alert = ''">
            <x-ui.stat-card label="Active Clients" :value="number_format($stats['active'])"
                :sub="$stats['dhs'].' DHS · '.$stats['mich'].' MICH'"
                :trend="$kpiTrends['active']['label']" :trend-up="$kpiTrends['active']['up']" accent="pink" />
        </button>
        <button type="button" class="text-left" @click="applyKpi('expiring')">
            <x-ui.stat-card label="Auth expiring ≤ 21 days" :value="$stats['auth_expiring']"
                sub="MICH PAs — renew soon"
                :trend="$kpiTrends['expiring']['label']" :trend-up="$kpiTrends['expiring']['up']" accent="teal" />
        </button>
        <button type="button" class="text-left" @click="applyKpi('expired')">
            <x-ui.stat-card label="Auth expired" :value="$stats['auth_expired']"
                sub="Service stopped" accent="soft" />
        </button>
        <button type="button" class="text-left" @click="applyKpi('compliance')">
            <x-ui.stat-card label="Compliance missing" :value="$stats['compliance_missing']"
                sub="Forms not yet received" accent="navy" />
        </button>
        <button type="button" class="text-left" @click="applyKpi('pending')">
            <x-ui.stat-card label="Pending onboarding" :value="number_format($stats['pending'])"
                sub="Awaiting approval"
                :trend="$kpiTrends['pending']['label']" :trend-up="$kpiTrends['pending']['up']" accent="teal" />
        </button>
    </div>

    {{-- ── Authorization alert strip ──────────────────────────────────────── --}}
    @if($stats['auth_expired'] || $stats['auth_expiring'] || $vxReassess || $vxDocOnly || $vxNoAuth)
    <div class="mb-5 flex flex-wrap gap-2">
        @if($stats['auth_expired'])
        <button type="button" @click="pickAlert('expired')"
                :class="alert === 'expired' ? 'border-[#E569B6] bg-[#FDF5FA] ring-1 ring-[#E569B6]/30' : 'border-[#fee4e2] bg-white hover:border-[#fca5a5]'"
                class="flex items-center gap-2.5 rounded-xl border px-3.5 py-2.5 text-left transition-colors min-w-[160px]">
            <span class="text-lg font-extrabold text-[#d92d20]">{{ $stats['auth_expired'] }}</span>
            <span class="min-w-0">
                <span class="block text-[12px] font-bold text-[#0F172A]">Authorization expired</span>
                <span class="block text-[11px] text-[#64748b]">Needs a new authorization</span>
            </span>
        </button>
        @endif
        @if($vxReassess)
        <button type="button" @click="pickAlert('reassess')"
                :class="alert === 'reassess' ? 'border-[#E569B6] bg-[#FDF5FA] ring-1 ring-[#E569B6]/30' : 'border-[#fdecc8] bg-white hover:border-[#fbbf24]'"
                class="flex items-center gap-2.5 rounded-xl border px-3.5 py-2.5 text-left transition-colors min-w-[160px]">
            <span class="text-lg font-extrabold text-[#b54708]">{{ $vxReassess }}</span>
            <span class="min-w-0">
                <span class="block text-[12px] font-bold text-[#0F172A]">Reassessment due</span>
                <span class="block text-[11px] text-[#64748b]">DHS · <a href="{{ route('authorizations', ['view' => 'reassess']) }}" class="underline font-bold" @click.stop>Open queue</a></span>
            </span>
        </button>
        @endif
        @if($stats['auth_expiring'])
        <button type="button" @click="pickAlert('expiring')"
                :class="alert === 'expiring' ? 'border-[#E569B6] bg-[#FDF5FA] ring-1 ring-[#E569B6]/30' : 'border-[#fdecc8] bg-white hover:border-[#fbbf24]'"
                class="flex items-center gap-2.5 rounded-xl border px-3.5 py-2.5 text-left transition-colors min-w-[160px]">
            <span class="text-lg font-extrabold text-[#b54708]">{{ $stats['auth_expiring'] }}</span>
            <span class="min-w-0">
                <span class="block text-[12px] font-bold text-[#0F172A]">Expiring within 30 days</span>
                <span class="block text-[11px] text-[#64748b]">Request the renewal now</span>
            </span>
        </button>
        @endif
        @if($vxDocOnly)
        <button type="button" @click="pickAlert('doc_only')"
                :class="alert === 'doc_only' ? 'border-[#E569B6] bg-[#FDF5FA] ring-1 ring-[#E569B6]/30' : 'border-[#e2e8f0] bg-white hover:border-[#cbd5e1]'"
                class="flex items-center gap-2.5 rounded-xl border px-3.5 py-2.5 text-left transition-colors min-w-[160px]">
            <span class="text-lg font-extrabold text-[#E569B6]">{{ $vxDocOnly }}</span>
            <span class="min-w-0">
                <span class="block text-[12px] font-bold text-[#0F172A]">PDF on file — enter auth</span>
                <span class="block text-[11px] text-[#64748b]"><a href="{{ route('authorizations', ['view' => 'doc_only']) }}" class="underline font-bold" @click.stop>Open queue</a></span>
            </span>
        </button>
        @endif
        @if($vxNoAuth)
        <button type="button" @click="pickAlert('none')"
                :class="alert === 'none' ? 'border-[#E569B6] bg-[#FDF5FA] ring-1 ring-[#E569B6]/30' : 'border-[#e2e8f0] bg-white hover:border-[#cbd5e1]'"
                class="flex items-center gap-2.5 rounded-xl border px-3.5 py-2.5 text-left transition-colors min-w-[160px]">
            <span class="text-lg font-extrabold text-[#64748b]">{{ $vxNoAuth }}</span>
            <span class="min-w-0">
                <span class="block text-[12px] font-bold text-[#0F172A]">Nothing on file</span>
                <span class="block text-[11px] text-[#64748b]">No PDF and no Care Detail yet</span>
            </span>
        </button>
        @endif
    </div>
    @endif

    {{-- ── Status filter tabs ─────────────────────────────────────────────── --}}
    <div class="flex items-center gap-2 overflow-x-auto no-scrollbar mb-4 pb-1">
        @php
            $tabs = [
                'all' => 'All', 'active' => 'Approved active', 'pending_dhs' => 'Pending DHS',
                'pending_mich' => 'Pending MICH', 'pending' => 'Pending', 'recovery' => 'Recovery',
                'on_hold' => 'On hold', 'discharged' => 'Discharged',
            ];
        @endphp
        @foreach($tabs as $key => $label)
            <button type="button" x-on:click="pickStatus('{{ $key }}'); kpiFilter = 'all'"
                :class="tab === '{{ $key }}' && !alert && kpiFilter === 'all' ? 'bg-[#E569B6] text-white border-[#E569B6] shadow-sm shadow-[#E569B6]/20' : 'bg-white text-slate-500 border-gray-200 hover:border-[#E569B6]/40 hover:text-[#E569B6]'"
                class="relative whitespace-nowrap px-3.5 py-2 text-[12px] font-bold rounded-full border transition-all">
                {{ $label }}
                <span class="ml-1 opacity-80" x-text="countTab('{{ $key }}')"></span>
            </button>
        @endforeach
    </div>

    {{-- Pending: list vs intake board --}}
    <div class="mb-4 flex flex-wrap items-center gap-3" x-show="tab === 'pending' && !alert" x-cloak>
        <div class="inline-flex rounded-full border border-[#e2e8f0] bg-white p-1">
            <button type="button" @click="setView('list')"
                    :class="view !== 'tracker' ? 'bg-[#E569B6] text-white' : 'text-[#64748b]'"
                    class="rounded-full px-3.5 py-1.5 text-xs font-bold transition-colors">Client list</button>
            <button type="button" @click="setView('tracker')"
                    :class="view === 'tracker' ? 'bg-[#E569B6] text-white' : 'text-[#64748b]'"
                    class="rounded-full px-3.5 py-1.5 text-xs font-bold transition-colors">Intake board</button>
        </div>
        <span class="text-xs text-[#94a3b8]" x-text="view === 'tracker' ? 'One card per client — press the action button.' : 'The same pending list as always.'"></span>
    </div>

    {{-- ── Search + filters ──────────────────────────────────────────────── --}}
    <div class="flex items-center gap-2 flex-wrap mb-4" x-show="!trackerOn">
        <div class="relative flex-1 min-w-[240px] max-w-[420px]">
            <svg class="w-4 h-4 text-[#94a3b8] absolute left-3 top-1/2 -translate-y-1/2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input x-model="search" type="text" placeholder="Filter by name, Medicaid ID, phone…"
                class="w-full pl-9 pr-3 py-2.5 bg-white border border-[#e2e8f0] rounded-[10px] text-sm font-medium text-[#1e293b] placeholder-[#94a3b8] outline-none focus:border-[#E569B6] transition-colors">
        </div>
        <span class="px-3 py-2 rounded-full text-sm font-semibold border border-[#e2e8f0] bg-white text-slate-500">All <span x-text="total"></span></span>
        <div class="relative ml-auto" @click.away="showFilters = false">
            <button type="button" @click="showFilters = !showFilters"
                class="px-3.5 py-2 rounded-full text-sm font-semibold border border-[#E569B6] text-[#E569B6] bg-white hover:bg-[#FCE8F5] transition-colors inline-flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
                More Filters
            </button>
            <div x-show="showFilters" x-cloak x-transition
                 class="absolute right-0 mt-2 w-56 bg-white rounded-xl shadow-xl border border-gray-100 p-3 z-20">
                <p class="text-[10px] font-black uppercase tracking-widest text-slate-400 mb-2">Program</p>
                <div class="flex flex-wrap gap-1.5">
                    <button x-on:click="program = 'all'" :class="program === 'all' ? 'bg-[#E569B6] text-white border-[#E569B6]' : 'bg-white text-[#475569] border-[#d8e2f0]'" class="px-3 py-1.5 rounded-full text-xs font-semibold border">All</button>
                    <button x-on:click="program = 'DHS'" :class="program === 'DHS' ? 'bg-[#E569B6] text-white border-[#E569B6]' : 'bg-white text-[#475569] border-[#d8e2f0]'" class="px-3 py-1.5 rounded-full text-xs font-semibold border">DHS</button>
                    <button x-on:click="program = 'MICH'" :class="program === 'MICH' ? 'bg-[#E569B6] text-white border-[#E569B6]' : 'bg-white text-[#475569] border-[#d8e2f0]'" class="px-3 py-1.5 rounded-full text-xs font-semibold border">MICH</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Resume / decision banner --}}
    <div x-show="!trackerOn && syncCfg.allowed && (syncRunning || syncNeedsDecision)" x-cloak
         class="mb-4 flex flex-wrap items-center gap-3 rounded-xl border px-4 py-3"
         :class="syncNeedsDecision ? 'border-[#fcd34d] bg-[#fffbeb]' : 'border-[#F5C6E4] bg-[#FDF5FA]'">
        <span class="inline-flex items-center gap-2 text-[13px] font-bold"
              :class="syncNeedsDecision ? 'text-[#92400e]' : 'text-[#3f1830]'">
            <span class="inline-block h-2 w-2 rounded-full"
                  :class="syncNeedsDecision ? 'bg-[#d97706]' : 'bg-[#E569B6] animate-pulse'"></span>
            <span x-show="syncRunning && !syncNeedsDecision">
                Sync in progress
                <span class="font-semibold opacity-80" x-show="syncProgress.progress_percent">
                    · <span x-text="syncProgress.progress_percent"></span>%
                </span>
            </span>
            <span x-show="syncNeedsDecision">Sync needs a decision · conflicts to review</span>
        </span>
        <span class="text-[12px] text-[#64748b] min-w-0 truncate" x-show="syncRunning && syncProgress.progress_message"
              x-text="syncProgress.progress_message"></span>
        <button type="button"
                class="ml-auto inline-flex items-center rounded-full bg-[#E569B6] text-white text-xs font-bold px-3.5 py-1.5 hover:bg-[#C94A9A]"
                @click="syncNeedsDecision ? openSyncResult(syncResultRunId || syncRunId) : resumeSyncPopup()">
            <span x-text="syncNeedsDecision ? 'Review now' : 'Show progress'"></span>
        </button>
    </div>

    <div x-show="!trackerOn && selected.length > 0" x-cloak class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-[#E569B6]/30 bg-[#FDF5FA] px-4 py-2.5">
        <p class="text-sm font-semibold text-slate-700">
            <span x-text="selected.length"></span> selected
        </p>
        <div class="flex items-center gap-2 flex-wrap">
            <button type="button" x-show="syncCfg.allowed && syncCfg.canEdit"
                    @click="openSync()" :disabled="!selected.length || syncRunning"
                    class="inline-flex items-center gap-1.5 rounded-full bg-[#E569B6] text-white px-3.5 py-1.5 text-xs font-bold hover:bg-[#C94A9A] transition-colors disabled:opacity-50">
                Sync from Drive
            </button>
            <button type="button" @click="selectFiltered()" class="text-xs font-semibold text-[#E569B6] hover:underline">Select all filtered</button>
            <a :href="'{{ route('clients.export') }}?ids=' + selected.join(',')"
               class="inline-flex items-center gap-1.5 rounded-full bg-white border border-[#E569B6] text-[#E569B6] px-3.5 py-1.5 text-xs font-bold hover:bg-[#FCE8F5] transition-colors">
                Export selected
            </a>
            <button type="button" @click="selected = []" class="text-xs font-semibold text-slate-500 hover:text-slate-800">Clear</button>
        </div>
    </div>

    {{-- ── Registry table ─────────────────────────────────────────────────── --}}
    <div x-show="!trackerOn">
        <x-ui.panel bodyClass="p-0">
            <div class="w-full overflow-x-auto no-scrollbar">
                <table class="w-full min-w-[1200px] border-collapse">
                    <thead>
                        <tr class="border-b border-[#eef2f9] bg-[#F8F9FB]">
                            <th class="px-4 py-3 w-10">
                                <input type="checkbox" class="rounded border-gray-300 text-[#E569B6] focus:ring-[#E569B6]"
                                       :checked="allSelected" @click="toggleAll()">
                            </th>
                            @foreach(['Client','SSN / Medicaid ID','DOB (Age)','County','Program','MCO / ASW','Authorization','Caregiver','Last Compliance','Status'] as $col)
                                <th class="px-4 py-3 text-left text-xs font-bold text-[#94a3b8] uppercase tracking-wider whitespace-nowrap">{{ $col }}</th>
                            @endforeach
                            <th class="px-4 py-3 text-left text-xs font-bold text-[#94a3b8] uppercase tracking-wider whitespace-nowrap" x-show="tab === 'pending' && !alert">Days</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#f1f5f9]">
                        <template x-for="r in paged" :key="r.id">
                            <tr class="hover:bg-[#FDF5FA] transition-colors cursor-pointer" x-on:click="window.location = r.show_url">
                                <td class="px-4 py-3" @click.stop>
                                    <input type="checkbox" class="rounded border-gray-300 text-[#E569B6] focus:ring-[#E569B6]"
                                           :value="r.id" @click="toggleSelect(r.id)" :checked="selected.includes(r.id)">
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2.5">
                                        <div class="w-8 h-8 rounded-full overflow-hidden shrink-0 border border-[#F5C6E4]">
                                            <img :src="'https://ui-avatars.com/api/?name=' + encodeURIComponent(r.name) + '&background=FCE8F5&color=E569B6&bold=true'" class="w-full h-full object-cover" alt="">
                                        </div>
                                        <div class="min-w-0">
                                            <div class="text-sm font-bold text-[#0F172A] truncate" x-text="r.name"></div>
                                            <div class="text-[11px] font-medium text-slate-400 truncate" x-text="r.medicaid || 'No Medicaid ID'"></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-sm font-medium text-[#475569] whitespace-nowrap">
                                    <div x-text="r.ssn"></div>
                                    <div class="text-[11px] text-slate-400" x-text="r.medicaid || ''"></div>
                                </td>
                                <td class="px-4 py-3 text-sm font-medium text-[#1e293b] whitespace-nowrap">
                                    <span x-text="r.dob || '—'"></span>
                                    <span class="text-[#94a3b8]" x-show="r.age !== null">(<span x-text="r.age"></span>)</span>
                                </td>
                                <td class="px-4 py-3 text-sm font-medium text-[#1e293b]" x-text="r.county || '—'"></td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center gap-1 font-semibold rounded-full border text-xs px-2.5 py-0.5" :class="pillClass(r.program === 'DHS' ? 'indigo' : 'blue')" x-text="r.program_display || r.program"></span>
                                </td>
                                <td class="px-4 py-3 text-sm font-medium text-[#475569] whitespace-nowrap" x-text="r.mco || '—'"></td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center gap-1 font-semibold rounded-full border text-xs px-2.5 py-0.5" :class="pillClass(r.auth_tone)" x-text="r.auth_label"></span>
                                </td>
                                <td class="px-4 py-3 text-sm font-medium text-[#1e293b] whitespace-nowrap" x-text="r.caregiver || '—'"></td>
                                <td class="px-4 py-3 text-sm font-medium text-[#94a3b8] whitespace-nowrap" x-text="r.last_compliance || '—'"></td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center gap-1 font-semibold rounded-full border text-xs px-2.5 py-0.5" :class="pillClass(r.status_tone)" x-text="r.status"></span>
                                </td>
                                <td class="px-4 py-3 text-sm font-bold text-[#E569B6]" x-show="tab === 'pending' && !alert">
                                    <template x-if="itDays[r.id]"><span x-text="itDays[r.id].d + 'd'"></span></template>
                                    <template x-if="!itDays[r.id]"><span class="text-[#94a3b8] font-medium">—</span></template>
                                </td>
                                <td class="px-4 py-3 text-right" x-on:click.stop>
                                    <div class="relative inline-flex">
                                        <button type="button" class="w-8 h-8 rounded-lg border border-[#e5e7eb] flex items-center justify-center text-[#64748b] hover:text-[#E569B6] hover:border-[#E569B6] transition-colors"
                                                @click="openMenu = openMenu === r.id ? null : r.id" title="Actions">
                                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="5" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="12" cy="19" r="1.6"/></svg>
                                        </button>
                                        <div x-show="openMenu === r.id" x-cloak @click.away="openMenu = null"
                                             class="absolute right-0 mt-10 w-36 bg-white rounded-xl shadow-xl border border-gray-100 py-1 z-20 text-left">
                                            <a :href="r.show_url" class="block px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-[#FDF5FA] hover:text-[#E569B6]">Open chart</a>
                                            <form :action="r.show_url" method="POST" x-on:submit.prevent="if(confirm('Remove this client?')) $el.submit()" class="m-0">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="w-full text-left px-3 py-2 text-xs font-semibold text-[#dc2626] hover:bg-[#fef2f2]">Remove</button>
                                            </form>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        </template>
                        <tr x-show="total === 0">
                            <td colspan="13" class="px-4 py-16 text-center">
                                <div class="text-sm font-semibold text-[#0F172A]">No clients match your filters</div>
                                <div class="text-sm text-[#94a3b8] mt-1">Adjust the search or status tab, or enrol a new client.</div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="flex flex-col sm:flex-row items-center justify-between gap-3 px-5 py-4 border-t border-[#eef2f9]">
                <p class="text-sm font-medium text-[#94a3b8]">
                    Showing <span class="text-[#1e293b] font-bold" x-text="startEntry"></span>–<span class="text-[#1e293b] font-bold" x-text="endEntry"></span>
                    of <span class="text-[#1e293b] font-bold" x-text="total"></span> clients
                </p>
                <div class="flex items-center gap-1.5">
                    <button x-on:click="page > 1 && page--" :disabled="page === 1"
                        class="w-8 h-8 rounded-lg border border-[#e5e7eb] bg-white text-[#475569] flex items-center justify-center hover:border-[#94a3b8] disabled:opacity-40 disabled:cursor-not-allowed transition-colors">
                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"/></svg>
                    </button>
                    <template x-for="p in totalPages" :key="p">
                        <button x-on:click="page = p" :class="page === p ? 'bg-[#E569B6] text-white border-[#E569B6]' : 'bg-white text-[#475569] border-[#e5e7eb] hover:border-[#94a3b8]'" class="min-w-8 h-8 px-2 rounded-lg border text-sm font-bold transition-colors" x-text="p"></button>
                    </template>
                    <button x-on:click="page < totalPages && page++" :disabled="page === totalPages"
                        class="w-8 h-8 rounded-lg border border-[#e5e7eb] bg-white text-[#475569] flex items-center justify-center hover:border-[#94a3b8] disabled:opacity-40 disabled:cursor-not-allowed transition-colors">
                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                    </button>
                </div>
            </div>
        </x-ui.panel>
    </div>

    {{-- Intake board (Pending + tracker view) --}}
    <div x-show="trackerOn" x-cloak class="mt-2">
        @include('pages.clients.partials.intake-board')
    </div>

    @include('pages.clients.partials.drive-sync-modal')

    @if(($stats['attention'] ?? 0) > 0)
    <div class="mt-5 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-dashed border-[#E569B6]/40 bg-[#FDF5FA] px-5 py-4" x-show="!trackerOn">
        <div class="flex items-start gap-3">
            <span class="w-10 h-10 rounded-xl bg-[#FCE8F5] text-[#E569B6] flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            </span>
            <div>
                <p class="text-sm font-bold text-slate-900">
                    {{ $stats['attention'] }} {{ $stats['attention'] === 1 ? 'client needs' : 'clients need' }} your attention
                </p>
                <p class="text-xs text-slate-500 mt-0.5">Review billing holds, expiring authorizations, and missing compliance forms.</p>
            </div>
        </div>
        <a href="{{ route('workflow-queues') }}" class="inline-flex items-center gap-1 rounded-full bg-[#E569B6] text-white text-sm font-semibold px-5 py-2.5 hover:bg-[#C94A9A] transition-colors">
            View Approval Queue
            <span aria-hidden="true">→</span>
        </a>
    </div>
    @endif

</div>
@endsection

@push('scripts')
@include('pages.clients.partials.client-registry-script')
@endpush
