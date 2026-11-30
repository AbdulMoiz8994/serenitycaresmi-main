@extends('layouts.app')

@section('content')
@php
    $liveRows = collect($rows)->filter(fn ($r) => ($r['status'] ?? '') !== 'Inactive');
    $nOver = $liveRows->filter(fn ($r) => ! empty($r['checks_overdue']))->count();
    $nFlag = $liveRows->filter(fn ($r) => ! empty($r['checks_flagged']))->count();
    $nDue = $liveRows->filter(fn ($r) => ! empty($r['checks_expiring']))->count();
    $nComp = $liveRows->filter(fn ($r) => ! empty($r['compliance_missing']))->count();
    $caregiverAlerts = [];
    if ($nOver > 0) {
        $caregiverAlerts[] = ['overdue', 'exp', $nOver, 'Background checks overdue', $nDue ? $nDue.' more due soon' : 'Re-run or record the result'];
    }
    if ($nFlag > 0) {
        $caregiverAlerts[] = ['flagged', 'exp', $nFlag, 'Flagged — verify', 'Confirm same person by address'];
    }
    if (($kpis['pending'] ?? 0) > 0) {
        $caregiverAlerts[] = ['pending', 'soon', $kpis['pending'], 'Pending onboarding', 'Finish onboarding steps'];
    }
    if ($nComp > 0) {
        $caregiverAlerts[] = ['compliance', 'soon', $nComp, 'Compliance missing', 'This month\'s check-in not in'];
    }
@endphp
<div class="max-w-full mx-auto pb-12"
     x-data="{
        rows: @js($rows),
        kpis: @js($kpis),
        search: '',
        tab: 'all',
        program: 'all',
        kpiFilter: 'all',
        alert: '',
        showFilters: false,
        selected: [],
        openMenu: null,
        page: 1,
        perPage: 10,

        init() {
            const qs = new URLSearchParams(window.location.search);
            const alertMap = { overdue: 'overdue', flag: 'flagged', flagged: 'flagged', pending: 'pending', compliance: 'compliance' };
            const f = alertMap[qs.get('f')] || '';
            if (f) { this.alert = f; this.tab = 'all'; this.kpiFilter = 'all'; }
        },
        pickAlert(key) {
            this.alert = (this.alert === key ? '' : key);
            this.tab = 'all';
            this.kpiFilter = 'all';
            this.page = 1;
        },

        pillClass(tone) {
            return ({
                gray:   'bg-[#f1f5f9] text-[#475569] border-[#e2e8f0]',
                blue:   'bg-[#FCE8F5] text-[#E569B6] border-[#F5C6E4]',
                green:  'bg-[#ecfdf3] text-[#067647] border-[#d1fadf]',
                amber:  'bg-[#fff8eb] text-[#b54708] border-[#fdecc8]',
                red:    'bg-[#fef3f2] text-[#d92d20] border-[#fee4e2]',
                indigo: 'bg-[#FCE8F5] text-[#E569B6] border-[#F5C6E4]',
            })[tone] || 'bg-[#f1f5f9] text-[#475569] border-[#e2e8f0]';
        },
        matchFilters(r, tab) {
            const q = this.search.toLowerCase();
            const hay = [r.name, r.ssn, r.served, r.county, r.phone, r.program].filter(Boolean).join(' ').toLowerCase();
            if (q && !hay.includes(q)) return false;
            if (this.program !== 'all' && r.program !== this.program) return false;
            if (this.alert === 'overdue') return !!r.checks_overdue && r.status !== 'Inactive';
            if (this.alert === 'flagged') return !!r.checks_flagged && r.status !== 'Inactive';
            if (this.alert === 'pending') return r.status === 'Pending';
            if (this.alert === 'compliance') return !!r.compliance_missing && r.status !== 'Inactive';
            if (this.kpiFilter === 'expiring' && !r.checks_expiring) return false;
            if (this.kpiFilter === 'visits' && !r.visits_expiring) return false;
            if (this.kpiFilter === 'compliance' && !r.compliance_missing) return false;
            if (this.kpiFilter === 'pending' && r.status !== 'Pending') return false;
            if (this.kpiFilter === 'flagged' && !r.checks_flagged) return false;
            switch (tab) {
                case 'active':   return r.status === 'Active';
                case 'pending':  return r.status === 'Pending';
                case 'on_hold':  return r.status === 'On Hold';
                case 'family':   return r.type === 'Family';
                case 'agency':   return r.type === 'Agency';
                case 'livein':   return !!r.liveIn;
                default:         return true;
            }
        },
        get filtered() { return this.rows.filter(r => this.matchFilters(r, this.tab)); },
        countTab(t) { return this.rows.filter(r => this.matchFilters(r, t)).length; },
        get total() { return this.filtered.length; },
        get totalPages() { return Math.max(1, Math.ceil(this.total / this.perPage)); },
        get paged() {
            const start = (this.page - 1) * this.perPage;
            return this.filtered.slice(start, start + this.perPage);
        },
        get startEntry() { return this.total === 0 ? 0 : (this.page - 1) * this.perPage + 1; },
        get endEntry() { return Math.min(this.page * this.perPage, this.total); },
        get allSelected() { return this.paged.length > 0 && this.paged.every(r => this.selected.includes(r.id)); },
        toggleAll() {
            if (this.allSelected) {
                const ids = this.paged.map(r => r.id);
                this.selected = this.selected.filter(id => !ids.includes(id));
            } else {
                this.selected = [...new Set([...this.selected, ...this.paged.map(r => r.id)])];
            }
        },
        applyKpi(filter) {
            this.kpiFilter = this.kpiFilter === filter ? 'all' : filter;
            this.alert = '';
            this.tab = 'all';
            this.page = 1;
        },
        get statsLine() {
            const list = this.filtered;
            const count = (fn) => list.filter(fn).length;
            const familyPct = list.length ? Math.round((100 * count(r => r.type === 'Family')) / list.length) : 0;
            return `${count(r => r.status === 'Active')} active · ${count(r => r.status === 'Pending')} pending onboarding · ${count(r => r.status === 'On Leave')} on leave · ${count(r => r.status === 'On Hold')} on hold · ${count(r => r.status === 'Inactive')} inactive · ${familyPct}% family caregivers`;
        },
     }"
     x-init="$watch('search', () => page = 1); $watch('tab', () => { page = 1; if (tab !== 'all') alert = ''; }); $watch('program', () => page = 1); $watch('kpiFilter', () => page = 1); $watch('alert', () => page = 1)">

    @if(session('success'))
        <div x-data="{show:true}" x-show="show" x-transition class="mb-4 flex items-center justify-between gap-3 rounded-xl border border-[#d1fadf] bg-[#ecfdf3] px-4 py-3 text-sm font-semibold text-[#067647]">
            <span>{{ session('success') }}</span>
            <button @click="show=false" class="text-[#067647]/60 hover:text-[#067647]">&times;</button>
        </div>
    @endif

    {{-- Header --}}
    <div class="flex flex-wrap items-start justify-between gap-4 mb-5">
        <div>
            <h1 class="text-2xl font-extrabold text-[#0F172A] tracking-tight leading-tight">Caregivers</h1>
            <p class="text-sm text-[#64748b] mt-1" x-text="statsLine">
                {{ number_format($kpis['active']) }} active
                · {{ number_format($kpis['pending']) }} pending onboarding
                · {{ number_format($kpis['on_leave']) }} on leave
                · {{ number_format($kpis['on_hold']) }} on hold
                · {{ number_format($kpis['inactive']) }} inactive
                · {{ $kpis['family_pct'] }}% family caregivers
            </p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            @if(auth()->user()?->isAdmin())
                <x-ui.btn variant="outline" :href="route('settings.registry-import', ['type' => 'caregivers'])" icon='<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>'>Import</x-ui.btn>
            @endif
            <x-ui.btn variant="outline" :href="route('caregivers.export')" icon='<svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>'>Export</x-ui.btn>
            <a href="{{ route('caregivers.create') }}"
                class="inline-flex items-center gap-1.5 font-semibold rounded-full text-sm px-5 py-2.5 bg-[#E569B6] text-white hover:bg-[#C94A9A] transition-colors shadow-sm shadow-[#E569B6]/25">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                New Caregiver / Onboard
            </a>
        </div>
    </div>

    @if(count($caregiverAlerts))
    <div class="flex flex-col gap-2 mb-5">
        @foreach($caregiverAlerts as [$alertKey, $tone, $count, $title, $sub])
            @php
                $toneStyles = [
                    'exp' => 'border-[#fecaca] bg-[#fef2f2] hover:border-[#f87171] text-[#991b1b]',
                    'soon' => 'border-[#fde68a] bg-[#fffbeb] hover:border-[#fbbf24] text-[#92400e]',
                ];
                $activeStyles = 'ring-2 ring-[#E569B6] border-[#E569B6] bg-[#FCE8F5]';
            @endphp
            <button type="button"
                    @click="pickAlert('{{ $alertKey }}')"
                    :class="alert === '{{ $alertKey }}' ? '{{ $activeStyles }}' : '{{ $toneStyles[$tone] ?? $toneStyles['soon'] }}'"
                    class="w-full flex flex-wrap items-center justify-between gap-3 px-4 py-3 rounded-2xl border text-left transition">
                <span class="flex items-center gap-3 min-w-0">
                    <span class="inline-flex items-center justify-center min-w-[2rem] h-8 px-2 rounded-full bg-white/80 text-sm font-extrabold">{{ $count }}</span>
                    <span class="min-w-0">
                        <span class="block text-[13px] font-semibold">{{ $title }}</span>
                        <span class="block text-[12px] opacity-80 mt-0.5">{{ $sub }}</span>
                    </span>
                </span>
                <span class="text-[12px] font-semibold shrink-0" x-text="alert === '{{ $alertKey }}' ? 'Clear ✕' : 'Show →'"></span>
            </button>
        @endforeach
    </div>
    @endif

    {{-- KPI stat cards --}}
    <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-5 gap-3 mb-5">
        <button type="button" class="text-left" @click="tab = 'active'; kpiFilter = 'all'">
            <x-ui.stat-card label="Active Caregivers" :value="number_format($kpis['active'])"
                :sub="$kpis['family_pct'].'% family caregivers'"
                :trend="$kpiTrends['active']['label'] ?? null" :trend-up="$kpiTrends['active']['up'] ?? true" accent="pink" />
        </button>
        <button type="button" class="text-left" @click="applyKpi('expiring')">
            <x-ui.stat-card label="Background check expiring &lt; 30d" :value="$kpis['checks_expiring']"
                sub="ICHAT annual renewals" accent="teal" />
        </button>
        <button type="button" class="text-left" @click="applyKpi('visits')">
            <x-ui.stat-card label="Visits in next 14 days" :value="$kpis['visits_expiring']"
                sub="Scheduled / in progress" accent="soft" />
        </button>
        <button type="button" class="text-left" @click="applyKpi('compliance')">
            <x-ui.stat-card label="Compliance missing ({{ $kpis['compliance_pct'] }}%)" :value="$kpis['compliance_missing']"
                sub="Forms not yet received" accent="navy" />
        </button>
        <button type="button" class="text-left" @click="applyKpi('pending')">
            <x-ui.stat-card label="Pending onboarding" :value="number_format($kpis['pending'])"
                sub="In your queue"
                :trend="$kpiTrends['pending']['label'] ?? null" :trend-up="$kpiTrends['pending']['up'] ?? true" accent="teal" />
        </button>
    </div>

    {{-- Status filter tabs --}}
    <div class="flex items-center gap-2 overflow-x-auto no-scrollbar mb-4 pb-1">
        @php
            $tabs = [
                'all' => 'All', 'active' => 'Active', 'pending' => 'Pending',
                'on_hold' => 'On hold', 'family' => 'Family', 'agency' => 'Agency-sourced',
                'livein' => 'Live-in',
            ];
        @endphp
        @foreach($tabs as $key => $label)
            <button x-on:click="tab = '{{ $key }}'; kpiFilter = 'all'; alert = ''"
                :class="tab === '{{ $key }}' && kpiFilter === 'all' && !alert ? 'bg-[#E569B6] text-white border-[#E569B6] shadow-sm shadow-[#E569B6]/20' : 'bg-white text-slate-500 border-gray-200 hover:border-[#E569B6]/40 hover:text-[#E569B6]'"
                class="relative whitespace-nowrap px-3.5 py-2 text-[12px] font-bold rounded-full border transition-all">
                {{ $label }}
                <span class="ml-1 opacity-80" x-text="countTab('{{ $key }}')"></span>
            </button>
        @endforeach
    </div>

    {{-- Search + filters --}}
    <div class="flex items-center gap-2 flex-wrap mb-4">
        <div class="relative flex-1 min-w-[240px] max-w-[420px]">
            <svg class="w-4 h-4 text-[#94a3b8] absolute left-3 top-1/2 -translate-y-1/2" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <input x-model="search" type="text" placeholder="Filter by name, SSN, client, phone…"
                class="w-full pl-9 pr-3 py-2.5 bg-white border border-[#e2e8f0] rounded-[10px] text-sm font-medium text-[#1e293b] placeholder-[#94a3b8] outline-none focus:border-[#E569B6] transition-colors">
        </div>
        <span class="px-3 py-2 rounded-full text-sm font-semibold border border-[#e2e8f0] bg-white text-slate-500">All <span x-text="total"></span></span>
        <div class="relative ml-auto" @click.away="showFilters = false">
            <button type="button" @click="showFilters = !showFilters"
                class="px-3.5 py-2 rounded-full text-sm font-semibold border border-[#E569B6] text-[#E569B6] bg-white hover:bg-[#FCE8F5] transition-colors inline-flex items-center gap-1.5">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
                Filters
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

    {{-- Registry table --}}
    <x-ui.panel bodyClass="p-0">
        <div class="w-full overflow-x-auto no-scrollbar">
            <table class="w-full min-w-[1200px] border-collapse">
                <thead>
                    <tr class="border-b border-[#eef2f9] bg-[#F8F9FB]">
                        <th class="px-4 py-3 w-10">
                            <input type="checkbox" class="rounded border-gray-300 text-[#E569B6] focus:ring-[#E569B6]"
                                   :checked="allSelected" @click="toggleAll()">
                        </th>
                        @foreach(['Caregiver','SSN','DOB (Age)','County','Program','Client(s) served','Background checks','Last Compliance','Status'] as $col)
                            <th class="px-4 py-3 text-left text-xs font-bold text-[#94a3b8] uppercase tracking-wider whitespace-nowrap">{{ $col }}</th>
                        @endforeach
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#f1f5f9]">
                    <template x-for="r in paged" :key="r.id">
                        <tr class="hover:bg-[#FDF5FA] transition-colors cursor-pointer" x-on:click="window.location = '/caregivers/' + r.id">
                            <td class="px-4 py-3" @click.stop>
                                <input type="checkbox" class="rounded border-gray-300 text-[#E569B6] focus:ring-[#E569B6]"
                                       :value="r.id" x-model="selected">
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-8 h-8 rounded-full overflow-hidden shrink-0 border border-[#F5C6E4]">
                                        <img :src="'https://ui-avatars.com/api/?name=' + encodeURIComponent(r.name) + '&background=FCE8F5&color=E569B6&bold=true'" class="w-full h-full object-cover" alt="">
                                    </div>
                                    <div class="min-w-0">
                                        <div class="text-sm font-bold text-[#0F172A] truncate" x-text="r.name"></div>
                                        <div class="text-[11px] font-medium text-slate-400 truncate" x-text="r.relationship ? (r.type + ' · ' + r.relationship) : (r.type || '')"></div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-sm font-medium text-[#475569] whitespace-nowrap" x-text="r.ssn"></td>
                            <td class="px-4 py-3 text-sm font-medium text-[#1e293b] whitespace-nowrap">
                                <span x-text="r.dob || '—'"></span>
                                <span class="text-[#94a3b8]" x-show="r.age">(<span x-text="r.age"></span>)</span>
                            </td>
                            <td class="px-4 py-3 text-sm font-medium text-[#1e293b]" x-text="r.county || '—'"></td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center gap-1 font-semibold rounded-full border text-xs px-2.5 py-0.5" :class="pillClass(r.program === 'DHS' ? 'indigo' : 'blue')" x-text="r.program"></span>
                            </td>
                            <td class="px-4 py-3 text-sm font-medium text-[#1e293b] whitespace-nowrap" x-text="r.served"></td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center gap-1 font-semibold rounded-full border text-xs px-2.5 py-0.5" :class="pillClass(r.checkTone)" x-text="r.checkLabel"></span>
                            </td>
                            <td class="px-4 py-3 text-sm font-medium text-[#94a3b8] whitespace-nowrap" x-text="r.lastComp || '—'"></td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center gap-1 font-semibold rounded-full border text-xs px-2.5 py-0.5" :class="pillClass(r.status_tone)" x-text="r.status"></span>
                            </td>
                            <td class="px-4 py-3 text-right" x-on:click.stop>
                                <div class="relative inline-flex">
                                    <button type="button" class="w-8 h-8 rounded-lg border border-[#e5e7eb] flex items-center justify-center text-[#64748b] hover:text-[#E569B6] hover:border-[#E569B6] transition-colors"
                                            @click="openMenu = openMenu === r.id ? null : r.id" title="Actions">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="5" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="12" cy="19" r="1.6"/></svg>
                                    </button>
                                    <div x-show="openMenu === r.id" x-cloak @click.away="openMenu = null"
                                         class="absolute right-0 mt-10 w-40 bg-white rounded-xl shadow-xl border border-gray-100 py-1 z-20 text-left">
                                        <a :href="'/caregivers/' + r.id" class="block px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-[#FDF5FA] hover:text-[#E569B6]">Open profile</a>
                                        <a :href="'/caregivers/' + r.id + '?tab=checks'" class="block px-3 py-2 text-xs font-semibold text-slate-600 hover:bg-[#FDF5FA] hover:text-[#E569B6]">Background checks</a>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    </template>
                    <tr x-show="total === 0">
                        <td colspan="11" class="px-4 py-16 text-center">
                            <div class="text-sm font-semibold text-[#0F172A]">No caregivers match your filters</div>
                            <div class="text-sm text-[#94a3b8] mt-1">Adjust the search or status tab, or onboard a new caregiver.</div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="flex flex-col sm:flex-row items-center justify-between gap-3 px-5 py-4 border-t border-[#eef2f9]">
            <p class="text-sm font-medium text-[#94a3b8]">
                Showing <span class="text-[#1e293b] font-bold" x-text="startEntry">{{ min(1, count($rows)) }}</span>–<span class="text-[#1e293b] font-bold" x-text="endEntry">{{ min(10, count($rows)) }}</span>
                of <span class="text-[#1e293b] font-bold" x-text="total">{{ count($rows) }}</span> caregivers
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

    @if(($kpis['attention'] ?? 0) > 0)
    <div class="mt-5 flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-dashed border-[#E569B6]/40 bg-[#FDF5FA] px-5 py-4">
        <div class="flex items-start gap-3">
            <span class="w-10 h-10 rounded-xl bg-[#FCE8F5] text-[#E569B6] flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
            </span>
            <div>
                <p class="text-sm font-bold text-slate-900">
                    {{ $kpis['attention'] }} {{ $kpis['attention'] === 1 ? 'caregiver needs' : 'caregivers need' }} your attention
                </p>
                <p class="text-xs text-slate-500 mt-0.5">Review expiring background checks, missing compliance items, and pending onboarding.</p>
            </div>
        </div>
        <a href="{{ route('workflow-queues') }}" class="inline-flex items-center gap-1 rounded-full bg-[#E569B6] text-white text-sm font-semibold px-5 py-2.5 hover:bg-[#C94A9A] transition-colors">
            View all notifications
            <span aria-hidden="true">→</span>
        </a>
    </div>
    @endif

</div>
<style>[x-cloak]{display:none!important}</style>
@endsection
