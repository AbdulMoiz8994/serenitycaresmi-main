@extends('layouts.app')

@php
    use App\Support\TabbedPageTitle;

    $updateUrl = route('clients.update', $client->id);
    $age = $client->age;
    $program = $client->program_label;
    $auth = $client->authStatus();
    $authDetail = $client->currentAuthorization();
    $caregiver = $client->primary_caregiver;
    $coordinator = $client->caseCoordinator();
    $asw = $client->aswContact();
    // Program drives who the responsible worker is and what we call them:
    // DHS / Home Help → Adult Services Worker; MICH (MI Choice / waiver) → Case Coordinator.
    $isDhs = $program === 'DHS';
    $workerLabel = $isDhs ? 'Adult Service Worker' : 'Case Coordinator';
    $workerName = $isDhs ? ($asw?->name ?? '—') : ($coordinator?->name ?? '—');
    $emergency = $client->emergencyContact();
    $statusName = $client->statusRecord?->name ?? $client->status ?? 'Pending';
    $statusTone = $client->status_tone;
    $statusSinceFormatted = $statusSince ? \Carbon\Carbon::parse($statusSince)->format('M j, Y') : null;

    $tabs = TabbedPageTitle::CLIENT_TAB_LABELS;
    $tabs = collect($tabs)->except(['schedule','notes','audit'])->all();
    $tabDescs = ["demographics"=>"Identity, coverage, and the people around the client.","intake"=>"How this client came in — and where onboarding stands.","authorization"=>($client->program_label === 'DHS' ? "The Time & Task sheet, authorized hours, and reassessment." : "The prior authorization, authorized units and hours, and renewal."),"caregiver"=>"Who provides care, their pay, exemption, and screening.","compliance"=>"Visit log, delivered hours, EVV, wellness checks & attestations.","billing"=>"Invoices, collections, and what's still outstanding.","documents"=>"The client's file — required checklist and folders.","communications"=>"One timeline — notes, calls, faxes, emails, and every record change."];
    $tabs['compliance'] = 'Visits & Compliance';
    $tabs['communications'] = 'Activity & Comms';
    $clientDisplayName = trim($client->first_name.' '.$client->last_name);
@endphp

@section('content')
<div class="max-w-full mx-auto pb-12" x-data="{
    activeTab: (t => ({ notes: 'communications', audit: 'communications' })[t] || t)(new URLSearchParams(window.location.search).get('tab') || 'demographics'), // notes + audit now live on the Activity tab
    sendRequestOpen: false,
    changeStatusOpen: false,
    scanIdOpen: false,
    notesOpen: false,
    tabs: @js($tabs),
    tabDescs: @js($tabDescs),
    contextName: @js($clientDisplayName),
    appName: @js(config('app.name', 'Serenity Cares')),
    hasUnsavedEdits() { return !!document.querySelector('[data-dirty=\'true\']'); },
    switchTab(key) {
        if (this.hasUnsavedEdits() && ! window.confirm('You have unsaved changes on this tab. Leave without saving? Your edits will be lost.')) {
            return;
        }
        this.activeTab = key;
        history.replaceState(null, '', '?tab=' + key);
        this.syncTitle();
    },
    syncTitle() {
        const label = this.tabs[this.activeTab] || 'Client Details';
        document.title = label + ' — ' + this.contextName + ' | ' + this.appName;
    },
    init() {
        this.syncTitle();
        // Warn before leaving the page (navigation, reload, close) with an open,
        // edited form. Native beforeunload — the browser shows its own prompt.
        window.addEventListener('beforeunload', (e) => {
            if (this.hasUnsavedEdits()) { e.preventDefault(); e.returnValue = ''; }
        });
    }
}">

    {{-- Breadcrumb + Sync from Drive (chart review) --}}
    <div class="flex items-center justify-between gap-3 mb-3">
        <div class="flex items-center gap-1.5 text-sm font-medium min-w-0">
            <a href="{{ route('clients.index') }}" class="text-[#E569B6] hover:text-[#C94A9A]">Clients</a>
            <span class="text-[#cbd5e1]">›</span>
            <span class="text-[#64748b] truncate">{{ $client->first_name }} {{ $client->last_name }}</span>
        </div>
        @if(!empty($driveSync['allowed']) && !empty($driveSync['canEdit']))
            <button type="button"
                    class="shrink-0 inline-flex items-center gap-1.5 rounded-lg border border-[#c7d7ee] bg-white px-3 py-1.5 text-[12px] font-bold text-[#E569B6] hover:bg-[#f0fdfa] transition"
                    @click="$dispatch('open-chart-drive-sync')">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3.5 h-3.5" aria-hidden="true"><path d="M12 16V4M8 8l4-4 4 4M4 14v4a2 2 0 002 2h12a2 2 0 002-2v-4" stroke-linecap="round" stroke-linejoin="round"/></svg>
                Sync from Drive
            </button>
        @endif
    </div>

    {{-- Flash --}}
    @if(session('success'))
        <div x-data="{show:true}" x-show="show" x-transition class="mb-4 flex items-center justify-between gap-3 rounded-xl border border-[#d1fadf] bg-[#ecfdf3] px-4 py-3 text-sm font-semibold text-[#067647]">
            <span>{{ session('success') }}</span>
            <button @click="show=false" class="text-[#067647]/60 hover:text-[#067647]">&times;</button>
        </div>
    @endif
    @if(session('error'))
        <div x-data="{show:true}" x-show="show" x-transition class="mb-4 flex items-center justify-between gap-3 rounded-xl border border-[#fee4e2] bg-[#fef3f2] px-4 py-3 text-sm font-semibold text-[#d92d20]">
<span>{{ session('error') }}</span>
<button @click="show=false" class="text-[#d92d20]/60 hover:text-[#d92d20]">&times;</button>
</div>
@endif
@if(session('status'))
<div x-data="{show:true}" x-show="show" x-transition class="mb-4 flex items-center justify-between gap-3 rounded-xl border border-[#d1fadf] bg-[#ecfdf3] px-4 py-3 text-sm font-semibold text-[#067647]">
<span>{{ session('status') }}</span>
<button @click="show=false" class="text-[#067647]/60 hover:text-[#067647]">&times;</button>
</div>
@endif
@if(session('warning'))
<div x-data="{show:true}" x-show="show" x-transition class="mb-4 flex items-center justify-between gap-3 rounded-xl px-4 py-3 text-sm font-semibold" style="border:1px solid #fedf89;background:#fffaeb;color:#b54708">
<span>{{ session('warning') }}</span>
<button @click="show=false" style="color:#b54708;opacity:.6">&times;</button>
</div>
@endif

    {{-- ── Header card ────────────────────────────────────────────────────── --}}
    <div class="voldhide" style="display:none"><div class="rounded-2xl border border-card-border bg-card p-6 mb-4">
        <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-5">
            <div class="flex items-start gap-4">
                <div class="shrink-0 flex flex-col items-center gap-1.5">
                    <div class="w-[68px] h-[68px] rounded-full overflow-hidden border-2 border-white shadow-sm bg-[#E569B6] flex items-center justify-center">
                        @if($client->photoUrl())
                            <img src="{{ $client->photoUrl() }}" class="w-full h-full object-cover" alt="">
                        @else
                            <span class="text-white text-lg font-bold tracking-wide">{{ strtoupper(mb_substr($client->first_name ?? '', 0, 1).mb_substr($client->last_name ?? '', 0, 1)) ?: '?' }}</span>
                        @endif
                    </div>
                    <button type="button" @click="scanIdOpen = true" class="inline-flex items-center gap-1 text-[11px] font-bold text-[#E569B6] hover:text-[#C94A9A]">
                        <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="12" r="2"/><path d="M14 10h4M14 14h4"/></svg>
                        Scan ID
                    </button>
                </div>
                <div>
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <h1 class="text-xl font-extrabold text-[#0f172a] tracking-tight">{{ $client->first_name }} {{ $client->last_name }}</h1>
                        <button type="button" @click="changeStatusOpen = true" class="group inline-flex items-center gap-1.5 font-semibold rounded-full border whitespace-nowrap text-[11px] px-2.5 py-0.5 transition-all hover:ring-2 hover:ring-offset-1
                            @if($statusTone === 'green') bg-[#ecfdf3] text-[#067647] border-[#d1fadf] hover:ring-[#d1fadf]
                            @elseif($statusTone === 'amber') bg-[#fff8eb] text-[#b54708] border-[#fdecc8] hover:ring-[#fdecc8]
                            @elseif($statusTone === 'red') bg-[#fef3f2] text-[#d92d20] border-[#fee4e2] hover:ring-[#fee4e2]
                            @elseif($statusTone === 'blue') bg-[#eff4ff] text-[#E569B6] border-[#dbe6ff] hover:ring-[#dbe6ff]
                            @else bg-[#f1f5f9] text-[#475569] border-[#e2e8f0] hover:ring-[#e2e8f0]
                            @endif">
                            {{ $statusName }}
                            <svg class="w-3 h-3 opacity-60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
                        </button>
                        <x-ui.pill :variant="$program === 'DHS' ? 'indigo' : 'blue'">{{ $program }}</x-ui.pill>
                        @php $covHeader = $client->coverageStatus(); @endphp
                        <x-ui.pill :variant="$covHeader['tone'] === 'green' ? 'green' : ($covHeader['tone'] === 'red' ? 'red' : 'amber')"
                            title="Coverage: {{ $covHeader['label'] }}@if($covHeader['checked_at']) · checked {{ \Carbon\Carbon::parse($covHeader['checked_at'])->format('M j, Y') }}@endif · recorded eligibility: {{ $client->eligibility_result ?: '—' }} · managed on Demographics & Eligibility">{{ $covHeader['label'] }}</x-ui.pill>
                        @if($auth['tone'] === 'amber')
                            <x-ui.pill variant="amber">PA expires in {{ $auth['days'] }} days</x-ui.pill>
                        @elseif($auth['tone'] === 'red')
                            <x-ui.pill variant="red">PA expired</x-ui.pill>
                        @endif
                        @if($client->status_needs_attention)
                            <x-ui.pill variant="red" title="Stuck in {{ $statusName }} for {{ $client->days_in_current_status }} days">⚠ Stuck {{ $client->days_in_current_status }}d in {{ $statusName }}</x-ui.pill>
                        @endif
                        @unless($caregiver)
                            <x-ui.pill variant="red" title="No caregiver is assigned — assign one on the Caregiver Assignment tab.">⚠ Needs caregiver</x-ui.pill>
                        @endunless
                    </div>
                    <div class="flex flex-wrap items-center gap-x-5 gap-y-1 mt-2 text-sm text-[#475569]">
                        <span><span class="font-semibold text-[#0f172a]">DOB</span> {{ $client->dob ? \Carbon\Carbon::parse($client->dob)->format('m/d/Y') : '—' }}@if($age) · Age {{ $age }}@endif</span>
                        <span><span class="font-semibold text-[#0f172a]">Medicaid</span> {{ $client->member_id ?: '—' }}</span>
                    </div>
                    <div class="flex flex-wrap items-center gap-x-5 gap-y-1 mt-1 text-sm text-[#475569]">
                        <span><span class="font-semibold text-[#0f172a]">{{ $workerLabel }}</span> {{ $workerName }}</span>
                        <span><span class="font-semibold text-[#0f172a]">Caregiver</span> {{ $caregiver ? $caregiver->first_name.' '.$caregiver->last_name : 'Unassigned' }}</span>
                        <span><span class="font-semibold text-[#0f172a]">County</span> {{ $client->county ?? '—' }}</span>
                    </div>
                </div>
            </div>

            <div class="flex items-center gap-2 flex-wrap shrink-0">
                <x-ui.btn variant="outline" size="sm" x-on:click="$dispatch('open-scan')">Scan Doc</x-ui.btn>
                <x-ui.btn variant="outline" size="sm" x-on:click="notesOpen = true">Add Note</x-ui.btn>
                @if($canSendRequest)
                    <x-ui.btn variant="outline" size="sm" x-on:click="sendRequestOpen = true">Message</x-ui.btn>
                @endif
                <x-ui.btn variant="outline" size="sm" x-on:click="switchTab('authorization')">View Authorization</x-ui.btn>
                <x-ui.btn variant="primary" size="sm" x-on:click="$dispatch('open-ai-panel')">Daily brief</x-ui.btn>
            </div>
        </div>
    </div>

    {{-- ── Scan ID modal (item 1) — files the ID in Documents and sets the photo ── --}}
    <div x-show="scanIdOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="scanIdOpen = false"></div>
        <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-md p-6" @click.stop x-data="{ fileName: '' }">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-base font-bold text-[#0f172a]">Scan ID — {{ $client->first_name }} {{ $client->last_name }}</h3>
                <button type="button" @click="scanIdOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
            </div>
            <form method="POST" action="{{ route('clients.scan-id', $client->id) }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <label class="block rounded-xl border-2 border-dashed border-[#c7d7ee] bg-[#f7faff] px-4 py-6 text-center cursor-pointer hover:border-[#94a3b8]">
                    <svg class="w-6 h-6 mx-auto text-[#E569B6] mb-1.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="8.5" cy="12" r="2"/><path d="M14 10h4M14 14h4"/></svg>
                    <div class="text-sm font-bold text-[#0f172a]" x-text="fileName || 'Choose ID (PDF, JPG, PNG)'"></div>
                    <input type="file" name="id_document" required class="hidden" accept=".pdf,.jpg,.jpeg,.png" @change="fileName = $event.target.files[0]?.name || ''">
                </label>
                <div class="flex items-center justify-end gap-3">
                    <button type="button" @click="scanIdOpen = false" class="px-4 py-2 text-sm font-semibold text-[#475569] border border-[#e2e8f0] rounded-[9px] hover:bg-gray-50 transition">Cancel</button>
                    <button type="submit" :disabled="!fileName" :class="fileName ? 'bg-[#E569B6] hover:bg-[#C94A9A]' : 'bg-[#cbd5e1] cursor-not-allowed'" class="px-5 py-2 text-sm font-semibold text-white rounded-[9px] transition shadow-sm">Upload ID</button>
                </div>
            </form>
        </div>
    </div>

    {{-- ── Quick note modal — banner shortcut to add a note without leaving the page ── --}}
    <div x-show="notesOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4" @keydown.escape.window="notesOpen = false">
        <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="notesOpen = false"></div>
        <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-md p-6" @click.stop x-data="{ pin: false }">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-base font-bold text-[#0f172a]">Add note — {{ $client->first_name }} {{ $client->last_name }}</h3>
                <button type="button" @click="notesOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
            </div>
            <form method="POST" action="{{ route('clients.notes.store', $client->id) }}" class="space-y-4">
                @csrf
                <textarea name="body" rows="4" required
                    placeholder="Add a note about {{ $client->first_name }}…"
                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm text-[#0f172a] outline-none focus:border-[#E569B6] resize-none placeholder-[#94a3b8]"></textarea>
                <div class="flex items-center gap-2 flex-wrap">
                    <div class="relative">
                        <select name="category" class="appearance-none text-sm font-semibold text-[#475569] bg-white border border-card-border rounded-[8px] pl-3 pr-7 py-1.5 outline-none focus:border-[#E569B6] cursor-pointer">
                            <option>General</option><option>Reminder</option><option>Concern</option><option>Approval</option>
                        </select>
                        <svg class="w-3 h-3 text-[#94a3b8] absolute right-2 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                    </div>
                    <label @click="pin = !pin" :class="pin ? 'border-[#E569B6] text-[#E569B6] bg-[#eff4ff]' : 'border-card-border text-[#475569] bg-white hover:border-[#94a3b8]'" class="inline-flex items-center gap-1.5 text-sm font-semibold rounded-[8px] px-2.5 py-1.5 border cursor-pointer">
                        <input type="checkbox" name="is_pinned" value="1" class="hidden" :checked="pin">
                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 17v5M9 10.76V4a1 1 0 0 1 1-1h4a1 1 0 0 1 1 1v6.76a2 2 0 0 0 .59 1.41l1.7 1.7A1 1 0 0 1 17.59 16H6.41a1 1 0 0 1-.7-1.71l1.7-1.7A2 2 0 0 0 8 11.18"/></svg>Pin
                    </label>
                </div>
                <div class="flex items-center justify-between gap-3 pt-1">
                    <button type="button" @click="notesOpen = false; switchTab('communications')" class="text-sm font-semibold text-[#E569B6] hover:text-[#C94A9A]">Open Activity →</button>
                    <div class="flex items-center gap-2">
                        <button type="button" @click="notesOpen = false" class="px-4 py-2 text-sm font-semibold text-[#475569] border border-[#e2e8f0] rounded-[9px] hover:bg-gray-50 transition">Cancel</button>
                        <button type="submit" class="px-5 py-2 text-sm font-semibold text-white bg-[#E569B6] hover:bg-[#C94A9A] rounded-[9px] transition shadow-sm">Save note</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- ── At a glance — auto-updating status strip under the banner ────────── --}}
    @php
        $vxHasAuthDoc = $client->hasAuthorizationDocument();
        $glanceAuth = $authDetail
            ? (($authDetail->billing_code ?: 'PA').' · '.$auth['label'].($authDetail?->end_date ? ($client->program_label === 'DHS' ? ' · assess. ' : ' · exp ').\Carbon\Carbon::parse($authDetail->end_date)->format('M j, Y') : ''))
            : ($vxHasAuthDoc ? 'PDF uploaded — enter Care Detail' : 'No active authorization');
        $glanceCompStatus = $clientCompliance['status'] ?? 'No data';
        if (! $authDetail && $vxHasAuthDoc && str_starts_with(strtolower((string) $glanceCompStatus), 'no authorization')) {
            $glanceCompStatus = 'Authorization not entered';
        }
        $glanceRows = [
            ['icon' => '<rect x="4" y="3" width="16" height="18" rx="2"/><line x1="8" y1="8" x2="16" y2="8"/><line x1="8" y1="12" x2="16" y2="12"/>', 'label' => 'Authorization', 'v' => $glanceAuth],
            ['icon' => '<path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/>', 'label' => 'Compliance ('.(! empty($clientCompliance['month']) ? \Carbon\Carbon::createFromFormat('!Y-m', $clientCompliance['month'])->format('M') : now()->format('M')).')', 'v' => ($glanceCompStatus.(($clientCompliance['authorizedHours'] ?? null) ? ' · '.$clientCompliance['deliveredHours'].' / '.$clientCompliance['authorizedHours'].' hrs' : ''))],
            ['icon' => '<rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/>', 'label' => 'Billing', 'v' => ! \App\Support\Access::money() ? 'Status on the Billing tab' : ($client->claimAudits->whereIn('billing_status', ['sent','submitted','pending_payment','underpaid'])->count() ? '$'.number_format($client->claimAudits->whereIn('billing_status', ['sent','submitted','pending_payment','underpaid'])->sum('total_amount'), 2).' awaiting' : ($client->claimAudits->count() ? '$'.number_format($client->claimAudits->sum('total_amount'), 2).' billed' : ($client->billings->count() ? '$'.number_format($client->billings->sum('total_amount'), 2).' billed' : 'No claims yet')))],
            ['icon' => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>', 'label' => 'Caregiver checks', 'v' => app(\App\Services\CaregiverCheckSummary::class)->overall($caregiver)],
        ];
    @endphp
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 mb-4">
        @foreach($glanceRows as $row)
            <div class="rounded-2xl border border-card-border bg-card px-4 py-3 flex items-start gap-2.5">
                <svg class="w-4 h-4 text-[#E569B6] shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">{!! $row['icon'] !!}</svg>
                <div class="min-w-0">
                    <div class="text-[11px] font-bold text-[#94a3b8] uppercase tracking-wide">{{ $row['label'] }}</div>
                    <div class="text-sm font-semibold text-[#0f172a] leading-snug mt-0.5">{{ $row['v'] }}</div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- ── Authorization alert banner ──────────────────────────────────────── --}}
    @php
    $nextSteps = [];
    if(in_array($auth['tone'] ?? 'gray', ['amber','red'])){ $nextSteps[] = ['key'=>'authorization','label'=> ($auth['label'] ?? 'Review authorization')]; }
    foreach(($glanceRows ?? []) as $gr){
        $v = strtolower((string)($gr['v'] ?? '')); $lbl = (string)($gr['label'] ?? '');
        if(str_contains($v,'awaiting')) $nextSteps[] = ['key'=>'billing','label'=>'Billing  '.($gr['v'] ?? '')];
        if(str_contains($v,'no authorization') || str_contains($v,'incomplete') || str_contains($v,'not cleared')) $nextSteps[] = ['key'=>'compliance','label'=>'Compliance  '.($gr['v'] ?? '')];
        if(str_contains($lbl,'Caregiver') && (str_contains($v,'needs') || str_contains($v,'unassigned') || str_contains($v,'missing') || str_contains($v,'no caregiver'))) $nextSteps[] = ['key'=>'caregiver','label'=>'Assign a caregiver'];
    }
    $nextSteps = collect($nextSteps)->unique('label')->take(4)->values()->all();
@endphp
@if(count($nextSteps))
    <div style="margin-bottom:20px;border:1px solid #dbe9e4;background:#f3f8f6;border-radius:16px;padding:13px 18px">
        <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
            <span style="font-size:11px;font-weight:700;letter-spacing:.08em;color:#0B5E50;text-transform:uppercase;margin-right:2px">Next steps</span>
            @foreach($nextSteps as $st)
                <button type="button" x-on:click="switchTab('{{ $st['key'] }}')" style="display:inline-flex;align-items:center;gap:6px;background:#fff;border:1px solid #cfe3dc;color:#C94A9A;font-size:12.5px;font-weight:600;padding:6px 12px;border-radius:999px;cursor:pointer">{{ $st['label'] }}<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#C94A9A" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></button>
            @endforeach
        </div>
    </div>
@endif

    @if($auth['tone'] === 'amber' || $auth['tone'] === 'red')
        <div class="rounded-2xl border border-[#fdecc8] bg-[#fffaf0] px-5 py-3.5 mb-4 flex items-center justify-between gap-4">
            <div class="flex items-center gap-3">
                <svg class="w-5 h-5 text-[#b54708] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
                <p class="text-sm text-[#92400e] leading-relaxed">
                    @if($program === 'DHS')
                        @if($auth['days'] !== null && $auth['days'] < 0)
                            <span class="font-bold">DHS Time/Task reassessment is overdue.</span> Service continues — schedule the 6-month review; there is no PA expiry for Home Help.
                        @else
                            <span class="font-bold">DHS Time/Task reassessment due {{ $authDetail?->end_date ? \Carbon\Carbon::parse($authDetail->end_date)->format('F j, Y') : '' }}@if($auth['days'] !== null) ({{ $auth['days'] }} days)@endif.</span>
                            Reassessment every 6 months — not a prior-auth renewal.
                        @endif
                    @elseif($auth['tone'] === 'red')
                        <span class="font-bold">Prior Authorization has expired.</span> Service is paused until a new PA arrives — no billing on an expired authorization.
                    @else
                        <span class="font-bold">Prior Authorization expires {{ $authDetail?->end_date ? \Carbon\Carbon::parse($authDetail->end_date)->format('F j, Y') : '' }} ({{ $auth['days'] }} days).</span>
                        Renewal is due 2 weeks before PA end — the Authorizations agent has it queued.
                    @endif
                </p>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                @if($program === 'DHS')
                    <x-ui.btn variant="primary" size="sm" x-on:click="switchTab('authorization'); $nextTick(() => $dispatch('open-reassess'))">Request updated authorization</x-ui.btn>
                @endif
                <x-ui.btn variant="outline" size="sm" x-on:click="switchTab('authorization')">Go to Authorization</x-ui.btn>
            </div>
        </div>
    @endif

    {{-- ── Tab navigation ─────────────────────────────────────────────────── --}}
    <div class="flex items-center gap-1 overflow-x-auto no-scrollbar border-b border-[#e6eef9] mb-5">
        @foreach($tabs as $key => $label)
            <button id="tab-btn-{{ $key }}" x-on:click="switchTab('{{ $key }}')"
                :class="activeTab === '{{ $key }}' ? 'text-[#0f172a] border-[#E569B6]' : 'text-[#94a3b8] border-transparent hover:text-[#475569]'"
                class="whitespace-nowrap px-3.5 py-3 text-sm font-semibold border-b-2 transition-colors -mb-px">
                <span style="display:inline-flex;align-items:center;justify-content:center;width:20px;height:20px;margin-right:8px;border-radius:6px;font-size:11px;font-weight:700;flex-shrink:0;background:#EFF3F1;color:#C94A9A" :style="activeTab === '{{ $key }}' ? 'background:#C94A9A;color:#fff' : ''">{{ $loop->iteration }}</span>{{ $label }}
            </button>
        @endforeach
    </div>

    {{-- ── Tab panels ─────────────────────────────────────────────────────── --}}
    </div>
<div class="vchart">
  @php
    // Serenity Cares v3 — short tab labels, "Needs attention" rail list + tab dots.
    $vxShort = ['demographics' => 'Demographics', 'intake' => 'Intake', 'authorization' => 'Program & Auth', 'caregiver' => 'Caregiver', 'compliance' => 'Visits & Compliance', 'billing' => 'Billing', 'documents' => 'Documents', 'communications' => 'Activity'];
    $vxAttn = [];
    $vxTone = $auth['tone'] ?? '';
    $vxEnd = $authDetail?->end_date ? \Carbon\Carbon::parse($authDetail->end_date)->format('M j, Y') : null;
    if ($vxTone === 'red') {
        $vxAttn[] = ['k' => 'authorization', 'c' => 'c', 't' => 'Authorization expired', 's' => $vxEnd ? $vxEnd.' · '.abs((int) ($auth['days'] ?? 0)).' days ago' : 'Request an updated authorization', 'i' => 'alert'];
    } elseif ($vxTone === 'amber') {
        $vxReassess = str_contains(strtolower((string) ($auth['label'] ?? '')), 'reassess');
        $vxAttn[] = [
            'k' => 'authorization',
            'c' => 'w',
            't' => $vxReassess ? 'Reassessment due' : 'Authorization expiring',
            's' => ($auth['label'] ?? '').($vxEnd ? ' · '.$vxEnd : ''),
            'i' => 'alert',
        ];
    } elseif ($vxTone === 'gray') {
        // Document filed ≠ CareDetail entered. If a PA / Time & Task PDF is on
        // file, steer staff to Program & Auth instead of "upload again".
        if ($vxHasAuthDoc ?? $client->hasAuthorizationDocument()) {
            $vxAttn[] = ['k' => 'authorization', 'c' => 'w', 't' => 'Authorization not entered', 's' => 'PA / Time & Task uploaded — open Program & Auth to create the care detail', 'i' => 'alert'];
        } else {
            $vxAttn[] = ['k' => 'authorization', 'c' => 'w', 't' => 'No authorization on file', 's' => 'Add the Time & Task sheet or PA', 'i' => 'alert'];
        }
    }
    $vxComp = (string) ($glanceRows[1]['v'] ?? '');
    if ($vxComp !== '' && ! preg_match('/clear|complete|verified|paid|no data/i', $vxComp)) {
        $vxAttn[] = ['k' => 'compliance', 'c' => 'w', 't' => $glanceRows[1]['label'] ?? 'Compliance', 's' => $vxComp, 'i' => 'heart'];
    }
    $vxBill = (string) ($glanceRows[2]['v'] ?? '');
    if (str_contains(strtolower($vxBill), 'awaiting')) {
        $vxAttn[] = ['k' => 'billing', 'c' => 'w', 't' => 'Billing', 's' => $vxBill.' payment', 'i' => 'dollar'];
    }
    if (! $caregiver) {
        $vxAttn[] = ['k' => 'caregiver', 'c' => 'c', 't' => 'Needs caregiver', 's' => 'Assign one on the Caregiver tab', 'i' => 'user'];
    } else {
        $vxChk = (string) ($glanceRows[3]['v'] ?? '');
        if ($vxChk !== '' && preg_match('/pending|due|expired|missing|progress|flag|not on file/i', $vxChk)) {
            $vxAttn[] = ['k' => 'caregiver', 'c' => 'w', 't' => 'Caregiver checks', 's' => $vxChk, 'i' => 'search'];
        }
    }
    $vxFlags = [];
    foreach ($vxAttn as $vxA) { if (! isset($vxFlags[$vxA['k']]) || $vxA['c'] === 'c') { $vxFlags[$vxA['k']] = $vxA['c']; } }
    $vxIco = [
        'alert' => '<circle cx="12" cy="12" r="9"/><path d="M12 8v5M12 16.5h.01"/>',
        'heart' => '<path d="M12 20s-7-4.4-7-10a4 4 0 017-2.6A4 4 0 0119 10c0 5.6-7 10-7 10z"/>',
        'dollar' => '<path d="M12 3v18M16.5 7.5c-.8-1.3-2.4-2-4.5-2-2.6 0-4 1.3-4 3s1.4 2.6 4 3 4 1.5 4 3.3-1.6 3.2-4.2 3.2c-2.1 0-3.8-.8-4.6-2.2"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21c.8-4 4-6 8-6s7.2 2 8 6"/>',
        'search' => '<circle cx="11" cy="11" r="6.5"/><path d="M16 16l4 4"/>',
        'check' => '<path d="M5 12l5 5 9-10"/>',
    ];
@endphp
<div class="snavtop" role="tablist">
    @foreach($tabs as $k => $lbl)
    <button type="button" x-on:click="switchTab('{{ $k }}')" :aria-selected="activeTab === '{{ $k }}' ? 'true':'false'"><span class="ix">{{ sprintf('%02d',$loop->iteration) }}</span>{{ $vxShort[$k] ?? $lbl }}@isset($vxFlags[$k])<span class="vx-flag {{ $vxFlags[$k] === 'c' ? 'c' : '' }}" title="Needs attention"></span>@endisset</button>
    @endforeach
  </div>
  <div class="ws">
    <aside class="prail">
      <div class="pcard">
        <div class="top">
          <svg class="arc" viewBox="0 0 200 200" fill="none" stroke="rgba(255,255,255,.18)" stroke-width="2"><circle cx="140" cy="60" r="46"/><circle cx="140" cy="60" r="68"/><circle cx="140" cy="60" r="90"/></svg>
          @if($client->photoUrl())
            <span class="av" style="padding:0;overflow:hidden"><img src="{{ $client->photoUrl() }}" alt="" style="width:100%;height:100%;object-fit:cover"></span>
          @else
            <span class="av">{{ strtoupper(mb_substr($client->first_name,0,1).mb_substr($client->last_name,0,1)) }}</span>
          @endif
          <h2>{{ $client->first_name }} {{ $client->last_name }}</h2>
          <div class="sub">@if($client->dob)DOB {{ \Carbon\Carbon::parse($client->dob)->format('m/d/Y') }} · Age {{ \Carbon\Carbon::parse($client->dob)->age }} · @endif{{ $client->county ? $client->county.' County' : '' }}</div>
          <div class="tags">
            <span class="tg amber">{{ $statusName }}</span>
            @if(!empty($program))<span class="tg">{{ $program }}</span>@endif
            @isset($covHeader)<span class="tg">{{ $covHeader['label'] }}</span>@endisset
          </div>
        </div>
        <div class="facts">
          <div class="pfact"><span class="k">Medicaid</span><span class="v tnum">{{ $client->member_id ?: '—' }}</span></div>@if($caregiver)<div class="pfact"><span class="k">Caregiver</span><span class="v">{{ $caregiver->first_name }} {{ $caregiver->last_name }}</span></div>@endif
          <div class="pfact"><span class="k">Phone</span><span class="v tnum">{{ $client->phone ?: '—' }}</span></div>
          @if($client->emergency_name)<div class="pfact"><span class="k">Emergency</span><span class="v">{{ $client->emergency_name }}{{ $client->emergency_relationship ? ' · '.$client->emergency_relationship : '' }}</span></div>@endif
        </div>
        <div class="qa">
          <button class="b" x-on:click="scanIdOpen = true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="14" rx="2"/></svg>Scan</button>
          <button class="b" x-on:click="notesOpen = true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 5v14M5 12h14" stroke-linecap="round"/></svg>Note</button>
          <button class="b pri" x-on:click="switchTab('authorization')"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 12a8 8 0 11-2.3-5.6M20 4v4h-4" stroke-linecap="round" stroke-linejoin="round"/></svg>Auth</button>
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
      <div class="shead"><h1 x-text="tabs[activeTab] || 'Client details'"></h1><p style="margin:4px 0 0;font-size:13.5px;color:#54655F" x-text="tabDescs[activeTab] || ''"></p></div>
@include('pages.clients.tabs.demographics')
    @include('pages.clients.tabs.intake')
    @include('pages.clients.tabs.authorization')
    @include('pages.clients.tabs.caregiver')
    @include('pages.clients.tabs.compliance')
    @if(\App\Support\Access::money()) @include('pages.clients.tabs.billing') @else @include('pages.billing-status.client-tab') @endif
    @include('pages.clients.tabs.documents')
    @include('pages.clients.tabs.communications')
    @include('pages.clients.tabs.schedule')
    @include('pages.clients.tabs.notes')
    @include('pages.clients.tabs.audit')
</div></div></div>
{{-- Command palette (Cmd/Ctrl+K) --}}
<style>
[x-cloak]{display:none!important}
.vk-ov{position:fixed;inset:0;z-index:999999;display:flex;align-items:flex-start;justify-content:center;padding:12vh 16px 0;background:rgba(8,20,18,.5)}
.vk-card{width:100%;max-width:520px;background:#fff;border-radius:16px;box-shadow:0 24px 70px rgba(0,0,0,.35);border:1px solid #e6eae8;overflow:hidden}
.vk-hd{display:flex;align-items:center;gap:8px;padding:12px 16px;border-bottom:1px solid #DCEAE5}
.vk-in{flex:1;border:0;outline:none;font-size:14px;color:#3f1830;background:transparent}
.vk-in::placeholder{color:#94a3b8}
.vk-kbd{font-size:10px;color:#94a3b8;border:1px solid #e6eae8;border-radius:5px;padding:2px 6px}
.vk-list{max-height:320px;overflow-y:auto;padding:8px 0}
.vk-it{width:100%;text-align:left;padding:10px 16px;font-size:14px;color:#122420;display:flex;align-items:center;gap:12px;background:transparent;border:0;cursor:pointer}
.vk-it:hover{background:#EFF3F1}
.vk-num{width:24px;height:24px;border-radius:7px;background:#EFF3F1;color:#C94A9A;font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0}
.vk-ft{padding:9px 16px;border-top:1px solid #DCEAE5;font-size:11px;color:#94a3b8}
</style>
<template x-teleport="body">
  <div x-data="{ open:false, q:'', tabs: @js($tabs) }"
       x-on:keydown.window="(($event.key==='k'||$event.key==='K')&&($event.metaKey||$event.ctrlKey))&&($event.preventDefault(),open=true,q='',$nextTick(()=>$refs.ci&&$refs.ci.focus()))"
       x-on:keydown.escape.window="open=false" x-show="open" x-cloak class="vk-ov" x-on:click.self="open=false">
    <div class="vk-card">
      <div class="vk-hd">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#C94A9A" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4-4"/></svg>
        <input x-ref="ci" x-model="q" type="text" placeholder="Jump to a section..." class="vk-in" x-on:keydown.enter="let k=Object.keys(tabs).find(k=>tabs[k].toLowerCase().includes(q.toLowerCase())); if(k){document.getElementById('tab-btn-'+k).click();open=false}">
        <span class="vk-kbd">ESC</span>
      </div>
      <div class="vk-list">
        <template x-for="(label,key) in tabs" :key="key">
          <button x-show="label.toLowerCase().includes(q.toLowerCase())" x-on:click="document.getElementById('tab-btn-'+key).click();open=false" class="vk-it">
            <span class="vk-num" x-text="Object.keys(tabs).indexOf(key)+1"></span>
            <span x-text="label"></span>
          </button>
        </template>
      </div>
      <div class="vk-ft">Press Cmd/Ctrl-K anytime to jump between sections</div>
    </div>
  </div>
</template>


    {{-- ── Change Status modal ───────────────────────────────────────────── --}}
    <template x-teleport="body">
        <div x-show="changeStatusOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4"
             x-data="{
                 selected: null,
                 reasons: {
                     'Discharged': ['Moved out of service area','Entered facility','Lost eligibility','Client request'],
                     'Denied':     ['Determination denied','Ineligible','Program criteria not met','Administrative denial'],
                     'On Hold':    ['Authorization expired','Care paused','Traveling','Client requested hold'],
                     'Recovery':   ['Hospitalized','Short-term rehab','Expected to return'],
                     'Pending':    ['Re-enrollment','Awaiting DHS/MICH determination'],
                     'Active':     ['Care resumed','Recovery complete','Authorization approved'],
                     'Deceased':   []
                 },
                 effects: {
                     'Discharged': [
                         'Billing stops — no new claims after the last service date.',
                         '{{ $caregiver ? $caregiver->first_name." ".$caregiver->last_name."\'s" : "The caregiver\'s" }} assignment to this client is ended (they stay Active for other clients).',
                         '{{ $client->first_name }} drops off the active roster and this month\'s invoice sheet.',
                         'Open authorization is closed; renewal queue item is cancelled.',
                         'Chart is retained read-only and archived — nothing is deleted.'
                     ],
                     'Deceased': [
                         'Billing stops — no new claims after the date of death.',
                         '{{ $caregiver ? $caregiver->first_name." ".$caregiver->last_name."\'s" : "The caregiver\'s" }} assignment is ended immediately.',
                         '{{ $client->first_name }} drops off the active roster.',
                         'A death record is filed; the chart is archived read-only.'
                     ],
                     'Denied': [
                         'No care is authorized.',
                         'This case escalates with the denial reason attached.',
                         'A denial notice should be sent to the client.'
                     ],
                     'On Hold': [
                         'Billing pauses — no new claims while on hold.',
                         '{{ $caregiver ? $caregiver->first_name." ".$caregiver->last_name : "The caregiver" }} keeps the assignment but no new visits are billed.',
                         '{{ $client->first_name }} stays on the active roster flagged as On Hold.'
                     ]
                 },
                 dotColor: {
                     'Pending':    '#94a3b8',
                     'Active':     '#C94A9A',
                     'On Hold':    '#d97706',
                     'Recovery':   '#E569B6',
                     'Discharged': '#dc2626',
                     'Deceased':   '#94a3b8',
                     'Denied':     '#dc2626'
                 },
                 get actionLabel() {
                     const m = {'Discharged':'Confirm Discharge','Denied':'Confirm Denial','Deceased':'Mark as Deceased','On Hold':'Place on Hold','Recovery':'Move to Recovery','Pending':'Move to Pending','Active':'Activate'};
                     return m[this.selected] || 'Confirm Change';
                 },
                 get showLastServiceDate() { return ['Discharged','Deceased'].includes(this.selected); },
                 get showEffects()         { return this.effects[this.selected]?.length > 0; },
                 get effectsClass()        { return ['Discharged','Deceased'].includes(this.selected) ? 'border-[#fecaca] bg-[#fef2f2] text-[#b42318]' : 'border-[#fdecc8] bg-[#fff8eb] text-[#92400e]'; },
                 get effectsIcon()         { return ['Discharged','Deceased'].includes(this.selected) ? '#dc2626' : '#d97706'; }
             }">
            <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="changeStatusOpen = false; selected = null"></div>
            <div class="relative w-full max-w-xl bg-white rounded-[20px] shadow-2xl overflow-hidden max-h-[90vh] flex flex-col" @click.stop>

                {{-- Header --}}
                <div class="px-7 py-5 border-b border-[#eef2f9] flex justify-between items-start shrink-0">
                    <div>
                        <h3 class="text-lg font-bold text-[#0f172a]">Change Status — {{ $client->first_name }} {{ $client->last_name }}</h3>
                        <p class="text-sm text-[#64748b] mt-0.5">Client
                            @if($program !== '—') · {{ $program }}@endif
                            @if($coordinator?->name) · {{ $coordinator->name }}@endif
                            @if($caregiver)
                                · Caregiver: {{ $caregiver->first_name }} {{ $caregiver->last_name }}@if($client->lives_with_caregiver) (live-in)@endif
                            @endif
                        </p>
                    </div>
                    <button type="button" @click="changeStatusOpen = false; selected = null"
                        class="w-8 h-8 rounded-full border border-[#eef2f9] flex items-center justify-center text-[#94a3b8] hover:bg-[#f8fafc] shrink-0">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </button>
                </div>

                {{-- Scrollable body --}}
                <form method="POST" action="{{ route('clients.change-status', $client->id) }}" class="overflow-y-auto flex-1">
                    @csrf
                    <div class="px-7 py-5 space-y-5">

                        {{-- Current Status --}}
                        <div>
                            <p class="text-xs font-bold text-[#94a3b8] uppercase tracking-wider mb-2">Current Status</p>
                            <div class="flex items-center gap-3 rounded-xl border border-[#e2e8f0] bg-[#f8fafc] px-4 py-3">
                                <x-ui.pill :variant="$statusTone">{{ $statusName }}</x-ui.pill>
                                @if($statusSinceFormatted)
                                    <span class="text-sm text-[#64748b]">since {{ $statusSinceFormatted }}</span>
                                @endif
                            </div>
                        </div>

                        {{-- Change To grid --}}
                        <div>
                            <p class="text-xs font-bold text-[#94a3b8] uppercase tracking-wider mb-2.5">Change To <span class="text-[#dc2626]">*</span></p>
                            <div class="grid grid-cols-2 gap-2">
                                @php
                                    // Tone keyword (stored on each Status.color) → dot + selected-state
                                    // styles. Custom statuses fall back to a neutral grey.
                                    $toneDot = ['gray'=>'#94a3b8','blue'=>'#E569B6','green'=>'#C94A9A','amber'=>'#d97706','red'=>'#dc2626'];
                                    $toneSel = [
                                        'gray'  => 'border-[#94a3b8] bg-[#f8fafc] ring-1 ring-[#94a3b8]',
                                        'blue'  => 'border-[#E569B6] bg-[#eff4ff] ring-1 ring-[#E569B6]',
                                        'green' => 'border-[#E569B6] bg-[#ecfdf3] ring-1 ring-[#E569B6]',
                                        'amber' => 'border-[#d97706] bg-[#fff8eb] ring-1 ring-[#d97706]',
                                        'red'   => 'border-[#dc2626] bg-[#fef2f2] ring-1 ring-[#dc2626]',
                                    ];
                                    // Short hint shown for statuses that require a follow-up determination.
                                    $statusHints = ['Pending'=>'indetermination','On Hold'=>'indetermination'];
                                @endphp
                                @foreach($clientStatuses as $status)
                                    @php
                                        $sName = $status->name;
                                        $tone  = in_array($status->color, ['gray','blue','green','amber','red']) ? $status->color : 'gray';
                                        $sNote = $statusHints[$sName] ?? '';
                                    @endphp
                                    <button type="button"
                                        @click="selected = @js($sName)"
                                        :class="selected === @js($sName) ? '{{ $toneSel[$tone] }}' : 'border-[#e2e8f0] bg-white hover:border-[#cbd5e1] hover:bg-[#f8fafc]'"
                                        class="flex items-center gap-3 rounded-xl border px-4 py-3 text-left transition-all">
                                        <span class="w-2 h-2 rounded-full shrink-0" style="background:{{ $toneDot[$tone] }}"></span>
                                        <span class="text-sm font-semibold text-[#0f172a]">{{ $sName }}</span>
                                        @if($sNote)
                                            <span class="text-xs text-[#94a3b8] ml-auto">{{ $sNote }}</span>
                                        @endif
                                    </button>
                                @endforeach
                            </div>
                            <input type="hidden" name="to_status" :value="selected">
                        </div>

                        {{-- Effects box --}}
                        <div x-show="showEffects" x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0" class="rounded-xl border p-4" :class="effectsClass">
                            <div class="flex items-center gap-2 mb-2.5">
                                <svg class="w-4 h-4 shrink-0" viewBox="0 0 24 24" fill="none" :stroke="effectsIcon" stroke-width="2"><path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                                <span class="text-sm font-bold" x-text="`What happens when you change to ${selected}`"></span>
                            </div>
                            <ul class="space-y-1.5 list-none pl-1">
                                <template x-for="item in (effects[selected] || [])" :key="item">
                                    <li class="flex items-start gap-2 text-sm">
                                        <span class="mt-1.5 w-1.5 h-1.5 rounded-full bg-current shrink-0 opacity-60"></span>
                                        <span x-text="item"></span>
                                    </li>
                                </template>
                            </ul>
                        </div>

                        {{-- Effective Date + Last Service Date --}}
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-bold text-[#0f172a] uppercase tracking-wider mb-1.5">Effective Date <span class="text-[#dc2626]">*</span></label>
                                <div class="relative">
                                    <input type="date" name="effective_date" required
                                        value="{{ now()->toDateString() }}"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm bg-white outline-none focus:border-[#E569B6] focus:ring-1 focus:ring-[#E569B6]">
                                </div>
                            </div>
                            <div x-show="showLastServiceDate" x-transition>
                                <label class="block text-xs font-bold text-[#0f172a] uppercase tracking-wider mb-1.5">Last Service Date</label>
                                <input type="date" name="last_service_date"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm bg-white outline-none focus:border-[#E569B6] focus:ring-1 focus:ring-[#E569B6]">
                            </div>
                        </div>

                        {{-- Reason --}}
                        <div x-show="selected && reasons[selected]?.length > 0" x-transition>
                            <label class="block text-xs font-bold text-[#0f172a] uppercase tracking-wider mb-1.5">Reason <span class="text-[#dc2626]">*</span></label>
                            <select name="reason" class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm bg-white outline-none focus:border-[#E569B6] focus:ring-1 focus:ring-[#E569B6]">
                                <option value="">Select a reason</option>
                                <template x-for="r in (reasons[selected] || [])" :key="r">
                                    <option :value="r" x-text="r"></option>
                                </template>
                            </select>
                        </div>

                        {{-- Note --}}
                        <div>
                            <label class="block text-xs font-bold text-[#0f172a] uppercase tracking-wider mb-1.5">Note <span class="text-[#94a3b8] font-normal">(optional)</span></label>
                            <textarea name="note" rows="2" placeholder="Internal context, e.g. confirmed by phone…"
                                class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-1 focus:ring-[#E569B6] resize-none"></textarea>
                        </div>

                    </div>

                    {{-- Footer --}}
                    <div class="px-7 py-4 border-t border-[#eef2f9] flex items-center justify-between gap-3 shrink-0 bg-white">
                        <span class="text-sm font-semibold text-[#94a3b8]" x-show="selected">
                            Status: {{ $statusName }} →
                            <span x-text="selected" class="text-[#0f172a]"></span>
                        </span>
                        <div class="flex items-center gap-2 ml-auto">
                            <button type="button" @click="changeStatusOpen = false; selected = null"
                                class="px-4 py-2 rounded-[9px] border border-[#e2e8f0] bg-white text-sm font-semibold text-[#475569] hover:border-[#94a3b8] transition-colors">
                                Cancel
                            </button>
                            <button type="submit" :disabled="!selected"
                                :class="selected ? 'bg-[#E569B6] hover:bg-[#C94A9A] text-white' : 'bg-[#e2e8f0] text-[#94a3b8] cursor-not-allowed'"
                                class="px-5 py-2 rounded-[9px] text-sm font-semibold transition-colors flex items-center gap-2">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                                <span x-text="actionLabel">Confirm Change</span>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- ── Send Request modal (wired to requests.store) ───────────────────── --}}
    @if($canSendRequest)
    <template x-teleport="body">
        <div x-show="sendRequestOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4">
            <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="sendRequestOpen = false"></div>
            <div class="relative w-full max-w-lg bg-white rounded-[20px] shadow-2xl overflow-hidden" @click.stop>
                <div class="px-7 py-5 border-b border-[#eef2f9] flex justify-between items-start">
                    <div>
                        <h3 class="text-lg font-bold text-[#0f172a]">Send Request</h3>
                        <p class="text-sm text-[#64748b] mt-0.5">Select a template to send for {{ $client->first_name }} {{ $client->last_name }}.</p>
                    </div>
                    <button type="button" @click="sendRequestOpen = false" class="w-8 h-8 rounded-full border border-[#eef2f9] flex items-center justify-center text-[#94a3b8] hover:bg-[#f8fafc]">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </button>
                </div>
                <form method="POST" action="{{ route('requests.store', $client->id) }}" class="p-7 space-y-4">
                    @csrf
                    <div>
                        <label class="block text-sm font-bold text-[#0f172a] mb-1.5">Request template</label>
                        <select name="request_template_id" required class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm bg-white outline-none focus:border-[#E569B6]">
                            <option value="">Select template</option>
                            @foreach($requestTemplates as $template)
                                <option value="{{ $template->id }}">{{ $template->name }} ({{ ucfirst(str_replace('_', ' ', $template->recipient_type)) }})</option>
                            @endforeach
                        </select>
                        @if($requestTemplates->isEmpty())
                            <p class="text-xs text-[#b54708] mt-1.5">No active templates available. An administrator can add them under Request Templates.</p>
                        @endif
                    </div>
                    <div>
                        <label class="block text-sm font-bold text-[#0f172a] mb-1.5">Override email (optional)</label>
                        <input type="email" name="recipient_email" placeholder="For custom/other templates" class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6]">
                    </div>
                    <div>
                        <label class="block text-sm font-bold text-[#0f172a] mb-1.5">Internal notes (optional)</label>
                        <textarea name="notes" rows="3" class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6]"></textarea>
                    </div>
                    <div class="flex justify-end gap-2.5 pt-1">
                        <x-ui.btn variant="outline" type="button" x-on:click="sendRequestOpen = false">Cancel</x-ui.btn>
                        <x-ui.btn variant="primary" type="submit" x-bind:disabled="false">Send Request</x-ui.btn>
                    </div>
                </form>
            </div>
        </div>
    </template>
    @endif

    {{-- ── AI brief panel (Claude case summary) ───────────────────────────── --}}
    <x-ai.summary-panel :url="route('ai.client-summary', $client->id)" title="Daily brief — {{ $client->first_name }} {{ $client->last_name }}" />

    @include('pages.clients.partials.log-communication-modal')
    @include('pages.clients.partials.drive-sync-chart-modal')
</div>
@include('partials.google-maps-autocomplete')
@endsection