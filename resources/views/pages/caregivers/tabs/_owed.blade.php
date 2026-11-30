{{-- Hours owed back (underpaid / rejected bills) — Serenity Cares Sep 2026 --}}
@php
    $voOwed = \App\Models\CaregiverDeduction::where('employee_id', $caregiver->id)
        ->with(['client', 'bill', 'applications.payRecord'])->orderByDesc('id')->get();
    $voH = fn ($v) => rtrim(rtrim(number_format((float) $v, 2), '0'), '.');
    $voOpen = $voOwed->filter(fn ($d) => $d->isActive());
@endphp
@if($voOwed->isNotEmpty())
<div class="vo-card" x-data="{ all: false }">
    <div class="vo-hd">
        <div><h3>Hours owed</h3><p>From underpaid or rejected bills. Payroll deductions come off the next month's hours automatically; anything that doesn't fit carries to the month after.</p></div>
        @if($voOpen->isNotEmpty())<span class="vo-pill a">{{ $voH($voOpen->sum(fn ($d) => $d->method === 'payroll' ? $d->remainingHours() : (float) $d->hours_owed)) }} hrs still owed</span>@endif
    </div>
    <table class="vo-t">
        <thead><tr><th>Bill</th><th>Owed</th><th>Taken from pay</th><th>Status</th><th class="r"></th></tr></thead>
        <tbody>
        @foreach($voOwed as $d)
            <tr @if($loop->index >= 5 && ! $d->isActive()) x-show="all" x-cloak @endif>
                <td><b>{{ $d->sourceLabel() }} · {{ optional($d->client)->first_name }} {{ optional($d->client)->last_name }}</b><span>{{ $d->reason }}</span>@if($d->note)<span>Note: {{ \Illuminate\Support\Str::limit($d->note, 140) }}</span>@endif</td>
                <td class="n">{{ $voH($d->hours_owed) }} hrs @if($d->amount_owed)<span>≈ {{ '$'.number_format((float) $d->amount_owed, 2) }} billed</span>@endif</td>
                <td>
                    @if($d->method === 'payroll')
                        @forelse($d->applications->sortBy('period_key') as $ap)
                            <span class="vo-ln">{{ \Carbon\Carbon::createFromFormat('!Y-m', $ap->period_key)->format('M Y') }}: −{{ $voH($ap->hours) }} hrs <em>{{ $ap->payRecord && $ap->payRecord->isPaid() ? 'paid' : 'pending payroll' }}</em></span>
                        @empty
                            <span class="vo-ln"><em>Starts with {{ $d->start_period ? \Carbon\Carbon::createFromFormat('!Y-m', $d->start_period)->format('M Y') : 'next' }} payroll</em></span>
                        @endforelse
                        @if($d->isActive())<span class="vo-ln"><b>{{ $voH($d->remainingHours()) }} hrs</b> not yet scheduled</span>@endif
                    @else
                        <span class="vo-ln"><em>{{ $d->method === 'repayment' ? 'Repayment, not payroll' : '—' }}</em></span>
                    @endif
                </td>
                <td><span class="vo-pill {{ $d->isActive() ? 'a' : ($d->status === 'written_off' ? 'r' : ($d->status === 'cancelled' ? 'm' : 'g')) }}">{{ $d->statusLabel() }}</span>@if($d->resolved_at)<span class="vo-sub">{{ $d->resolved_at->format('M j, Y') }}</span>@endif</td>
                <td class="r">
                    @if($d->status === 'repayment_requested')
                        <form method="POST" action="{{ route('caregiver-deductions.repaid', $d->id) }}" class="vo-inl">@csrf<button class="vo-btn pri" onclick="return confirm('Confirm the caregiver repaid {{ $voH($d->hours_owed) }} hrs?')">Repayment received</button></form>
                        <form method="POST" action="{{ route('caregiver-deductions.to-payroll', $d->id) }}" class="vo-inl">@csrf<button class="vo-btn">Take from pay</button></form>
                    @endif
                    @if($d->isActive())
                        <form method="POST" action="{{ route('caregiver-deductions.write-off', $d->id) }}" class="vo-inl">@csrf<button class="vo-btn" onclick="return confirm('Write off what is left as a loss?')">Write off</button></form>
                        <form method="POST" action="{{ route('caregiver-deductions.cancel', $d->id) }}" class="vo-inl">@csrf<button class="vo-btn ghost" onclick="return confirm('Cancel this? Hours not yet paid out are given back.')">Cancel</button></form>
                    @endif
                    @if($d->bill)<a class="vo-lk" href="{{ route('billing-claims-audit.show', $d->bill->id) }}">Bill</a>@endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
    @if($voOwed->count() > 5)<button type="button" class="vo-more" @click="all = !all" x-text="all ? 'Show less' : 'Show closed'">Show closed</button>@endif
</div>
@endif
