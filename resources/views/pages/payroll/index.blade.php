@extends('layouts.app')

@section('content')
@php
    $queryParams = fn (array $extra = []) => array_merge(
        request()->except('page'),
        array_filter([
            'period'         => $filters['period'],
            'status'         => $filters['status'] ?? null,
            'search'         => $filters['search'] ?? null,
            'caregiver_type' => $filters['caregiver_type'] ?? null,
            'live_in'        => $filters['live_in'] ?? null,
            'in_grace'       => $filters['in_grace'] ?? null,
        ]),
        $extra
    );
@endphp
<div class="space-y-6 pb-12">
    {{-- Header --}}
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-[#0F172A] tracking-tight leading-tight">Payroll</h1>
            <p class="text-sm text-[#64748b] mt-1">Pay with local, swift bank transfers &amp; card payments for teams, contractors, more.</p>
            <p class="text-[12px] text-[#94a3b8] mt-1">{{ $subtitle }}</p>
        </div>
        <div class="flex flex-col items-stretch sm:items-end gap-2 shrink-0">
            @can('buildBatch', \App\Models\PayRecord::class)
                @if(auth()->user()->isSuperAdmin() && ($batchOrganizationOptions ?? collect())->count() > 1)
                    <select name="organization_id" form="payroll-build-batch-form" required
                            class="h-9 px-3 text-[12px] border border-[#e2e8f0] rounded-full bg-white text-[#475569] sm:min-w-[200px]">
                        <option value="">Select organization…</option>
                        @foreach($batchOrganizationOptions as $org)
                            <option value="{{ $org->id }}">{{ $org->name }}</option>
                        @endforeach
                    </select>
                @endif
            @endcan
            <div class="flex items-center justify-end gap-2 flex-wrap">
                <a href="{{ route('reports.index') }}"
                   class="inline-flex items-center gap-1.5 h-9 px-4 text-[12px] font-semibold text-[#475569] bg-white border border-[#e2e8f0] rounded-full hover:border-[#E569B6]/40 hover:text-[#E569B6]">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Reports
                </a>
                @can('export', \App\Models\PayRecord::class)
                <a href="{{ route('payroll.export', request()->query()) }}"
                   class="inline-flex items-center gap-1.5 h-9 px-4 text-[12px] font-semibold text-[#475569] bg-white border border-[#e2e8f0] rounded-full hover:border-[#E569B6]/40 hover:text-[#E569B6]">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    Export all check history
                </a>
                @endcan
                <a href="{{ config('payroll.accountants_world_url') }}" target="_blank" rel="noopener"
                   class="inline-flex items-center h-9 px-4 text-[12px] font-semibold text-[#475569] bg-white border border-[#e2e8f0] rounded-full hover:border-[#E569B6]/40 hover:text-[#E569B6]">
                    Open AccountantsWorld
                </a>
                @can('viewAny', \App\Models\PayRecord::class)
                <a href="{{ route('payroll.batch-queue') }}"
                   class="inline-flex items-center h-9 px-4 text-[12px] font-semibold text-[#067647] bg-[#ecfdf3] border border-[#d1fadf] rounded-full">
                    Approval Queue
                </a>
                @endcan
                @can('buildBatch', \App\Models\PayRecord::class)
                <form id="payroll-build-batch-form" action="{{ route('payroll.build-batch') }}" method="POST" class="inline-flex">
                    @csrf
                    <input type="hidden" name="period" value="{{ $filters['period'] }}">
                    @if(auth()->user()->isSuperAdmin() && ($batchOrganizationOptions ?? collect())->count() === 1)
                        <input type="hidden" name="organization_id" value="{{ $batchOrganizationOptions->first()->id }}">
                    @endif
                    <button type="submit" class="inline-flex items-center h-10 px-5 text-[12px] font-extrabold tracking-wide text-white bg-[#E569B6] rounded-full hover:bg-[#C94A9A] shadow-sm shadow-[#E569B6]/25">
                        RUN PAYROLL
                    </button>
                </form>
                @endcan
            </div>
        </div>
    </div>

    @if(session('success'))
        <x-ui.alert variant="success">{{ session('success') }}</x-ui.alert>
    @endif
    @if(session('warning'))
        <x-ui.alert variant="warning">{{ session('warning') }}</x-ui.alert>
    @endif

    {{-- Period selector --}}
    <div class="flex flex-col gap-2">
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('payroll', $queryParams(['period' => $prevPeriod->format('Y-m')])) }}"
               class="inline-flex items-center justify-center w-9 h-9 rounded-xl border border-[#e2e8f0] bg-white text-[#64748b] hover:border-[#cbd5e1]">&larr;</a>
            <span class="px-4 py-2 text-[13px] font-semibold text-[#0F172A] bg-white border border-[#e2e8f0] rounded-xl min-w-[120px] text-center">
                {{ $period->format('M Y') }}
            </span>
            <a href="{{ route('payroll', $queryParams(['period' => $nextPeriod->format('Y-m')])) }}"
               class="inline-flex items-center justify-center w-9 h-9 rounded-xl border border-[#e2e8f0] bg-white text-[#64748b] hover:border-[#cbd5e1]">&rarr;</a>
            @foreach($periodOptions as $opt)
                <a href="{{ route('payroll', $queryParams(['period' => $opt['value']])) }}"
                   class="px-3.5 py-1.5 text-[12px] font-semibold rounded-full border transition {{ $filters['period'] === $opt['value'] ? 'bg-[#E569B6] text-white border-[#E569B6]' : 'bg-white text-[#475569] border-[#e2e8f0] hover:border-[#cbd5e1]' }}">
                    {{ $opt['label'] }}
                </a>
            @endforeach
            <span class="px-3.5 py-1.5 text-[12px] font-semibold rounded-full bg-white text-[#475569] border border-[#e2e8f0]">{{ $period->format('Y') }} YTD</span>
        </div>
        <p class="text-[12px] text-[#94a3b8]">Hours, gross, and payout status reload for the selected pay cycle.</p>
    </div>

    {{-- Summary cards --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-5 gap-3">
        <x-ui.stat-card
            label="Total Gross Salary"
            :value="'$'.number_format($summary['gross_amount'], 0)"
            :sub="$summary['caregiver_count'].' caregivers · W-2'"
            accent="pink" />
        <x-ui.stat-card
            label="Ready for batch"
            :value="(string) $summary['ready_count']"
            sub="verified · grace cleared"
            accent="teal" />
        <x-ui.stat-card
            label="Payroll Tax"
            value="AW"
            sub="Calculated in AccountantsWorld"
            accent="soft" />
        <x-ui.stat-card
            label="In grace window"
            :value="(string) $summary['in_grace_count']"
            :sub="'~'.config('payroll.grace_days').' day hold'"
            accent="navy" />
        <x-ui.stat-card
            label="Held / review"
            :value="(string) $summary['held_count']"
            sub="eligibility / re-check"
            accent="teal" />
    </div>

    {{-- Banners --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="flex items-start justify-between gap-3 p-4 rounded-2xl border border-[#b2ebf2] bg-[#e0f7fa]/70">
            <div class="flex items-start gap-3 min-w-0">
                <div class="mt-0.5 w-9 h-9 flex items-center justify-center rounded-xl bg-[#6ECED9] text-white shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div>
                    <p class="text-[13px] font-semibold text-[#0F172A]">Direct Deposit Notice: Next batch runs {{ $summary['build_date_label'] }} · direct deposits {{ $summary['pay_date_label'] }}.</p>
                    <p class="text-[12px] text-[#64748b] mt-0.5">
                        Batch pulls verified hours from compliance forms and EVV. Taxes and withholdings post in AccountantsWorld.
                    </p>
                </div>
            </div>
            <a href="{{ config('payroll.accountants_world_url') }}" target="_blank" rel="noopener" class="text-[11px] font-semibold text-[#00838F] whitespace-nowrap shrink-0 hover:underline">Manage notice</a>
        </div>
        <div class="flex items-start justify-between gap-3 p-4 rounded-2xl border border-[#bbf7d0] bg-[#ecfdf3] {{ $summary['in_grace_count'] === 0 ? 'opacity-70' : '' }}">
            <div class="flex items-start gap-3 min-w-0">
                <div class="mt-0.5 w-9 h-9 flex items-center justify-center rounded-xl bg-[#34d399] text-white shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div>
                    <p class="text-[13px] font-semibold text-[#0F172A]">Progress window holding {{ $summary['in_grace_count'] }} employee{{ $summary['in_grace_count'] === 1 ? '' : 's' }}: ~{{ config('payroll.grace_days') }} days between compliance form receipt and payroll.</p>
                    <p class="text-[12px] text-[#64748b] mt-0.5">Anti-fraud hold that cannot be bypassed.</p>
                </div>
            </div>
            @if($summary['in_grace_count'] > 0)
                <span class="text-[11px] font-bold text-[#067647] bg-white px-2 py-1 rounded-lg whitespace-nowrap shrink-0">{{ $summary['in_grace_count'] }} in grace</span>
            @endif
        </div>
    </div>

    {{-- Table --}}
    <x-ui.panel bodyClass="p-0">
        <div class="flex flex-wrap items-center justify-between gap-2 p-4 border-b border-[#eef2f9]">
            <div class="flex flex-wrap gap-2">
            @php
                $tabs = [
                    ['key' => null, 'label' => 'All', 'count' => $tabCounts['all']],
                    ['key' => 'ready', 'label' => 'Ready for batch', 'count' => $tabCounts['ready']],
                    ['key' => 'in_grace', 'label' => 'In grace window', 'count' => $tabCounts['in_grace']],
                    ['key' => 'late_rolled', 'label' => 'Late — rolled', 'count' => $tabCounts['late_rolled']],
                    ['key' => 'held', 'label' => 'Held / review', 'count' => $tabCounts['held']],
                    ['key' => 'paid', 'label' => 'Paid', 'count' => $tabCounts['paid']],
                ];
            @endphp
            @foreach($tabs as $tab)
                <a href="{{ route('payroll', $queryParams(['status' => $tab['key'], 'page' => null])) }}"
                   class="px-3.5 py-2 text-[12px] font-bold rounded-full border transition {{ ($filters['status'] ?? null) === $tab['key'] || (!$filters['status'] && !$tab['key']) ? 'bg-[#E569B6] text-white border-[#E569B6] shadow-sm shadow-[#E569B6]/20' : 'bg-white text-slate-500 border-gray-200 hover:border-[#E569B6]/40 hover:text-[#E569B6]' }}">
                    {{ $tab['label'] }} <span class="opacity-80">{{ $tab['count'] }}</span>
                </a>
            @endforeach
            </div>
            @can('buildBatch', \App\Models\PayRecord::class)
            <button type="submit" form="payroll-build-batch-form" class="inline-flex items-center h-9 px-4 text-[11px] font-extrabold tracking-wide text-white bg-[#E569B6] rounded-full hover:bg-[#C94A9A]">
                RUN PAYROLL
            </button>
            @endcan
        </div>

        <form method="GET" action="{{ route('payroll') }}" class="p-4 flex flex-wrap items-center gap-3 border-b border-[#e6eef9]">
            @if($filters['status'])
                <input type="hidden" name="status" value="{{ $filters['status'] }}">
            @endif
            <input type="hidden" name="period" value="{{ $filters['period'] }}">
            <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Filter by employee name"
                   class="flex-1 min-w-[200px] px-3.5 py-2 text-[13px] border border-[#e2e8f0] rounded-xl focus:ring-2 focus:ring-[#E569B6]/20 focus:border-[#E569B6] outline-none">
            @php
                $hasTypeFilters = ($filters['caregiver_type'] ?? null) || ($filters['live_in'] ?? null) || ($filters['in_grace'] ?? null);
            @endphp
            <a href="{{ route('payroll', $queryParams(['caregiver_type' => null, 'live_in' => null, 'in_grace' => null, 'page' => null])) }}"
               class="px-3 py-1.5 text-[12px] font-semibold rounded-full border transition {{ ! $hasTypeFilters ? 'bg-[#E569B6] text-white border-[#E569B6]' : 'bg-white text-[#475569] border-[#e2e8f0]' }}">
                All
            </a>
            @foreach([
                'family' => 'Family caregiver',
                'agency' => 'Agency-sourced',
            ] as $typeKey => $typeLabel)
                <a href="{{ route('payroll', $queryParams(['caregiver_type' => ($filters['caregiver_type'] ?? '') === $typeKey ? null : $typeKey, 'page' => null])) }}"
                   class="px-3 py-1.5 text-[12px] font-semibold rounded-full border transition {{ ($filters['caregiver_type'] ?? '') === $typeKey ? 'bg-[#E569B6] text-white border-[#E569B6]' : 'bg-white text-[#475569] border-[#e2e8f0]' }}">
                    {{ $typeLabel }}
                </a>
            @endforeach
            <a href="{{ route('payroll', $queryParams(['live_in' => $filters['live_in'] ? null : 1, 'page' => null])) }}"
               class="px-3 py-1.5 text-[12px] font-semibold rounded-full border transition {{ $filters['live_in'] ? 'bg-[#E569B6] text-white border-[#E569B6]' : 'bg-white text-[#475569] border-[#e2e8f0]' }}">
                Live-in
            </a>
            <a href="{{ route('payroll', $queryParams(['in_grace' => $filters['in_grace'] ? null : 1, 'page' => null])) }}"
               class="px-3 py-1.5 text-[12px] font-semibold rounded-full border transition {{ $filters['in_grace'] ? 'bg-[#E569B6] text-white border-[#E569B6]' : 'bg-white text-[#475569] border-[#e2e8f0]' }}">
                In grace
            </a>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead>
                    <tr class="border-b border-[#e6eef9] bg-[#f8fafc]">
                        <th class="px-4 py-3 w-10"><input type="checkbox" class="rounded border-[#cbd5e1] text-[#E569B6] focus:ring-[#E569B6]"></th>
                        <th class="px-4 py-3 text-[11px] font-semibold text-[#64748b] uppercase">Staff</th>
                        <th class="px-4 py-3 text-[11px] font-semibold text-[#64748b] uppercase">Status</th>
                        <th class="px-4 py-3 text-[11px] font-semibold text-[#64748b] uppercase">Date</th>
                        <th class="px-4 py-3 text-[11px] font-semibold text-[#64748b] uppercase">Gross Salary</th>
                        <th class="px-4 py-3 text-[11px] font-semibold text-[#64748b] uppercase">Tax</th>
                        <th class="px-4 py-3 text-[11px] font-semibold text-[#64748b] uppercase">Social</th>
                        <th class="px-4 py-3 text-[11px] font-semibold text-[#64748b] uppercase">Total</th>
                        <th class="px-4 py-3 text-[11px] font-semibold text-[#64748b] uppercase text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#f1f5f9]">
                    @forelse($records as $record)
                        @php
                            $emp = $record->employee;
                            $initials = strtoupper(substr($emp?->first_name ?? '?', 0, 1).substr($emp?->last_name ?? '', 0, 1));
                            $graceDays = $record->status === \App\Models\PayRecord::STATUS_IN_GRACE && $record->complianceForm?->submitted_at
                                ? app(\App\Services\PayrollGraceWindowService::class)->daysRemaining($record->complianceForm->submitted_at)
                                : null;
                        @endphp
                        <tr class="hover:bg-[#f8fafc] transition">
                            <td class="px-4 py-3.5"><input type="checkbox" class="rounded border-[#cbd5e1] text-[#E569B6] focus:ring-[#E569B6]"></td>
                            <td class="px-4 py-3.5">
                                <div class="flex items-center gap-2.5">
                                    <div class="w-8 h-8 flex items-center justify-center rounded-full bg-[#FCE8F5] text-[#E569B6] text-[11px] font-bold shrink-0">{{ $initials }}</div>
                                    <div>
                                        <div class="text-[13px] font-semibold text-[#0F172A]">{{ $emp?->name }}</div>
                                        <div class="text-[11px] text-[#94a3b8]">
                                            ID: {{ $emp?->id ?? '—' }}
                                            @if($record->client)
                                                · {{ $record->client->first_name }} {{ $record->client->last_name }}
                                            @endif
                                        </div>
                                        <div class="flex flex-wrap gap-1 mt-0.5">
                                            @if($record->caregiver_type === 'family')
                                                <span class="text-[10px] font-bold text-[#64748b]">Family</span>
                                            @endif
                                            @if($emp?->live_in)
                                                <span class="text-[10px] font-bold text-[#64748b]">Live-in</span>
                                            @endif
                                            @if($record->program_tag)
                                                <x-ui.pill :variant="$record->program_tag === 'MICH' ? 'blue' : 'gray'" size="xs">{{ $record->program_tag }}</x-ui.pill>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3.5">
                                @include('pages.payroll.partials.status-badge', ['status' => $record->status, 'daysRemaining' => $graceDays])
                            </td>
                            <td class="px-4 py-3.5 text-[13px] text-[#475569]">{{ $record->period }}</td>
                            <td class="px-4 py-3.5">
                                <div class="text-[13px] font-semibold text-[#0F172A]">{{ $record->gross !== null ? '$'.number_format($record->gross, 2) : '—' }}</div>
                                <div class="text-[11px] text-[#94a3b8]">{{ $record->hours !== null ? number_format($record->hours, 1).' hrs' : '' }} @if($record->rate) · ${{ number_format((float)$record->rate, 2) }}/hr @endif</div>
                            </td>
                            <td class="px-4 py-3.5 text-[13px] text-[#94a3b8]" title="Taxes are calculated in AccountantsWorld">AW</td>
                            <td class="px-4 py-3.5 text-[13px] text-[#94a3b8]" title="Social Security / withholdings post in AccountantsWorld">AW</td>
                            <td class="px-4 py-3.5 text-[13px] font-semibold text-[#0F172A]">{{ $record->gross !== null ? '$'.number_format($record->gross, 2) : '—' }}</td>
                            <td class="px-4 py-3.5 text-right">
                                <div x-data="{ stubOpen: false, holdOpen: false }" class="inline-flex flex-wrap items-center justify-end gap-2">
                                    @if($record->isPaid())
                                        @if($record->stub_path)
                                            <a href="{{ route('payroll.stub', $record) }}" class="inline-flex items-center gap-1 text-[11px] font-semibold text-[#067647] hover:underline">Pay stub ↓</a>
                                        @endif
                                    @elseif($record->status === \App\Models\PayRecord::STATUS_HELD)
                                        @can('releaseHold', $record)
                                        <form method="POST" action="{{ route('payroll.release-hold', $record) }}" class="inline-flex">
                                            @csrf
                                            <button type="submit" class="inline-flex items-center h-7 px-2.5 text-[11px] font-semibold text-[#b45309] bg-[#fffbeb] border border-[#fde68a] rounded-full hover:bg-[#fff3c4] transition">
                                                Release hold
                                            </button>
                                        </form>
                                        @endcan
                                    @else
                                        @if($record->processed_payroll_at)
                                            <span class="inline-flex items-center gap-1 text-[11px] font-semibold text-[#067647]" title="Processed by {{ $record->processedByUser?->name }} on {{ $record->processed_payroll_at->format('M j, Y · g:i A') }}">
                                                ✓ Processed
                                            </span>
                                            @can('update', $record)
                                            <button type="button" @click="stubOpen = true" class="inline-flex items-center h-7 px-2.5 text-[11px] font-semibold text-white bg-[#E569B6] rounded-full hover:bg-[#C94A9A] transition">
                                                Add pay stub
                                            </button>
                                            @endcan
                                        @else
                                            @if($record->status === \App\Models\PayRecord::STATUS_READY)
                                                @can('update', $record)
                                                <form method="POST" action="{{ route('payroll.mark-processed', $record) }}" class="inline-flex">
                                                    @csrf
                                                    <button type="submit" class="inline-flex items-center h-7 px-2.5 text-[11px] font-semibold text-[#E569B6] bg-white border border-[#F5C6E4] rounded-full hover:bg-[#FCE8F5] transition">
                                                        Mark Processed
                                                    </button>
                                                </form>
                                                @endcan
                                            @endif
                                            @if($record->status === \App\Models\PayRecord::STATUS_IN_GRACE)
                                                <span class="inline-flex items-center h-7 px-2.5 text-[11px] font-semibold text-[#94a3b8]" title="Anti-fraud grace window — pay is locked until it clears">Grace-locked</span>
                                            @endif
                                            @can('update', $record)
                                            <button type="button" @click="holdOpen = true" class="inline-flex items-center h-7 px-2.5 text-[11px] font-semibold text-[#b45309] bg-white border border-[#fde68a] rounded-full hover:bg-[#fffbeb] transition">
                                                Hold
                                            </button>
                                            @endcan
                                        @endif
                                    @endif
                                    <a href="{{ route('payroll.show', $record) }}" class="text-[12px] font-semibold text-[#E569B6] hover:underline whitespace-nowrap">
                                        {{ $record->status === \App\Models\PayRecord::STATUS_HELD ? 'Review' : 'View Edit' }} ›
                                    </a>

                                    @can('update', $record)
                                    <div x-show="stubOpen" x-cloak @keydown.escape.window="stubOpen = false" class="fixed inset-0 z-50 flex items-center justify-center p-4" style="display:none;">
                                        <div class="absolute inset-0 bg-black/40" @click="stubOpen = false"></div>
                                        <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-md p-5 text-left">
                                            <div class="flex items-center justify-between mb-1">
                                                <h3 class="text-[16px] font-bold text-[#0F172A]">Pay stub — {{ $emp?->name }}</h3>
                                                <button type="button" @click="stubOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-[18px] leading-none">&times;</button>
                                            </div>
                                            <p class="text-[12px] text-[#64748b] mb-4">Attach the stub — AI reads these fields from it. Review and edit before saving.</p>
                                            <form method="POST" action="{{ route('payroll.pay-stub', $record) }}" enctype="multipart/form-data" class="space-y-3">
                                                @csrf
                                                <div>
                                                    <label class="block text-[11px] font-semibold text-[#64748b] uppercase mb-1">Pay stub file</label>
                                                    <input type="file" name="stub" accept=".pdf,.png,.jpg,.jpeg" class="block w-full text-[12px] text-[#475569] file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-[12px] file:font-semibold file:bg-[#FCE8F5] file:text-[#E569B6]">
                                                </div>
                                                <div class="grid grid-cols-2 gap-3">
                                                    <div>
                                                        <label class="block text-[11px] font-semibold text-[#64748b] uppercase mb-1">Pay date</label>
                                                        <input type="date" name="pay_date" value="{{ now()->format('Y-m-d') }}" required class="w-full px-3 py-2 text-[13px] border border-[#e2e8f0] rounded-xl focus:ring-2 focus:ring-[#E569B6]/20 focus:border-[#E569B6] outline-none">
                                                    </div>
                                                    <div>
                                                        <label class="block text-[11px] font-semibold text-[#64748b] uppercase mb-1">Program</label>
                                                        <input type="text" name="program_tag" value="{{ $record->program_tag }}" class="w-full px-3 py-2 text-[13px] border border-[#e2e8f0] rounded-xl focus:ring-2 focus:ring-[#E569B6]/20 focus:border-[#E569B6] outline-none">
                                                    </div>
                                                    <div>
                                                        <label class="block text-[11px] font-semibold text-[#64748b] uppercase mb-1">Gross ($)</label>
                                                        <input type="number" step="0.01" min="0" name="gross" value="{{ $record->gross }}" required class="w-full px-3 py-2 text-[13px] border border-[#e2e8f0] rounded-xl focus:ring-2 focus:ring-[#E569B6]/20 focus:border-[#E569B6] outline-none">
                                                    </div>
                                                    <div>
                                                        <label class="block text-[11px] font-semibold text-[#64748b] uppercase mb-1">Net ($)</label>
                                                        <input type="number" step="0.01" min="0" name="net" placeholder="0.00" required class="w-full px-3 py-2 text-[13px] border border-[#e2e8f0] rounded-xl focus:ring-2 focus:ring-[#E569B6]/20 focus:border-[#E569B6] outline-none">
                                                    </div>
                                                    <div class="col-span-2">
                                                        <label class="block text-[11px] font-semibold text-[#64748b] uppercase mb-1">Hours</label>
                                                        <input type="number" step="0.1" min="0" name="hours" value="{{ $record->hours }}" class="w-full px-3 py-2 text-[13px] border border-[#e2e8f0] rounded-xl focus:ring-2 focus:ring-[#E569B6]/20 focus:border-[#E569B6] outline-none">
                                                    </div>
                                                </div>
                                                <div class="flex justify-end gap-2 pt-1">
                                                    <button type="button" @click="stubOpen = false" class="px-3.5 py-2 text-[12px] font-semibold text-[#475569] bg-white border border-[#e2e8f0] rounded-full hover:bg-[#f8fafc]">Cancel</button>
                                                    <button type="submit" class="px-3.5 py-2 text-[12px] font-semibold text-white bg-[#E569B6] rounded-full hover:bg-[#C94A9A]">Save pay stub</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>

                                    <div x-show="holdOpen" x-cloak @keydown.escape.window="holdOpen = false" class="fixed inset-0 z-50 flex items-center justify-center p-4" style="display:none;">
                                        <div class="absolute inset-0 bg-black/40" @click="holdOpen = false"></div>
                                        <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-md p-5 text-left">
                                            <div class="flex items-center justify-between mb-1">
                                                <h3 class="text-[16px] font-bold text-[#0F172A]">Hold pay — {{ $emp?->name }}</h3>
                                                <button type="button" @click="holdOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-[18px] leading-none">&times;</button>
                                            </div>
                                            <p class="text-[12px] text-[#64748b] mb-4">Place this caregiver's pay on hold for review. It won't be added to a batch until the hold is released.</p>
                                            <form method="POST" action="{{ route('payroll.apply-hold', $record) }}" class="space-y-3">
                                                @csrf
                                                <div>
                                                    <label class="block text-[11px] font-semibold text-[#64748b] uppercase mb-1">Reason</label>
                                                    <textarea name="hold_reason" rows="3" required placeholder="e.g. Eligibility re-check — SAM/OIG rescan pending" class="w-full px-3 py-2 text-[13px] border border-[#e2e8f0] rounded-xl focus:ring-2 focus:ring-[#E569B6]/20 focus:border-[#E569B6] outline-none"></textarea>
                                                </div>
                                                <div class="flex justify-end gap-2 pt-1">
                                                    <button type="button" @click="holdOpen = false" class="px-3.5 py-2 text-[12px] font-semibold text-[#475569] bg-white border border-[#e2e8f0] rounded-full hover:bg-[#f8fafc]">Cancel</button>
                                                    <button type="submit" class="px-3.5 py-2 text-[12px] font-semibold text-white bg-[#b45309] rounded-full hover:bg-[#92400e]">Place hold</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-4 py-12 text-center text-[13px] text-[#94a3b8]">No payroll records for this period.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($records->total() > 0)
            <div class="px-4 py-3 border-t border-[#e6eef9] flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-[12px] text-[#64748b]">
                    Showing {{ $records->firstItem() }}–{{ $records->lastItem() }} of {{ $records->total() }} caregivers · {{ $period->format('M Y') }}
                </p>
                @if($records->hasPages())
                    <div>{{ $records->links() }}</div>
                @endif
            </div>
        @endif
    </x-ui.panel>

    <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-[#FCE8F5] border border-[#F5C6E4] px-5 py-4">
        <p class="text-[14px] font-semibold text-[#9d174d]">Want to run payroll for your team?</p>
        @can('buildBatch', \App\Models\PayRecord::class)
            <button type="submit" form="payroll-build-batch-form" class="inline-flex items-center h-10 px-5 text-[12px] font-extrabold tracking-wide text-white bg-[#E569B6] rounded-full hover:bg-[#C94A9A]">
                RUN PAYROLL
            </button>
        @endcan
    </div>
</div>
@endsection
