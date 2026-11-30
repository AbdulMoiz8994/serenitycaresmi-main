@php
    $c = $caregiver;
    $types  = \App\Support\BackgroundCheckTypes::TYPES;   // the only four screenings
    $byType = $c->backgroundChecks->keyBy('type');
    // Latest run per type (newest first) — lets a card show a "pending trigger"
    // note without touching the standing status shown on the pill.
    $runsByType = $c->backgroundCheckRuns
        ->sortByDesc(fn($r) => [$r->run_date?->timestamp ?? 0, $r->id])
        ->groupBy('type');
    $tone = fn($s) => match($s) {
        'Clear', 'On file' => 'bg-green-50 text-green-600',
        'Exempted' => 'bg-green-100 text-green-700',
        'Flagged' => 'bg-red-50 text-red-600',
        default => 'bg-orange-50 text-orange-500',
    };
    // A check counts as satisfied when it is on file as Clear / On file / Exempted
    // and hasn't passed its expiration — matching the green card tone above and the
    // shared screeningAllClear() rule the header pill uses.
    $clearCount = collect($types)->keys()->filter(function($k) use ($byType, $c) {
        $b = $byType->get($k);
        if ($k === 'CHAMPS') { return (bool) ($c->champs_provider_id ?: $b?->provider_id) && (! $b || $b->status !== 'Flagged'); }
        return $b && in_array($b->status, ['Clear', 'On file', 'Exempted'], true) && ! $b->is_expired;
    })->count();
    $allClear = $c->screeningAllClear();
// Serenity Cares v3 list view — same row look as the client chart's Caregiver tab.
$vxSum = collect(app(\App\Services\CaregiverCheckSummary::class)->rows($c))->keyBy('type');
$vxOverN = $vxSum->filter(fn ($r) => ! empty($r['overdue']))->count();
$vxMissN = $vxSum->filter(fn ($r) => empty($r['onFile']))->count();
$vxFlagN = $vxSum->filter(fn ($r) => ($r['tone'] ?? '') === 'red' && empty($r['overdue']) && ! empty($r['onFile']))->count();
$vxProgN = max(0, count($types) - $clearCount - $vxOverN - $vxMissN - $vxFlagN);
$vxOverdueTypes = $vxSum->filter(fn ($r) => ! empty($r['overdue']))->keys()->all();
@endphp

{{-- Record / order a check --}}
<div x-data="{ recOpen: {{ $errors->hasAny(['report', 'provider_id', 'association_date']) ? 'true' : 'false' }}, recType: @js(old('type', array_key_first($types))), open: null }">
<div class="vcg-actbar">
<p>Record a result, order a re-run, or mark a check exempt.</p>
<button type="button" @click="recType = @js(array_key_first($types)); recOpen = true" class="px-4 py-2 bg-[#E569B6] text-white rounded-lg text-[12px] font-bold shadow-lg shadow-blue-100 hover:bg-[#C94A9A]">Record a check</button>

    {{-- Modal --}}
    <div x-show="recOpen" x-cloak @keydown.escape.window="recOpen = false" class="fixed inset-0 z-[999999] flex items-center justify-center p-4" style="display:none;">
        <div class="fixed inset-0 bg-slate-900/40" @click="recOpen = false"></div>
        <div class="relative bg-white rounded-[20px] shadow-2xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-[15px] font-bold text-[#1e293b]">Record a background check</h3>
                <button type="button" @click="recOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-[18px] leading-none">&times;</button>
            </div>
            <form method="POST" action="{{ route('caregivers.checks.record', $c->id) }}" enctype="multipart/form-data" class="space-y-3.5">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Check</label>
                        <select name="type" required x-model="recType" class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                            @foreach($types as $tKey => $tMeta)<option value="{{ $tKey }}">{{ $tMeta['label'] }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Status</label>
                        <select name="status" required class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                            @foreach(['Clear','Submitted','Enrolling','Flagged','Exempted','On file'] as $s)<option>{{ $s }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Result <span class="font-normal text-[#94a3b8]">(optional)</span></label>
                    <input type="text" name="result" maxlength="120" placeholder="e.g. No records found" class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Date run</label>
                        <input type="date" name="last_run" value="{{ now()->format('Y-m-d') }}" class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Next due <span class="font-normal text-[#94a3b8]">(auto)</span></label>
                        <input type="date" name="next_due" class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                        <p class="mt-1 text-[10px] text-[#94a3b8]">Leave blank to auto-set from the check's cadence.</p>
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Note <span class="font-normal text-[#94a3b8]">(optional)</span></label>
                    <input type="text" name="note" maxlength="255" placeholder="e.g. re-run after portal renewal" class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                </div>
                {{-- CHAMPS passes on a Provider ID (Ali, Sep 2026): ID + association date --}}
                <div x-show="recType === 'CHAMPS'" x-cloak class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-[#475569] mb-1.5">CHAMPS Provider ID</label>
                        <input type="text" name="provider_id" :disabled="recType !== 'CHAMPS'" maxlength="20" value="{{ old('provider_id', $c->champs_provider_id) }}" placeholder="e.g. 3019988" class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Association date</label>
                        <input type="date" name="association_date" :disabled="recType !== 'CHAMPS'" max="{{ now()->toDateString() }}" value="{{ old('association_date', optional($c->champs_association_date)->format('Y-m-d')) }}" class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                    </div>
                    <p class="col-span-2 text-[10px] text-[#94a3b8]">Needed to mark CHAMPS Clear. The Provider ID is the pass; with it, a report file is optional.</p>
                    @error('provider_id')<p class="col-span-2 text-[10px] font-semibold text-red-600">{{ $message }}</p>@enderror
                    @error('association_date')<p class="col-span-2 text-[10px] font-semibold text-red-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Report file</label>
                    <input type="file" name="report" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[12px] text-[#475569] file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-[#ffffff] file:text-[#E569B6] file:font-semibold">
                    <p class="mt-1 text-[10px] text-[#94a3b8]">Required for a finished result (Clear, Flagged, On file, Exempted). Optional while a check is Enrolling / Submitted.</p>
                    @error('report')<p class="mt-1 text-[10px] font-semibold text-red-600">{{ $message }}</p>@enderror
                </div>
                <div class="flex items-center justify-end gap-2 pt-1">
                    <button type="button" @click="recOpen = false" class="px-4 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] font-bold text-[#475569]">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-[#E569B6] text-white rounded-lg text-[12px] font-bold shadow-lg shadow-blue-100">Save check</button>
                </div>
            </form>
        </div>
    </div>
</div>

@if($allClear)
<div class="bg-green-50 border border-green-200 rounded-2xl px-5 py-3.5 mb-5 flex items-center justify-between">
    <div class="flex items-center gap-3">
        <svg class="w-5 h-5 text-green-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        <div>
            <p class="text-[13px] font-bold text-green-700">All {{ count($types) }} checks clear · caregiver is eligible to work</p>
        </div>
    </div>
</div>
@endif

{{-- How screening works — the four checks, their run method and cadence --}}
<details class="vcg-how"><summary>How screening works</summary><p>Five screenings, each on its own cadence. <b>SAM.gov</b>, <b>OIG LEIE</b>, and the <b>sex-offender registry (NSOPW)</b> run <b>monthly</b> (automated API when keys are configured, otherwise an AI agent); <b>ICHAT</b> is <b>annual</b> and expires one year from the run date; <b>CHAMPS Enrollment</b> is re-verified <b>every 2 years</b> (CHAMPS/MILogin portal — human or AI agent). Every run — API, agent, or manual — is logged in Check History with who ran it, and each finished result keeps its report on file.</p></details>

{{-- The screenings — one list, same row look as the client chart; click a row for details + Trigger run --}}
<div class="rounded-2xl border bg-white vcg-bg">
<div class="vcg-ch"><span class="vxp-ic vxp-ic-a" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="6.5"/><path d="M20 20l-4-4"/></svg></span><h3 class="text-base font-bold text-[#0f172a]" style="flex:1">Screenings</h3>
<span class="vx-ring {{ $clearCount === count($types) ? 'is-done' : '' }}" style="--p:{{ count($types) ? round($clearCount / count($types) * 100) : 0 }}"><b>{{ $clearCount }}/{{ count($types) }}</b></span></div>
<div class="vx-bg-sum">
@if($vxFlagN)<span class="vx-pill vx-t-red">{{ $vxFlagN }} flagged</span>@endif
@if($vxOverN)<span class="vx-pill vx-t-red">{{ $vxOverN }} overdue</span>@endif
@if($vxMissN)<span class="vx-pill vx-t-red">{{ $vxMissN }} not on file</span>@endif
@if($vxProgN)<span class="vx-pill vx-t-amber">{{ $vxProgN }} in progress</span>@endif
@if($clearCount)<span class="vx-pill vx-t-green">{{ $clearCount }} clear</span>@endif
</div>
<div class="vx-bg-list">
@foreach($types as $key => $meta)
@php
$b = $byType->get($key);
$expired = $b && $b->is_expired;
$status = $b ? $b->effective_status : 'Not started';
$nextDue = $b?->next_due;
$latestRun = optional($runsByType->get($key))->first();
$runPending = $latestRun && in_array($latestRun->status, ['Submitted', 'Enrolling'], true);
$submittedAt = $runPending ? ($latestRun->created_at ?? $latestRun->run_date) : null;
$isOver = in_array($key, $vxOverdueTypes, true);
$isClear = $b && in_array($b->status, ['Clear', 'On file', 'Exempted'], true) && ! $expired;
$vxTone = ($isOver || ! $b || ($b && $b->status === 'Flagged')) ? 'red' : ($isClear ? 'green' : 'amber');
$vxLabel = $isOver ? 'Overdue' : ($b ? $status : 'Not on file');
if ($key === 'CHAMPS') {
    // CHAMPS passes on a Provider ID (Ali, Sep 2026).
    $pidOnFile = $c->champs_provider_id ?: $b?->provider_id;
    $champsFlag = $b && $b->status === 'Flagged';
    $isOver = false;
    $isClear = $pidOnFile && ! $champsFlag;
    $vxTone = $champsFlag ? 'red' : ($isClear ? 'green' : ($b ? 'amber' : 'red'));
    $vxLabel = $champsFlag ? 'Flagged' : ($pidOnFile ? 'Provider ID on file' : ($b ? ($b->status === 'Clear' ? 'No Provider ID' : $status) : 'Not on file'));
}
$vxSub = $meta['cadence'];
if ($isOver && $nextDue) { $vxSub .= ' · was due '.$nextDue->format('M j, Y'); }
if ($b?->last_run) { $vxSub .= ' · last run '.$b->last_run->format('M j, Y'); }
@endphp
<div class="vx-bg-row vcg-bgrow" :class="open === '{{ $key }}' && 'is-open'" @click="open = open === '{{ $key }}' ? null : '{{ $key }}'">
<span class="vx-bg-si vx-bg-{{ $vxTone }}">
@if($vxTone === 'green')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
@elseif($vxTone === 'red')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M12 7v6M12 17h.01"/></svg>@endif
</span>
<span class="vx-bg-l"><b>{{ $meta['label'] }}</b><small>{{ $vxSub }}</small></span>
<span class="vx-bg-v">
<span class="vx-pill vx-t-{{ $vxTone }}">{{ $vxLabel }}</span>
<button type="button" class="vx-rq-lk" @click.stop="recType = '{{ $key }}'; recOpen = true">Record</button>
<svg class="vcg-chev" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>
</span>
</div>
<div x-show="open === '{{ $key }}'" x-cloak class="vcg-bgd">
<p>{{ $meta['blurb'] }}</p>
<div class="vcg-kv"><span>How it runs</span><b>{{ $meta['method'] }}</b></div>
<div class="vcg-kv"><span>Run by</span><b>{{ $meta['runners'] }}</b></div>
@if($key === 'CHAMPS')
<div class="vcg-kv"><span>Provider ID</span><b>{{ $c->champs_provider_id ?: ($b?->provider_id ?: '—') }}</b></div>
<div class="vcg-kv"><span>Association date</span><b>{{ $c->champs_association_date ? \Carbon\Carbon::parse($c->champs_association_date)->format('M j, Y') : '—' }}</b></div>
@endif
<div class="vcg-kv"><span>Last run</span><b>{{ $b?->last_run?->format('M j, Y') ?? '—' }}</b></div>
<div class="vcg-kv"><span>Result</span><b>{{ $b?->result ?? '—' }}</b></div>
<div class="vcg-kv"><span>Next due</span><b class="{{ ($expired || $isOver) ? 'is-crit' : '' }}">{{ $nextDue?->format('M j, Y') ?? '—' }}</b></div>
<div class="vcg-bgd-f">
@if($b?->report_document_id)
<a href="{{ route('documents.download', $b->report_document_id) }}" target="_blank" class="vx-rq-lk">View latest report</a>
@else
<span class="vcg-muted">No report on file</span>
@endif
<span style="flex:1"></span>
@if($runPending)
<span class="vcg-muted">Submitted {{ $submittedAt?->format('M j, Y · g:ia') }} · awaiting result</span>
@endif
@if($b && $b->status === 'Flagged')
<form method="POST" action="{{ route('caregivers.checks.review-flag', [$c->id, $key]) }}" class="vcg-flagrev" @click.stop>
    @csrf
    <input type="text" name="note" maxlength="255" placeholder="Review note (optional)" class="vcg-flagnote">
    <button type="submit" name="decision" value="clear" class="vcg-btn">Not the same person</button>
    <button type="submit" name="decision" value="same" class="vcg-btn vcg-btn-danger">Same person · hold</button>
</form>
@endif
<form method="POST" action="{{ route('caregivers.checks.trigger', [$c->id, $key]) }}" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='Submitting…';">
@csrf
<button type="submit" class="vcg-btn">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12a8 8 0 11-2.3-5.6M20 4v4h-4"/></svg>
Trigger run
</button>
</form>
</div>
</div>
@endforeach
</div>
</div>
</div>{{-- /checks root --}}

{{-- Check history — append-only log of every run; each finished result keeps its report, and any entry can be edited --}}
@php $runs = $c->backgroundCheckRuns->sortByDesc(fn($r) => [$r->run_date?->timestamp ?? 0, $r->id])->values(); @endphp
<div class="bg-white rounded-[20px] border border-[#e2e8f0] p-6 mt-5 vcg-hist"
x-data="Object.assign(checkHistory({ base: '{{ url('caregivers/'.$c->id.'/checks/runs') }}', csrf: '{{ csrf_token() }}' }), { histOpen: false })">
    <div class="vcg-ch"><span class="vxp-ic " aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span><h3 class="text-base font-bold text-[#0f172a]" style="flex:1">Check History</h3><span class="vcg-muted">{{ $runs->count() }} {{ \Illuminate\Support\Str::plural('run', $runs->count()) }} · every run kept</span><button type="button" class="vcg-btn ghost" @click="histOpen = !histOpen" x-text="histOpen ? 'Hide history' : 'Show history'">Show history</button></div>
<div class="overflow-x-auto" x-show="histOpen" x-cloak style="margin-top:12px">
    <table class="w-full text-[12px] min-w-[680px]">
        <thead><tr class="text-[10px] font-black text-[#94a3b8] uppercase border-b border-[#f1f5f9]">
            <th class="py-2 text-left">Date run</th><th class="py-2 text-left">Expires</th><th class="py-2 text-left">Check</th><th class="py-2 text-left">Result</th><th class="py-2 text-left">Run by</th><th class="py-2 text-left">Report</th><th class="py-2 text-right">Edit</th>
        </tr></thead>
        <tbody class="divide-y divide-[#f1f5f9]">
            @forelse($runs as $b)
            @php
                $finished = in_array($b->status, ['Clear','Flagged','On file','Exempted']);
                // Only a manually-entered result is expected to carry a report the user must attach.
                $needsReport = $finished && $b->source === 'Manual entry' && ! ($b->type === 'CHAMPS' && $c->champs_provider_id);
                $runExpired = $b->next_due && $b->next_due->isPast() && in_array($b->status, ['Clear','On file'], true);
            @endphp
            <tr>
                <td class="py-2.5 font-semibold text-[#475569] whitespace-nowrap">{{ $b->run_date?->format('M j, Y') ?? '—' }}</td>
                <td class="py-2.5 whitespace-nowrap {{ $runExpired ? 'text-orange-600 font-bold' : 'text-[#475569]' }}">{{ $b->next_due?->format('M j, Y') ?? '—' }}</td>
                <td class="py-2.5 font-semibold text-[#1e293b]">{{ $b->label }} <span class="ml-1 px-2 py-0.5 rounded-full text-[10px] font-bold {{ $tone($b->status) }}">{{ $b->status }}</span></td>
                <td class="py-2.5 text-[#475569]">{{ $b->result ?? '—' }}{{ $b->note ? ' · '.$b->note : '' }}</td>
                <td class="py-2.5 text-[#475569] whitespace-nowrap">{{ $b->run_by ?? $b->source ?? '—' }}</td>
                <td class="py-2.5">
                    @if($b->report_document_id)
                        <a href="{{ route('documents.download', $b->report_document_id) }}" target="_blank" class="text-[#E569B6] font-bold hover:text-[#C94A9A]">View</a>
                    @elseif($needsReport)
                        <span class="text-red-500 font-bold" title="A manually-entered finished result should have a report — click Edit to attach it.">Missing</span>
                    @else
                        <span class="text-[#cbd5e1] font-bold">—</span>
                    @endif
                </td>
                @php $runData = ['id'=>$b->id,'type'=>$b->label,'status'=>$b->status,'result'=>$b->result,'run_date'=>$b->run_date?->format('Y-m-d'),'next_due'=>$b->next_due?->format('Y-m-d'),'note'=>$b->note,'hasReport'=>(bool)$b->report_document_id]; @endphp
                <td class="py-2.5 text-right">
                    <button type="button" class="text-[#E569B6] font-bold hover:text-[#C94A9A]"
                        @click="openEdit({{ \Illuminate\Support\Js::from($runData) }})">Edit</button>
                </td>
            </tr>
            @empty
            <tr><td colspan="7" class="py-6 text-center text-[#94a3b8] italic">No checks recorded yet.</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>

    {{-- Edit history entry modal --}}
    <div x-show="editOpen" x-cloak @keydown.escape.window="editOpen=false" class="fixed inset-0 z-[999999] flex items-center justify-center p-4" style="display:none;">
        <div class="fixed inset-0 bg-slate-900/40" @click="editOpen=false"></div>
        <div class="relative bg-white rounded-[20px] shadow-2xl w-full max-w-md p-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-[15px] font-bold text-[#1e293b]">Edit history entry — <span x-text="form.type"></span></h3>
                <button type="button" @click="editOpen=false" class="text-[#94a3b8] hover:text-[#475569] text-[18px] leading-none">&times;</button>
            </div>
            <form :action="action" method="POST" enctype="multipart/form-data" class="space-y-3.5">
                <input type="hidden" name="_token" :value="csrf">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Status</label>
                        <select name="status" x-model="form.status" required class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                            @foreach(['Clear','Submitted','Enrolling','Flagged','Exempted','On file'] as $s)<option value="{{ $s }}">{{ $s }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Date run</label>
                        <input type="date" name="run_date" x-model="form.run_date" class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Result <span class="font-normal text-[#94a3b8]">(optional)</span></label>
                    <input type="text" name="result" x-model="form.result" maxlength="160" class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Next due <span class="font-normal text-[#94a3b8]">(optional)</span></label>
                        <input type="date" name="next_due" x-model="form.next_due" class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Note <span class="font-normal text-[#94a3b8]">(optional)</span></label>
                        <input type="text" name="note" x-model="form.note" maxlength="255" class="w-full px-3 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] text-[#1e293b]">
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-[#475569] mb-1.5">Report file <span class="font-normal text-green-600" x-show="form.hasReport" x-cloak>· one on file (upload to replace)</span></label>
                    <input type="file" name="report" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[12px] text-[#475569] file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-[#ffffff] file:text-[#E569B6] file:font-semibold">
                    <p class="mt-1 text-[10px] text-[#94a3b8]">Required for a finished result if none is on file.</p>
                </div>
                <div class="flex items-center justify-end gap-2 pt-1">
                    <button type="button" @click="editOpen=false" class="px-4 py-2 bg-white border border-[#e2e8f0] rounded-lg text-[12px] font-bold text-[#475569]">Cancel</button>
                    <button type="submit" class="px-5 py-2 bg-[#E569B6] text-white rounded-lg text-[12px] font-bold shadow-lg shadow-blue-100">Save changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

@push('scripts')
<script>
if (typeof window.checkHistory !== 'function') {
    window.checkHistory = function ({ base, csrf }) {
        return {
            editOpen: false,
            csrf: csrf,
            form: { id: null, type: '', status: 'Clear', result: '', run_date: '', next_due: '', note: '', hasReport: false },
            get action() { return base + '/' + this.form.id; },
            openEdit(run) {
                this.form = {
                    id: run.id, type: run.type || '', status: run.status || 'Clear',
                    result: run.result || '', run_date: run.run_date || '', next_due: run.next_due || '',
                    note: run.note || '', hasReport: !!run.hasReport
                };
                this.editOpen = true;
            }
        };
    };
}
</script>
@endpush