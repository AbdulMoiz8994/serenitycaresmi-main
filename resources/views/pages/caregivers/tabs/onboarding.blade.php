@php
    $c = $caregiver;
    $updateUrl = route('caregivers.update', $c->id);
    $recruitPresets = ['Referral','Family member','Job board','Walk-in','Agency transfer'];
    $yesNo = ['1'=>'Yes','0'=>'No'];

    // How Recruited supports a free-typed "Other" value.
    $recruitIsPreset = $c->how_recruited && in_array($c->how_recruited, $recruitPresets, true);
    $recruitChoice = $c->how_recruited ? ($recruitIsPreset ? $c->how_recruited : 'Other') : '';
    $recruitOther  = ($c->how_recruited && ! $recruitIsPreset) ? $c->how_recruited : '';

    // "At least 18" is derived from date of birth — never toggled by hand.
    $cgAge = $c->date_of_birth?->age;
    $is18Display = $c->date_of_birth
        ? ($cgAge >= 18 ? 'Yes · age '.$cgAge : 'No · age '.$cgAge)
        : 'Add date of birth on the Personal tab';

    // Signed application document (most recent), if one is filed.
    $appDoc = $c->documents->whereNull('archived_at')
        ->first(fn ($d) => str_contains(strtolower((string) ($d->name ?? '')), 'signed application'));
    $appScanUrl = route('caregivers.application.scan', $c->id);
    // Services match the client profile's DHS Time & Task list (single source of truth).
    $serviceCatalog = ['Eating','Bathing','Toileting','Dressing','Grooming','Mobility','Transferring','Meal Preparation','Housework','Laundry','Shopping for Food/Meds','Medication','Travel for Shopping','Other'];
    $currentServices = $c->services ?? [];

    // Onboarding / Enrollment status — same layout as the client's status list.
    // Per-step status + append-only history live in the caregiver's metadata.
    $stepDefs = \App\Support\CaregiverOnboardingSteps::list();
    $savedSteps = (array) ($c->metadata['onboarding_steps'] ?? []);

    // Live-state default for each step (by label) so the checklist reflects reality
    // instead of always showing "Pending". A staff-set status still wins (savedSteps),
    // so this only fills steps nobody has touched yet.
    $screenState = function ($type) use ($c) {
        $s = optional($c->backgroundChecks->firstWhere('type', $type))->status;
        if (in_array($s, ['Clear', 'On file', 'Exempted'], true)) return 'complete';
        if (in_array($s, ['Submitted', 'Enrolling'], true)) return 'in_progress';
        return 'pending';
    };
    $hasAssignment = $c->assignments->isNotEmpty();
    $liveDefault = [
        'Full Application & Policies Signed' => ($appDoc || $c->application_signed_at) ? 'complete' : 'pending',
        'MSA-204 / CHAMPS Enrollment' => $c->is_champs_associated
            ? 'complete'
            : (($c->champs_status && in_array($c->champs_status, ['Submitted', 'Enrolling', 'Pending'], true)) ? 'in_progress' : 'pending'),
        'Activated & linked to client' => ($c->status === 'Active' && $hasAssignment) ? 'complete' : ($hasAssignment ? 'in_progress' : 'pending'),
        'Direct Deposit Slip' => $c->direct_deposit_last4 ? 'complete' : 'pending',
        'Add to Payroll Portal' => ($c->aw_employee_id || $c->isAccountantsWorldSynced()) ? 'complete' : 'pending',
        'ICHAT background Check' => $screenState('ICHAT'),
        'SAM.gov / OIG screening cleared' => ($screenState('SAM') === 'complete' && $screenState('OIG') === 'complete')
            ? 'complete'
            : (($screenState('SAM') !== 'pending' || $screenState('OIG') !== 'pending') ? 'in_progress' : 'pending'),
        'Set-up App for Caregiver' => $c->currentActivationCode() ? 'complete' : 'pending',
    ];

    $onbSteps = collect($stepDefs)->map(function ($def, $i) use ($savedSteps, $liveDefault) {
        $saved = $savedSteps[$i] ?? null;
        $default = $liveDefault[$def['label']] ?? 'pending';
        return array_merge($def, [
            'idx'        => $i,
            // Staff override wins; otherwise fall back to the live-derived status.
            'status'     => $saved['status'] ?? $default,
            'note'       => $saved['note'] ?? $def['sub'],
            'date'       => $saved['date'] ?? null,
            'changed_by' => $saved['changed_by'] ?? null,
            'auto'       => ! isset($saved['status']),
        ]);
    })->values();
    $onbLog = array_values((array) ($c->metadata['onboarding_step_log'] ?? []));
    $onbUpdateUrl = route('caregivers.onboarding-steps.update', $c->id);
@endphp
<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    {{-- LEFT COLUMN: summary + signed application + eligibility --}}
    <div class="space-y-5">
    {{-- Onboarding Summary --}}
    <x-caregivers.edit-panel title="Onboarding Summary" :action="$updateUrl" section="onboarding" tab="onboarding">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            {{-- How Recruited — free-types when "Other" is chosen --}}
            <div x-data="{ choice: @js($recruitChoice), other: @js($recruitOther) }">
                <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">How Recruited</label>
                <div x-show="!editing" class="px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium {{ $c->how_recruited ? 'text-[#0f172a]' : 'text-[#94a3b8]' }} break-words">{{ $c->how_recruited ?: '—' }}</div>
                <div x-show="editing" x-cloak>
                    <div class="relative">
                        <select x-model="choice" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#0f172a] outline-none appearance-none pr-9 cursor-pointer focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                            <option value="">Select</option>
                            @foreach($recruitPresets as $o)<option value="{{ $o }}">{{ $o }}</option>@endforeach
                            <option value="Other">Other</option>
                        </select>
                        <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                    </div>
                    <input x-show="choice === 'Other'" x-cloak type="text" x-model="other" placeholder="Please specify"
                        class="mt-2 w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#0f172a] outline-none placeholder-[#94a3b8] focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                    <input type="hidden" name="how_recruited" :value="choice === 'Other' ? other : choice">
                </div>
            </div>
            <x-clients.efield label="Onboarded By" name="onboarded_by" :value="$c->onboarded_by" />
            <x-clients.efield label="Application Signed" name="application_signed_at" type="date" :value="$c->application_signed_at?->format('Y-m-d')" :display="$c->application_signed_at?->format('F j, Y') ?? ''" />
            <x-clients.efield label="Status" :display="$c->status ?: '—'" hint="Set with the status control at the top of the profile." />
        </div>
    </x-caregivers.edit-panel>

    {{-- Signed Application & Policies — scanning/uploading it sets the signed date + consent --}}
    <div class="bg-white rounded-2xl border border-[#e2e8f0] p-5">
        <div class="flex items-center justify-between gap-2 mb-1 vcg-ch"><span class="vxp-ic " aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h9l4 4v14H6z"/><path d="M14 3v4h4M9 13l2 2 4-4"/></svg></span><h3 class="text-base font-bold text-[#0f172a]" style="flex:1">Signed Application &amp; Policies</h3>
            @if($c->application_signed_at)
                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-green-100 text-green-700 shrink-0">Signed · {{ $c->application_signed_at->format('M j, Y') }}</span>
            @else
                <span class="px-2.5 py-1 rounded-full text-[10px] font-bold bg-amber-100 text-amber-700 shrink-0">Not on file</span>
            @endif
        </div>
        <p class="text-[12px] text-[#64748b] mb-3 leading-relaxed">Filing it marks the application signed and records background-check consent.</p>
        @if($appDoc)
            <a href="{{ route('documents.download', $appDoc->id) }}" target="_blank" class="inline-flex items-center gap-1 text-[12px] font-bold text-[#E569B6] hover:text-[#C94A9A] mb-3">View filed application ↗</a>
        @endif
        <form method="POST" action="{{ $appScanUrl }}" enctype="multipart/form-data" x-data="{ fileName: '' }" class="flex items-center gap-2">
            @csrf
            <label class="flex-1 cursor-pointer rounded-xl border-2 border-dashed border-[#c7d7ee] bg-[#f7faff] px-4 py-3 text-center hover:border-[#94a3b8]">
                <span class="text-[12px] font-bold text-[#0f172a]" x-text="fileName || 'Choose file (PDF / image)'"></span>
                <input type="file" name="application" required class="hidden" accept=".pdf,.jpg,.jpeg,.png" @change="fileName = $event.target.files[0]?.name || ''">
            </label>
            <button type="submit" :disabled="!fileName" :class="fileName ? 'bg-[#E569B6] hover:bg-[#C94A9A]' : 'bg-[#cbd5e1] cursor-not-allowed'" class="px-4 py-2.5 text-white rounded-xl text-[12px] font-bold shrink-0 transition">Scan / upload</button>
        </form>
    </div>

    {{-- Eligibility & Disclosures --}}
    <x-caregivers.edit-panel title="Eligibility & Disclosures" :action="$updateUrl" section="eligibility" tab="onboarding">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <x-clients.efield label="At Least 18" :display="$is18Display" hint="Calculated automatically from date of birth." />
            <x-clients.efield label="Work-Eligible (I-9)" name="is_work_eligible" type="select" :options="$yesNo" :selected="$c->is_work_eligible ? '1' : '0'" dropdown :display="$c->is_work_eligible ? 'Yes — verified' : 'No'" />
            <x-clients.efield label="Background-Check Consent" name="has_background_check" type="select" :options="$yesNo" :selected="$c->has_background_check ? '1' : '0'" dropdown :display="$c->has_background_check ? 'Given' : 'Not given'" col="2" />
        </div>
        <p class="mt-3 text-[11px] text-[#94a3b8]">“At Least 18” is calculated from the date of birth. Background-check consent is auto-set to <b>Given</b> when the signed application is filed — override it above if needed.</p>
    </x-caregivers.edit-panel>
    </div>

    {{-- RIGHT COLUMN: Onboarding / Enrollment Status — same layout as the client's status list --}}
    <div x-data="cgOnboardingStatusV3({ steps: @js($onbSteps), log: @js($onbLog), updateUrl: @js($onbUpdateUrl), csrfToken: '{{ csrf_token() }}' })">
        <div class="rounded-2xl border bg-white vcg-onb">
<div x-data="{ logOpen: false }">
<div class="vcg-ch">
<span class="vxp-ic vxp-ic-g" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M5 21V4M5 4h11l-2 4 2 4H5"/></svg></span>
<h3 class="text-base font-bold text-[#0f172a]" style="flex:1">Onboarding</h3>
<button type="button" x-show="log.length" @click="logOpen = !logOpen" class="vcg-histbtn">History (<span x-text="log.length"></span>)</button>
<span class="vx-pill" :class="allComplete ? 'vx-t-green' : 'vx-t-amber'" x-text="doneCount + ' of ' + activeCount + ' complete'"></span>
</div>
<div class="vcg-prog"><i :style="'width:' + pct + '%'"></i></div>
<div x-show="logOpen" x-cloak class="mt-3 rounded-xl border border-[#E3EAE6] bg-[#F5F8F6] divide-y divide-[#E3EAE6]">
<template x-for="(l, li) in log" :key="li">
<div class="flex items-center justify-between gap-3 px-3.5 py-2 text-[12px]">
<div class="min-w-0">
<span class="font-semibold text-[#122420]" x-text="l.step_label"></span>
<span class="text-[#849790]">· <template x-if="l.from"><span><span class="text-[#BC443B]" x-text="statusLabel(l.from)"></span> → </span></template><span class="text-[#C94A9A]" x-text="statusLabel(l.to)"></span></span>
</div>
<div class="shrink-0 text-[11px] text-[#849790] whitespace-nowrap"><span x-text="l.by || 'Staff'"></span><span x-show="l.at"> · <span x-text="l.at"></span></span></div>
</div>
</template>
</div>
</div>
<div class="vcg-steps">
<template x-for="(s, i) in steps" :key="i">
<div class="vx-step">
<span class="vx-si" :class="'vx-si-' + s.status"><svg x-show="s.status === 'complete'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span>
<div class="flex-1 min-w-0">
<div class="vx-step-l" :class="s.status === 'n_a' && 'is-na'" x-text="s.label"></div>
<div class="vx-step-m" x-text="s.note"></div>
<div class="vx-step-m" x-show="s.date || s.changed_by" x-cloak><span x-show="s.date">Updated <span x-text="s.date"></span></span><span x-show="s.changed_by"> · <span x-text="s.changed_by"></span></span></div>
</div>
<select x-model="s.status" @change="setStep(i)" class="vx-stsel" :data-st="s.status" aria-label="Step status">
<option value="pending">Pending</option>
<option value="in_progress">In progress</option>
<option value="complete">Complete</option>
<option value="n_a">N/A</option>
</select>
</div>
</template>
</div>
<p class="mt-3 text-[12px] text-[#849790]">Steps start from live data (checks, CHAMPS, assignments, payroll) — set any one by hand to override.</p>
</div>
</div>

{{-- Services they can provide (editable checklist) --}}
    <div class="lg:col-span-2">
        <x-caregivers.edit-panel title="Services They Can Provide" :action="$updateUrl" section="services" tab="onboarding">
            {{-- Read-only view --}}
            <div x-show="!editing" class="vcg-chips">
@forelse($currentServices as $svc)
<span class="vcg-chip"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>{{ $svc }}</span>
@empty
<span class="text-[13px] text-[#849790]">None recorded yet — click Edit to pick services.</span>
@endforelse
</div>
            {{-- Edit view --}}
            <div x-show="editing" x-cloak class="grid grid-cols-2 md:grid-cols-4 gap-3">
                @foreach($serviceCatalog as $svc)
                    <label class="flex items-center gap-2.5 text-[13px] font-medium text-[#334155] cursor-pointer">
                        <input type="checkbox" name="services[]" value="{{ $svc }}" @checked(in_array($svc, $currentServices)) class="w-4 h-4 rounded border-[#cbd5e1] text-[#E569B6] focus:ring-[#E569B6]">
                        {{ $svc }}
                    </label>
                @endforeach
            </div>
        </x-caregivers.edit-panel>
    </div>
</div>

@push('scripts')
<script>
// Caregiver onboarding/enrollment status — same behaviour as the client's list.
if (typeof window.cgOnboardingStatusV3 !== 'function') {
    window.cgOnboardingStatusV3 = function ({ steps, log, updateUrl, csrfToken }) {
        return {
            steps: steps || [],
            log: log || [],
            statusLabel(s) { return ({ pending: 'Pending', in_progress: 'In progress', complete: 'Complete', n_a: 'N/A' })[s] || (s || '—'); },
            get activeCount() { return this.steps.filter(s => s.status !== 'n_a').length; },
get doneCount() { return this.steps.filter(s => s.status === 'complete').length; },
get pct() { return this.activeCount ? Math.round(this.doneCount / this.activeCount * 100) : 0; },
get allComplete() { return this.steps.length > 0 && this.steps.every(s => s.status === 'complete' || s.status === 'n_a'); },
            async setStep(i) {
                const s = this.steps[i];
                try {
                    const resp = await fetch(updateUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' },
                        body: JSON.stringify({ step_index: i, status: s.status, note: s.note || null })
                    });
                    const data = await resp.json();
                    if (data && data.steps && data.steps[i]) {
                        s.date = data.steps[i].date;
                        s.changed_by = data.steps[i].changed_by;
                    }
                    if (data && Array.isArray(data.log)) { this.log = data.log; }
                } catch (e) {}
            }
        };
    };
}
</script>
@endpush