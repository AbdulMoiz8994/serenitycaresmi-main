{{-- Billing History --}}
<div x-show="activeTab === 'billing'" x-cloak class="space-y-4"
     x-data
     x-init="@if(request('billing')) $nextTick(() => document.getElementById('billing-{{ (int) request('billing') }}')?.scrollIntoView({ block: 'center', behavior: 'smooth' })) @endif">
    @php
        $highlightBillingId = (int) request('billing');
        $paid = $client->billings->where('status', 'Paid')->sum('total_amount') + $client->claimAudits->whereNotNull('paid_at')->sum('paid_amount');
        $outstanding = $client->billings->whereIn('status', ['Pending', 'Sent'])->sum('total_amount') + $client->claimAudits->whereNull('paid_at')->sum('total_amount');
        $billed = $client->billings->sum('total_amount') + $client->claimAudits->sum('total_amount');
    @endphp

    <div class="grid grid-cols-2 md:grid-cols-3 gap-3">
        <x-ui.stat-card label="Total billed" :value="'$'.number_format($billed, 2)" :sub="($client->billings->count() + $client->claimAudits->count()).' invoice(s)'" />
        <x-ui.stat-card label="Collected" :value="'$'.number_format($paid, 2)" :sub="$paid > 0 && $outstanding <= 0 ? 'Paid in full' : ($paid > 0 ? 'Partially collected' : 'Nothing collected yet')" />
        <x-ui.stat-card label="Outstanding" :value="'$'.number_format($outstanding, 2)" sub="Awaiting payment" />
    </div>

    {{-- Period bill — computed live by the program-aware billing engine from
         verified delivered hours × the rates in Settings → Billing Rates. The
         month picker lets you view any recent month's bill. --}}
    @php
        $billingMonthKey = request('billingMonth') ?: now()->format('Y-m');
        try {
            $billingMonthCarbon = \Carbon\Carbon::createFromFormat('!Y-m', $billingMonthKey)->startOfMonth();
        } catch (\Throwable $e) {
            $billingMonthCarbon = now()->startOfMonth();
            $billingMonthKey = now()->format('Y-m');
        }
        if ($billingMonthCarbon->greaterThan(now()->startOfMonth())) {
            $billingMonthCarbon = now()->startOfMonth();
            $billingMonthKey = now()->format('Y-m');
        }
        $bill = app(\App\Services\BillingCalculator::class)->forClient($client, $billingMonthCarbon);
        $isCurrentBillMonth = $billingMonthKey === now()->format('Y-m');

        // If this month already has a LOCKED billing record, its program/payer/amount
        // are authoritative. The live estimate recomputes under the *current* program,
        // which would misstate a month that was billed under a different one — so we
        // surface the locked figure and flag the mismatch.
        $lockedRow = null;
        foreach ($client->billings as $lb) {
            $mk = $lb->period_end ? \Carbon\Carbon::parse($lb->period_end)->format('Y-m')
                : ($lb->period_start ? \Carbon\Carbon::parse($lb->period_start)->format('Y-m') : null);
            if ($mk === $billingMonthKey) {
                $lcs = is_array($lb->coverage_snapshot) ? $lb->coverage_snapshot : [];
                $lockedRow = ['program' => $lcs['program_bucket'] ?? ($lcs['program'] ?? 'DHS'), 'payer' => $lcs['payer'] ?? null, 'amount' => (float) $lb->total_amount, 'ref' => $lb->invoice_number];
                break;
            }
        }
        if (! $lockedRow) {
            foreach ($client->claimAudits as $lc) {
                $mk = $lc->period_end ? \Carbon\Carbon::parse($lc->period_end)->format('Y-m')
                    : ($lc->billing_period ? \Carbon\Carbon::parse($lc->billing_period)->format('Y-m') : null);
                if ($mk === $billingMonthKey) {
                    $lockedRow = ['program' => $lc->program_type ?: 'MICH', 'payer' => $lc->payer_name ?: $lc->health_plan_name, 'amount' => (float) $lc->total_amount, 'ref' => $lc->claim_number ?: $lc->invoice_number];
                    break;
                }
            }
        }
        $lockedDiffProgram = $lockedRow && strcasecmp((string) $lockedRow['program'], (string) ($bill['program'] ?? '')) !== 0;
        $billMonthOptions = [];
        $bc = now()->startOfMonth();
        for ($i = 0; $i < 13; $i++) {
            $billMonthOptions[] = ['key' => $bc->format('Y-m'), 'label' => $bc->format('F Y')];
            $bc->subMonth();
        }
    @endphp

    {{-- Billing month picker --}}
    <x-ui.panel bodyClass="px-5 py-4">
        <div class="flex items-center gap-3 flex-wrap">
            <span class="text-sm font-bold text-[#0f172a] whitespace-nowrap">Billing month</span>
            <div class="relative">
                <select onchange="if (this.value) window.location.href = this.value"
                    class="appearance-none pl-3.5 pr-9 py-2 rounded-[9px] border border-[#e2e8f0] bg-white text-sm font-semibold text-[#0f172a] outline-none focus:border-[#E569B6] cursor-pointer">
                    @foreach($billMonthOptions as $opt)
                        <option value="{{ route('clients.show', ['id' => $client->id, 'tab' => 'billing', 'billingMonth' => $opt['key']]) }}"
                            @if($opt['key'] === $billingMonthKey) selected @endif>
                            {{ $opt['label'] }}@if($opt['key'] === now()->format('Y-m')) (current){{-- --}}@endif
                        </option>
                    @endforeach
                </select>
                <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
            </div>
        </div>
    </x-ui.panel>

    <x-ui.panel>
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-base font-bold text-[#0f172a]">{{ $isCurrentBillMonth ? 'Current period bill (estimate)' : 'Period bill (estimate)' }} — {{ $bill['monthLabel'] }}</h3>
            <x-ui.pill :variant="$bill['basis'] === 'hourly' ? 'indigo' : 'blue'">{{ $bill['program'] }} · {{ $bill['basis'] === 'hourly' ? 'hourly' : '15-min units' }}@if(($bill['mco'] ?? null) && $bill['mco'] !== '—') · {{ $bill['mco'] }}@endif</x-ui.pill>
        </div>

        @if($lockedDiffProgram)
            <div class="rounded-xl border border-[#fde68a] bg-[#fffbeb] px-4 py-3 text-sm text-[#92400e] leading-relaxed mb-3 flex items-start gap-2.5">
                <svg class="w-4 h-4 shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect width="18" height="11" x="3" y="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                <div>
                    <span class="font-bold">This month is locked to {{ $lockedRow['program'] }}@if($lockedRow['payer']) · {{ $lockedRow['payer'] }}@endif</span> — billed
                    <span class="font-bold">${{ number_format($lockedRow['amount'], 2) }}</span>@if($lockedRow['ref']) on {{ $lockedRow['ref'] }}@endif.
                    The estimate below recomputes under the current program ({{ $bill['program'] }}) and is <span class="font-semibold">not</span> what this month was billed — use the locked record in Billing History.
                </div>
            </div>
        @endif

        @if($bill['missingRate'])
            <div class="rounded-xl border border-[#fdecc8] bg-[#fffaf0] px-4 py-3 text-sm text-[#92400e] leading-relaxed mb-3">
                No per-unit rate on file for <span class="font-bold">{{ $bill['mco'] }}</span> — this claim is held until you add it in <span class="font-semibold">Settings → Billing Rates</span>.
            </div>
        @endif

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            @foreach($bill['claims'] as $cl)
                <div class="rounded-xl border border-[#e6eef9] bg-[#fafcff] px-4 py-3">
                    <div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">Est. {{ $bill['program'] === 'DHS' ? 'invoice' : 'claim' }} · {{ $cl['label'] }}</div>
                    <div class="text-xl font-black text-[#0f172a] mt-1">{{ $cl['amount'] === null ? 'Held' : '$'.number_format($cl['amount'], 2) }}</div>
                    <div class="text-xs text-[#94a3b8] mt-1">{{ $cl['hours'] }} hrs{{ $bill['basis'] === 'unit' ? ' · '.$cl['units'].' units' : '' }} · {{ $cl['rateLabel'] }}</div>
                </div>
            @endforeach
                    @if(count($bill['claims']) > 1) {{-- Serenity Cares v3: month total only when it adds up several claims --}}
                    <div class="rounded-xl border border-[#dbe6ff] bg-[#f3f8ff] px-4 py-3">
                <div class="text-xs font-semibold text-[#E569B6] uppercase tracking-wide">Month total</div>
                <div class="text-xl font-black text-[#C94A9A] mt-1">${{ number_format($bill['total'], 2) }}</div>
                <div class="text-xs text-[#E569B6]/70 mt-1">Estimated · {{ $bill['program'] === 'DHS' ? 'not yet invoiced' : 'not yet claimed' }}</div>
                    </div>
                    @endif
        </div>

        <div class="mt-3 flex flex-wrap gap-2">
            @if($bill['program'] === 'DHS')
                <x-ui.btn variant="primary" size="sm" :href="route('clients.home-help-invoice', ['id' => $client->id, 'month' => $billingMonthKey])" target="_blank" rel="noopener">Generate Home Help invoice (MSA-1904)</x-ui.btn>
                <form method="POST" action="{{ route('clients.home-help-invoice.email', ['id' => $client->id]) }}?month={{ $billingMonthKey }}" class="inline">
                    @csrf
                    <x-ui.btn variant="outline" size="sm" type="submit">Prepare invoice email to ASW — draft</x-ui.btn>
                </form>
                @php
                    // Latest invoice email staged for this month → shows its status + a link
                    // to open the drafted email and its MSA-1904 attachment.
                    $invoiceEmail = \App\Models\Communication::where('related_type', \App\Models\Client::class)
                        ->where('related_id', $client->id)
                        ->whereJsonContains('metadata->kind', 'home_help_invoice')
                        ->whereJsonContains('metadata->period', $billingMonthKey)
                        ->latest('id')->first();
                @endphp
                @if($invoiceEmail)
                    @php
                        $emStatus = ucfirst($invoiceEmail->status);
                        $emTone = $invoiceEmail->status === \App\Models\Communication::STATUS_SENT ? ['bg-[#ecfdf3]','text-[#067647]','border-[#d1fadf]'] : ['bg-[#fff8eb]','text-[#b54708]','border-[#fdecc8]'];
                    @endphp
                    <a href="{{ route('clients.show', ['id' => $client->id, 'tab' => 'communications']) }}"
                        class="inline-flex items-center gap-2 rounded-lg border {{ $emTone[2] }} {{ $emTone[0] }} px-3 py-1.5 text-xs font-bold {{ $emTone[1] }} hover:opacity-90"
                        title="Open the drafted email to the ASW and its attachment">
                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 5L2 7"/></svg>
                        Invoice email to {{ $invoiceEmail->recipient_name ?: 'ASW' }}: {{ $emStatus === 'Draft' ? 'Draft — not sent' : $emStatus }} · view
                    </a>
                @endif
            @else
                <x-ui.btn variant="primary" size="sm" :href="route('clients.mich-claim', ['id' => $client->id, 'month' => $billingMonthKey])" target="_blank" rel="noopener">Generate MICH claim (CMS-1500)</x-ui.btn>
                <x-ui.btn variant="outline" size="sm" :href="route('clients.mich-claim.837p', ['id' => $client->id, 'month' => $billingMonthKey])">Download 837P file</x-ui.btn>
                <form method="POST" action="{{ route('clients.mich-claim.prepare', ['id' => $client->id]) }}?month={{ $billingMonthKey }}" class="inline">
                    @csrf
                    <x-ui.btn variant="outline" size="sm" type="submit">Prepare claim — draft</x-ui.btn>
                </form>
                @php $claimMdReady = app(\App\Services\Billing\ClaimMdClient::class)->isConfigured(); @endphp
                <form method="POST" action="{{ route('clients.mich-claim.submit', ['id' => $client->id]) }}?month={{ $billingMonthKey }}" class="inline">
                    @csrf
                    <x-ui.btn variant="primary" size="sm" type="submit">{{ $claimMdReady ? 'Submit via Claim.MD' : 'Submit via Claim.MD — connect first' }}</x-ui.btn>
                </form>
            @endif
        </div>
    </x-ui.panel>

    @php
        $billingsSorted = $client->billings->sortByDesc('created_at')->values();
        $flaggedCount = $billingsSorted->where('flagged', true)->count();
        $eobTone = fn ($s) => match ($s) {
            'Paid in full' => 'green',
            'Short-paid' => 'amber',
            'Overpaid' => 'blue',
            'Denied' => 'red',
            default => 'gray',
        };

        // Unified billing history across BOTH programs. DHS invoices live in the
        // Billing table; MICH claims (837P) in BillingClaimAudit. Each row is
        // labeled with the program/payer it was LOCKED under, so prior months stay
        // recorded and correctly attributed even after a program change.
        $monthOf = fn ($start, $end) => $end ? \Carbon\Carbon::parse($end)->format('Y-m')
            : ($start ? \Carbon\Carbon::parse($start)->format('Y-m') : '');
        $prettyStatus = fn ($s) => $s ? \Illuminate\Support\Str::of($s)->replace('_', ' ')->title() : '—';

        $historyRows = collect();
        foreach ($billingsSorted as $b) {
            $cs = is_array($b->coverage_snapshot) ? $b->coverage_snapshot : null;
            $historyRows->push([
                'source' => 'dhs', 'model' => $b, 'sort' => $b->created_at,
                'month' => $monthOf($b->period_start, $b->period_end),
                'program' => $cs['program_bucket'] ?? ($cs['program'] ?? 'DHS'),
                'payer' => $cs['payer'] ?? null,
                'flagged' => (bool) $b->flagged,
            ]);
        }
        foreach ($client->claimAudits->sortByDesc('created_at') as $c) {
            $historyRows->push([
                'source' => 'mich', 'model' => $c, 'sort' => $c->created_at,
                'month' => $monthOf($c->period_start, $c->period_end ?: $c->billing_period),
                'program' => $c->program_type ?: 'MICH',
                'payer' => $c->payer_name ?: $c->health_plan_name,
                'flagged' => in_array($c->payment_status, [\App\Models\BillingClaimAudit::PAYMENT_DENIED, \App\Models\BillingClaimAudit::PAYMENT_UNDERPAID], true),
            ]);
        }
        $historyRows = $historyRows->sortByDesc('sort')->values();
        $billingMonths = $historyRows->pluck('month')->filter()->unique()->sortDesc()->values();
        $flaggedCount = $historyRows->where('flagged', true)->count();
    @endphp

    @if($flaggedCount > 0)
        <div class="rounded-2xl border border-[#fecdca] bg-[#fef3f2] px-5 py-3.5 flex items-center gap-3">
            <span class="w-9 h-9 rounded-xl bg-[#d92d20] text-white flex items-center justify-center shrink-0">
                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
            </span>
            <div>
                <div class="text-sm font-bold text-[#b42318]">{{ $flaggedCount }} claim{{ $flaggedCount === 1 ? '' : 's' }} flagged — short-paid, overpaid, or denied</div>
            </div>
        </div>
    @endif

    <x-ui.panel bodyClass="p-0">
      <div x-data="{ monthFilter: '', eobOpen: false, eob: {} }">
        <div class="flex items-center justify-between px-5 pt-5 pb-3 gap-3 flex-wrap">
            <h3 class="text-base font-bold text-[#0f172a]">Billing History</h3>
            <div class="flex items-center gap-2">
                <div class="relative">
                    <select x-model="monthFilter" class="appearance-none pl-3 pr-8 py-1.5 rounded-[9px] border border-[#e2e8f0] bg-white text-xs font-semibold text-[#0f172a] outline-none focus:border-[#E569B6] cursor-pointer">
                        <option value="">All months</option>
                        @foreach($billingMonths as $m)
                            <option value="{{ $m }}">{{ \Carbon\Carbon::parse($m.'-01')->format('F Y') }}</option>
                        @endforeach
                    </select>
                    <svg class="w-3.5 h-3.5 text-[#94a3b8] absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                </div>
                <x-ui.btn variant="outline" size="sm" :href="route('billing-claims-audit.index')">Open billing</x-ui.btn>
            </div>
        </div>
        <div class="w-full overflow-x-auto no-scrollbar">
            <table class="w-full min-w-[900px] border-collapse">
                <thead>
                    <tr class="border-y border-[#eef2f9] bg-[#fafcff]">
                        @foreach(['Invoice #','Period','Billed','Paid','Status','EOB / outcome',''] as $col)
                            <th class="px-5 py-2.5 text-left text-xs font-bold text-[#94a3b8] uppercase tracking-wider whitespace-nowrap">{{ $col }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#f1f5f9]">
                    @forelse($historyRows as $row)
                        @php $rowMonth = $row['month']; @endphp
                        @if($row['source'] === 'dhs')
                        @php $bill = $row['model']; @endphp
                        <tr id="billing-{{ $bill->id }}"
                            x-show="!monthFilter || monthFilter === '{{ $rowMonth }}'"
                            @class([
                                'hover:bg-[#f7faff] transition-colors',
                                'bg-[#fef3f2]' => $bill->flagged,
                                'bg-[#F8F9FB] ring-1 ring-inset ring-[#E569B6]/25' => $highlightBillingId === $bill->id,
                            ])>
                            <td class="px-5 py-3 text-sm font-bold text-[#0f172a] whitespace-nowrap">{{ $bill->invoice_number ?? '—' }}</td>
                            <td class="px-5 py-3 text-sm text-[#64748b] whitespace-nowrap">{{ $bill->period_start ? \Carbon\Carbon::parse($bill->period_start)->format('M j') : '—' }} – {{ $bill->period_end ? \Carbon\Carbon::parse($bill->period_end)->format('M j, Y') : '—' }}
                                @php $cs = is_array($bill->coverage_snapshot) ? $bill->coverage_snapshot : null; @endphp
                                @if($cs && (($cs['payer'] ?? null) || ($cs['program'] ?? null)))
                                    <div class="text-[11px] text-[#94a3b8] mt-0.5" title="Locked to what this month was billed under">
                                        Billed under: <span class="font-semibold text-[#64748b]">{{ $cs['payer'] ?? $cs['program'] }}</span>@if(!empty($cs['program']) && ($cs['payer'] ?? null)) · {{ $cs['program'] }}@endif
                                    </div>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-sm font-bold text-[#0f172a] whitespace-nowrap">
                                ${{ number_format($bill->total_amount, 2) }}
                                @if($bill->hours !== null)
                                    <div class="text-[11px] font-medium text-[#94a3b8] mt-0.5">{{ rtrim(rtrim(number_format($bill->hours, 2), '0'), '.') }} hrs</div>
                                @endif
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <div class="text-sm {{ $bill->paid_amount !== null ? 'font-semibold text-[#0f172a]' : 'text-[#94a3b8]' }}">{{ $bill->paid_amount !== null ? '$'.number_format($bill->paid_amount, 2) : '—' }}</div>
                                @if($bill->paid_at)
                                    <div class="text-[11px] text-[#94a3b8] mt-0.5">Paid {{ \Carbon\Carbon::parse($bill->paid_at)->format('M j, Y') }}</div>
                                @endif
                                @if($bill->eft_reference)
                                    <div class="text-[11px] text-[#64748b] mt-0.5 font-medium">EFT {{ ltrim(preg_replace('/^\s*EFT\s*/i', '', $bill->eft_reference)) }}</div>
                                @endif
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <form method="POST" action="{{ route('clients.billing.status', ['id' => $client->id, 'billing' => $bill->id]) }}">
                                    @csrf
                                    <div class="relative inline-block">
                                        <select name="status" onchange="this.form.submit()"
                                            class="appearance-none pl-2.5 pr-7 py-1 rounded-full border text-xs font-bold cursor-pointer outline-none
                                            {{ $bill->status === 'Paid' ? 'bg-[#ecfdf3] text-[#067647] border-[#d1fadf]' : ($bill->status === 'Denied' ? 'bg-[#fef3f2] text-[#b42318] border-[#fecdca]' : 'bg-[#fff8eb] text-[#b54708] border-[#fdecc8]') }}">
                                            @foreach(['Pending','Sent','Paid','Denied'] as $s)
                                                <option value="{{ $s }}" @selected($bill->status === $s)>{{ $s }}</option>
                                            @endforeach
                                        </select>
                                        <svg class="w-3 h-3 absolute right-2 top-1/2 -translate-y-1/2 pointer-events-none opacity-60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
                                    </div>
                                </form>
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    @if($bill->eob_status)
                                        <x-ui.pill :variant="$eobTone($bill->eob_status)">{{ $bill->eob_status }}</x-ui.pill>
                                        @if($bill->flagged)
                                            <span class="inline-flex items-center gap-1 text-[11px] font-bold text-[#b42318]" title="{{ $bill->flag_reason }}">
                                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z"/><line x1="4" y1="22" x2="4" y2="15"/></svg>
                                                Flag
                                            </span>
                                        @endif
                                        @if($bill->eob_path && is_numeric($bill->eob_path))
                                            <a href="{{ route('documents.download', $bill->eob_path) }}" target="_blank" class="text-[11px] font-semibold text-[#E569B6] hover:text-[#C94A9A]">View EOB</a>
                                        @endif
                                    @else
                                        <span class="text-xs text-[#94a3b8]">Awaiting EOB</span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap text-right">
                                <div class="inline-flex items-center gap-2">
                                    @if($bill->invoice_document_id)
                                        <a href="{{ route('documents.download', $bill->invoice_document_id) }}" target="_blank" rel="noopener"
                                            class="inline-flex items-center gap-1 text-xs font-bold text-[#E569B6] border border-[#dbe6ff] bg-[#f3f8ff] rounded-lg px-2.5 py-1.5 hover:bg-[#e7f0ff] transition" title="Open the generated MSA-1904 invoice PDF">
                                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                                            View invoice
                                        </a>
                                    @endif
                                    <form method="POST" action="{{ route('clients.billing.request-status', ['id' => $client->id, 'billing' => $bill->id]) }}" class="inline">
                                        @csrf
                                        <button type="submit"
                                            class="text-xs font-bold text-[#475569] border border-[#e2e8f0] bg-white rounded-lg px-2.5 py-1.5 hover:bg-[#f8fafc] transition" title="Stage an email to the ASW asking for a status update on this invoice">Request status</button>
                                    </form>
                                    <button type="button"
                                        @click="eob = { url: '{{ route('clients.billing.eob', ['id' => $client->id, 'billing' => $bill->id]) }}', inv: '{{ $bill->invoice_number ?? 'claim' }}', billed: '{{ number_format($bill->total_amount, 2) }}', status: '{{ $bill->eob_status ?: 'Paid in full' }}', eft: '{{ $bill->eft_reference }}' }; eobOpen = true"
                                        class="text-xs font-bold text-[#E569B6] border border-[#dbe6ff] bg-[#f3f8ff] rounded-lg px-2.5 py-1.5 hover:bg-[#e7f0ff] transition">Record EOB</button>
                                </div>
                            </td>
                        </tr>
                        @else
                        {{-- MICH claim (837P) — lives in Billing & Claims Audit; shown here
                             read-only so prior MICH months stay recorded and attributed. --}}
                        @php $c = $row['model']; @endphp
                        <tr x-show="!monthFilter || monthFilter === '{{ $rowMonth }}'"
                            @class(['hover:bg-[#f7faff] transition-colors', 'bg-[#fef3f2]' => $row['flagged']])>
                            <td class="px-5 py-3 text-sm font-bold text-[#0f172a] whitespace-nowrap">{{ $c->claim_number ?: ($c->invoice_number ?: '—') }}</td>
                            <td class="px-5 py-3 text-sm text-[#64748b] whitespace-nowrap">
                                {{ $c->period_start ? \Carbon\Carbon::parse($c->period_start)->format('M j') : '—' }} – {{ $c->period_end ? \Carbon\Carbon::parse($c->period_end)->format('M j, Y') : '—' }}
                                <div class="text-[11px] text-[#94a3b8] mt-0.5" title="Locked to what this month was billed under">
                                    Billed under: <span class="font-semibold text-[#64748b]">{{ $row['payer'] ?: 'MICH' }}</span> · {{ $row['program'] }}
                                </div>
                            </td>
                            <td class="px-5 py-3 text-sm font-bold text-[#0f172a] whitespace-nowrap">${{ number_format((float) $c->total_amount, 2) }}</td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <div class="text-sm {{ $c->paid_amount !== null ? 'font-semibold text-[#0f172a]' : 'text-[#94a3b8]' }}">{{ $c->paid_amount !== null ? '$'.number_format((float) $c->paid_amount, 2) : '—' }}</div>
                                @if($c->paid_at)<div class="text-[11px] text-[#94a3b8] mt-0.5">Paid {{ \Carbon\Carbon::parse($c->paid_at)->format('M j, Y') }}</div>@endif
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold bg-[#eef2ff] text-[#4338ca] border border-[#e0e7ff]">{{ $prettyStatus($c->billing_status ?: $c->claim_status) }}</span>
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap">
                                @if($c->payment_status)
                                    <span class="text-xs font-semibold text-[#64748b]">{{ $prettyStatus($c->payment_status) }}</span>
                                @else
                                    <span class="text-xs text-[#94a3b8]">Awaiting EOB</span>
                                @endif
                            </td>
                            <td class="px-5 py-3 whitespace-nowrap text-right">
                                <a href="{{ route('billing-claims-audit.show', $c->id) }}"
                                    class="inline-flex items-center gap-1 text-xs font-bold text-[#E569B6] border border-[#dbe6ff] bg-[#f3f8ff] rounded-lg px-2.5 py-1.5 hover:bg-[#e7f0ff] transition">View claim →</a>
                            </td>
                        </tr>
                        @endif
                    @empty
                        <tr><td colspan="7" class="px-5 py-12 text-center text-sm text-[#94a3b8] italic">No billing records yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Record EOB modal (shared, populated per row) --}}
        <template x-teleport="body">
            <div x-show="eobOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4" @keydown.escape.window="eobOpen = false">
                <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="eobOpen = false"></div>
                <div class="relative w-full max-w-md bg-white rounded-[20px] shadow-2xl overflow-hidden" @click.stop>
                    <form method="POST" :action="eob.url" enctype="multipart/form-data">
                        @csrf
                        <div class="px-7 py-5 border-b border-[#eef2f9] flex justify-between items-center">
                            <h3 class="text-base font-bold text-[#0f172a]">Record EOB — <span x-text="eob.inv"></span></h3>
                            <button type="button" @click="eobOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                        </div>
                        <div class="p-7 space-y-4">
                            <div>
                                <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Outcome</label>
                                <select name="eob_status" x-model="eob.status" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                                    <option>Paid in full</option>
                                    <option>Short-paid</option>
                                    <option>Overpaid</option>
                                    <option>Denied</option>
                                </select>
                            </div>
                            <div class="grid grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Amount paid</label>
                                    <input type="number" step="0.01" min="0" name="paid_amount" placeholder="0.00" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Paid on</label>
                                    <input type="date" name="paid_at" value="{{ now()->toDateString() }}" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">EFT reference <span class="normal-case text-[#cbd5e1]">(DHS — from the Sigma remittance)</span></label>
                                <input type="text" name="eft_reference" x-model="eob.eft" placeholder="e.g. 0084213" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                            </div>
                            <div x-show="eob.status !== 'Paid in full'" x-cloak>
                                <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Reason to flag <span class="normal-case text-[#cbd5e1]">(e.g. denied — coverage)</span></label>
                                <input type="text" name="flag_reason" placeholder="e.g. Denied — no active coverage; resubmit after eligibility fix" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                            </div>
                            <div>
                                <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Attach EOB <span class="normal-case text-[#cbd5e1]">(PDF/image — the AI reads it)</span></label>
                                <input type="file" name="eob" accept=".pdf,.jpg,.jpeg,.png" class="block w-full text-xs text-[#475569] file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-[#eff4ff] file:text-[#E569B6] hover:file:bg-[#dbe6ff] cursor-pointer">
                            </div>
                        </div>
                        <div class="px-7 py-4 border-t border-[#eef2f9] flex justify-end gap-2.5">
                            <x-ui.btn variant="outline" type="button" x-on:click="eobOpen = false">Cancel</x-ui.btn>
                            <button type="submit" class="inline-flex items-center justify-center font-semibold rounded-[9px] text-sm px-4 py-2 bg-[#E569B6] text-white hover:bg-[#C94A9A] transition">Save EOB</button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
      </div>
    </x-ui.panel>
</div>
