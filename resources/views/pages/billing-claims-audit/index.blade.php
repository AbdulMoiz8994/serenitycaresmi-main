@extends('layouts.app')

@section('content')
@php
    $queryParams = fn (array $extra = []) => array_merge(
        request()->except('page'),
        array_filter([
            'period' => $filters['period'],
            'status' => $filters['status'] ?? null,
            'billing_status' => $filters['billing_status'] ?? null,
            'audit_status' => $filters['audit_status'] ?? null,
            'authorization_status' => $filters['authorization_status'] ?? null,
            'coverage_type' => $filters['coverage_type'] ?? null,
            'payment_status' => $filters['payment_status'] ?? null,
            'issue_type' => $filters['issue_type'] ?? null,
            'search' => $filters['search'] ?? null,
            'program' => $filters['program'] ?? null,
            'sort' => $filters['sort'] ?? null,
        ]),
        $extra
    );
    $discrepancyCount = (int) (($summary['on_hold_count'] ?? 0) + ($summary['workflow']['blocked'] ?? 0));
@endphp
<div class="space-y-6" x-data="{ showFilters: {{ ($filters['billing_status'] || $filters['authorization_status'] || $filters['audit_status'] || $filters['program'] || $filters['search']) ? 'true' : 'false' }}, selected: [] }">
    {{-- Header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
        <div>
            <p class="text-[12px] font-semibold text-[#E569B6] mb-1">Billing & Claims Audit</p>
            <h1 class="text-[28px] font-extrabold text-[#0F172A] tracking-tight leading-tight">Billing & Claims</h1>
            <p class="text-[13px] text-[#64748b] mt-1.5">You can track the billing and claim details from here.</p>
            <p class="text-[12px] text-[#94a3b8] mt-1">
                {{ $period->format('M Y') }} cycle
                — {{ $tabCounts['submitted'] ?? $summary['submitted_count'] }} submitted
                — {{ $tabCounts['on_hold'] ?? $summary['on_hold_count'] }} on hold
                — {{ $summary['ytd_billed_label'] }} billed YTD
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <div class="relative" x-data="{ helpOpen: false }" @click.away="helpOpen = false">
                <button type="button" @click="helpOpen = !helpOpen"
                   class="inline-flex items-center px-4 py-2 text-[12px] font-semibold text-[#E569B6] hover:underline">
                    Help
                </button>
                <div x-show="helpOpen" x-cloak x-transition
                     class="absolute right-0 mt-2 w-72 bg-white rounded-xl shadow-xl border border-gray-100 p-4 z-30">
                    <p class="text-sm font-bold text-slate-900">Billing &amp; Claims help</p>
                    <ul class="mt-2 space-y-2 text-xs text-slate-500 leading-relaxed">
                        <li>Generate Billing submits eligible claims for the selected period.</li>
                        <li>Run Report opens the aging / outstanding balance report.</li>
                        <li>On-hold (CP-01) claims wait until last month’s payment clears.</li>
                    </ul>
                    <a href="{{ route('reports.index') }}" class="mt-3 inline-flex text-xs font-semibold text-[#E569B6] hover:text-[#C94A9A]">Open reports →</a>
                </div>
            </div>
            <a href="{{ route('billing-claims-audit.aging', ['period' => $period->format('Y-m')]) }}"
               class="inline-flex items-center gap-1.5 px-4 py-2 text-[12px] font-semibold text-[#475569] bg-white border border-[#e2e8f0] rounded-full hover:border-[#E569B6]/40 hover:text-[#E569B6] transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                Run Report
            </a>
            <a href="{{ route('billing-claims-audit.export', request()->query()) }}"
               class="inline-flex items-center px-4 py-2 text-[12px] font-semibold text-[#475569] bg-white border border-[#e2e8f0] rounded-full hover:border-[#E569B6]/40 hover:text-[#E569B6] transition">
                Export
            </a>
            @can('runActions', \App\Models\BillingClaimAudit::class)
            <button type="button" onclick="window.dispatchEvent(new CustomEvent('sigma-import'))"
                    class="inline-flex items-center gap-1.5 px-4 py-2 text-[12px] font-semibold text-white bg-[#E569B6] rounded-full hover:bg-[#C94A9A] transition shadow-sm shadow-[#E569B6]/25">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 16V4m0 0L8 8m4-4l4 4M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2"/></svg>
                Import Sigma / EOB
            </button>
            <form action="{{ route('billing-claims-audit.refresh-availity-status') }}" method="POST" class="inline">
                @csrf
                <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
                <button type="submit" class="inline-flex items-center px-4 py-2 text-[12px] font-semibold text-[#E569B6] bg-[#F8F9FB] border border-[#F5C6E4] rounded-full hover:bg-[#FCE8F5] transition">
                    Refresh Availity status
                </button>
            </form>
            <form action="{{ route('billing-claims-audit.refresh-claimmd-status') }}" method="POST" class="inline">
                @csrf
                <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
                <button type="submit" class="inline-flex items-center px-4 py-2 text-[12px] font-semibold text-[#E569B6] bg-[#F8F9FB] border border-[#F5C6E4] rounded-full hover:bg-[#FCE8F5] transition">
                    Refresh Claim.MD status
                </button>
            </form>
            <form action="{{ route('billing-claims-audit.generate-submit') }}" method="POST" class="inline">
                @csrf
                <input type="hidden" name="period" value="{{ $period->format('Y-m') }}">
                <button type="submit" class="inline-flex items-center px-4 py-2.5 text-[12px] font-semibold text-white bg-[#E569B6] rounded-full hover:bg-[#C94A9A] transition shadow-sm shadow-[#E569B6]/25">
                    Generate Billing
                </button>
            </form>
            @endcan
        </div>
    </div>

    @if(session('success'))
        <x-ui.alert variant="success">{{ session('success') }}</x-ui.alert>
    @endif
    @if(session('warning'))
        <x-ui.alert variant="warning">{{ session('warning') }}</x-ui.alert>
    @endif
    @if(!empty(session('submission_errors')))
        <x-ui.alert variant="warning">
            <p class="font-semibold mb-1">Some submissions failed:</p>
            <ul class="list-disc pl-4 space-y-0.5 text-[12px]">
                @foreach(session('submission_errors') as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </x-ui.alert>
    @endif

    {{-- Period selector --}}
    <div class="flex flex-col gap-2">
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('billing-claims-audit.index', $queryParams(['period' => $prevPeriod->format('Y-m')])) }}"
               class="inline-flex items-center justify-center w-9 h-9 rounded-xl border border-[#e2e8f0] bg-white text-[#64748b] hover:border-[#cbd5e1]">
                <span aria-hidden="true">&larr;</span>
            </a>
            <span class="px-4 py-2 text-[13px] font-semibold text-[#0F172A] bg-white border border-[#e2e8f0] rounded-xl min-w-[120px] text-center">
                {{ $period->format('M Y') }}
            </span>
            <a href="{{ route('billing-claims-audit.index', $queryParams(['period' => $nextPeriod->format('Y-m')])) }}"
               class="inline-flex items-center justify-center w-9 h-9 rounded-xl border border-[#e2e8f0] bg-white text-[#64748b] hover:border-[#cbd5e1]">
                <span aria-hidden="true">&rarr;</span>
            </a>
            @foreach($periodOptions as $opt)
                <a href="{{ route('billing-claims-audit.index', $queryParams(['period' => $opt['value']])) }}"
                   class="px-3.5 py-1.5 text-[12px] font-semibold rounded-full border transition {{ $filters['period'] === $opt['value'] ? 'bg-[#E569B6] text-white border-[#E569B6]' : 'bg-white text-[#475569] border-[#e2e8f0] hover:border-[#cbd5e1]' }}">
                    {{ $opt['label'] }}
                </a>
            @endforeach
            <span class="px-3.5 py-1.5 text-[12px] font-semibold rounded-full bg-white text-[#475569] border border-[#e2e8f0]">Q{{ ceil($period->month / 3) }} YTD</span>
            <span class="px-3.5 py-1.5 text-[12px] font-semibold rounded-full bg-white text-[#475569] border border-[#e2e8f0]">{{ $period->format('Y') }} YTD</span>
        </div>
        <p class="text-[12px] text-[#94a3b8]">Any month is viewable — claims &amp; payment status reload for the selected period.</p>
    </div>

    {{-- Summary cards --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-4">
        @include('pages.billing-claims-audit.partials.summary-stat', [
            'label' => 'Amount Invoiced',
            'value' => '$'.number_format($summary['billed_amount'], 0),
            'sub' => 'For the last 30 days · '.$summary['billed_count'].' claims/invoices',
            'accent' => 'pink',
        ])
        @include('pages.billing-claims-audit.partials.summary-stat', [
            'label' => 'Amount Collected',
            'value' => '$'.number_format($summary['paid_amount'], 0),
            'sub' => 'For the last 30 days · EOB + Sigma posted',
            'valueClass' => 'text-[#10b981]',
            'accent' => 'teal',
        ])
        @include('pages.billing-claims-audit.partials.summary-stat', [
            'label' => 'Pending Claims',
            'value' => '$'.number_format($summary['awaiting_amount'], 0),
            'sub' => 'For the last 30 days · submitted, in flight',
            'valueClass' => 'text-[#f59e0b]',
            'accent' => 'soft',
        ])
        @include('pages.billing-claims-audit.partials.summary-stat', [
            'label' => 'Claims Rejected',
            'value' => (string) $summary['rejected_count'],
            'sub' => 'For the last 30 days · re-submit needed',
            'valueClass' => 'text-[#ef4444]',
            'accent' => 'navy',
        ])
        @include('pages.billing-claims-audit.partials.summary-stat', [
            'label' => 'Paid Claims',
            'value' => (string) $summary['paid_count'],
            'sub' => 'For the last 30 days',
            'accent' => 'teal',
        ])
    </div>
    {{-- Keep CP-01 count available for filters/tests without occupying a KPI slot --}}
    <p class="sr-only">On hold (CP-01) {{ $summary['on_hold_count'] }}</p>

    @php $wf = $summary['workflow'] ?? []; @endphp
    @if(!empty($wf))
    <div class="flex flex-wrap gap-3 p-4 rounded-2xl border border-[#e5e7eb] bg-white text-[12px]">
        <span class="font-semibold text-[#64748b] w-full sm:w-auto">Audit workflow:</span>
        @foreach([
            ['label' => 'Ready to bill', 'count' => $wf['ready_to_bill'] ?? 0, 'filter' => ['billing_status' => 'ready_to_bill']],
            ['label' => 'Blocked', 'count' => $wf['blocked'] ?? 0, 'filter' => ['billing_status' => 'blocked']],
            ['label' => 'Sent / submitted', 'count' => $wf['sent_submitted'] ?? 0, 'filter' => ['billing_status' => 'submitted']],
            ['label' => 'Missing EOB', 'count' => $wf['missing_eob'] ?? 0, 'filter' => ['payment_status' => 'missing_eob']],
            ['label' => 'Expiring auth', 'count' => $wf['expiring_auth'] ?? 0, 'filter' => ['authorization_status' => 'expiring_soon']],
            ['label' => 'Outstanding', 'count' => '$'.number_format($wf['outstanding_balance'] ?? 0, 0), 'filter' => []],
        ] as $chip)
            @if(is_numeric($chip['count']) ? $chip['count'] > 0 : true)
            <a href="{{ !empty($chip['filter']) ? route('billing-claims-audit.index', $queryParams($chip['filter'])) : '#' }}"
               class="px-3 py-1.5 rounded-full border border-[#e2e8f0] bg-[#f8fafc] text-[#475569] hover:border-[#E569B6] hover:text-[#E569B6] transition">
                {{ $chip['label'] }} <strong class="text-[#0F172A]">{{ $chip['count'] }}</strong>
            </a>
            @endif
        @endforeach
    </div>
    @endif

    {{-- Status banners --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="flex items-start justify-between gap-3 p-4 rounded-2xl border border-[#b2ebf2] bg-[#e0f7fa]/70">
            <div class="flex items-start gap-3">
                <span class="w-9 h-9 rounded-xl bg-[#6ECED9] text-white flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                </span>
                <div>
                    <p class="text-[13px] font-semibold text-[#0F172A]">Auto-billing is on</p>
                    <p class="text-[12px] text-[#64748b] mt-0.5">
                        @if($summary['eligible_count'] === 0)
                            No clients with clean visits and valid authorization found for this cycle yet.
                        @else
                            {{ $summary['auto_generated_count'] }} of {{ $summary['eligible_count'] }} eligible bills generated &amp; submitted automatically this cycle.
                        @endif
                    </p>
                </div>
            </div>
            <a href="{{ route('billing-claims-audit.index', $queryParams(['status' => 'submitted'])) }}"
               class="inline-flex items-center px-3 py-1.5 text-[11px] font-bold rounded-full bg-white border border-[#b2ebf2] text-[#00838F] hover:bg-white/80 whitespace-nowrap">
                View Claims
            </a>
        </div>
        <div class="flex items-start justify-between gap-3 p-4 rounded-2xl border border-[#bbf7d0] bg-[#ecfdf3] {{ $summary['on_hold_count'] === 0 ? '' : 'opacity-95' }}">
            <div class="flex items-start gap-3">
                <span class="w-9 h-9 rounded-xl bg-[#34d399] text-white flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </span>
                <div>
                    <p class="text-[13px] font-semibold text-[#0F172A]">Pre-Billing Verification Status (EVV)</p>
                    <p class="text-[12px] text-[#64748b] mt-0.5">
                        @if($summary['on_hold_count'] > 0)
                            held {{ $summary['on_hold_count'] }} bills — last month's payment must clear first.
                        @else
                            All data for last month's payment cycle is verified.
                        @endif
                    </p>
                </div>
            </div>
            @if($summary['on_hold_count'] > 0)
                <a href="{{ route('billing-claims-audit.index', ['period' => $period->format('Y-m'), 'status' => 'on_hold']) }}"
                   class="text-[12px] font-semibold text-[#E569B6] whitespace-nowrap hover:underline">{{ $summary['on_hold_count'] }} to review</a>
            @else
                <span class="inline-flex items-center gap-1 px-3 py-1.5 text-[11px] font-bold rounded-full bg-white border border-[#bbf7d0] text-[#067647]">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    Verified
                </span>
            @endif
        </div>
    </div>

    {{-- Table section --}}
    <div class="bg-white rounded-2xl border border-[#e5e7eb] shadow-sm overflow-hidden">
        {{-- Tabs --}}
        <div class="flex flex-wrap gap-1 p-4 border-b border-[#e5e7eb] bg-[#F8F9FB]">
            @php
                $tabs = [
                    ['key' => null, 'label' => 'All', 'count' => $tabCounts['all']],
                    ['key' => 'submitted', 'label' => 'Submitted', 'count' => $tabCounts['submitted']],
                    ['key' => 'on_hold', 'label' => 'On hold (CP-01)', 'count' => $tabCounts['on_hold']],
                    ['key' => 'awaiting_payment', 'label' => 'Awaiting payment', 'count' => $tabCounts['awaiting_payment']],
                    ['key' => 'paid', 'label' => 'Paid / confirmed', 'count' => $tabCounts['paid']],
                    ['key' => 'rejected', 'label' => 'Rejected', 'count' => $tabCounts['rejected']],
                ];
            @endphp
            @foreach($tabs as $tab)
                <a href="{{ route('billing-claims-audit.index', array_merge(request()->except(['page', 'status']), $tab['key'] ? ['status' => $tab['key']] : [], ['period' => $filters['period']])) }}"
                   class="px-3 py-1.5 text-[12px] font-semibold rounded-lg transition {{ ($filters['status'] ?? null) === $tab['key'] || (!$filters['status'] && !$tab['key']) ? 'bg-white text-[#E569B6] shadow-sm border border-[#F5C6E4]' : 'text-[#64748b] hover:text-[#334155]' }}">
                    {{ $tab['label'] }} {{ $tab['count'] }}
                </a>
            @endforeach
        </div>

        {{-- Filters --}}
        <form method="GET" action="{{ route('billing-claims-audit.index') }}" class="p-4 flex flex-wrap items-center gap-3 border-b border-[#e5e7eb]">
            @if($filters['status'])
                <input type="hidden" name="status" value="{{ $filters['status'] }}">
            @endif
            <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Search billings..."
                   class="flex-1 min-w-[200px] px-3.5 py-2 text-[13px] border border-[#E569B6] rounded-xl focus:ring-2 focus:ring-[#E569B6]/20 focus:border-[#E569B6] outline-none">
            <button type="button" @click="showFilters = !showFilters"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 text-[12px] font-semibold rounded-xl border border-[#e2e8f0] bg-white text-[#475569] hover:border-[#E569B6]">
                Filter
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
            </button>
            <div class="w-full flex flex-wrap items-center gap-3" x-show="showFilters" x-cloak>
            <select name="billing_status" onchange="this.form.submit()" class="px-3 py-2 text-[12px] border border-[#e2e8f0] rounded-xl bg-white">
                <option value="">Billing status</option>
                @foreach(\App\Models\BillingClaimAudit::billingStatuses() as $bs)
                    <option value="{{ $bs }}" @selected(($filters['billing_status'] ?? '') === $bs)>{{ ucwords(str_replace('_', ' ', $bs)) }}</option>
                @endforeach
            </select>
            <select name="authorization_status" onchange="this.form.submit()" class="px-3 py-2 text-[12px] border border-[#e2e8f0] rounded-xl bg-white">
                <option value="">Auth status</option>
                @foreach(\App\Models\BillingClaimAudit::authorizationStatuses() as $as)
                    <option value="{{ $as }}" @selected(($filters['authorization_status'] ?? '') === $as)>{{ ucwords(str_replace('_', ' ', $as)) }}</option>
                @endforeach
            </select>
            <select name="audit_status" onchange="this.form.submit()" class="px-3 py-2 text-[12px] border border-[#e2e8f0] rounded-xl bg-white">
                <option value="">Audit status</option>
                @foreach(\App\Models\BillingClaimAudit::auditStatuses() as $aus)
                    <option value="{{ $aus }}" @selected(($filters['audit_status'] ?? '') === $aus)>{{ ucwords(str_replace('_', ' ', $aus)) }}</option>
                @endforeach
            </select>
            <select name="payment_status" onchange="this.form.submit()" class="px-3 py-2 text-[12px] border border-[#e2e8f0] rounded-xl bg-white">
                <option value="">Payment status</option>
                @foreach(\App\Models\BillingClaimAudit::paymentStatuses() as $ps)
                    <option value="{{ $ps }}" @selected(($filters['payment_status'] ?? '') === $ps)>{{ ucwords(str_replace('_', ' ', $ps)) }}</option>
                @endforeach
            </select>
            <select name="coverage_type" onchange="this.form.submit()" class="px-3 py-2 text-[12px] border border-[#e2e8f0] rounded-xl bg-white">
                <option value="">Coverage type</option>
                @foreach(config('billing_claims_audit.coverage_types', []) as $ct)
                    <option value="{{ $ct }}" @selected(($filters['coverage_type'] ?? '') === $ct)>{{ ucwords(str_replace('_', ' ', $ct)) }}</option>
                @endforeach
            </select>
            <select name="issue_type" onchange="this.form.submit()" class="px-3 py-2 text-[12px] border border-[#e2e8f0] rounded-xl bg-white">
                <option value="">Issue type</option>
                @foreach(config('billing_claims_audit.issue_flag_types', []) as $it)
                    <option value="{{ $it }}" @selected(($filters['issue_type'] ?? '') === $it)>{{ ucwords(str_replace('_', ' ', $it)) }}</option>
                @endforeach
            </select>
            <div class="flex gap-1">
                @foreach(['' => 'All programs', 'MICH' => 'MICH', 'DHS' => 'DHS'] as $val => $label)
                    <a href="{{ route('billing-claims-audit.index', $queryParams(['program' => $val ?: null, 'page' => null])) }}"
                       class="px-3 py-1.5 text-[12px] font-semibold rounded-full border transition {{ ($filters['program'] ?? '') === $val ? 'bg-[#E569B6] text-white border-[#E569B6]' : 'bg-white text-[#475569] border-[#e2e8f0]' }}">
                        {{ $label }}
                    </a>
                @endforeach
            </div>
            <select name="period" onchange="this.form.submit()"
                    class="px-3 py-2 text-[13px] border border-[#e2e8f0] rounded-xl bg-white">
                @foreach($periodOptions as $opt)
                    <option value="{{ $opt['value'] }}" @selected($filters['period'] === $opt['value'])>{{ $opt['label'] }}</option>
                @endforeach
            </select>
            <select name="sort" onchange="this.form.submit()"
                    class="px-3 py-2 text-[13px] border border-[#e2e8f0] rounded-xl bg-white ml-auto">
                <option value="status" @selected(($filters['sort'] ?? 'status') === 'status')>Sort: Status</option>
                <option value="client" @selected(($filters['sort'] ?? '') === 'client')>Sort: Client</option>
                <option value="amount" @selected(($filters['sort'] ?? '') === 'amount')>Sort: Amount</option>
            </select>
            @if($filters['search'] || $filters['program'])
                <a href="{{ route('billing-claims-audit.index', array_filter(['period' => $filters['period'], 'status' => $filters['status']])) }}"
                   class="text-[12px] font-semibold text-[#64748b] hover:text-[#E569B6]">Reset filters</a>
            @endif
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead>
                    <tr class="border-b border-[#e5e7eb] bg-[#f8fafc]">
                        <th class="px-4 py-3 w-10"><input type="checkbox" class="rounded border-[#cbd5e1] text-[#E569B6] focus:ring-[#E569B6]"></th>
                        <th class="px-4 py-3 text-[11px] font-semibold text-[#64748b] uppercase tracking-wide">Client</th>
                        <th class="px-4 py-3 text-[11px] font-semibold text-[#64748b] uppercase tracking-wide">Payer</th>
                        <th class="px-4 py-3 text-[11px] font-semibold text-[#64748b] uppercase tracking-wide">Status</th>
                        <th class="px-4 py-3 text-[11px] font-semibold text-[#64748b] uppercase tracking-wide">Created Date</th>
                        <th class="px-4 py-3 text-[11px] font-semibold text-[#64748b] uppercase tracking-wide">Claim ID</th>
                        <th class="px-4 py-3 text-[11px] font-semibold text-[#64748b] uppercase tracking-wide">Amount</th>
                        <th class="px-4 py-3 text-[11px] font-semibold text-[#64748b] uppercase tracking-wide text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#f1f5f9]">
                    @forelse($claims as $claim)
                        @php
                            $clientId = $claim->client?->member_id ?: $claim->medicaid_id ?: ($claim->client_id ? '#'.$claim->client_id : '—');
                            $created = $claim->created_at ?? $claim->submitted_at ?? $claim->billing_period;
                        @endphp
                        <tr class="hover:bg-[#FCE8F5]/30 transition">
                            <td class="px-4 py-3.5"><input type="checkbox" class="rounded border-[#cbd5e1] text-[#E569B6] focus:ring-[#E569B6]"></td>
                            <td class="px-4 py-3.5">
                                <div class="flex items-center gap-2.5">
                                    @php $initials = strtoupper(substr($claim->client?->first_name ?? '?', 0, 1).substr($claim->client?->last_name ?? '', 0, 1)); @endphp
                                    <div class="w-8 h-8 flex items-center justify-center rounded-full bg-[#FCE8F5] text-[#E569B6] text-[11px] font-bold shrink-0">{{ $initials }}</div>
                                    <div>
                                        <span class="text-[13px] font-semibold text-[#0F172A]">{{ $claim->client?->first_name }} {{ $claim->client?->last_name }}</span>
                                        <div class="text-[11px] text-[#94a3b8]">{{ $clientId }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3.5">
                                <x-ui.pill :variant="$claim->program_type === 'MICH' ? 'pink' : 'teal'">{{ $claim->payer_name ?: $claim->program_type }}</x-ui.pill>
                                @php $channelUrl = $claim->submissionChannelUrl(); @endphp
                                @if($channelUrl)
                                    <a href="{{ $claim->usesSigmaPortal() ? route('billing-claims-audit.sigma-portal', $claim) : $channelUrl }}"
                                       @if(!$claim->usesSigmaPortal()) target="_blank" rel="noopener" @endif
                                       class="block text-[11px] text-[#E569B6] font-medium hover:underline mt-1">
                                        {{ $claim->submissionChannelLabel() }}
                                    </a>
                                @else
                                    <div class="text-[11px] text-[#94a3b8] mt-1">{{ $claim->submissionChannelLabel() }}</div>
                                @endif
                                @if($claim->channelDisplaySubtext())
                                    <div class="text-[10px] text-[#94a3b8]">{{ $claim->channelDisplaySubtext() }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3.5">
                                <x-ui.pill :variant="$claim->statusBadgeVariant()" size="xs">{{ $claim->statusLabel() }}</x-ui.pill>
                                @if($claim->usesAvaility() && $claim->availity_status)
                                    <div class="text-[10px] text-[#E569B6] mt-1">Availity: {{ $claim->availityStatusLabel() }}</div>
                                @endif
                                @if($claim->usesClaimMd() && $claim->claimmd_status)
                                    <div class="text-[10px] text-[#E569B6] mt-1">Claim.MD: {{ $claim->claimMdStatusLabel() }}</div>
                                @endif
                                @if($claim->authorization_status)
                                    <div class="text-[10px] text-[#94a3b8] mt-1">Auth: {{ ucwords(str_replace('_', ' ', $claim->authorization_status)) }}</div>
                                @endif
                                @if($claim->hasIssueFlags())
                                    <div class="text-[10px] text-[#f59e0b] mt-0.5">{{ implode(', ', array_slice($claim->issueFlagLabels(), 0, 2)) }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 text-[13px] text-[#475569]">{{ $created?->format('M, Y') }}</td>
                            <td class="px-4 py-3.5 text-[13px] font-semibold text-[#0F172A]">{{ $claim->claim_number ? (str_starts_with((string) $claim->claim_number, '#') ? $claim->claim_number : '#'.$claim->claim_number) : '—' }}</td>
                            <td class="px-4 py-3.5">
                                <div class="text-[13px] font-semibold text-[#0F172A]">${{ number_format($claim->total_amount, 2) }}</div>
                                <div class="text-[11px] text-[#94a3b8]">{{ number_format($claim->total_hours, 0) }} hrs · ${{ number_format($claim->hourly_rate, 2) }}/hr</div>
                            </td>
                            <td class="px-4 py-3.5 text-right">
                                <a href="{{ route('billing-claims-audit.show', $claim) }}" class="text-[12px] font-semibold text-[#E569B6] hover:underline">
                                    View Detail
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-16 text-center">
                                <p class="text-[15px] font-semibold text-[#64748b]">No billing claims found</p>
                                <p class="text-[13px] text-[#94a3b8] mt-1">Try adjusting your filters or selecting a different billing period.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($claims->total() > 0)
        <div class="px-4 py-3 border-t border-[#e5e7eb] flex flex-wrap items-center justify-between gap-3 text-[12px] text-[#64748b]">
            <span>Showing {{ $claims->firstItem() }}-{{ $claims->lastItem() }} of {{ $claims->total() }} bills — {{ $period->format('M Y') }}</span>
            {{ $claims->links() }}
        </div>
        @endif
    </div>

    @if($discrepancyCount > 0)
    <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-[#FCE8F5] border border-[#F5C6E4] px-5 py-4">
        <p class="text-[13px] font-semibold text-[#9d174d]">
            View discrepancies — we found that {{ $discrepancyCount }} item{{ $discrepancyCount === 1 ? '' : 's' }} {{ $discrepancyCount === 1 ? 'is' : 'are' }} missing data from the pre-billing verification cycle.
        </p>
        <a href="{{ route('billing-claims-audit.index', $queryParams(['status' => 'on_hold'])) }}"
           class="inline-flex items-center gap-1.5 rounded-full bg-[#E569B6] text-white text-sm font-semibold px-5 py-2.5 hover:bg-[#C94A9A] transition-colors">
            View Discrepancies
            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"/></svg>
        </a>
    </div>
    @endif
</div>
@if(session('billing_import') || session('billing_import_error'))
    <div x-data="{ show:true }" x-show="show" x-init="setTimeout(() => show=false, 12000)" x-cloak
         class="fixed top-4 left-1/2 -translate-x-1/2 z-[1000] max-w-2xl w-[92%] {{ session('billing_import_error') ? 'bg-[#dc2626]' : 'bg-[#0F766E]' }} text-white rounded-full shadow-2xl px-4 py-3 text-[13px] font-medium flex items-start gap-3">
        <svg class="w-5 h-5 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
        <span class="flex-1">{{ session('billing_import') ?? session('billing_import_error') }}</span>
        <button type="button" @click="show=false" class="text-white/80 hover:text-white text-lg leading-none">&times;</button>
    </div>
@endif

@can('runActions', \App\Models\BillingClaimAudit::class)
<div x-data="classicSigmaImport({
        startUrl: @js(route('billing-board.sigma-import.start')),
        progressTpl: @js(route('billing-board.sigma-import.progress', ['run' => '__ID__'])),
        stopTpl: @js(route('billing-board.sigma-import.stop', ['run' => '__ID__'])),
        csrf: @js(csrf_token()),
        reviewUrl: @js(url('/billing-claims-audit?view=pay&pk=review')),
     })"
     @sigma-import.window="open = true"
     x-show="open" x-cloak
     @keydown.escape.window="if (open && (!running || stopping || progress.done)) dismiss()"
     @click.self="if (!running || stopping || progress.done) dismiss()"
     class="fixed inset-0 z-[999] flex items-start justify-center p-4 pt-16 bg-gray-900/50 backdrop-blur-sm">
    <div class="w-full max-w-lg bg-white rounded-2xl shadow-2xl p-6 space-y-4">
        <div class="flex items-center justify-between">
            <h3 class="text-[16px] font-bold text-[#0F172A]">Import Sigma report</h3>
            <button type="button" @click="dismiss()" :disabled="running && !stopping && !progress.done"
                    class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
        </div>
        <template x-if="!running">
            <div class="space-y-4">
                <p class="text-[12.5px] text-[#64748b] leading-relaxed">Upload the Sigma (DHS) Checks/EFT CSV or Excel. Live progress shows while lines are matched. Unmatched lines go to Payments → Couldn't match.</p>
                <div class="rounded-xl border-2 border-dashed border-[#cbd5e1] px-4 py-6 text-center bg-[#f8fafc]">
                    <input type="file" x-ref="file" accept=".csv,.txt,.xlsx,.xls"
                           class="w-full text-[12px] text-[#64748b] file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:bg-[#F8F9FB] file:text-[#E569B6] file:font-semibold">
                    <p class="text-[11px] text-[#94a3b8] mt-2">CSV or Excel · up to 20 MB</p>
                </div>
                <p x-show="error" x-text="error" class="text-[12px] font-semibold text-[#991b1b]"></p>
                <div class="flex justify-end gap-2 pt-1">
                    <button type="button" @click="dismiss()" class="px-4 py-2 rounded-full border border-[#e2e8f0] text-[#475569] text-[13px] font-semibold hover:bg-[#f8fafc]">Cancel</button>
                    <button type="button" @click="start()" :disabled="busy" class="px-4 py-2 rounded-full bg-[#E569B6] text-white text-[13px] font-semibold hover:bg-[#C94A9A]">Import</button>
                </div>
            </div>
        </template>
        <template x-if="running">
            <div class="space-y-3">
                <div class="flex items-start justify-between gap-3">
                    <p class="text-[13px] font-bold text-[#0F172A] m-0"
                       x-text="stopping ? 'Stopping… finishing current chunk' : (progress.progress_message || 'Matching remittance lines…')"></p>
                    <button type="button" x-show="!progress.done && !stopping" @click="stop(false)"
                            class="text-[12px] font-bold px-3 py-1.5 rounded-lg border border-[#fde68a] bg-[#fffbeb] text-[#b45309]">Stop</button>
                    <button type="button" x-show="!progress.done && stopping" @click="stop(true)"
                            class="text-[12px] font-bold px-3 py-1.5 rounded-lg border border-[#fecaca] bg-[#fef2f2] text-[#991b1b]">Force close</button>
                </div>
                <div class="h-2 rounded-full bg-[#e2e8f0] overflow-hidden">
                    <div class="h-full bg-[#E569B6] transition-all" :style="'width:' + (progress.progress_percent || 0) + '%'"></div>
                </div>
                <div class="grid grid-cols-2 gap-2 text-[12px] text-[#64748b]">
                    <div>Processed: <b class="text-[#0F172A]" x-text="(progress.lines_processed || 0) + ' / ' + (progress.lines_total || 0)"></b></div>
                    <div>Posted: <b class="text-[#0F172A]" x-text="progress.posted || 0"></b></div>
                    <div>Skipped: <b class="text-[#0F172A]" x-text="progress.skipped || 0"></b></div>
                    <div>Couldn't match: <b class="text-[#0F172A]" x-text="progress.review || 0"></b></div>
                </div>
                <p x-show="progress.done && progress.status === 'completed'" class="text-[13px] font-semibold text-[#067647] m-0" x-text="progress.progress_message"></p>
                <p x-show="progress.done && progress.status === 'cancelled'" class="text-[13px] font-semibold text-[#b45309] m-0">Import stopped.</p>
                <div class="flex justify-end gap-2" x-show="progress.done">
                    <a x-show="(progress.review || 0) > 0" :href="reviewUrl" class="px-4 py-2 rounded-full border border-[#e2e8f0] text-[13px] font-semibold">Couldn't match</a>
                    <button type="button" @click="finish()" class="px-4 py-2 rounded-full bg-[#E569B6] text-white text-[13px] font-semibold">Done</button>
                </div>
            </div>
        </template>
    </div>
</div>
<script>
function classicSigmaImport(cfg) {
    return {
        open: false, busy: false, running: false, stopping: false, runId: null, pollTimer: null, error: '',
        progress: { progress_percent: 0, done: false },
        startUrl: cfg.startUrl, progressTpl: cfg.progressTpl, stopTpl: cfg.stopTpl, csrf: cfg.csrf, reviewUrl: cfg.reviewUrl,
        url(tpl, id) { return String(tpl || '').replace('__ID__', String(id)); },
        dismiss() {
            if (this.running && !this.stopping && !this.progress.done) return;
            clearInterval(this.pollTimer); this.pollTimer = null;
            this.open = false; this.busy = false; this.running = false; this.stopping = false; this.error = '';
            this.progress = { progress_percent: 0, done: false };
        },
        finish() {
            const review = Number(this.progress.review || 0);
            this.dismiss();
            window.location.href = review > 0 ? this.reviewUrl : window.location.href;
        },
        async start() {
            const file = this.$refs.file && this.$refs.file.files && this.$refs.file.files[0];
            if (!file) { this.error = 'Choose a CSV or Excel file first.'; return; }
            this.busy = true; this.error = '';
            try {
                const body = new FormData();
                body.append('_token', this.csrf);
                body.append('file', file);
                const res = await fetch(this.startUrl, { method: 'POST', body, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const data = await res.json().catch(() => ({}));
                if (!res.ok || data.ok === false) throw new Error(data.message || 'Could not start import.');
                this.running = true; this.stopping = false; this.runId = data.run_id;
                this.progress = Object.assign({ done: false }, data.progress || {});
                this.startPoll(data.run_id);
            } catch (e) { this.error = e.message || 'Import failed to start.'; }
            finally { this.busy = false; }
        },
        startPoll(id) {
            clearInterval(this.pollTimer);
            this.pollTimer = setInterval(() => this.poll(id), this.stopping ? 1000 : 1500);
            this.poll(id);
        },
        async poll(id) {
            try {
                const res = await fetch(this.url(this.progressTpl, id), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const data = await res.json();
                if (!data.ok) return;
                const p = data.progress || {};
                if (p.cancel_requested) this.stopping = true;
                const done = !!(p.done || ['cancelled', 'failed', 'completed'].includes(p.status));
                if (this.stopping && !done) p.progress_message = 'Stopping… finishing current chunk';
                this.progress = Object.assign({}, p, { done });
                if (done) { this.stopping = false; clearInterval(this.pollTimer); this.pollTimer = null; }
            } catch (e) {}
        },
        async stop(force) {
            if (!this.runId || this.progress.done) return;
            if (this.stopping && !force) return;
            this.stopping = true; this.startPoll(this.runId);
            try {
                const body = new FormData();
                body.append('_token', this.csrf);
                if (force) body.append('force', '1');
                const res = await fetch(this.url(this.stopTpl, this.runId), { method: 'POST', body, headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const data = await res.json().catch(() => ({}));
                if (data.progress) {
                    const p = data.progress;
                    const done = !!(p.done || ['cancelled', 'failed', 'completed'].includes(p.status));
                    this.progress = Object.assign({}, p, { done });
                    if (done) { this.stopping = false; clearInterval(this.pollTimer); this.pollTimer = null; }
                }
                if (force) this.dismiss();
            } catch (e) { if (force) this.dismiss(); }
        },
    };
}
</script>
@endcan
@endsection
