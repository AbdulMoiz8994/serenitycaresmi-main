@extends('layouts.app')

@section('content')
<div class="max-w-full mx-auto pb-12" x-data="dashboardApprovals(@js([
    'approvals' => $approvals,
    'approvalCount' => $approvalCount,
    'approvalChips' => $approvalChips,
    'automationPct' => $fleet['automation'],
    'csrfToken' => $csrfToken,
    'approveUrlTemplate' => route('dashboard.approve', ['type' => '__TYPE__', 'id' => '__ID__']),
]))">

    {{-- Flash messages --}}
    @if(session('success'))
        <div x-data="{show:true}" x-show="show" x-transition
             class="mb-4 flex items-center justify-between gap-3 rounded-xl border border-[#d1fadf] bg-[#ecfdf3] px-4 py-3 text-sm font-semibold text-[#067647]">
            <span>{{ session('success') }}</span>
            <button @click="show=false" class="text-[#067647]/60 hover:text-[#067647]">&times;</button>
        </div>
    @endif
    @if(session('error'))
        <div x-data="{show:true}" x-show="show" x-transition
             class="mb-4 flex items-center justify-between gap-3 rounded-xl border border-[#fee4e2] bg-[#fef3f2] px-4 py-3 text-sm font-semibold text-[#d92d20]">
            <span>{{ session('error') }}</span>
            <button @click="show=false" class="text-[#d92d20]/60 hover:text-[#d92d20]">&times;</button>
        </div>
    @endif

    {{-- ── Greeting ──────────────────────────────────────────────────────── --}}
    <div class="mb-4">
        <h1 class="text-2xl font-extrabold text-[#0F172A] tracking-tight">{{ $greeting }}, {{ $firstName }} 👋</h1>
        <p class="text-sm text-slate-500 mt-1">{{ $todayLabel }}</p>
    </div>

    {{-- ── Figma module tabs + toolbar ────────────────────────────────────── --}}
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div class="flex items-center gap-1.5 flex-wrap">
            <span class="inline-flex items-center rounded-full bg-[#E569B6] text-white text-xs font-semibold px-3.5 py-1.5 shadow-[0_2px_8px_rgba(229,105,182,0.28)]">Live Dashboard</span>
            <a href="{{ route('visit-reports') }}" class="inline-flex items-center rounded-full bg-white border border-[#e2e8f0] text-slate-600 hover:border-[#E569B6]/40 hover:text-[#E569B6] text-xs font-semibold px-3.5 py-1.5 transition-colors">Visit Reports</a>
            <a href="{{ route('forms') }}" class="inline-flex items-center rounded-full bg-white border border-[#e2e8f0] text-slate-600 hover:border-[#E569B6]/40 hover:text-[#E569B6] text-xs font-semibold px-3.5 py-1.5 transition-colors">Forms</a>
            <a href="{{ route('intakes.index') }}" class="inline-flex items-center rounded-full bg-white border border-[#e2e8f0] text-slate-600 hover:border-[#E569B6]/40 hover:text-[#E569B6] text-xs font-semibold px-3.5 py-1.5 transition-colors">Client Intake</a>
            <a href="{{ route('data-exploration') }}" class="inline-flex items-center rounded-full bg-white border border-[#e2e8f0] text-slate-600 hover:border-[#E569B6]/40 hover:text-[#E569B6] text-xs font-semibold px-3.5 py-1.5 transition-colors">Data Exploration 2.0</a>
            <a href="{{ route('tasks') }}" class="inline-flex items-center rounded-full bg-white border border-[#e2e8f0] text-slate-600 hover:border-[#E569B6]/40 hover:text-[#E569B6] text-xs font-semibold px-3.5 py-1.5 transition-colors">Tasks</a>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            <div class="relative" @click.away="filterOpen = false">
                <x-ui.btn variant="outline" size="sm" x-on:click="filterOpen = !filterOpen">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/></svg>
                    Filter
                </x-ui.btn>
                <div x-show="filterOpen" x-cloak x-transition
                     class="absolute right-0 mt-2 w-52 bg-white rounded-xl shadow-xl border border-gray-100 p-1.5 z-30">
                    <p class="px-2.5 py-1.5 text-[10px] font-black uppercase tracking-widest text-slate-400">Approval type</p>
                    <template x-for="opt in filterOptions" :key="opt.value">
                        <button type="button" @click="approvalFilter = opt.value; filterOpen = false"
                                class="w-full text-left px-2.5 py-1.5 text-xs font-semibold rounded-lg"
                                :class="approvalFilter === opt.value ? 'bg-[#FCE8F5] text-[#C94A9A]' : 'text-slate-600 hover:bg-gray-50'"
                                x-text="opt.label"></button>
                    </template>
                </div>
            </div>
            <x-ui.btn variant="outline" size="sm" href="{{ route('intakes.wizard') }}">New intake</x-ui.btn>
            <x-ui.btn variant="outline" size="sm" href="{{ route('billing-claims-audit.index') }}">Generate bill</x-ui.btn>
            <x-ui.btn variant="outline" size="sm" href="{{ route('communications.index', ['compose' => 'efax']) }}">Send eFax</x-ui.btn>
            <x-ui.btn variant="outline" size="sm" href="{{ route('reports.index') }}">Run report</x-ui.btn>
            <x-ui.btn variant="ghost" size="sm" onclick="window.location.reload()">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>
                Refresh
            </x-ui.btn>
            <x-ui.btn variant="primary" size="sm" href="#recent-activity">Daily brief</x-ui.btn>
        </div>
    </div>

    {{-- ── Top stats: Approval hero + KPIs ────────────────────────────────── --}}
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-4">
        {{-- Approval card (Figma-style white card with large pink number + logo watermark) --}}
        <div class="xl:col-span-3 relative overflow-hidden rounded-2xl border border-gray-100 bg-white p-5 shadow-[0_1px_3px_rgba(15,23,42,0.04)] flex flex-col justify-between min-h-[160px]">
            <img src="{{ asset('images/serenity-cares-logo.svg') }}" alt="" aria-hidden="true"
                 class="pointer-events-none absolute -right-4 -bottom-6 h-36 w-36 opacity-[0.07] select-none">
            <div class="relative">
                <p class="text-sm font-semibold text-slate-500">Items need your approval</p>
                <div class="text-6xl font-extrabold text-[#E569B6] leading-none mt-3 tracking-tight" x-text="approvalCount"></div>
                <p class="text-xs text-slate-400 mt-2 leading-relaxed">You're the single approval gate — agents handled <span class="font-semibold text-slate-500" x-text="automationPct + '%'"></span> automatically and queued the rest.</p>
                <div class="flex flex-wrap gap-1.5 mt-3" x-show="approvalChips.length" x-cloak>
                    <template x-for="chip in approvalChips" :key="chip.label">
                        <span class="inline-flex items-center rounded-full bg-[#FCE8F5] text-[#C94A9A] border border-[#F5C6E4] px-2.5 py-0.5 text-[10px] font-bold" x-text="chip.label"></span>
                    </template>
                </div>
            </div>
            <a href="{{ route('workflow-queues') }}"
               class="relative mt-5 inline-flex items-center justify-center gap-1 rounded-full bg-[#E569B6] text-white hover:bg-[#C94A9A] px-4 py-2 text-sm font-semibold transition-colors shadow-[0_2px_8px_rgba(229,105,182,0.28)]">
                Open approval queue <span>&rarr;</span>
            </a>
        </div>

        {{-- KPI strip --}}
        <div class="xl:col-span-9 grid grid-cols-2 md:grid-cols-3 gap-3">
            @foreach($kpis as $i => $kpi)
                @php
                    $accents = ['pink', 'teal', 'soft', 'navy', 'pink', 'teal'];
                @endphp
                <x-ui.stat-card
                    :label="$kpi['label']"
                    :value="$kpi['value']"
                    :sub="$kpi['sub']"
                    :trend="$kpi['trend'] ?? null"
                    :trendUp="$kpi['trendUp'] ?? true"
                    :href="$kpi['href'] ?? null"
                    :accent="$accents[$i % 6]" />
            @endforeach
        </div>
    </div>

    {{-- ── Needs approval + Coming up ────────────────────────────────────── --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mt-4">
        <x-ui.panel class="lg:col-span-2" title="Needs your approval" :link="route('workflow-queues')" linkLabel="View all approval queue">
            <div x-show="toast" x-transition class="mb-3 rounded-xl border border-[#d1fadf] bg-[#ecfdf3] px-4 py-2.5 text-sm font-semibold text-[#067647]" x-text="toast"></div>
            <div class="divide-y divide-gray-100 -mt-1">
                <template x-for="(item, idx) in filteredApprovals" :key="item.key">
                    <div class="flex items-center justify-between gap-4 py-3.5">
                        <div class="flex items-start gap-3 min-w-0">
                            <span class="mt-0.5 w-9 h-9 rounded-xl flex items-center justify-center shrink-0"
                                  :class="['bg-[#FCE8F5] text-[#E569B6]','bg-[#e0f7fa] text-[#6ECED9]','bg-[#FDF5FA] text-[#C94A9A]'][idx % 3]">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                            </span>
                            <div class="min-w-0">
                                <div class="text-sm font-bold text-slate-900 truncate" x-text="item.title"></div>
                                <div class="text-sm text-slate-500 mt-0.5 truncate" x-text="item.subtitle"></div>
                            </div>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <a :href="item.reviewUrl" class="inline-flex items-center justify-center font-semibold rounded-full px-3 py-1.5 text-xs bg-white border border-[#E569B6] text-[#E569B6] hover:bg-[#FCE8F5] transition-colors">Review</a>
                            <template x-if="item.canApprove">
                                <button type="button"
                                    @click="approve(item)"
                                    :disabled="approvingKey === item.key"
                                    class="inline-flex items-center justify-center font-semibold rounded-full px-3 py-1.5 text-xs bg-[#E569B6] text-white hover:bg-[#C94A9A] disabled:opacity-60 transition-colors"
                                    x-text="approvingKey === item.key ? 'Approving…' : 'Approve'">
                                </button>
                            </template>
                            <template x-if="!item.canApprove">
                                <a :href="item.reviewUrl" class="inline-flex items-center justify-center font-semibold rounded-full px-3 py-1.5 text-xs bg-white border border-[#E569B6]/50 text-[#E569B6] hover:bg-[#FCE8F5] transition-colors">Verify</a>
                            </template>
                        </div>
                    </div>
                </template>
                <div x-show="filteredApprovals.length === 0" x-cloak class="py-10 text-center">
                    <div class="text-sm font-semibold text-slate-900" x-text="approvals.length === 0 ? 'Nothing in the queue' : 'No matching approvals'"></div>
                    <div class="text-sm text-slate-400 mt-1" x-text="approvals.length === 0 ? 'All approvals are handled. Check back later.' : 'Try another filter or view the full queue.'"></div>
                </div>
            </div>
        </x-ui.panel>

        <x-ui.panel title="Coming up" :link="route('calendar')" linkLabel="See more">
            <div class="relative space-y-0 -mt-1 pl-1">
                @forelse($comingUp as $c)
                    @php $tag = !empty($c['href']) ? 'a' : 'div'; @endphp
                    <{{ $tag }} @if(!empty($c['href'])) href="{{ $c['href'] }}" @endif
                       class="relative flex items-center gap-3 py-2.5 {{ !$loop->last ? 'pb-4' : '' }} {{ !empty($c['href']) ? 'hover:bg-[#FDF5FA] -mx-2 px-2 rounded-xl transition-colors' : '' }}">
                        @if(!$loop->last)
                            <span class="absolute left-[13px] top-5 bottom-0 w-px bg-[#F5C6E4]"></span>
                        @endif
                        <span class="relative z-10 w-[11px] h-[11px] rounded-full bg-[#E569B6] ring-4 ring-white shrink-0"></span>
                        <div class="text-center w-10 shrink-0">
                            <div class="text-lg font-extrabold text-slate-900 leading-none">{{ $c['day'] }}</div>
                            <div class="text-xs font-semibold text-slate-400 uppercase mt-0.5">{{ $c['dow'] }}</div>
                        </div>
                        <div class="min-w-0">
                            <div class="text-sm font-bold text-slate-900 truncate">{{ $c['title'] }}</div>
                            <div class="text-xs text-slate-400 truncate">{{ $c['meta'] }}</div>
                        </div>
                    </{{ $tag }}>
                @empty
                    <div class="py-8 text-center text-sm text-slate-400">Nothing scheduled in the next few weeks.</div>
                @endforelse
            </div>
        </x-ui.panel>
    </div>

    {{-- ── Financial + Fleet + Quick actions ─────────────────────────────── --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mt-4">
        <x-ui.panel title="Financial snapshot · {{ $financial['period'] }}" :link="route('reports.index')" linkLabel="Reports">
            <div class="grid grid-cols-2 gap-y-5 gap-x-4 pt-1">
                <a href="{{ route('billing-claims-audit.index') }}" class="block rounded-xl -m-2 p-2 hover:bg-[#FDF5FA] transition-colors">
                    <div class="text-sm font-medium text-slate-400">Billed</div>
                    <div class="text-xl font-extrabold text-slate-900 mt-1 tracking-tight">${{ number_format($financial['billed']) }}</div>
                    <svg class="mt-2 w-full h-5" viewBox="0 0 80 16" preserveAspectRatio="none"><path d="M0 12 C15 10, 25 4, 40 8 S60 14, 80 6" fill="none" stroke="#E569B6" stroke-width="2"/></svg>
                </a>
                <a href="{{ route('billing-claims-audit.index') }}" class="block rounded-xl -m-2 p-2 hover:bg-[#FDF5FA] transition-colors">
                    <div class="text-sm font-medium text-slate-400">Collected</div>
                    <div class="text-xl font-extrabold text-slate-900 mt-1 tracking-tight">${{ number_format($financial['collected']) }}</div>
                    <svg class="mt-2 w-full h-5" viewBox="0 0 80 16" preserveAspectRatio="none"><path d="M0 10 C20 14, 35 4, 50 8 S70 12, 80 5" fill="none" stroke="#6ECED9" stroke-width="2"/></svg>
                </a>
                <a href="{{ route('billing-claims-audit.index') }}" class="block rounded-xl -m-2 p-2 hover:bg-[#FDF5FA] transition-colors">
                    <div class="text-sm font-medium text-slate-400">Outstanding</div>
                    <div class="text-xl font-extrabold text-slate-900 mt-1 tracking-tight">${{ number_format($financial['outstanding']) }}</div>
                    <svg class="mt-2 w-full h-5" viewBox="0 0 80 16" preserveAspectRatio="none"><path d="M0 6 C20 8, 40 14, 60 10 S75 4, 80 8" fill="none" stroke="#F5C6E4" stroke-width="2"/></svg>
                </a>
                <a href="{{ route('reports.index') }}" class="block rounded-xl -m-2 p-2 hover:bg-[#FDF5FA] transition-colors">
                    <div class="text-sm font-medium text-slate-400">Gross margin</div>
                    <div class="text-xl font-extrabold mt-1 tracking-tight {{ $financial['margin'] < 0 ? 'text-[#F04438]' : 'text-slate-900' }}">~{{ $financial['margin'] }}%</div>
                    <svg class="mt-2 w-full h-5" viewBox="0 0 80 16" preserveAspectRatio="none"><path d="M0 12 C15 8, 30 10, 45 6 S65 4, 80 9" fill="none" stroke="#6ECED9" stroke-width="2"/></svg>
                </a>
            </div>
        </x-ui.panel>

        <x-ui.panel title="AI fleet health" :link="route('staff.index')" linkLabel="Staff &amp; AI Agents">
            <div class="space-y-4 pt-2">
                <x-ui.progress-bar label="Automation rate" :value="$fleet['automation']" :display="$fleet['automation'].'%'" color="#E569B6" />
                <x-ui.progress-bar label="Finalization" :value="$fleet['finalization']" :display="$fleet['finalization'].'%'" color="#6ECED9" />
                <x-ui.progress-bar label="Miss rate (AI)" :value="max(0, 100 - $fleet['missRate'])" :display="$fleet['missRate'].'%'"
                                    :color="$fleet['missRate'] < 2 ? '#C94A9A' : '#f79009'" />
            </div>
            <div class="text-xs text-slate-400 mt-5">{{ $fleet['note'] }}</div>
        </x-ui.panel>

        <x-ui.panel title="Quick actions">
            <div class="grid grid-cols-2 gap-2.5">
                @php
                    $quickActions = [
                        ['label' => 'Add Client', 'href' => route('intakes.wizard'), 'icon' => 'M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M9 7a4 4 0 100-8 4 4 0 000 8zM22 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75'],
                        ['label' => 'Add Caregiver', 'href' => route('caregivers.create'), 'icon' => 'M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2M9 7a4 4 0 100-8 4 4 0 000 8z'],
                        ['label' => 'Send chat', 'href' => route('communications.index', ['compose' => 'message']), 'icon' => 'M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z'],
                        ['label' => 'New Authorization', 'href' => route('authorizations'), 'icon' => 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                        ['label' => 'Run Report', 'href' => route('reports.index'), 'icon' => 'M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z'],
                        ['label' => 'AI Assist', 'href' => null, 'icon' => 'M13 10V3L4 14h7v7l9-11h-7z'],
                    ];
                @endphp
                @foreach($quickActions as $qa)
                    @if($qa['href'])
                        <a href="{{ $qa['href'] }}" class="flex flex-col items-center gap-2 rounded-xl border border-gray-100 bg-[#F8F9FB] hover:border-[#E569B6]/40 hover:bg-[#FDF5FA] px-3 py-3.5 transition-colors text-center">
                            <span class="w-8 h-8 rounded-lg bg-[#FCE8F5] text-[#E569B6] flex items-center justify-center">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $qa['icon'] }}"/></svg>
                            </span>
                            <span class="text-[11px] font-bold text-slate-700">{{ $qa['label'] }}</span>
                        </a>
                    @else
                        <button type="button" x-on:click="$dispatch('open-ai-panel')" class="flex flex-col items-center gap-2 rounded-xl border border-gray-100 bg-[#F8F9FB] hover:border-[#E569B6]/40 hover:bg-[#FDF5FA] px-3 py-3.5 transition-colors text-center">
                            <span class="w-8 h-8 rounded-lg bg-[#FCE8F5] text-[#E569B6] flex items-center justify-center">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $qa['icon'] }}"/></svg>
                            </span>
                            <span class="text-[11px] font-bold text-slate-700">{{ $qa['label'] }}</span>
                        </button>
                    @endif
                @endforeach
            </div>
        </x-ui.panel>
    </div>

    {{-- ── Recent activity ───────────────────────────────────────────────── --}}
    <div class="mt-4" id="recent-activity">
        <x-ui.panel title="Recent Activity" :link="route('workflow-queues')" linkLabel="View all activity">
            <div class="relative pl-1 pt-2">
                @forelse($recentActivity as $i => $a)
                    @php $tag = !empty($a['href']) ? 'a' : 'div'; @endphp
                    <{{ $tag }} @if(!empty($a['href'])) href="{{ $a['href'] }}" @endif
                       class="relative flex gap-4 {{ !$loop->last ? 'pb-6' : '' }} {{ !empty($a['href']) ? 'hover:bg-[#FDF5FA] -mx-2 px-2 rounded-xl transition-colors' : '' }}">
                        @if(!$loop->last)
                            <span class="absolute left-[5px] top-4 bottom-0 w-px bg-gray-100"></span>
                        @endif
                        <span class="relative z-10 mt-1 w-[11px] h-[11px] rounded-full shrink-0 ring-4 ring-white" style="background: {{ $a['color'] }}"></span>
                        <div class="min-w-0 -mt-0.5 flex-1">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <div class="text-xs font-semibold text-slate-400 mb-0.5">{{ $a['ago'] }}</div>
                                    <div class="text-sm leading-relaxed text-slate-600">
                                        <span class="font-bold" style="color: {{ $a['color'] }}">{{ $a['title'] }}:</span> {{ $a['desc'] }}
                                    </div>
                                </div>
                                <div class="flex items-center gap-1.5 mt-1 text-xs font-semibold text-slate-500 shrink-0">
                                    <span class="w-5 h-5 rounded-full bg-[#FCE8F5] text-[#E569B6] flex items-center justify-center text-[9px] font-black">{{ strtoupper(substr($a['who'], 0, 1)) }}</span>
                                    {{ $a['who'] }}
                                </div>
                            </div>
                        </div>
                    </{{ $tag }}>
                @empty
                    <div class="py-8 text-center text-sm text-slate-400">No recent activity yet.</div>
                @endforelse
            </div>
        </x-ui.panel>
    </div>

</div>

<script>
function dashboardApprovals(initial) {
    return {
        approvals: initial.approvals || [],
        approvalCount: initial.approvalCount || 0,
        approvalChips: initial.approvalChips || [],
        automationPct: initial.automationPct || 0,
        csrfToken: initial.csrfToken,
        approvingKey: null,
        toast: null,
        filterOpen: false,
        helpOpen: false,
        approvalFilter: 'all',
        filterOptions: [
            { value: 'all', label: 'All items' },
            { value: 'billing', label: 'Billing' },
            { value: 'pa', label: 'Authorizations' },
            { value: 'background', label: 'Background checks' },
            { value: 'task', label: 'Tasks' },
        ],
        get filteredApprovals() {
            if (this.approvalFilter === 'all') return this.approvals;
            const needle = this.approvalFilter;
            return this.approvals.filter((item) => {
                const type = (item.approveType || '').toLowerCase();
                const kind = (item.kind || item.title || '').toLowerCase();
                if (needle === 'billing') return type === 'billing' || kind.includes('billing') || kind.includes('claim');
                if (needle === 'pa') return type === 'pa' || kind.includes('auth') || kind.includes('renew');
                if (needle === 'background') return type === 'background' || kind.includes('background') || kind.includes('oig');
                if (needle === 'task') return type === 'task' || kind.includes('task');
                return true;
            });
        },
        async approve(item) {
            if (!item.approveType || !item.approveId || this.approvingKey) return;
            this.approvingKey = item.key;
            this.toast = null;
            const url = initial.approveUrlTemplate
                .replace('__TYPE__', encodeURIComponent(item.approveType))
                .replace('__ID__', encodeURIComponent(item.approveId));
            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const data = await response.json();
                if (!response.ok) {
                    throw new Error(data.message || 'Approval failed.');
                }
                this.approvals = [...(data.approvals || [])];
                this.approvalCount = Number(data.approvalCount ?? this.approvals.length);
                this.approvalChips = [...(data.approvalChips || [])];
                this.toast = data.message || 'Item approved.';
                window.dispatchEvent(new CustomEvent('sidebar-badges:refresh'));
            } catch (error) {
                this.toast = error.message || 'Approval failed.';
            } finally {
                this.approvingKey = null;
            }
        },
    };
}
</script>
@endsection
