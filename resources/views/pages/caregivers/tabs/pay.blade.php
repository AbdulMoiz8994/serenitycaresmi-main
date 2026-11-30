@php
    use App\Models\PayRecord;

    $c = $caregiver;
    // Newest pay period first (period_key is Y-m), then newest record.
$pays = $c->payRecords->sortByDesc(fn ($p) => ($p->period_key ?: optional($p->paid_date)->format('Y-m') ?: '0000-00').'|'.str_pad((string) $p->id, 10, '0', STR_PAD_LEFT))->values();
    $paid = $pays->where('status', 'Paid');
    $ytd = $paid->sum('gross');
    $lastPaid = $paid->sortByDesc('paid_date')->first();

    $rate = (float) ($c->hourly_wage ?? 0);
    $cc = collect($caregiverCompliance ?? []);
    $periodLabel = now()->format('F Y');
    $periodKey = now()->format('Y-m');
    $periodRecords = $pays->where('period_key', $periodKey)->keyBy('client_id');

    // Per-client payable this period: capped at the client's authorized hours.
    $rows = $cc->map(function ($row) use ($rate, $periodRecords) {
        $client = $row['client']; $cd = $row['data'];
        $authorized = $cd['authorizedHours'] ?? null;
        $delivered = $cd['deliveredHours'] ?? 0;
        $ready = (bool) ($cd['payrollReady'] ?? false);
        $payable = $authorized !== null ? (float) $authorized : null;
        $gross = $payable !== null ? round($payable * $rate, 2) : null;
        $rec = $periodRecords->get($client->id);
        return compact('client', 'cd', 'authorized', 'delivered', 'ready', 'payable', 'gross', 'rec');
    });
    $totalGross = $rows->sum(fn ($r) => $r['gross'] ?? 0);
    $queuedCount = $rows->filter(fn ($r) => $r['rec'] && in_array($r['rec']->status, [PayRecord::STATUS_READY, PayRecord::STATUS_IN_GRACE, PayRecord::STATUS_PAID], true))->count();

    $pillTone = [
        'green' => 'bg-[#ecfdf3] text-[#067647] border-[#d1fadf]',
        'amber' => 'bg-[#fff8eb] text-[#b54708] border-[#fdecc8]',
        'red'   => 'bg-[#fef3f2] text-[#b42318] border-[#fecdca]',
        'gray'  => 'bg-[#f1f5f9] text-[#475569] border-[#e2e8f0]',
        'blue'  => 'bg-[#eff4ff] text-[#E569B6] border-[#dbe6ff]',
    ];
    $fmtH = fn ($h) => $h === null ? '—' : rtrim(rtrim(number_format((float) $h, 1), '0'), '.');
    // CHAMPS association is what legally lets this caregiver collect hours — payroll
    // Accept is blocked until it's on file (mirrors the header alert + acceptPay guard).
    $champsOk = (bool) $c->is_champs_associated;
@endphp

{{-- KPI row --}}
<div class="grid grid-cols-1 sm:grid-cols-4 gap-4 mb-5">
    <div class="bg-white rounded-[18px] border border-[#e2e8f0] p-5"><p class="text-[11px] font-bold text-[#94a3b8]">Hourly wage</p><p class="text-[26px] font-black text-[#1e293b] mt-1.5">${{ number_format($rate, 2) }}</p><p class="text-[11px] text-[#94a3b8] mt-1">{{ ($c->pay_type ?? $c->classification) ? ($c->pay_type ?? $c->classification).' · ' : '' }}per hour</p></div>
    <div class="bg-white rounded-[18px] border border-[#e2e8f0] p-5"><p class="text-[11px] font-bold text-[#94a3b8]">Gross paid YTD</p><p class="text-[26px] font-black text-green-600 mt-1.5">${{ number_format($ytd, 0) }}</p><p class="text-[11px] text-[#94a3b8] mt-1">{{ $paid->count() }} cycles</p></div>
    <div class="bg-white rounded-[18px] border border-[#e2e8f0] p-5"><p class="text-[11px] font-bold text-[#94a3b8]">Last pay</p><p class="text-[26px] font-black text-[#1e293b] mt-1.5">${{ $lastPaid ? number_format($lastPaid->gross, 0) : '—' }}</p><p class="text-[11px] text-[#94a3b8] mt-1">{{ $lastPaid ? $lastPaid->period.' · paid '.$lastPaid->paid_date?->format('M j') : '—' }}</p></div>
    <div class="bg-white rounded-[18px] border border-[#e2e8f0] p-5"><p class="text-[11px] font-bold text-[#94a3b8]">This period payable</p><p class="text-[26px] font-black text-[#1e293b] mt-1.5">${{ number_format($totalGross, 0) }}</p><p class="text-[11px] text-[#94a3b8] mt-1">{{ $periodLabel }} · {{ $queuedCount }}/{{ $rows->count() }} queued</p></div>
</div>

{{-- Current period — payable & accept --}}
<div class="bg-white rounded-[20px] border border-[#e2e8f0] p-6 mb-5">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
        <h3 class="text-[15px] font-bold text-[#1e293b]">Payroll — {{ $periodLabel }}</h3>
        <span class="text-[12px] font-bold text-[#0f172a]">Total payable: ${{ number_format($totalGross, 2) }}</span>
    </div>
    <p class="text-[12px] text-[#849790] mb-4 leading-relaxed">Hours are capped at each client’s authorization. Accept unlocks once that client’s compliance is cleared; accepted rows queue as Ready for AccountantsWorld.</p>

    @unless($champsOk)
        <div class="rounded-xl border border-[#fecdca] bg-[#fef3f2] px-4 py-2.5 mb-4 flex items-start gap-2">
            <svg class="w-4 h-4 text-[#b42318] mt-0.5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 9v4"/><path d="M12 17h.01"/><circle cx="12" cy="12" r="9"/></svg>
            <p class="text-[11px] font-semibold text-[#b42318] leading-relaxed">Not CHAMPS-associated — hours cannot be collected, so payroll can't be accepted yet. Add the CHAMPS association date on the <b>Personal &amp; Employment</b> tab to unlock Accept.</p>
        </div>
    @endunless

    @if($rows->isEmpty())
        <div class="rounded-xl border border-dashed border-[#e2e8f0] bg-[#fafcff] px-4 py-6 text-center">
            <p class="text-[12px] text-[#94a3b8]">No clients assigned — nothing to pay this period. Assign this caregiver to a client first.</p>
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="w-full text-[12px]">
                <thead><tr class="text-[10px] font-black text-[#94a3b8] uppercase border-b border-[#f1f5f9]">
                    <th class="py-2 text-left">Client</th>
                    <th class="py-2 text-left">Authorized</th>
                    <th class="py-2 text-left">Delivered (EVV)</th>
                    <th class="py-2 text-left">Payable</th>
                    <th class="py-2 text-left">Gross</th>
                    <th class="py-2 text-left">Compliance</th>
                    <th class="py-2 text-right">Action</th>
                </tr></thead>
                <tbody class="divide-y divide-[#f1f5f9]">
                    @foreach($rows as $r)
                        @php
                            $rec = $r['rec']; $cd = $r['cd'];
                            $over = $r['authorized'] !== null && $r['delivered'] > $r['authorized'] + 0.01;
                            $under = $r['authorized'] !== null && $r['delivered'] < $r['authorized'] - 0.01;
                            $isQueued = $rec && in_array($rec->status, [PayRecord::STATUS_READY, PayRecord::STATUS_IN_GRACE], true);
                            $isPaid = $rec && $rec->status === PayRecord::STATUS_PAID;
                        @endphp
                        <tr>
                            <td class="py-3 font-bold text-[#1e293b]">{{ $r['client']->first_name }} {{ $r['client']->last_name }}</td>
                            <td class="py-3 text-[#475569]">{{ $fmtH($r['authorized']) }} hrs</td>
                            <td class="py-3 text-[#475569]">
                                {{ $fmtH($r['delivered']) }} hrs
                                @if($over)<span class="ml-1 text-[10px] font-bold text-[#b54708]">over → capped</span>
                                @elseif($under)<span class="ml-1 text-[10px] font-bold text-[#94a3b8]">under</span>@endif
                            </td>
                            <td class="py-3 font-bold text-[#0f172a]">{{ $fmtH($r['payable']) }} hrs</td>
                            <td class="py-3 font-bold text-[#0f172a]">{{ $r['gross'] !== null ? '$'.number_format($r['gross'], 2) : '—' }}</td>
                            <td class="py-3">
                                <span class="inline-flex px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $pillTone[$cd['statusTone'] ?? 'gray'] ?? $pillTone['gray'] }}">{{ $cd['status'] }}</span>
                            </td>
                            <td class="py-3 text-right">
                                @if($isPaid)
                                    <span class="text-[11px] font-bold text-[#067647]">Paid</span>
                                @elseif($isQueued)
                                    <span class="inline-flex items-center gap-1 text-[11px] font-bold text-[#E569B6]"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="20 6 9 17 4 12"/></svg>Queued ({{ $rec->status }})</span>
                                @elseif($r['ready'] && $r['payable'] !== null && $r['payable'] > 0 && $champsOk)
                                    <form method="POST" action="{{ route('caregivers.pay.accept', $c->id) }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="client_id" value="{{ $r['client']->id }}">
                                        <button type="submit" class="px-3 py-1.5 rounded-full bg-[#E569B6] text-white text-[11px] font-bold hover:bg-[#C94A9A]">Accept &amp; queue</button>
                                    </form>
                                @elseif($r['ready'] && $r['payable'] !== null && $r['payable'] > 0 && ! $champsOk)
                                    <span class="text-[11px] font-bold text-[#b42318]" title="Caregiver is not CHAMPS-associated — cannot collect hours">CHAMPS not associated</span>
                                @else
                                    <a href="{{ route('caregivers.show', ['id' => $c->id, 'tab' => 'compliance']) }}" class="text-[11px] font-bold text-[#b54708] hover:underline">Complete compliance ›</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

@include('pages.caregivers.tabs._owed')

{{-- Pay history — newest first --}}
<div class="bg-white rounded-[20px] border border-[#e2e8f0] p-6 mb-5" x-data="{ more: false }">
    <div class="flex items-center justify-between mb-4">
        <h3 class="text-[15px] font-bold text-[#1e293b]">Pay History</h3>
        <span class="text-[12px] text-[#849790]">Newest first · kept 7 years</span>
    </div>
    <table class="w-full text-[12px]">
        <thead><tr class="text-[10px] font-black text-[#94a3b8] uppercase border-b border-[#f1f5f9]">
            <th class="py-2 text-left">Pay Period</th><th class="py-2 text-left">Client</th><th class="py-2 text-left">Hours</th><th class="py-2 text-left">Rate</th><th class="py-2 text-left">Gross</th><th class="py-2 text-left">Status</th><th class="py-2 text-left">Paid</th><th class="py-2 text-right">Stub</th>
        </tr></thead>
        <tbody class="divide-y divide-[#f1f5f9]">
            @forelse($pays as $p)
<tr @if($loop->index >= 6) x-show="more" x-cloak @endif>
                <td class="py-2.5 font-bold text-[#1e293b]">{{ $p->period }}</td>
                <td class="py-2.5 text-[#475569]">@if($p->client){{ $p->client->first_name }} {{ $p->client->last_name }}@else<span class="text-[#849790]">—</span>@endif</td>
                <td class="py-2.5 text-[#475569]">{{ $p->hours ? rtrim(rtrim(number_format((float)$p->hours,1),'0'),'.') : '—' }}@if((float) $p->deducted_hours > 0)<span class="block text-[10px] font-bold text-[#b54708]" title="Hours owed back from an underpaid or rejected bill">−{{ rtrim(rtrim(number_format((float) $p->deducted_hours, 2), '0'), '.') }} owed</span>@endif</td>
                <td class="py-2.5 text-[#475569]">${{ number_format((float)$p->rate, 2) }}</td>
                <td class="py-2.5 font-bold text-[#1e293b]">{{ $p->gross ? '$'.number_format($p->gross, 2) : '—' }}</td>
                <td class="py-2.5"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $p->status === 'Paid' ? 'bg-green-50 text-green-600' : ($p->status === 'Ready' || $p->status === 'In grace' ? 'bg-[#eff4ff] text-[#E569B6]' : 'bg-gray-100 text-gray-500') }}">{{ $p->status }}</span></td>
                <td class="py-2.5 text-[#475569]">{{ $p->paid_date?->format('M j') ?? '—' }}</td>
                <td class="py-2.5 text-right">
                    @if($p->id)<a href="{{ route('payroll.show', $p) }}" class="text-[#E569B6] font-bold hover:underline">View</a>@else Pending @endif
                </td>
            </tr>
            @empty
            <tr><td colspan="8" class="py-6 text-center text-[#94a3b8]">No pay records yet. Accept a cleared period above to queue the first one.</td></tr>
            @endforelse
        </tbody>
</table>
@if($pays->count() > 6)
<div class="vcg-bgd-f" style="border-top:1px solid #E3EAE6;margin-top:6px"><span class="vcg-muted">{{ $pays->count() - 6 }} older {{ \Illuminate\Support\Str::plural('period', $pays->count() - 6) }}</span><span style="flex:1"></span><button type="button" class="vx-rq-lk" @click="more = !more" x-text="more ? 'Show less' : 'Show all'">Show all</button></div>
@endif
</div>

{{-- Past pay stubs — uploaded by hand (e.g. AccountantsWorld stubs from before Serenity Cares). Filed to Pay & Payroll; no pay records are created. --}}
@php $pastStubs = $c->documents->whereNull('archived_at')->filter(fn ($d) => $d->type === 'Pay stub')->sortByDesc('created_at')->values(); @endphp
<div class="bg-white rounded-[20px] border border-[#e2e8f0] p-6 mb-5" x-data="{ up: {{ $errors->has('stubs') || $errors->has('stubs.*') || $errors->has('pay_date') ? 'true' : 'false' }} }">
    <div class="flex items-center justify-between gap-3 mb-3 flex-wrap">
        <div>
            <h3 class="text-[15px] font-bold text-[#1e293b]">Past pay stubs</h3>
            <p class="text-[12px] text-[#849790] mt-0.5">Stubs from before Serenity Cares (AccountantsWorld / Payroll Relief). Filed to the Pay &amp; Payroll folder.</p>
        </div>
        <button type="button" class="px-3 py-2 rounded-[10px] text-[12.5px] font-bold text-white bg-[#E569B6] hover:bg-[#C94A9A]" @click="up = !up" x-text="up ? 'Cancel' : 'Upload stubs'">Upload stubs</button>
    </div>
    <form x-show="up" x-cloak method="POST" action="{{ route('caregivers.pay-stubs.store', $c->id) }}" enctype="multipart/form-data" class="rounded-[14px] border border-[#e2e8f0] bg-[#F5F8F6] p-4 mb-4 grid grid-cols-1 md:grid-cols-4 gap-3">
        @csrf
        <label class="flex flex-col gap-1 text-[12px] font-semibold text-[#54655F]">Pay date<input type="date" name="pay_date" required max="{{ now()->toDateString() }}" value="{{ old('pay_date') }}" class="px-3 py-2 rounded-[9px] border border-[#D3DED8] bg-white text-[13px]"></label>
        <label class="flex flex-col gap-1 text-[12px] font-semibold text-[#54655F]">Pay period <span class="font-normal text-[#849790]">optional</span><input type="text" name="period" maxlength="60" placeholder="e.g. Mar 1–31, 2026" value="{{ old('period') }}" class="px-3 py-2 rounded-[9px] border border-[#D3DED8] bg-white text-[13px]"></label>
        <label class="flex flex-col gap-1 text-[12px] font-semibold text-[#54655F]">Gross <span class="font-normal text-[#849790]">optional</span><input type="number" step="0.01" min="0" name="gross" value="{{ old('gross') }}" class="px-3 py-2 rounded-[9px] border border-[#D3DED8] bg-white text-[13px]"></label>
        <label class="flex flex-col gap-1 text-[12px] font-semibold text-[#54655F]">Net <span class="font-normal text-[#849790]">optional</span><input type="number" step="0.01" min="0" name="net" value="{{ old('net') }}" class="px-3 py-2 rounded-[9px] border border-[#D3DED8] bg-white text-[13px]"></label>
        <label class="md:col-span-3 flex flex-col gap-1 text-[12px] font-semibold text-[#54655F]">Stub files (PDF or photo, up to 12)<input type="file" name="stubs[]" multiple required accept=".pdf,.jpg,.jpeg,.png" class="text-[12.5px]"></label>
        <div class="flex items-end"><button type="submit" class="w-full px-3 py-2 rounded-[10px] text-[12.5px] font-bold text-white bg-[#E569B6] hover:bg-[#C94A9A]">Upload</button></div>
        @if($errors->has('stubs') || $errors->has('stubs.*') || $errors->has('pay_date'))
            <p class="md:col-span-4 text-[12px] font-semibold text-[#BC443B]">{{ $errors->first('stubs') ?: ($errors->first('stubs.*') ?: $errors->first('pay_date')) }}</p>
        @endif
    </form>
    @if($pastStubs->isEmpty())
        <p class="text-[12.5px] text-[#94a3b8]">No past pay stubs uploaded yet.</p>
    @else
        <ul class="divide-y divide-[#f1f5f9]">
            @foreach($pastStubs as $d)
                <li class="py-2.5 flex items-center justify-between gap-3 text-[12.5px]">
                    <span class="font-semibold text-[#1e293b]">{{ $d->name }}</span>
                    <span class="flex items-center gap-3 shrink-0"><span class="text-[#849790]">Uploaded {{ $d->created_at?->format('M j, Y') }}</span><a href="{{ route('documents.download', $d->id) }}" class="text-[#E569B6] font-bold hover:underline">View</a></span>
                </li>
            @endforeach
        </ul>
    @endif
</div>

{{-- Pay Setup — the financial home for pay/payroll fields (editable). --}}
@php
    $scheduleOptions = ['Weekly'=>'Weekly','Bi-weekly'=>'Bi-weekly','Semi-monthly'=>'Semi-monthly','Monthly'=>'Monthly'];
    $awNote = $c->isAccountantsWorldSynced()
        ? 'Synced'.($c->aw_employee_id ? ' · ID '.$c->aw_employee_id : '')
        : ($c->isAwaitingAccountantsWorldSetup() ? 'Setup failed — retry from Payroll Approval Queue' : null);
@endphp
<x-caregivers.edit-panel title="Pay Setup" :action="route('caregivers.update', $c->id)" section="pay-setup" tab="pay">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <x-clients.efield label="Hourly Wage" name="hourly_wage" type="number" :value="$c->hourly_wage"
            :display="'$'.number_format($rate,2).' / hour'" />
        <x-clients.efield label="Pay Schedule" name="pay_schedule" type="select" :options="$scheduleOptions" :selected="$c->pay_schedule" placeholder="Select" dropdown :value="$c->pay_schedule" />
        <x-clients.efield label="W-4 Filing Status" name="w4_filing_status" :value="$c->w4_filing_status" />
        <x-clients.efield label="Payroll System" name="payroll_system" :value="$c->payroll_system" />
        <x-clients.efield label="Direct Deposit (last 4)" name="direct_deposit_last4" :value="$c->direct_deposit_last4"
            :display="$c->direct_deposit_last4 ? '•••• '.$c->direct_deposit_last4.' · Routing on file' : ''"
            placeholder="1234" />
        <x-clients.efield label="Insurance" name="insurance_coverage" :value="$c->insurance_coverage" />
        <x-clients.efield label="Pay-Eligibility Start" name="pay_eligibility_start" type="date" :value="$c->pay_eligibility_start?->format('Y-m-d')"
            :display="$c->pay_eligibility_start?->format('M j, Y') ?? ''" hint="Later of case start & CHAMPS association." />
        <x-clients.efield label="AccountantsWorld ID" name="aw_employee_id" :value="$c->aw_employee_id" />
    </div>
    @if($awNote)
        <div class="mt-4 text-[11px] font-semibold text-[#64748b]">AccountantsWorld: <span class="text-[#0f172a]">{{ $awNote }}</span></div>
    @endif
</x-caregivers.edit-panel>