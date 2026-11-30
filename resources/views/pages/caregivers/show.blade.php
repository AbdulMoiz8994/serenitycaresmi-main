@extends('layouts.app')

@section('content')
@php
    use App\Support\TabbedPageTitle;

    $c = $caregiver;
    $tabs = TabbedPageTitle::CAREGIVER_TAB_LABELS;
    // Same rule the Background Checks tab uses for its "all clear" banner, so the
    // header pill and the tab can never contradict each other.
    $allClear = $c->screeningAllClear();

// Serenity Cares v3 caregiver profile — 9 tabs (Apps & Access folds into Profile; Communications + Notes + Audit into Activity).
$vxTabs = ['personal' => 'Profile', 'onboarding' => 'Onboarding', 'checks' => 'Checks', 'assignments' => 'Clients', 'schedule' => 'Schedule', 'compliance' => 'Compliance', 'pay' => 'Pay', 'documents' => 'Documents', 'communications' => 'Activity'];
$vxTitles = ['personal' => 'Profile', 'onboarding' => 'Onboarding', 'checks' => 'Background Checks', 'assignments' => 'Clients', 'schedule' => 'Schedule', 'compliance' => 'Compliance', 'pay' => 'Pay & Payroll', 'documents' => 'Documents', 'communications' => 'Activity & Comms'];
$vxDescs = ['personal' => 'Who she is, how she is employed, and her state and app access.', 'onboarding' => 'Application, eligibility, and the steps to get working.', 'checks' => 'Five screenings, each on its own schedule.', 'assignments' => 'Who this caregiver cares for, hours, and live-in status per client.', 'schedule' => 'Care visits (EVV) and appointments across clients.', 'compliance' => 'Hours, wellness checks and the signed attestation, per client and month.', 'pay' => 'What is owed this month, what has been paid, and pay setup.', 'documents' => 'Her file: what is required, and everything on file.', 'communications' => 'One timeline: notes, calls, texts, emails and record changes.'];
if (($c->gender ?? '') !== 'Female') { $vxDescs = array_map(fn ($d) => str_replace([' she is', 'Her file', ' she '], [' they are', 'Their file', ' they '], $d), $vxDescs); }

@endphp

<div class="w-full px-2 pb-20" x-data="{
    tab: (k => ({ access: 'personal', notes: 'communications', audit: 'communications' })[k] || k)(new URLSearchParams(window.location.search).get('tab') || '{{ request('tab', 'personal') }}'),
descs: @js($vxDescs),
    scanIdOpen: false,
    tabs: @js($vxTitles),
    contextName: @js($c->name),
    appName: @js(config('app.name', 'Serenity Cares')),
    hasUnsavedEdits() { return !!document.querySelector('[data-dirty=\'true\']'); },
    switchTab(key) {
        if (this.hasUnsavedEdits() && ! window.confirm('You have unsaved changes on this tab. Leave without saving? Your edits will be lost.')) {
            return;
        }
        key = ({ access: 'personal', notes: 'communications', audit: 'communications' })[key] || key;
this.tab = key;
        history.replaceState(null, '', '?tab=' + key);
        this.syncTitle();
    },
    syncTitle() {
        const label = this.tabs[this.tab] || 'Caregiver Details';
        document.title = label + ' — ' + this.contextName + ' | ' + this.appName;
    },
    init() {
        this.syncTitle();
        window.addEventListener('beforeunload', (e) => {
            if (this.hasUnsavedEdits()) { e.preventDefault(); e.returnValue = ''; }
        });
    }
}">

    @if(session('success'))
    <div class="mb-5 flex items-center gap-3 rounded-xl bg-green-50 border border-green-100 px-4 py-3 text-[12px] font-bold text-green-700"
        x-data x-init="setTimeout(() => $el.remove(), 5000)">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
        {{ session('success') }}
    </div>
    @endif

    @if(session('warning'))
    <div class="mb-5 flex items-center gap-3 rounded-xl bg-orange-50 border border-orange-200 px-4 py-3 text-[12px] font-bold text-orange-700"
        x-data x-init="setTimeout(() => $el.remove(), 6000)">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
        {{ session('warning') }}
    </div>
    @endif

    {{-- Breadcrumb --}}
    <div class="text-[12px] font-semibold text-[#64748b] pt-2 pb-3">
        <a href="{{ route('caregivers') }}" class="text-[#E569B6] hover:underline">Caregivers</a>
        <span class="mx-1">›</span> {{ $c->name }}
    </div>

    {{-- Scan ID modal — captures Front + Back ID (take photo / upload / pick from Documents) --}}
    @php $idDocs = $c->documents->whereNull('archived_at')->sortByDesc('created_at')->values(); @endphp
    <div x-show="scanIdOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="scanIdOpen = false"></div>
        <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-lg p-6 max-h-[90vh] overflow-y-auto" @click.stop x-data="{ frontName: '', backName: '' }">
            <div class="flex items-center justify-between mb-1">
                <h3 class="text-base font-bold text-[#0f172a]">Scan ID</h3>
                <button type="button" @click="scanIdOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
            </div>
            <p class="text-[12px] text-[#64748b] mb-4">Take a photo or upload the front and back of the ID. Both are filed in the Documents tab, and the front becomes the profile photo.</p>
            <form method="POST" action="{{ route('caregivers.scan-id', $c->id) }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                {{-- Name captured from the ID --}}
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[10px] font-black text-[#94a3b8] uppercase tracking-wider mb-1.5">First name</label>
                        <input type="text" name="first_name" value="{{ $c->first_name }}" class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] bg-white text-sm text-[#0f172a] outline-none focus:border-[#E569B6]">
                    </div>
                    <div>
                        <label class="block text-[10px] font-black text-[#94a3b8] uppercase tracking-wider mb-1.5">Last name</label>
                        <input type="text" name="last_name" value="{{ $c->last_name }}" class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] bg-white text-sm text-[#0f172a] outline-none focus:border-[#E569B6]">
                    </div>
                </div>

                {{-- Front ID --}}
                <div>
                    <label class="block text-[10px] font-black text-[#94a3b8] uppercase tracking-wider mb-1.5">Front of ID</label>
                    <label class="block rounded-xl border-2 border-dashed border-[#c7d7ee] bg-[#f7faff] px-4 py-5 text-center cursor-pointer hover:border-[#94a3b8]">
                        <svg class="w-6 h-6 mx-auto text-[#E569B6] mb-1.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="12" r="2"/><path d="M14 10h4M14 14h4"/></svg>
                        <div class="text-sm font-bold text-[#0f172a]" x-text="frontName || 'Take a photo or upload (PDF, JPG, PNG)'"></div>
                        <input type="file" name="front_id" class="hidden" accept="image/*,.pdf" @change="frontName = $event.target.files[0]?.name || ''">
                    </label>
                    @if($idDocs->count())
                        <select name="existing_front_id" class="mt-2 w-full px-3 py-2 rounded-[9px] border border-[#e2e8f0] bg-white text-[12px] text-[#475569] outline-none focus:border-[#E569B6]">
                            <option value="">…or pick an existing document as the front</option>
                            @foreach($idDocs as $d)<option value="{{ $d->id }}">{{ $d->name ?: $d->original_filename ?: 'Document #'.$d->id }}</option>@endforeach
                        </select>
                    @endif
                </div>

                {{-- Back ID --}}
                <div>
                    <label class="block text-[10px] font-black text-[#94a3b8] uppercase tracking-wider mb-1.5">Back of ID</label>
                    <label class="block rounded-xl border-2 border-dashed border-[#c7d7ee] bg-[#f7faff] px-4 py-5 text-center cursor-pointer hover:border-[#94a3b8]">
                        <svg class="w-6 h-6 mx-auto text-[#E569B6] mb-1.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="12" r="2"/><path d="M14 10h4M14 14h4"/></svg>
                        <div class="text-sm font-bold text-[#0f172a]" x-text="backName || 'Take a photo or upload (PDF, JPG, PNG)'"></div>
                        <input type="file" name="back_id" class="hidden" accept="image/*,.pdf" @change="backName = $event.target.files[0]?.name || ''">
                    </label>
                    @if($idDocs->count())
                        <select name="existing_back_id" class="mt-2 w-full px-3 py-2 rounded-[9px] border border-[#e2e8f0] bg-white text-[12px] text-[#475569] outline-none focus:border-[#E569B6]">
                            <option value="">…or pick an existing document as the back</option>
                            @foreach($idDocs as $d)<option value="{{ $d->id }}">{{ $d->name ?: $d->original_filename ?: 'Document #'.$d->id }}</option>@endforeach
                        </select>
                    @endif
                </div>

                <div class="flex items-center justify-end gap-3 pt-1">
                    <button type="button" @click="scanIdOpen = false" class="px-4 py-2 text-sm font-semibold text-[#475569] border border-[#e2e8f0] rounded-[9px] hover:bg-gray-50 transition">Cancel</button>
                    <button type="submit" class="px-5 py-2 text-sm font-semibold text-white bg-[#E569B6] hover:bg-[#C94A9A] rounded-[9px] transition shadow-sm">Save ID</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Serenity Cares v3 — same shell as the client chart: tab nav, identity rail + Needs attention, section title --}}
@php
$vxRows = collect(app(\App\Services\CaregiverCheckSummary::class)->rows($c));
$vxOver = $vxRows->filter(fn ($r) => ! empty($r['overdue']));
$vxMiss = $vxRows->filter(fn ($r) => empty($r['onFile']));
$vxFlg = $vxRows->filter(fn ($r) => ($r['tone'] ?? '') === 'red' && empty($r['overdue']) && ! empty($r['onFile']));
$vxAttn = [];
if ($vxOver->count() || $vxMiss->count() || $vxFlg->count()) {
    $vxParts = [];
    if ($vxFlg->count()) { $vxParts[] = $vxFlg->count().' flagged'; }
    if ($vxOver->count()) { $vxParts[] = $vxOver->count().' overdue'; }
    if ($vxMiss->count()) { $vxParts[] = $vxMiss->count().' not on file'; }
    $vxAttn[] = ['k' => 'checks', 'c' => 'c', 't' => 'Checks · '.implode(' · ', $vxParts), 's' => $vxFlg->concat($vxOver)->concat($vxMiss)->pluck('name')->unique()->implode(', '), 'i' => 'search'];
}
if (! $c->is_champs_associated) {
    $vxAttn[] = ['k' => 'personal', 'c' => 'c', 't' => 'Not CHAMPS-associated', 's' => 'Hours can’t be collected until the association is on file', 'i' => 'shield'];
}
$vxCc = collect($caregiverCompliance ?? []);
if ($vxCc->count() && ! $c->hasSignedComplianceAttestation()) {
    $vxAttn[] = ['k' => 'compliance', 'c' => 'w', 't' => 'Attestation not signed', 's' => now()->format('F').' · awaiting initials', 'i' => 'pen'];
}
$vxActiveIds = $c->assignments->where('status', 'Active')->pluck('client_id')->all();
$vxCcActive = $vxCc->filter(fn ($r) => in_array(optional($r['client'] ?? null)->id, $vxActiveIds));
$vxNotReady = $vxCcActive->filter(fn ($r) => ! ($r['data']['payrollReady'] ?? false));
if ($vxNotReady->count()) {
    $vxAttn[] = ['k' => 'pay', 'c' => 'w', 't' => 'Payroll · '.now()->format('M'), 's' => $vxNotReady->count().' of '.$vxCcActive->count().' '.\Illuminate\Support\Str::plural('client', $vxCcActive->count()).' waiting on compliance', 'i' => 'dollar'];
}
$vxDocs = collect($documentChecklist ?? []);
$vxDocDone = $vxDocs->where('checked', true)->count();
if ($vxDocs->count() && $vxDocDone < $vxDocs->count()) {
    $vxAttn[] = ['k' => 'documents', 'c' => 'w', 't' => 'Documents · '.$vxDocDone.' of '.$vxDocs->count(), 's' => $vxDocs->where('checked', false)->map(fn ($i) => $i['label'] ?? $i['name'] ?? '')->filter()->implode(', ').' missing', 'i' => 'file'];
}
if (! $c->emergency_contact_name) {
    $vxAttn[] = ['k' => 'personal', 'c' => 'w', 't' => 'No emergency contact', 's' => 'Add one on the Profile tab', 'i' => 'phone'];
}
$vxFlags = [];
foreach ($vxAttn as $vxA) { if (! isset($vxFlags[$vxA['k']]) || $vxA['c'] === 'c') { $vxFlags[$vxA['k']] = $vxA['c']; } }
$vxIco = [
    'alert' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5h.01"/>',
    'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4 4"/>',
    'shield' => '<path d="M12 3l7 3v5c0 4.5-3 8-7 10-4-2-7-5.5-7-10V6z"/>',
    'pen' => '<path d="M4 20h4L19 9l-4-4L4 16z"/>',
    'dollar' => '<path d="M12 3v18M16.5 7.5c-.8-1.3-2.4-2-4.5-2-2.6 0-4 1.3-4 3s1.4 2.6 4 3 4 1.5 4 3.3-1.6 3.2-4.2 3.2c-2.1 0-3.8-.8-4.6-2.2"/>',
    'file' => '<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v4h4M9 12h6M9 16h6"/>',
    'phone' => '<path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2"/>',
    'check' => '<path d="M5 12l5 5 9-10"/>',
];
$vxInit = strtoupper(mb_substr($c->first_name ?? '', 0, 1).mb_substr($c->last_name ?? '', 0, 1));
$vxPay = $c->pay_type ? trim(strtok($c->pay_type, '·')) : null;
$vxSub = collect([$c->live_in ? 'Live-in caregiver' : 'Caregiver', $c->hire_date ? 'since '.$c->hire_date->format('M j, Y') : null, $c->county ? $c->county.' County' : null])->filter()->implode(' · ');
@endphp
<div class="vchart vcg">
<div class="snavtop" role="tablist">
@foreach($vxTabs as $k => $lbl)
<button type="button" role="tab" x-on:click="switchTab('{{ $k }}')" :aria-selected="tab === '{{ $k }}' ? 'true' : 'false'"><span class="ix">{{ sprintf('%02d', $loop->iteration) }}</span>{{ $lbl }}@isset($vxFlags[$k])<span class="vx-flag {{ $vxFlags[$k] === 'c' ? 'c' : '' }}" title="Needs attention"></span>@endisset</button>
@endforeach
</div>
<div class="ws">
<aside class="prail">
<div class="pcard">
<div class="top">
<svg class="arc" viewBox="0 0 200 200" fill="none" stroke="rgba(255,255,255,.18)" stroke-width="2"><circle cx="140" cy="60" r="46"/><circle cx="140" cy="60" r="68"/><circle cx="140" cy="60" r="90"/></svg>
@if($c->photoUrl())
<span class="av" style="padding:0;overflow:hidden"><img src="{{ $c->photoUrl() }}" alt="" style="width:100%;height:100%;object-fit:cover"></span>
@else
<span class="av">{{ $vxInit }}</span>
@endif
<h2>{{ $c->name }}</h2>
<div class="sub">{{ $vxSub }}</div>
<div class="tags">
{{-- Status — the pill IS the control (caregivers.status.update) --}}
<form method="POST" action="{{ route('caregivers.status.update', $c->id) }}" class="vx-stform">
@csrf
<select name="status" onchange="this.form.submit()" class="tg amber vx-stpill" title="Change status" aria-label="Caregiver status">
@if(! in_array($c->status, ['Active','On Leave','On Hold','Inactive'], true))<option value="{{ $c->status }}" selected disabled>{{ $c->status === 'Pending onboarding' ? 'Onboarding' : ($c->status ?: 'No status') }}</option>@endif
@foreach(['Active','On Leave','On Hold','Inactive'] as $st)
<option value="{{ $st }}" @selected($c->status === $st)>{{ $st }}</option>
@endforeach
</select>
</form>
@if($c->live_in)<span class="tg">Live-in exempt</span>@endif
@if($vxPay)<span class="tg">{{ $vxPay }}</span>@endif
</div>
</div>
<div class="facts">
<div class="pfact"><span class="k">Clients served</span><span class="v tnum">{{ $c->assigned_client_count }}</span></div>
<div class="pfact"><span class="k">Authorized load</span><span class="v tnum">{{ $c->total_weekly_hours }} hrs/wk</span></div>
<div class="pfact"><span class="k">CHAMPS ID</span><span class="v tnum">{{ $c->champs_provider_id ?: '—' }}</span></div>
<div class="pfact"><span class="k">Phone</span><span class="v tnum">{{ $c->phone ?: '—' }}</span></div>
</div>
<div class="qa">
<button type="button" class="b" x-on:click="scanIdOpen = true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="14" rx="2"/></svg>Scan</button>
<button type="button" class="b" x-on:click="switchTab('communications'); $nextTick(() => { const n = document.querySelector('.vcg-note textarea'); if (n) { n.scrollIntoView({block: 'center'}); n.focus(); } })"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>Note</button>
<button type="button" class="b pri" x-on:click="switchTab('assignments'); $nextTick(() => $dispatch('open-assign-client'))"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>Assign</button>
</div>
</div>
<div class="vx-attn">
<div class="hd">Needs attention @if(count($vxAttn))<span class="n">{{ count($vxAttn) }}</span>@endif</div>
@forelse($vxAttn as $vxA)
<button type="button" x-on:click="switchTab('{{ $vxA['k'] }}')"><span class="sd {{ $vxA['c'] }}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">{!! $vxIco[$vxA['i']] !!}</svg></span><span class="t"><b>{{ $vxA['t'] }}</b><span>{{ $vxA['s'] }}</span></span><span class="go"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg></span></button>
@empty
<button type="button" disabled><span class="sd g"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">{!! $vxIco['check'] !!}</svg></span><span class="t"><b>All clear</b><span>Nothing needs attention right now</span></span></button>
@endforelse
</div>
</aside>
<div class="wmain">
<div class="shead vcg-head"><div><h1 x-text="tabs[tab] || 'Caregiver details'"></h1><p style="margin:4px 0 0;font-size:13.5px;color:#54655F" x-text="descs[tab] || ''"></p></div>
<button type="button" class="vcg-ai" x-on:click="$dispatch('open-ai-panel')" title="AI caregiver brief"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.8 4.7L18.5 9.5l-4.7 1.8L12 16l-1.8-4.7L5.5 9.5l4.7-1.8z"/><path d="M19 15l.8 2.2 2.2.8-2.2.8L19 21l-.8-2.2-2.2-.8 2.2-.8z"/></svg>AI brief</button></div>
<div class="min-h-[500px]">
<div x-show="tab==='personal'" x-cloak>@include('pages.caregivers.tabs.personal')
<div class="vcg-sub" id="apps-access"><h2>Apps &amp; Access</h2><p>Caregiver app code, the CHAMPS agent, and state portal links.</p></div>
@include('pages.caregivers.tabs.access')</div>
<div x-show="tab==='onboarding'" x-cloak>@include('pages.caregivers.tabs.onboarding')</div>
<div x-show="tab==='checks'" x-cloak>@include('pages.caregivers.tabs.checks')</div>
<div x-show="tab==='assignments'" x-cloak>@include('pages.caregivers.tabs.assignments')</div>
<div x-show="tab==='schedule'" x-cloak>@include('pages.caregivers.tabs.schedule')</div>
<div x-show="tab==='compliance'" x-cloak>@include('pages.caregivers.tabs.compliance')</div>
<div x-show="tab==='pay'" x-cloak>@if(\App\Support\Access::can('view_pay_stubs')) @include('pages.caregivers.tabs.pay') @else <div style="background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:16px;color:#46615c;font-size:13px">Pay isn’t part of your permissions.</div> @endif</div>
<div x-show="tab==='documents'" x-cloak>@include('pages.caregivers.tabs.documents')</div>
<div x-show="tab==='communications'" x-cloak>
@include('pages.caregivers.tabs.activity')
<div x-data="{ audOpen: false }" class="vcg-audit">
<button type="button" class="vcg-audtg" x-on:click="audOpen = !audOpen"><b>Full audit trail</b><span>{{ $c->auditLogs->count() }} {{ \Illuminate\Support\Str::plural('entry', $c->auditLogs->count()) }} · read-only · exportable</span><em x-text="audOpen ? 'Hide' : 'Show'">Show</em></button>
<div x-show="audOpen" x-cloak style="margin-top:12px">@include('pages.caregivers.tabs.audit')</div>
</div>
</div>
</div>
</div></div></div>


<x-ai.summary-panel :url="route('ai.caregiver-summary', $c->id)" title="Caregiver brief — {{ $c->name }}" />
</div>

<style>[x-cloak]{display:none!important}</style>
@include('partials.google-maps-autocomplete')
{{-- Shared log-communication / wellness-check modal. The Compliance tab's wellness
     call log dispatches open-log-comm with the target clientId, so logging/editing a
     check here writes to that client's Communication log (synced with the client chart). --}}
@include('pages.clients.partials.log-communication-modal')
@endsection