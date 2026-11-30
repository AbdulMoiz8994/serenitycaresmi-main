@extends('layouts.app')

@section('content')
<div class="space-y-6"
     x-data="workflowQueuesPage(@js([
         'kpis' => $kpis,
         'subtitle' => $subtitle,
         'sectionApprovalsLabel' => $sectionApprovalsLabel,
         'sectionHumanLabel' => $sectionHumanLabel,
         'sectionExceptionsLabel' => $sectionExceptionsLabel,
         'approvalsMeta' => $approvalsMeta,
         'approvalsUrl' => route('workflow-queues.approvals'),
         'sort' => $sort ?? 'sla',
         'filter' => $filter,
         'sortOptions' => $sortOptions ?? [],
         'filterOptions' => $filterOptions ?? [],
         'csrfToken' => $csrfToken,
         'expandedSlug' => $approvals[0]['slug'] ?? null,
         'attentionCount' => $attentionCount ?? 0,
     ]))"
     @submit.prevent="submitAction">

    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
        <div>
            <h1 class="text-[28px] font-extrabold text-[#0F172A] tracking-tight leading-tight">Workflow Queues</h1>
            <p class="text-[13px] text-[#64748b] mt-1.5" x-text="subtitle">{{ $subtitle }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('workflow-queues.export') }}"
               class="inline-flex items-center justify-center gap-1.5 text-sm font-semibold rounded-full px-4 py-2 bg-white text-[#475569] border border-[#d8e2f0] hover:border-[#E569B6]/40 hover:text-[#E569B6] transition-all">
                Export
            </a>
            <button type="button"
                    x-on:click="refreshAll"
                    class="inline-flex items-center justify-center gap-1.5 text-sm font-semibold rounded-full px-4 py-2 bg-[#E569B6] text-white border border-[#E569B6] hover:bg-[#C94A9A] shadow-[0_2px_8px_rgba(229,105,182,0.28)] transition-all">
                Update All Data
            </button>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3">
        <template x-for="(kpi, i) in kpis" :key="kpi.label">
            <div class="rounded-2xl border border-gray-100 bg-white px-4 py-3.5 shadow-[0_1px_3px_rgba(15,23,42,0.04)]">
                <div class="flex items-center gap-2 mb-2.5">
                    <span class="w-7 h-7 rounded-[8px] flex items-center justify-center"
                          :class="{
                            'bg-[#FCE8F5] text-[#E569B6]': (kpi.accent || kpi.icon) === 'pink' || kpi.icon === 'approvals' || i === 0,
                            'bg-[#e0f7fa] text-[#0d9488]': kpi.icon === 'tasks' || i === 1,
                            'bg-[#e8f1fb] text-[#2563eb]': kpi.icon === 'sla' || i === 2,
                            'bg-[#FDF5FA] text-[#C94A9A]': kpi.icon === 'miss' || i === 3,
                          }">
                        <svg class="w-[15px] h-[15px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" x-show="kpi.icon === 'approvals' || i === 0"><rect x="8" y="2" width="8" height="4" rx="1"/><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"/><path d="M9 12h6M9 16h4"/></svg>
                        <svg class="w-[15px] h-[15px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" x-show="kpi.icon === 'tasks' || i === 1" x-cloak><path d="M12 2 2 7l10 5 10-5-10-5Z"/><path d="m2 17 10 5 10-5"/><path d="m2 12 10 5 10-5"/></svg>
                        <svg class="w-[15px] h-[15px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" x-show="kpi.icon === 'sla' || i === 2" x-cloak><circle cx="12" cy="12" r="10"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"/><path d="M12 17h.01"/></svg>
                        <svg class="w-[15px] h-[15px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" x-show="kpi.icon === 'miss' || i === 3" x-cloak><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                    </span>
                    <span class="text-xs font-medium text-slate-500 leading-tight" x-text="kpi.label"></span>
                </div>
                <div class="text-2xl font-extrabold leading-none tracking-tight"
                     :class="{
                        'text-[#047857]': kpi.tone === 'ok',
                        'text-[#b45309]': kpi.tone === 'alert',
                        'text-[#b91c1c]': kpi.tone === 'danger',
                        'text-[#0F172A]': !kpi.tone || kpi.tone === 'default',
                     }"
                     x-text="kpi.value"></div>
                <div class="text-xs font-medium text-slate-400 mt-2" x-show="kpi.sub" x-text="kpi.sub"></div>
                <svg class="mt-3 w-full h-6" viewBox="0 0 120 24" preserveAspectRatio="none" aria-hidden="true">
                    <path d="M0 18 C20 16, 30 8, 45 12 S70 22, 85 10 S105 4, 120 8" fill="none"
                          :stroke="['#E569B6','#14b8a6','#2563eb','#C94A9A'][i % 4]"
                          stroke-width="2" stroke-linecap="round" opacity="0.85"/>
                </svg>
            </div>
        </template>
    </div>

    <div class="space-y-3">
        <div x-show="toast" x-cloak x-transition
             class="rounded-xl border border-[#d1fadf] bg-[#ecfdf3] px-4 py-2.5 text-sm font-semibold text-[#067647]"
             x-text="toast"></div>

        @if(session('success'))
            <x-ui.alert variant="success">{{ session('success') }}</x-ui.alert>
        @endif
        @if(session('error'))
            <x-ui.alert variant="warning">{{ session('error') }}</x-ui.alert>
        @endif
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-[1.55fr_1fr] gap-5 items-start">
        <section id="owner-approval-queue" class="scroll-mt-24">
            <div class="flex items-center gap-2 mb-3 flex-wrap">
                <span class="w-[30px] h-[30px] rounded-lg bg-[#FCE8F5] text-[#E569B6] flex items-center justify-center text-[15px] font-bold">✓</span>
                <h2 class="text-[15px] font-bold text-[#0F172A]">Owner Approval Queue</h2>
                <span class="text-[12px] text-[#94a3b8]" x-text="sectionApprovalsLabel">{{ $sectionApprovalsLabel }}</span>
                <div class="ml-auto flex items-center gap-2">
                    <div class="relative" x-on:click.outside="sortMenuOpen = false">
                        <button type="button"
                                x-on:click="sortMenuOpen = !sortMenuOpen; filterMenuOpen = false"
                                class="inline-flex items-center justify-center gap-1 text-[12px] font-semibold rounded-full px-3 py-1.5 bg-white text-[#475569] border border-[#d8e2f0] hover:border-[#94a3b8]"
                                x-bind:aria-expanded="sortMenuOpen.toString()">
                            <span x-text="sortLabel()">SLA · urgent first</span>
                            <span class="text-[#94a3b8]">▾</span>
                        </button>
                        <div x-show="sortMenuOpen" x-cloak x-transition
                             class="absolute right-0 mt-1.5 w-52 bg-white border border-[#e2e8f0] rounded-xl shadow-lg z-20 py-1">
                            <template x-for="option in sortOptions" :key="option.value">
                                <button type="button"
                                        class="w-full text-left px-3.5 py-2 text-[12.5px] font-medium transition-colors"
                                        :class="sort === option.value ? 'bg-[#F8F9FB] text-[#C94A9A]' : 'text-[#334155] hover:bg-[#f8fafc]'"
                                        x-bind:data-sort="option.value"
                                        x-on:click.stop="applySort($event.currentTarget.dataset.sort)"
                                        x-text="option.label"></button>
                            </template>
                        </div>
                    </div>
                    <div class="relative" x-on:click.outside="filterMenuOpen = false">
                        <button type="button"
                                x-on:click="filterMenuOpen = !filterMenuOpen; sortMenuOpen = false"
                                class="inline-flex items-center justify-center gap-1 text-[12px] font-semibold rounded-full px-3 py-1.5 bg-white text-[#475569] border border-[#d8e2f0]"
                                :class="filter ? 'border-[#F5C6E4] text-[#C94A9A] bg-[#FDF5FA]' : ''"
                                x-bind:aria-expanded="filterMenuOpen.toString()">
                            <span x-text="filterLabel()">Filter</span>
                            <span class="text-[#94a3b8]">▾</span>
                        </button>
                        <div x-show="filterMenuOpen" x-cloak x-transition
                             class="absolute right-0 mt-1.5 w-52 bg-white border border-[#e2e8f0] rounded-xl shadow-lg z-20 py-1 max-h-72 overflow-y-auto">
                            <template x-for="option in filterOptions" :key="option.value || 'all'">
                                <button type="button"
                                        class="w-full text-left px-3.5 py-2 text-[12.5px] font-medium transition-colors"
                                        :class="(filter || '') === (option.value || '') ? 'bg-[#F8F9FB] text-[#C94A9A]' : 'text-[#334155] hover:bg-[#f8fafc]'"
                                        x-bind:data-filter="option.value || ''"
                                        x-on:click.stop="applyFilter($event.currentTarget.dataset.filter)"
                                        x-text="option.label"></button>
                            </template>
                        </div>
                    </div>
                </div>
            </div>

            <div id="approval-queue-cards" x-bind:class="reloading && 'opacity-50 pointer-events-none'">
                @forelse($approvals as $card)
                    @include('pages.workflow-queues.partials.approval-card', ['card' => $card])
                @empty
                    <div class="rounded-xl border border-[#e2e8f0] bg-white p-8 text-center text-[#64748b] text-[13px]" data-queue-empty="approvals">
                        {{ !empty($filter) ? 'No pending approvals match this filter.' : "No pending approvals — you're caught up." }}
                    </div>
                @endforelse
            </div>

            <div class="mt-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2"
                 x-show="approvalsMeta.total > 0"
                 x-cloak>
                <p class="text-[12px] text-[#94a3b8]"
                   x-text="`Showing ${approvalsMeta.loaded} of ${approvalsMeta.total}`"></p>
                <button type="button"
                        class="text-[13px] font-semibold text-[#E569B6] hover:text-[#C94A9A] disabled:opacity-50"
                        x-show="approvalsMeta.hasMore"
                        x-on:click="loadMore"
                        x-bind:disabled="loadingMore"
                        x-text="loadingMore ? 'Loading…' : 'Show more →'">
                </button>
            </div>
        </section>

        <div class="space-y-5">
            <section>
                <div class="flex items-center gap-2 mb-3">
                    <span class="w-[30px] h-[30px] rounded-lg bg-[#FCE8F5] text-[#E569B6] flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                    </span>
                    <h2 class="text-[15px] font-bold text-[#0F172A]">Physical / Human Tasks</h2>
                    <span class="ml-auto text-[12px] text-[#94a3b8]" x-text="sectionHumanLabel">{{ $sectionHumanLabel }}</span>
                </div>
                <div id="human-task-cards" class="rounded-[11px] border border-[#e2e8f0] bg-white overflow-hidden">
                    @forelse($humanTasks as $task)
                        @php $dueTone = $task['due_tone'] ?? ''; @endphp
                        <div class="flex gap-3 px-4 py-3 border-b border-[#f1f5f9] last:border-b-0 items-start" data-queue-slug="{{ $task['slug'] }}">
                            <form action="{{ route('workflow-queues.action', $task['slug']) }}" method="POST" class="mt-0.5 queue-action-form" data-queue-slug="{{ $task['slug'] }}">
                                @csrf
                                <input type="hidden" name="queue_action" value="complete">
                                <button type="submit" class="w-[18px] h-[18px] rounded-[4px] border-[1.5px] border-[#cbd5e1] hover:border-[#E569B6] hover:bg-[#FCE8F5]" title="Mark complete"></button>
                            </form>
                            <div class="min-w-0 flex-1">
                                <p class="text-[13px] font-semibold text-[#0F172A]">{{ $task['title'] }}</p>
                                @if(!empty($task['description']))
                                    <p class="text-[11.5px] text-[#64748b] mt-0.5">{{ $task['description'] }}</p>
                                @endif
                                <div class="flex flex-wrap items-center gap-2.5 mt-1.5 text-[11px] text-[#94a3b8]">
                                    @if(!empty($task['assignee']))
                                        <span>{{ $task['assignee'] }}</span>
                                    @endif
                                    @if(!empty($task['due']))
                                        <span class="{{ $dueTone === 'urgent' ? 'text-[#b45309] font-semibold' : '' }}">{{ $task['due'] }}</span>
                                    @endif
                                    @if(!empty($task['review_url']))
                                        <a href="{{ $task['review_url'] }}" class="ml-auto font-semibold text-[#E569B6] hover:underline">Open →</a>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="px-4 py-6 text-center text-[13px] text-[#64748b]" data-queue-empty="human">No human tasks pending.</div>
                    @endforelse
                </div>
            </section>

            <section id="exceptions" class="scroll-mt-24">
                <div class="flex items-center gap-2 mb-3">
                    <span class="w-[30px] h-[30px] rounded-lg bg-[#e0f7fa] text-[#00838F] flex items-center justify-center">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                    </span>
                    <h2 class="text-[15px] font-bold text-[#0F172A]">Exceptions</h2>
                    <span class="ml-auto text-[12px] text-[#94a3b8]" x-text="sectionExceptionsLabel">{{ $sectionExceptionsLabel }}</span>
                </div>
                <div class="rounded-[11px] border border-[#e2e8f0] bg-white overflow-hidden">
                    <div class="mx-4 my-3 rounded-lg border border-[#a7f3d0] bg-[#ecfdf5] px-3 py-2.5 text-[12px] text-[#065f46] flex gap-2 items-center">
                        <svg class="w-4 h-4 text-[#059669] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                        Agent miss-rate this week <strong>{{ $kpis[3]['value'] ?? '1.2%' }}</strong> — under the {{ $missRateThreshold ?? 2 }}% alert threshold. Items below confidence are routed here for review.
                    </div>
                    @forelse($exceptions as $exception)
                        <div class="flex gap-3 px-4 py-3 border-b border-[#f1f5f9] last:border-b-0 items-start" data-queue-slug="{{ $exception['slug'] }}">
                            <span class="w-7 h-7 rounded-lg bg-[#FFF8EB] text-[#B54708] flex items-center justify-center shrink-0">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                            </span>
                            <div>
                                <p class="text-[12.5px] font-semibold text-[#0F172A]">{{ $exception['title'] }}</p>
                                <p class="text-[11.5px] text-[#64748b] mt-0.5">{{ $exception['description'] ?? '' }}</p>
                                @if(!empty($exception['link_url']))
                                    <a href="{{ $exception['link_url'] }}" class="mt-1.5 inline-block text-[11px] text-[#E569B6] font-semibold hover:underline">{{ $exception['link_label'] ?? 'Review Now →' }}</a>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="px-4 py-4 text-[13px] text-[#64748b]" data-queue-empty="exceptions">No exceptions flagged.</div>
                    @endforelse
                </div>
            </section>

            <div class="rounded-2xl border-2 border-dashed border-[#E569B6]/45 bg-white p-5">
                <div class="flex items-start gap-3">
                    <span class="w-11 h-11 rounded-full bg-[#E569B6] text-white flex items-center justify-center shrink-0 shadow-lg shadow-[#E569B6]/25">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                    </span>
                    <div>
                        <h3 class="text-[15px] font-bold text-slate-900">
                            <span x-text="attentionCount">{{ $attentionCount ?? 0 }}</span>
                            <span x-text="attentionCount === 1 ? 'client needs' : 'clients need'">{{ ($attentionCount ?? 0) === 1 ? 'client needs' : 'clients need' }}</span>
                            your attention
                        </h3>
                        <p class="text-[12px] text-slate-500 mt-1 leading-relaxed">Review billing holds, expiring authorizations, and missing background checks.</p>
                    </div>
                </div>
                <a href="#owner-approval-queue" class="mt-4 inline-flex w-full items-center justify-center rounded-full bg-[#E569B6] text-white text-sm font-semibold px-5 py-2.5 hover:bg-[#C94A9A] transition-colors">
                    View Approval Queue →
                </a>
            </div>
        </div>
    </div>
</div>

<script>
function workflowQueuesPage(initial) {
    return {
        kpis: initial.kpis || [],
        subtitle: initial.subtitle || '',
        sectionApprovalsLabel: initial.sectionApprovalsLabel || '',
        sectionHumanLabel: initial.sectionHumanLabel || '',
        sectionExceptionsLabel: initial.sectionExceptionsLabel || '',
        approvalsMeta: Object.assign({
            total: 0,
            offset: 0,
            limit: 12,
            loaded: 0,
            hasMore: false,
        }, initial.approvalsMeta || {}),
        approvalsUrl: initial.approvalsUrl || '',
        sort: initial.sort || 'sla',
        filter: initial.filter || '',
        sortOptions: initial.sortOptions || [],
        filterOptions: initial.filterOptions || [],
        sortMenuOpen: false,
        filterMenuOpen: false,
        csrfToken: initial.csrfToken,
        expandedSlug: initial.expandedSlug || null,
        attentionCount: initial.attentionCount || 0,
        toast: null,
        submitting: false,
        loadingMore: false,
        reloading: false,
        refreshAll() {
            window.location.reload();
        },
        initAlpineTree(el) {
            if (el && window.Alpine?.initTree) {
                window.Alpine.initTree(el);
            }
        },
        firstApprovalSlug() {
            return document.querySelector('#approval-queue-cards article[data-queue-slug]')?.getAttribute('data-queue-slug') || null;
        },
        sortLabel() {
            const match = (this.sortOptions || []).find((option) => option.value === this.sort);
            return match?.label || 'SLA · urgent first';
        },
        filterLabel() {
            if (!this.filter) {
                return 'Filter';
            }
            const match = (this.filterOptions || []).find((option) => (option.value || '') === this.filter);
            return match ? `Filter: ${match.label}` : 'Filter';
        },
        visibleApprovalCount() {
            return document.querySelectorAll('#approval-queue-cards article[data-queue-slug]').length;
        },
        syncApprovalsMeta(total = null) {
            const loaded = this.visibleApprovalCount();
            const nextTotal = typeof total === 'number' ? total : this.approvalsMeta.total;
            this.approvalsMeta = Object.assign({}, this.approvalsMeta, {
                total: nextTotal,
                loaded,
                hasMore: loaded < nextTotal,
            });
        },
        syncUrl() {
            const url = new URL(window.location.href);
            if (this.sort && this.sort !== 'sla') {
                url.searchParams.set('sort', this.sort);
            } else {
                url.searchParams.delete('sort');
            }
            if (this.filter) {
                url.searchParams.set('filter', this.filter);
            } else {
                url.searchParams.delete('filter');
            }
            window.history.replaceState({}, '', url);
        },
        approvalsQuery(offset = 0) {
            const url = new URL(this.approvalsUrl, window.location.origin);
            url.searchParams.set('offset', String(offset));
            url.searchParams.set('limit', String(this.approvalsMeta.limit || 12));
            url.searchParams.set('sort', this.sort || 'sla');
            if (this.filter) {
                url.searchParams.set('filter', this.filter);
            } else {
                url.searchParams.delete('filter');
            }
            return url;
        },
        applySort(value) {
            this.sortMenuOpen = false;
            this.filterMenuOpen = false;
            const next = value || 'sla';
            if (this.sort === next) {
                return this.reloadApprovals();
            }
            this.sort = next;
            this.syncUrl();
            return this.reloadApprovals();
        },
        applyFilter(value) {
            this.filterMenuOpen = false;
            this.sortMenuOpen = false;
            const next = value || '';
            if (this.filter === next) {
                return this.reloadApprovals();
            }
            this.filter = next;
            this.syncUrl();
            return this.reloadApprovals();
        },
        async reloadApprovals() {
            if (!this.approvalsUrl || this.reloading) {
                return;
            }

            this.reloading = true;
            this.toast = null;

            try {
                const response = await fetch(this.approvalsQuery(0).toString(), {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });
                const data = await response.json().catch(() => ({}));

                if (!response.ok || !data.ok) {
                    throw new Error(data.message || `Could not refresh queue (${response.status}).`);
                }

                const container = document.getElementById('approval-queue-cards');
                if (container) {
                    container.innerHTML = data.html || '';
                    this.initAlpineTree(container);
                    this.expandedSlug = this.firstApprovalSlug();
                }

                if (data.sort) {
                    this.sort = data.sort;
                }
                if (Object.prototype.hasOwnProperty.call(data, 'filter')) {
                    this.filter = data.filter || '';
                }

                if (data.approvalsMeta) {
                    this.approvalsMeta = Object.assign({}, this.approvalsMeta, data.approvalsMeta, {
                        loaded: this.visibleApprovalCount(),
                        hasMore: this.visibleApprovalCount() < (data.approvalsMeta.total ?? 0),
                    });
                }

                if (data.sectionApprovalsLabel) {
                    this.sectionApprovalsLabel = data.sectionApprovalsLabel;
                }
            } catch (error) {
                this.toast = error.message || 'Could not refresh queue.';
            } finally {
                this.reloading = false;
            }
        },
        async loadMore() {
            if (this.loadingMore || this.reloading || !this.approvalsMeta.hasMore || !this.approvalsUrl) {
                return;
            }

            this.loadingMore = true;
            this.toast = null;

            try {
                const response = await fetch(this.approvalsQuery(this.visibleApprovalCount()).toString(), {
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });
                const data = await response.json().catch(() => ({}));

                if (!response.ok || !data.ok) {
                    throw new Error(data.message || `Could not load more (${response.status}).`);
                }

                const container = document.getElementById('approval-queue-cards');
                if (container && data.html) {
                    container.querySelector('[data-queue-empty="approvals"]')?.remove();
                    const existing = new Set(container.querySelectorAll('article[data-queue-slug]'));
                    container.insertAdjacentHTML('beforeend', data.html);
                    container.querySelectorAll('article[data-queue-slug]').forEach((el) => {
                        if (!existing.has(el)) {
                            this.initAlpineTree(el);
                        }
                    });
                }

                if (data.approvalsMeta) {
                    this.approvalsMeta = Object.assign({}, this.approvalsMeta, data.approvalsMeta, {
                        loaded: this.visibleApprovalCount(),
                        hasMore: this.visibleApprovalCount() < (data.approvalsMeta.total ?? this.approvalsMeta.total),
                    });
                } else {
                    this.syncApprovalsMeta();
                }
            } catch (error) {
                this.toast = error.message || 'Could not load more.';
            } finally {
                this.loadingMore = false;
            }
        },
        async submitAction(event) {
            const form = event?.target instanceof HTMLFormElement
                ? event.target
                : (event?.submitter?.form ?? event?.target?.closest?.('form.queue-action-form'));

            if (!form?.matches?.('form.queue-action-form') || this.submitting) {
                return;
            }

            const url = form.getAttribute('action');
            if (!url) {
                this.toast = 'Action failed: missing form URL.';
                return;
            }

            this.submitting = true;
            this.toast = null;

            try {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: new FormData(form),
                });
                const data = await response.json().catch(() => ({}));

                if (!response.ok || !data.ok) {
                    throw new Error(data.message || `Action failed (${response.status}).`);
                }

                if (Array.isArray(data.kpis)) this.kpis = data.kpis;
                if (data.subtitle) this.subtitle = data.subtitle;
                if (data.sectionHumanLabel) this.sectionHumanLabel = data.sectionHumanLabel;
                if (data.sectionExceptionsLabel) this.sectionExceptionsLabel = data.sectionExceptionsLabel;
                if (typeof data.attentionCount === 'number') this.attentionCount = data.attentionCount;

                const slug = data.removedSlug || form.dataset.queueSlug;
                const removedApproval = !!(slug && document.querySelector(`#approval-queue-cards article[data-queue-slug="${slug}"]`));
                if (slug) {
                    document.querySelector(`#approval-queue-cards article[data-queue-slug="${slug}"]`)?.remove()
                        || document.querySelector(`[data-queue-slug="${slug}"]`)?.remove();
                    if (this.expandedSlug === slug) {
                        this.expandedSlug = this.firstApprovalSlug();
                    }
                }

                if (removedApproval) {
                    this.syncApprovalsMeta(Math.max(0, this.approvalsMeta.total - 1));
                    if (this.filter) {
                        this.sectionApprovalsLabel = `${this.approvalsMeta.total} shown · ${data.approvalCount ?? '—'} total · 24-hr SLA`;
                    } else if (data.sectionApprovalsLabel) {
                        this.sectionApprovalsLabel = data.sectionApprovalsLabel;
                    }
                } else if (data.sectionApprovalsLabel && !this.filter) {
                    this.sectionApprovalsLabel = data.sectionApprovalsLabel;
                }

                this.toast = data.message || 'Queue updated.';
                window.dispatchEvent(new CustomEvent('sidebar-badges:refresh'));

                if (removedApproval && this.visibleApprovalCount() === 0) {
                    const container = document.getElementById('approval-queue-cards');
                    if (container && !container.querySelector('[data-queue-empty]')) {
                        container.innerHTML = '<div class="rounded-xl border border-[#e2e8f0] bg-white p-8 text-center text-[#64748b] text-[13px]" data-queue-empty="approvals">No pending approvals — you\'re caught up.</div>';
                    }
                }

                const humanList = document.getElementById('human-task-cards');
                if (humanList && !humanList.querySelector('[data-queue-slug]') && !humanList.querySelector('[data-queue-empty]')) {
                    humanList.innerHTML = '<div class="px-4 py-6 text-center text-[13px] text-[#64748b]" data-queue-empty="human">No human tasks pending.</div>';
                }
            } catch (error) {
                this.toast = error.message || 'Action failed.';
            } finally {
                this.submitting = false;
            }
        },
    };
}
</script>
@endsection
