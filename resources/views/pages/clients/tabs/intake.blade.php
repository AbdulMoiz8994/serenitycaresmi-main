{{-- Intake & Screening --}}
@php $updateUrl = route('clients.update', $client->id); @endphp
<div x-show="activeTab === 'intake'" x-cloak class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">

    {{-- Left column --}}
    <div class="space-y-4">
        <x-clients.edit-panel title="Referral" section="intake-referral" kv tab="intake" :action="$updateUrl">
            <div class="grid grid-cols-2 gap-x-4 gap-y-4 pt-1">
                <x-clients.efield label="Source" name="referral_source" type="select" :options="['Word of mouth (family / friend)', 'Doctor referral', 'Insurance referral', 'Internet search', 'Other']" :selected="$client->referral_source" placeholder="Select…" dropdown col="2" />
                <x-clients.efield label="Received" name="referral_received_date" type="date"
                    :value="$client->referral_received_date?->format('Y-m-d')"
                    :display="$client->referral_received_date?->format('F j, Y')" />
                <x-clients.efield label="Referred by" name="referred_by" :value="$client->referred_by" placeholder="Name or organization" />
                {{-- Currently receiving care + agency: the agency box only appears when
                     the answer is "Yes" (item 4). Custom markup so the two fields share a
                     scope; `editing` comes from the parent edit-panel. --}}
                <div class="contents" style="display:contents!important" x-data="{ recv: @js(old('currently_receiving_care', $client->currently_receiving_care ?? '')) }">
                    <div>
                        <div class="mb-1.5" x-show="editing" x-cloak><span class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">Care at intake</span></div>
                        <div x-show="!editing"><div style="display:flex;align-items:baseline;justify-content:space-between;gap:16px"><span style="color:#54655F;font-weight:500;font-size:12.5px">Care at intake</span><span style="text-align:right;font-weight:600;font-size:12.5px;color:#122420">{{ $client->currently_receiving_care ?: '—' }}</span></div></div>
                        <div x-show="editing" x-cloak>
                            <select name="currently_receiving_care" x-model="recv"
                                class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#0f172a] outline-none transition focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                <option value="">Select…</option>
                                <option value="No">No</option>
                                <option value="Yes">Yes</option>
                            </select>
                        </div>
                    </div>
                    <div x-show="recv === 'Yes'" x-cloak>
                        <x-clients.efield label="Current home care agency" name="current_home_care_agency" :value="$client->current_home_care_agency" placeholder="Which agency are they with now?" />
                    </div>
                </div>
                <x-clients.efield label="Intake by" name="intake_taken_by" :value="$client->intake_taken_by" placeholder="Staff member name" />
                {{-- Intake date defaults to today when none is on file (item A1). --}}
                <x-clients.efield label="Intake date" name="intake_date" type="date"
                    :value="$client->intake_date?->format('Y-m-d') ?? now()->format('Y-m-d')"
                    :display="$client->intake_date?->format('F j, Y') ?? now()->format('F j, Y')" />
            </div>
        </x-clients.edit-panel>

        @php $selectedServices = $client->services_requested ?? []; @endphp
        <x-clients.edit-panel title="Services Requested" section="intake-services" tab="intake" :action="$updateUrl">
            {{-- Empty marker so unchecking every box persists as "none" rather than no-op. --}}
            <input type="hidden" name="services_requested[]" value="" x-bind:disabled="!editing">
            <div x-show="!editing" class="chips" style="padding-top:4px">@forelse($selectedServices as $s)<span class="schip"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="M5 12l4 4 10-10" stroke-linecap="round" stroke-linejoin="round"/></svg>{{ $s }}</span>@empty<span style="font-size:13px;color:#849790">No services selected</span>@endforelse</div>
            <div x-show="editing" class="grid grid-cols-2 sm:grid-cols-4 gap-y-3 gap-x-3 pt-1">
                @foreach(['Eating','Bathing','Toileting','Dressing','Grooming','Mobility','Transferring','Meal Preparation','Housework','Laundry','Shopping (food / meds)','Taking Medication'] as $service)
                    <label class="flex items-center gap-2 text-sm font-medium text-[#334155] cursor-pointer">
                        <input type="checkbox" name="services_requested[]" value="{{ $service }}"
                            @checked(in_array($service, $selectedServices))
                            x-bind:disabled="!editing"
                            class="w-4 h-4 rounded-[5px] border-[#cbd5e1] text-[#E569B6] focus:ring-[#E569B6]/30 shrink-0">
                        {{ $service }}
                    </label>
                @endforeach
            </div>
        </x-clients.edit-panel>
    </div>

    {{-- Right column --}}
    <div class="space-y-4">

        {{-- Onboarding / Screening Status — interactive --}}
        @php
            $base = $client->created_at ?? now();
            $savedSteps = []; // progress now read via OnboardingProgress (label-keyed)

            // Step list is configurable per program in Admin Settings → Onboarding /
            // Screening Steps (falls back to the global list, then shipped defaults).
            // Per-client progress + who/when is tracked below via $savedSteps.
            $stepDefs = \App\Support\InsurerAddonSteps::checklistForClient($client);
        $obProgress = \App\Support\OnboardingProgress::load($client, $stepDefs);

            // Merge saved state — first 2 default to complete, rest default to pending
            $steps = collect($stepDefs)->map(function($def, $i) use ($obProgress, $client) {
                $saved = $obProgress['steps'][$def['label'] ?? ''] ?? null;
                $status = $saved['status'] ?? ($i < 2 ? 'complete' : 'pending');
                $note   = $saved['note'] ?? $def['sub'];
                $date   = $saved['date'] ?? null;
                $action = \App\Support\OnboardingActions::forLabel($def['label'] ?? '');

                // Fax history for fax steps — every fax staged for this step is logged
                // right under it (newest first), even across many faxes.
                $faxLog = [];
                if ($action && in_array($action['type'], ['fax_medical_needs', 'fax_county'], true)) {
                    $tpl = $action['type'] === 'fax_county' ? 'CountyFax' : 'MedicalNeeds';
                    $faxLog = $client->requests
                        ->filter(fn ($r) => strcasecmp((string) $r->template, $tpl) === 0)
                        ->sortByDesc('created_at')
                        ->map(fn ($r) => [
                            'to' => $r->recipient_fax ?: '—',
                            'date' => optional($r->created_at)->format('M j, Y g:i A'),
                            'status' => ucfirst((string) $r->status),
                        ])->values()->all();
                }

                return array_merge($def, [
                    'idx' => $i, 'status' => $status, 'note' => $note, 'date' => $date,
                    'changed_by' => $saved['changed_by'] ?? null,
                    'action' => $action ? ['type' => $action['type'], 'label' => $action['label'], 'url' => route($action['route'], $client->id)] : null,
                    'faxLog' => $faxLog,
                ]);
            });

            // N/A counts as resolved — it doesn't block onboarding completion.
            $allComplete    = $steps->every(fn($s) => in_array($s['status'], ['complete', 'n_a'], true));
            $currentStepIdx = $steps->search(fn($s) => ! in_array($s['status'], ['complete', 'n_a'], true));

            // --- Fax preview/edit modal configs -------------------------------
            // The two fax actions (Medical Needs → doctor, county packet → MDHHS)
            // open an editable preview popup instead of firing a blind POST, so a
            // human can confirm the recipient fax, subject and cover-sheet message
            // (and, for the county packet, see which forms are on file) before the
            // draft is staged. Everything is staged as a draft — nothing sends
            // until eFax delivery is configured.
            $clientName = trim(($client->first_name ?? '').' '.($client->last_name ?? '')) ?: 'client';
            $doctor     = $client->pcpContact();
            $asw        = $client->aswContact();

            // Same document lookup the controller uses, so the badges match what
            // faxToCounty() will actually find when it stages the packet.
            $docs = $client->relationLoaded('documents') ? $client->documents : $client->documents()->get();
            $findDoc = function (array $needles) use ($docs) {
                return (bool) $docs->first(function ($d) use ($needles) {
                    $hay = strtolower(($d->category ?? '').' '.($d->folder ?? '').' '.($d->name ?? ''));
                    foreach ($needles as $n) {
                        if (str_contains($hay, $n)) { return true; }
                    }
                    return false;
                });
            };

            $faxDefaultMessage = \App\Support\FaxCoverSheet::message();

            $faxConfigs = [
                'fax_medical_needs' => [
                    'title'      => 'Fax Medical Needs form to the doctor',
                    'url'        => route('clients.onboarding.fax-medical-needs', $client->id),
                    'coverUrl'   => route('clients.fax-cover-sheet', $client->id).'?for=medical-needs',
                    'to'         => $doctor?->name ? $doctor->name."'s office" : "Doctor's office",
                    'attn'       => $doctor?->name ?: 'Medical Records',
                    'recipient_fax' => $doctor?->fax ?: '',
                    're'         => "Adult Services Medical Needs Certification (MDHHS-6200) — {$clientName}",
                    'message'    => $faxDefaultMessage,
                    'hint'       => $doctor?->name
                                        ? 'Faxing to '.$doctor->name.'. The physician completes Section 3 and faxes it back.'
                                        : 'No primary-care physician is on file yet — add the PCP under Contacts, or enter a fax number below.',
                    'attachments' => [
                        ['label' => 'Fax cover sheet', 'present' => true],
                        ['label' => 'Blank Medical Needs form (MDHHS-6200)', 'present' => true, 'viewUrl' => route('forms.medical-needs-blank')],
                    ],
                ],
                'fax_county' => [
                    'title'      => 'Fax packet to the DHS county office',
                    'url'        => route('clients.onboarding.fax-county', $client->id),
                    'coverUrl'   => route('clients.fax-cover-sheet', $client->id).'?for=county',
                    'to'         => 'MDHHS County Office'.($client->county ? ' — '.$client->county.' County' : ''),
                    'attn'       => $asw?->name ?: 'Adult Services',
                    'recipient_fax' => \App\Support\CountyOffices::faxFor($client) ?: ($asw?->fax ?: ''),
                    're'         => "Home Help documentation — {$clientName}",
                    'message'    => $faxDefaultMessage,
                    'hint'       => 'Cover sheet plus the signed DHS-390, MSA-4676 and completed Medical Needs form pulled from this client’s documents. Anything not yet scanned & filed is flagged below.',
                    'attachments' => [
                        ['label' => 'Fax cover sheet', 'present' => true],
                        ['label' => 'DHS-390 (signed)', 'present' => $findDoc(['dhs-390', 'dhs 390'])],
                        ['label' => 'MSA-4676 (signed)', 'present' => $findDoc(['msa-4676', 'msa 4676', '4676'])],
                        ['label' => 'Completed Medical Needs form', 'present' => $findDoc(['medical needs', '6200'])],
                    ],
                ],
            ];

            // MICH Health Risk Assessment — date drives the calendar + prep (below).
            $hraDate      = $client->hra_date_received?->format('Y-m-d');
            $hraDateLabel = $client->hra_date_received?->format('F j, Y');
            $hraPrepLabel = $client->hraPrepDate()?->format('F j, Y');
        @endphp

        <div x-data="onboardingStatus({
                steps: @js($steps->values()->all()),
                updateUrl: @js(route('clients.onboarding-steps.update', $client->id)),
                csrfToken: @js(csrf_token()),
                hraDate: @js($hraDate),
                hraDateLabel: @js($hraDateLabel),
                hraPrepLabel: @js($hraPrepLabel),
                hraUrl: @js(route('clients.hra-date.update', $client->id)),
                faxConfigs: @js($faxConfigs)
             })">
            <div class="vx-card vx-onb rounded-[16px] border border-[#e6eef9] bg-white overflow-hidden">
                @php $stepLogs = $client->onboardingStepLogs()->take(40)->get(); @endphp
                <div x-data="{ logOpen: false }" class="px-5 py-4 border-b border-[#eef2f9]">
                    <div class="flex items-center justify-between">
                        <h3 class="vx-cardh"><span class="vxp-ic vxp-ic-g"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M5 21V4M5 4h11l-2 4 2 4H5"/></svg></span>Onboarding</h3>
                        <div class="flex items-center gap-2">
                            @if($stepLogs->isNotEmpty())
                                <button type="button" @click="logOpen = !logOpen" class="inline-flex items-center gap-1 text-xs font-semibold text-[#E569B6] hover:text-[#C94A9A]">
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v5h5"/><path d="M3.05 13A9 9 0 1 0 6 5.3L3 8"/><path d="M12 7v5l4 2"/></svg>
                                    History (<span x-text="{{ $stepLogs->count() }}"></span>)
                                </button>
                            @endif
                            <span :class="allComplete ? 'bg-[#ecfdf3] text-[#067647] border-[#d1fadf]' : 'bg-[#fff8eb] text-[#b54708] border-[#fdecc8]'"
                                class="inline-flex items-center gap-1 font-semibold rounded-full border text-xs px-2.5 py-0.5"
                                x-text="allComplete ? 'Complete' : 'In progress'">
                            </span>
                        </div>
                    </div>
                    @if($stepLogs->isNotEmpty())
                        <div x-show="logOpen" x-cloak class="mt-3 rounded-xl border border-[#eef2f9] bg-[#fafcff] divide-y divide-[#f1f5f9]">
                            @php $stepStatusLabel = fn ($s) => match($s) { 'complete' => 'Complete', 'in_progress' => 'In progress', 'n_a' => 'N/A', 'pending' => 'Pending', default => $s ?: '—' }; @endphp
                            @foreach($stepLogs as $log)
                                <div class="flex items-center justify-between gap-3 px-3.5 py-2 text-[12px]">
                                    <div class="min-w-0">
                                        <span class="font-semibold text-[#334155]">{{ $log->step_label }}</span>
                                        <span class="text-[#94a3b8]">·
                                            @if($log->from_status)<span class="text-[#b42318]">{{ $stepStatusLabel($log->from_status) }}</span> → @endif<span class="text-[#067647]">{{ $stepStatusLabel($log->to_status) }}</span>
                                        </span>
                                    </div>
                                    <div class="shrink-0 text-[11px] text-[#94a3b8] whitespace-nowrap">{{ $log->changed_by_name ?: 'Staff' }} · {{ $log->changed_at?->format('M j, g:ia') }}</div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="px-5 py-4">
                    @php $totalSteps=$steps->count(); $completedSteps=$steps->filter(fn($s)=>in_array(($s["status"]??""),["complete","n_a"]))->count(); $pct=$totalSteps?intval(round($completedSteps/$totalSteps*100)):0; @endphp<div class="mb-4"><div class="flex items-center justify-between" style="margin-bottom:7px"><span style="font-size:12.5px;color:#54655F"><b style="color:#122420;font-weight:700">{{ $completedSteps }} / {{ $totalSteps }}</b> steps complete</span></div><div style="height:8px;border-radius:999px;background:#EEF3F0;overflow:hidden"><div style="height:100%;border-radius:999px;background:linear-gradient(90deg,#E569B6,#C94A9A);width:{{ $pct }}%"></div></div></div>
                <div class="relative pl-1">
                        <template x-for="(s, i) in steps" :key="i">
                            <div class="vx-step">
                                {{-- Step status icon (Serenity Cares v3) --}}
                                <span class="vx-si" :class="'vx-si-' + s.status"><svg x-show="s.status === 'complete'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5 9-10"/></svg></span>

                                {{-- Content --}}
                                <div class="flex-1 min-w-0 -mt-0.5">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="vx-step-l" :class="s.status === 'n_a' && 'is-na'"
                                            x-text="s.label"></div>
                                        {{-- Explicit status dropdown (no accidental toggles) --}}
                                        <div class="relative shrink-0">
                                            <select x-model="s.status" @change="setStep(i)" :data-st="s.status"
                                                class="vx-stsel"
                                                :class="{
                                                    'bg-[#ecfdf3] text-[#067647] border-[#d1fadf]': s.status === 'complete',
                                                    'bg-[#eff4ff] text-[#E569B6] border-[#dbe6ff]': s.status === 'in_progress',
                                                    'bg-[#f8fafc] text-[#94a3b8] border-[#e2e8f0]': s.status === 'pending',
                                                    'bg-[#f1f5f9] text-[#64748b] border-[#e2e8f0]': s.status === 'n_a'
                                                }">
                                                <option value="pending">Pending</option>
                                                <option value="in_progress">In progress</option>
                                                <option value="complete">Complete</option>
                                                <option value="n_a">N/A</option>
                                            </select>
                                            <svg class="w-3 h-3 absolute right-1.5 top-1/2 -translate-y-1/2 pointer-events-none opacity-60" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg>
                                        </div>
                                    </div>
                                    
                                    <div class="vx-step-m" x-show="s.date || s.changed_by" x-cloak>
                                        <span x-show="s.date">Updated <span x-text="s.date"></span></span><span x-show="s.changed_by"> · <span x-text="s.changed_by"></span></span>
                                    </div>

                                    {{-- Assessment date — entering it auto-populates the calendar + tasks
                                         for the assessment and the business-day-before prep. Shown on the
                                         MICH Health Risk Assessment step and the DHS awaiting-assessment step. --}}
                                    <template x-if="s.label === 'Health Risk Assessment date' || s.label === 'Awaiting assessment date'">
                                        <div class="mt-2 rounded-lg border border-[#dbe6ff] bg-[#f6f9ff] px-3 py-2.5">
                                            <label class="block text-[11px] font-bold text-[#475569] uppercase tracking-wide mb-1">Assessment date</label>
                                            <div class="flex items-center gap-2">
                                                <input type="date" x-model="hraDate" @change="saveHraDate(i)"
                                                    class="w-full max-w-[190px] px-3 py-1.5 rounded-[8px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                                                <span x-show="hraSaving" x-cloak class="text-[11px] text-[#E569B6] font-semibold">Saving…</span>
                                            </div>
                                            <p class="text-[11px] text-[#E569B6] mt-1.5 leading-relaxed" x-show="hraDate && hraPrepLabel && !hraSaving" x-cloak>
                                                Assessment on <span class="font-semibold" x-text="hraDateLabel"></span> · prep <span class="font-semibold" x-text="hraPrepLabel"></span> (business day before). Both added to the calendar and the task board.
                                            </p>
                                        </div>
                                    </template>

                                    {{-- Assessment prep — auto-derived from the HRA date (read-only note). --}}
                                    <template x-if="s.label === 'Assessment prep' && hraPrepLabel">
                                        <p class="text-[11px] text-[#64748b] mt-1" x-cloak>
                                            Scheduled for <span class="font-semibold text-[#475569]" x-text="hraPrepLabel"></span> (business day before the assessment).
                                        </p>
                                    </template>
                                    {{-- Contextual one-click action for this step (staged; nothing auto-sends).
                                         Fax actions open an editable preview popup; everything else
                                         posts directly. --}}
                                    <template x-if="s.action && s.status !== 'complete' && isFaxAction(s.action.type)">
                                        <button type="button" @click="openFax(s.action.type)"
                                            class="mt-2 inline-flex items-center gap-1 text-[11px] font-semibold text-[#E569B6] bg-[#F8F9FB] border border-[#dbe6ff] rounded-lg px-2.5 py-1 hover:bg-[#dce9e4] transition">
                                            <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                                            <span x-text="s.action.label"></span>
                                        </button>
                                    </template>

                                    {{-- Fax history for this step — every fax staged is logged here, newest first. --}}
                                    <template x-if="s.faxLog && s.faxLog.length">
                                        <div class="mt-1.5 space-y-1">
                                            <template x-for="(fx, fi) in s.faxLog" :key="fi">
                                                <div class="flex items-center gap-1.5 text-[11px] text-[#64748b]">
                                                    <svg class="w-3 h-3 shrink-0 text-[#94a3b8]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                                                    <span>Fax to <span class="font-semibold text-[#475569]" x-text="fx.to"></span> · <span x-text="fx.date"></span> · <span x-text="fx.status"></span></span>
                                                </div>
                                            </template>
                                        </div>
                                    </template>
                                    <template x-if="s.action && s.status !== 'complete' && !isFaxAction(s.action.type)">
                                        <form :action="s.action.url" method="POST" class="mt-2">
                                            <input type="hidden" name="_token" :value="csrfToken">
                                            <button type="submit"
                                                class="inline-flex items-center gap-1 text-[11px] font-semibold text-[#E569B6] bg-[#F8F9FB] border border-[#dbe6ff] rounded-lg px-2.5 py-1 hover:bg-[#dce9e4] transition">
                                                <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
                                                <span x-text="s.action.label"></span>
                                            </button>
                                        </form>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>
                @if(!empty($obProgress['legacy']))
                @php $obStLabel = fn ($s) => match($s) { 'complete' => 'Complete', 'in_progress' => 'In progress', 'n_a' => 'N/A', default => 'Pending' }; @endphp
                <div class="vx-oblegacy" x-data="{ o: false }">
                    <button type="button" class="vx-oblegt" @click="o = !o"><span class="vx-oblegc" :class="o && 'is-o'">&#9656;</span> Earlier progress · {{ count($obProgress['legacy']) }} {{ count($obProgress['legacy']) === 1 ? 'step' : 'steps' }} from an older step list</button>
                    <div class="vx-oblegb" x-show="o" x-cloak>
                        @foreach($obProgress['legacy'] as $lg)
                            @php
                                $lgDate = null;
                                try { $lgDate = !empty($lg['date']) ? \Carbon\Carbon::parse($lg['date'])->format('M j, Y') : null; } catch (\Throwable $e) { $lgDate = $lg['date'] ?? null; }
                            @endphp
                            <div><span>{{ $lg['label'] ?? 'Earlier step' }}</span><b>{{ $obStLabel($lg['status'] ?? '') }}{{ $lgDate ? ' · '.$lgDate : '' }}</b></div>
                        @endforeach
                        <p>Kept read-only so nothing is lost — these steps aren't on this client's current checklist.</p>
                    </div>
                </div>
                @endif

                </div>
            </div>

            {{-- Fax preview / edit popup — shared by the Medical Needs and county
                 packet actions. Editable recipient fax, subject and cover-sheet
                 message; a live attachment list (with on-file / missing badges for
                 the county packet); and a link to preview the cover-sheet PDF.
                 Submitting stages a draft — nothing transmits until eFax is set up. --}}
            <div x-show="faxOpen" x-cloak
                class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-900/40 px-4 py-10"
                @keydown.escape.window="faxOpen = false" x-transition.opacity>
                <div class="w-full max-w-lg rounded-[16px] bg-white shadow-xl border border-[#e6eef9]"
                    @click.outside="faxOpen = false">
                    <form :action="fax.url" method="POST">
                        <input type="hidden" name="_token" :value="csrfToken">

                        <div class="px-5 py-4 border-b border-[#eef2f9] flex items-start justify-between gap-3">
                            <div>
                                <h3 class="text-base font-bold text-[#0f172a]" x-text="fax.title"></h3>
                                <p class="text-xs text-[#64748b] mt-0.5" x-text="fax.hint"></p>
                            </div>
                            <button type="button" @click="faxOpen = false" class="shrink-0 text-[#94a3b8] hover:text-[#475569] -mt-0.5">
                                <svg class="w-5 h-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                            </button>
                        </div>

                        <div class="px-5 py-4 space-y-4">
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-bold text-[#475569] uppercase tracking-wide mb-1">To</label>
                                    <div class="px-3 py-2 rounded-[8px] border border-card-border bg-[#f8fafc] text-sm font-medium text-[#0f172a]" x-text="fax.to"></div>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-bold text-[#475569] uppercase tracking-wide mb-1">Attn</label>
                                    <div class="px-3 py-2 rounded-[8px] border border-card-border bg-[#f8fafc] text-sm font-medium text-[#0f172a]" x-text="fax.attn"></div>
                                </div>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold text-[#475569] uppercase tracking-wide mb-1">Recipient fax number</label>
                                <input type="text" name="recipient_fax" x-model="fax.recipient_fax" placeholder="(313) 555-0000"
                                    class="w-full px-3 py-2 rounded-[8px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                                <p x-show="!fax.recipient_fax" x-cloak class="text-[11px] text-[#b54708] mt-1">A fax number is required before the draft can be staged.</p>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold text-[#475569] uppercase tracking-wide mb-1">Re</label>
                                <input type="text" name="re" x-model="fax.re"
                                    class="w-full px-3 py-2 rounded-[8px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold text-[#475569] uppercase tracking-wide mb-1">Cover-sheet message</label>
                                <textarea name="message" x-model="fax.message" rows="3"
                                    class="w-full px-3 py-2 rounded-[8px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6] leading-relaxed"></textarea>
                                <p class="text-[11px] text-[#94a3b8] mt-1">Default text comes from Settings → Fax cover sheet. Edits here apply to this fax only.</p>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold text-[#475569] uppercase tracking-wide mb-1.5">Attachments</label>
                                <ul class="space-y-1.5">
                                    <template x-for="(a, ai) in fax.attachments" :key="ai">
                                        <li class="flex items-center justify-between gap-2 text-sm">
                                            <span class="flex items-center gap-2 text-[#334155]">
                                                <span x-text="a.label"></span>
                                                <a x-show="a.viewUrl" x-cloak :href="a.viewUrl" target="_blank" rel="noopener"
                                                    class="text-[11px] font-semibold text-[#E569B6] hover:underline">View</a>
                                            </span>
                                            <span x-show="a.present" class="inline-flex items-center gap-1 text-[11px] font-semibold text-[#067647] bg-[#ecfdf3] border border-[#d1fadf] rounded-full px-2 py-0.5">
                                                <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                                                On file
                                            </span>
                                            <span x-show="!a.present" x-cloak class="inline-flex items-center gap-1 text-[11px] font-semibold text-[#b54708] bg-[#fff8eb] border border-[#fdecc8] rounded-full px-2 py-0.5">
                                                <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="8" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/><circle cx="12" cy="12" r="9"/></svg>
                                                Not scanned yet
                                            </span>
                                        </li>
                                    </template>
                                </ul>
                                <p x-show="faxHasMissing" x-cloak class="text-[11px] text-[#b54708] mt-2 leading-relaxed">
                                    Missing forms can still be staged, but scan &amp; file them before the fax goes out.
                                </p>
                            </div>

                            <a :href="fax.coverUrl" target="_blank" rel="noopener"
                                class="inline-flex items-center gap-1.5 text-[12px] font-semibold text-[#E569B6] hover:underline">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                Preview cover sheet (PDF)
                            </a>
                        </div>

                        <div class="px-5 py-4 border-t border-[#eef2f9] flex items-center justify-end gap-2">
                            <button type="button" @click="faxOpen = false"
                                class="text-sm font-semibold text-[#475569] px-3.5 py-2 rounded-[9px] hover:bg-[#f1f5f9] transition">Cancel</button>
                            <button type="submit" :disabled="!fax.recipient_fax"
                                class="text-sm font-semibold text-white bg-[#E569B6] px-4 py-2 rounded-[9px] hover:bg-[#C94A9A] transition disabled:opacity-40 disabled:cursor-not-allowed">
                                Stage fax draft
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Client Packet / required documents now lives on the Documents tab (functional, auto-ticking checklist) — see 4.4. --}}
        {{-- Internal Notes intentionally removed here — it lives on the Demographics & Eligibility tab (single source of truth). --}}
    </div>
</div>

@push('scripts')
<script>
function onboardingStatus({ steps, updateUrl, csrfToken, hraDate, hraDateLabel, hraPrepLabel, hraUrl, faxConfigs }) {
    return {
        steps: steps,
        csrfToken: csrfToken,
        hraDate: hraDate || '',
        hraDateLabel: hraDateLabel || '',
        hraPrepLabel: hraPrepLabel || '',
        hraUrl: hraUrl,
        hraSaving: false,
        _hraTimer: null,
        // --- Fax preview / edit popup ---
        faxConfigs: faxConfigs || {},
        faxOpen: false,
        fax: { title: '', hint: '', url: '', coverUrl: '', to: '', attn: '', recipient_fax: '', re: '', message: '', attachments: [] },
        isFaxAction(type) {
            return type === 'fax_medical_needs' || type === 'fax_county';
        },
        openFax(type) {
            const cfg = this.faxConfigs[type];
            if (!cfg) { return; }
            // Clone so edits in the popup don't mutate the shared config.
            this.fax = JSON.parse(JSON.stringify(cfg));
            this.faxOpen = true;
        },
        get faxHasMissing() {
            return (this.fax.attachments || []).some(a => !a.present);
        },
        saveHraDate(i) {
            // Debounce: native date inputs fire change once per digit while the
            // year is typed, which would fire several concurrent saves (and store
            // a half-typed year). Wait for typing to settle, then save once.
            clearTimeout(this._hraTimer);
            this._hraTimer = setTimeout(() => this._commitHraDate(i), 600);
        },
        async _commitHraDate(i) {
            this.hraSaving = true;
            try {
                const resp = await fetch(this.hraUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': this.csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({ hra_date_received: this.hraDate || null })
                });
                const data = await resp.json();
                if (data && data.success) {
                    this.hraDateLabel = data.received_label || '';
                    this.hraPrepLabel = data.prep_label || '';
                    // Entering a date completes the "date received" step.
                    if (this.hraDate && i != null && this.steps[i] && this.steps[i].status !== 'complete') {
                        this.steps[i].status = 'complete';
                        this.setStep(i);
                    }
                }
            } catch (e) {}
            finally { this.hraSaving = false; }
        },
        get allComplete() {
            // N/A counts as resolved — it doesn't hold onboarding "in progress".
            return this.steps.every(s => s.status === 'complete' || s.status === 'n_a');
        },
        async setStep(i) {
            const s = this.steps[i];
            try {
                const resp = await fetch(updateUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'Accept': 'application/json',
                    },
                    body: JSON.stringify({
                        step_index: i,
                        status:     s.status,
                        note:       s.note || null,
                    })
                });
                const data = await resp.json();
                if (data && data.steps && data.steps[i]) {
                    s.date = data.steps[i].date;
                    s.changed_by = data.steps[i].changed_by;
                }
            } catch(e) {}
        }
    };
}
</script>
@endpush