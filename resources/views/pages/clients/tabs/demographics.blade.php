{{-- Demographics & Eligibility --}}
@php
    $updateUrl = route('clients.update', $client->id);

    $dobValue   = $client->dob ? \Carbon\Carbon::parse($client->dob)->format('Y-m-d') : '';
    $dobDisplay = $client->dob ? \Carbon\Carbon::parse($client->dob)->format('m/d/Y').($age ? ' · Age '.$age : '') : '';

    $coverageOptions = $coverageTypes->pluck('name', 'id')->toArray();

    $genderOptions       = ['Male', 'Female', 'Other', 'Prefer not to say'];
    $languageOptions     = ['English', 'Arabic', 'Spanish', 'French', 'Other'];
    $translatorOptions   = ['No', 'Yes'];
    // MCO plans come from Directory → Payers / MCOs (fallback list until payers exist).
    $mcoOptions          = $mcoOptions ?? \App\Support\DirectoryMcoOptions::list();

    // Directory-driven pickers: MICH case coordinators + DHS ASW workers.
    $coordinatorOptions  = ($coordinators ?? collect())->pluck('name', 'id')->toArray();
    $aswOptions          = ($aswContacts ?? collect())->mapWithKeys(fn ($c) => [$c->id => $c->name.($c->county ? ' · '.$c->county : '')])->toArray();
    $aswLinked           = $client->aswContact();
    $relationshipOptions = ['Son', 'Daughter', 'Spouse', 'Parent', 'Sibling', 'Friend', 'Guardian', 'Other'];
    $exemptionOptions    = ['Approved', 'Pending', 'Not exempt'];
    $evvOptions          = ['Active — caregiver clocks in/out via EVV', 'Exempt — live-in caregiver does not clock in/out'];
    $michiganCounties    = ['Alcona','Alger','Allegan','Alpena','Antrim','Arenac','Baraga','Barry','Bay','Benzie','Berrien','Branch','Calhoun','Cass','Charlevoix','Cheboygan','Chippewa','Clare','Clinton','Crawford','Delta','Dickinson','Eaton','Emmet','Genesee','Gladwin','Gogebic','Grand Traverse','Gratiot','Hillsdale','Houghton','Huron','Ingham','Ionia','Iosco','Iron','Isabella','Jackson','Kalamazoo','Kalkaska','Kent','Keweenaw','Lake','Lapeer','Leelanau','Lenawee','Livingston','Luce','Mackinac','Macomb','Manistee','Marquette','Mason','Mecosta','Menominee','Midland','Missaukee','Monroe','Montcalm','Montmorency','Muskegon','Newaygo','Oakland','Oceana','Ogemaw','Ontonagon','Osceola','Oscoda','Otsego','Ottawa','Presque Isle','Roscommon','Saginaw','St. Clair','St. Joseph','Sanilac','Schoolcraft','Shiawassee','Tuscola','Van Buren','Washtenaw','Wayne','Wexford'];

    $emergencyName = $emergency?->name ?? ($caregiver ? $caregiver->first_name.' '.$caregiver->last_name : '');
    $emergencyRelationship = $emergency?->pivot?->role
        ? preg_replace('/^emergency\s*·\s*/i', '', $emergency->pivot->role)
        : null;

    // SSN — always show the last four when we have an SSN on file. Prefer the
    // stored ssn_last4, but fall back to deriving it from the (decrypted) full
    // SSN so older records that pre-date the ssn_last4 column still show it.
    $ssnLast4 = $client->ssn_last4;
    if (! $ssnLast4) {
        try {
            $full = preg_replace('/\D/', '', (string) $client->ssn_encrypted);
            $ssnLast4 = strlen($full) >= 4 ? substr($full, -4) : null;
        } catch (\Throwable $e) {
            $ssnLast4 = null;
        }
    }
    $ssnMasked   = $ssnLast4 ? '•••-••-'.$ssnLast4 : '— none on file —';
    $ssnRevealUrl = route('clients.ssn.reveal', $client->id);

    // PCP — from directory (passed by controller); keyed by id with phone/fax
    $pcpList   = $pcpContacts ?? collect();
    $pcpMapJs  = $pcpContactsJson ?? '{}';

    // Assigned caregivers for the Household dropdown
    $assignedCaregivers = $client->employees ?? collect();

    // Live-in exemption
    $exemptionStatus      = $client->live_in_exemption_status ?? 'Not exempt';
    $exemptionSubmitted   = $client->live_in_exemption_submitted_at ? $client->live_in_exemption_submitted_at->format('M j, Y') : null;
    $exemptionApproved    = $client->live_in_exemption_approved_at ? $client->live_in_exemption_approved_at->format('M j, Y') : null;
    $exemptionExpires     = $client->live_in_exemption_expires_at  ? $client->live_in_exemption_expires_at->format('M j, Y')  : null;
    $evvStatusVal         = $client->evv_status ?? 'Active — caregiver clocks in/out via EVV';
@endphp

<div x-show="activeTab === 'demographics'" x-cloak class="space-y-4">

    {{-- Internal Notes — the same note carried over from Intake & Screening, editable
         here too. Full width across the top, directly under the tab bar. --}}
    <x-clients.edit-panel title="Internal Notes" :action="$updateUrl" section="internal-notes" tab="demographics">
        <x-clients.efield label="Notes" name="initial_notes" type="textarea" :rows="3"
            :value="$client->initial_notes"
            placeholder="Internal notes — carried over from intake. Add, edit, or update anytime."
            col="2" />
    </x-clients.edit-panel>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 items-start">

    {{-- ── Left column ─────────────────────────────────────────────────────── --}}
    <div class="space-y-4">

        {{-- Personal Information --}}
        <x-clients.edit-panel title="Personal Information" :action="$updateUrl" section="personal" tab="demographics">
            <div class="grid grid-cols-2 gap-x-4 gap-y-4">
                <x-clients.efield label="First name" name="first_name" :value="$client->first_name" required />
                <x-clients.efield label="Last name" name="last_name" :value="$client->last_name" required />
                <x-clients.efield label="Date of birth" name="dob" type="date" :value="$dobValue" :display="$dobDisplay" required />

                {{-- SSN — masked by default, eye toggle reveals full via AJAX --}}
                <div x-data="ssnField({
                        last4: @js($ssnLast4),
                        masked: @js($ssnMasked),
                        revealUrl: @js($ssnRevealUrl)
                     })"
                     x-init="orig = ssn; if (typeof panelId !== 'undefined') {
                        window.addEventListener('cl-cancel-' + panelId, () => { ssn = orig; revealed = false; });
                        window.addEventListener('cl-commit-' + panelId, () => { orig = ssn; });
                     }">
                    <div class="flex items-center justify-between mb-1.5">
                        <span class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">SSN</span>
                    </div>

                    {{-- View mode --}}
                    <div x-show="!editing" class="relative">
                        <div class="px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#0f172a] flex items-center justify-between">
                            <span x-text="revealed ? fullSsn : masked" class="font-mono tracking-widest"></span>
                            <button type="button"
                                @click="toggleReveal()"
                                :title="revealed ? 'Hide SSN' : 'Show full SSN'"
                                class="text-[#94a3b8] hover:text-[#E569B6] transition-colors ml-2">
                                <svg x-show="!revealed" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                <svg x-show="revealed" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                            </button>
                        </div>
                    </div>

                    {{-- Edit mode --}}
                    <div x-show="editing" x-cloak>
                        <input type="text" name="ssn"
                            x-model="ssn"
                            placeholder="###-##-####"
                            maxlength="11"
                            @input="formatSsn($event.target)"
                            class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-mono font-medium text-[#0f172a] outline-none transition focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 placeholder-[#94a3b8] tracking-widest">
                    </div>
                </div>

                <x-clients.efield label="Gender" name="gender" type="select" :options="$genderOptions" :value="$client->gender" dropdown />
                <x-clients.efield label="Phone number" name="phone" type="tel" :value="$client->phone" />
                <x-clients.efield label="Street address" name="address" :value="$client->address" col="2" data-gmaps autocomplete="off" />
                <x-clients.efield label="City" name="city" :value="$client->city" />
                <x-clients.efield label="State" name="state" :value="$client->state" />
                <x-clients.efield label="ZIP code" name="zip" :value="$client->zip" />
                <x-clients.efield label="Home latitude (EVV)" hideEmpty name="home_latitude" type="number" :value="$client->home_latitude" step="any" />
                <x-clients.efield label="Home longitude (EVV)" hideEmpty name="home_longitude" type="number" :value="$client->home_longitude" step="any" />
                <x-clients.efield label="County" name="county" type="select" :options="$michiganCounties" :selected="$client->county" placeholder="Select county" dropdown />
                @php $fullAddr = trim(collect([$client->address, $client->city, $client->state, $client->zip])->filter()->implode(', ')); @endphp
                @if($fullAddr)
                    <div class="col-span-2 -mt-2">
                        <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($fullAddr) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#E569B6] hover:text-[#C94A9A]">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                            View on map
                        </a>
                    </div>
                @endif
                <x-clients.efield label="Email" name="email" type="email" :value="$client->email" />
                <x-clients.efield label="Preferred language" name="preferred_language" type="select" :options="$languageOptions" :value="$client->preferred_language" placeholder="Select language" dropdown />
                <x-clients.efield label="Requires translator?" name="requires_translator" editOnly type="select" :options="$translatorOptions" :value="$client->requires_translator" />
            </div>
        </x-clients.edit-panel>

        {{-- Primary Care Physician & Medical --}}
        <div x-data="pcpPanel({
                pcpMap: {{ $pcpMapJs }},
                clientPcp: @js($client->contacts->where('type', 'Primary Care Physician')->first()?->name),
                clientPcpPhone: @js($client->contacts->where('type', 'Primary Care Physician')->first()?->phone),
                clientPcpFax: @js($client->contacts->where('type', 'Primary Care Physician')->first()?->fax),
                clientPcpNpi: @js($client->contacts->where('type', 'Primary Care Physician')->first()?->provider_id)
             })">
            <x-clients.edit-panel title="Primary Care Physician & Medical" :action="$updateUrl" section="pcp" tab="demographics">
                <div class="grid grid-cols-2 gap-x-4 gap-y-4">
                    {{-- PCP dropdown — populated from directory --}}
                    <div class="col-span-2">
                        <div class="flex items-center justify-between mb-1.5">
                            <span class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">PCP</span>
                            <span class="text-xs font-semibold text-[#94a3b8] inline-flex items-center gap-0.5">
                                <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>dropdown
                            </span>
                        </div>

                        {{-- View --}}
                        <div x-show="!editing" class="px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#0f172a]">
                            <span x-text="selectedPcpName || '—'"></span>
                        </div>

                        {{-- Edit --}}
                        <div x-show="editing" x-cloak class="relative">
                            <select name="pcp_contact_id" x-model="selectedId" @change="onPcpChange()"
                                class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#0f172a] outline-none transition focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 appearance-none pr-9 cursor-pointer">
                                <option value="">Select PCP</option>
                                @foreach($pcpList as $pcp)
                                    <option value="{{ $pcp->id }}">{{ $pcp->name }}@if($pcp->clinic_name) — {{ $pcp->clinic_name }}@endif</option>
                                @endforeach
                                @if($pcpList->isEmpty())
                                    <option disabled>No PCPs in directory — add via Directory</option>
                                @endif
                            </select>
                            <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                        </div>
                    </div>

                    {{-- PCP Phone — auto-fills when PCP selected --}}
                    <div>
                        <div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">PCP Phone</div>
                        <div x-show="!editing" class="px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#0f172a]">
                            <span x-text="pcpPhone || '—'"></span>
                        </div>
                        <div x-show="editing" x-cloak>
                            <input type="tel" name="pcp_phone" x-model="pcpPhone"
                                placeholder="(000) 000-0000"
                                @input="window.formatPhone($event.target)"
                                class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#0f172a] outline-none transition focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 placeholder-[#94a3b8]">
                        </div>
                    </div>

                    {{-- PCP Fax — auto-fills when PCP selected --}}
                    <div>
                        <div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">PCP Fax</div>
                        <div x-show="!editing" class="px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#0f172a]">
                            <span x-text="pcpFax || '—'"></span>
                        </div>
                        <div x-show="editing" x-cloak>
                            <input type="tel" name="pcp_fax" x-model="pcpFax"
                                placeholder="(000) 000-0000"
                                @input="window.formatPhone($event.target)"
                                class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#0f172a] outline-none transition focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 placeholder-[#94a3b8]">
                        </div>
                    </div>

                    {{-- NPI — auto-fills from the selected PCP (item A4) --}}
                    <div class="col-span-2">
                        <div class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">NPI</div>
                        <div x-show="!editing" class="px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#0f172a]">
                            <span x-text="pcpNpi || '—'"></span>
                        </div>
                        <div x-show="editing" x-cloak>
                            <input type="text" name="pcp_npi" x-model="pcpNpi" placeholder="10-digit NPI"
                                class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#0f172a] outline-none transition focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 placeholder-[#94a3b8]">
                        </div>
                    </div>
                    <x-clients.efield label="Medical conditions (internal awareness)" name="medical_conditions" type="textarea" :rows="2" :value="$client->medical_conditions" placeholder="e.g. Osteoarthritis; hypertension; limited mobility" col="2" />

                    {{-- Diagnoses (ICD-10) — one or more. Each row is a code (dropdown +
                         free type; picking a listed code auto-fills the description) plus
                         its description. The FIRST row is the primary code claims use.
                         MICH pulls the first from the active PA; DHS from the medical-needs
                         form. Manage the dropdown list in Settings → Diagnosis Codes. --}}
                    @php
                        $icd10List = \App\Support\DiagnosisCodes::list();
                        $icd10Map  = \App\Support\DiagnosisCodes::map();
                        $dxRows = collect($client->diagnoses ?? []);
                        if ($dxRows->isEmpty() && $client->diagnosis_code) {
                            $dxRows = collect([['code' => $client->diagnosis_code, 'description' => $client->diagnosis_description]]);
                        }
                        $dxFromPa = false;
                        if ($dxRows->isEmpty() && $program === 'MICH' && $authDetail?->diagnosis_code) {
                            $dxRows = collect([['code' => $authDetail->diagnosis_code, 'description' => $authDetail->diagnosis_description]]);
                            $dxFromPa = true;
                        }
                        $dxRows = $dxRows->map(fn ($r) => ['code' => $r['code'] ?? '', 'description' => $r['description'] ?? ''])->values();
                        if ($dxRows->isEmpty()) { $dxRows = collect([['code' => '', 'description' => '']]); }
                    @endphp
                    <div class="col-span-2" x-data="icd10List({ map: {{ \Illuminate\Support\Js::from($icd10Map) }}, rows: {{ \Illuminate\Support\Js::from($dxRows->all()) }} })"
                         x-init="orig = JSON.parse(JSON.stringify(rows));
                            if (typeof panelId !== 'undefined') {
                                window.addEventListener('cl-cancel-' + panelId, () => { rows = JSON.parse(JSON.stringify(orig)); if (!rows.length) rows = [{code:'',description:''}]; });
                                window.addEventListener('cl-commit-' + panelId, () => { orig = JSON.parse(JSON.stringify(rows)); });
                            }">
                        <div class="flex items-center justify-between mb-1.5">
                            <span class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">Diagnosis (ICD-10)</span>
                            <span class="text-xs font-semibold text-[#94a3b8] inline-flex items-center gap-0.5" x-show="!editing">
                                <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>dropdown
                            </span>
                        </div>

                        {{-- Read --}}
                        <div x-show="!editing" class="space-y-1.5">
                            <template x-for="(r, i) in rows.filter(x => x.code || x.description)" :key="i">
                                <div class="px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#0f172a]">
                                    <span class="font-bold" x-text="r.code"></span><span x-show="r.code && r.description"> — </span><span x-text="r.description"></span>
                                </div>
                            </template>
                            <div x-show="!rows.some(r => r.code || r.description)" class="px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#94a3b8]">—</div>
                        </div>

                        {{-- Edit --}}
                        <div x-show="editing" x-cloak class="space-y-2">
                            <template x-for="(r, i) in rows" :key="i">
                                <div class="flex items-start gap-2">
                                    <div class="flex-1 grid grid-cols-2 gap-2">
                                        <input type="text" :name="'diagnoses['+i+'][code]'" x-model="r.code" @input="syncDesc(i)"
                                            list="icd10-code-list" placeholder="e.g. Z74.1"
                                            class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#0f172a] outline-none transition focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 placeholder-[#94a3b8]">
                                        <input type="text" :name="'diagnoses['+i+'][description]'" x-model="r.description"
                                            placeholder="Description — auto-fills from code"
                                            class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm font-medium text-[#0f172a] outline-none transition focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 placeholder-[#94a3b8]">
                                    </div>
                                    <button type="button" @click="removeRow(i)" x-show="rows.length > 1" class="mt-2.5 text-[#94a3b8] hover:text-[#dc2626] shrink-0" title="Remove diagnosis">
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/></svg>
                                    </button>
                                </div>
                            </template>
                            <datalist id="icd10-code-list">
                                @foreach($icd10List as $c)<option value="{{ $c['code'] }}">{{ $c['description'] }}</option>@endforeach
                            </datalist>
                            <button type="button" @click="addRow()" class="inline-flex items-center gap-1.5 bg-[#eff4ff] text-[#E569B6] text-xs font-bold rounded-lg px-3 py-1.5 hover:bg-[#dbe6ff] transition-colors">
                                <svg class="w-3 h-3" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                Add diagnosis
                            </button>
                        </div>
                    </div>
                </div>
            </x-clients.edit-panel>
        </div>

        {{-- Emergency Contact moved to the right column, beside Primary Care Physician & Medical. --}}
    </div>

    {{-- ── Right column ────────────────────────────────────────────────────── --}}
    <div class="space-y-4">

        {{-- Standalone form for the live eligibility check — kept OUTSIDE the
             edit-panel's own form (nested forms are invalid); the Verify button
             below associates to it via the HTML5 form="" attribute. --}}
        <form id="elig-verify-{{ $client->id }}" method="POST" action="{{ route('clients.eligibility.verify', $client->id) }}" class="hidden">@csrf</form>

        {{-- Eligibility & Insurance --}}
        <x-clients.edit-panel title="Eligibility & Insurance" :action="$updateUrl" section="eligibility" tab="demographics">
            @php
                // Derived coverage status — red "Pending Coverage Verification" until
                // a check confirms coverage (green "Verified Coverage"); a later check
                // that finds none reads red "Coverage Inactive". Same for MICH + DHS.
                $cov = $client->coverageStatus();
                $covLog = $client->coverageVerifications; // hasMany, newest first
                $covCheckedAt = $cov['checked_at'] ? \Carbon\Carbon::parse($cov['checked_at']) : null;
                $covStyles = [
                    'green' => ['wrap' => 'border-[#d1fadf] bg-[#ecfdf3]', 'tx' => 'text-[#067647]', 'dot' => 'bg-[#E569B6]', 'clear' => true],
                    'red'   => ['wrap' => 'border-[#fecaca] bg-[#fef2f2]', 'tx' => 'text-[#b42318]', 'dot' => 'bg-[#dc2626]', 'clear' => false],
                    'amber' => ['wrap' => 'border-[#fdecc8] bg-[#fffaf0]', 'tx' => 'text-[#b54708]', 'dot' => 'bg-[#f79009]', 'clear' => false],
                ];
                $cs = $covStyles[$cov['tone']] ?? $covStyles['amber'];
                $covMethodLabel = fn ($m) => match ($m) {
                    'stedi' => 'Stedi eligibility', 'discovery' => 'Insurance Discovery',
                    'override' => 'Manual override', 'system' => 'Automatic monthly check',
                    'manual' => 'Manual entry', default => ($m ?: 'check'),
                };
            @endphp
            <div x-data="{ eligOpen: false, logOpen: false }" class="mb-4">
                @if($cov['state'] === 'inactive')
                    <div class="mb-3 flex items-start gap-2.5 rounded-xl border border-[#fecaca] bg-[#fef2f2] px-4 py-3">
                        <svg class="w-4 h-4 mt-0.5 text-[#dc2626] shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                        <div class="text-[12px] text-[#991b1b] leading-relaxed">
                            <span class="font-bold">Coverage is inactive.</span> The last check did not confirm active coverage{{ $covCheckedAt ? ' ('.$covCheckedAt->format('M j, Y').')' : '' }}. Re-verify (Insurance Discovery runs automatically if the member ID isn't found), or record an override below.
                        </div>
                    </div>
                @endif
                <div class="flex items-center justify-between gap-3 rounded-xl border px-4 py-3 {{ $cs['wrap'] }}">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="w-6 h-6 rounded-full {{ $cs['dot'] }} text-white flex items-center justify-center shrink-0">
                            @if($cs['clear'])
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                            @else
                                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                            @endif
                        </span>
                        <div class="min-w-0">
                            <div class="text-sm font-semibold {{ $cs['tx'] }} truncate">{{ $cov['label'] }}</div>
                            @if($covCheckedAt)
                                <div class="text-[11px] text-[#94a3b8]">Last checked {{ $covCheckedAt->format('M j, Y g:i A') }}@if($cov['method']) · via {{ $covMethodLabel($cov['method']) }}@endif</div>
                            @endif
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <button type="submit" form="elig-verify-{{ $client->id }}" title="Run a live coverage check through Stedi" class="inline-flex items-center justify-center font-semibold rounded-[9px] text-xs px-2.5 py-1.5 bg-[#E569B6] text-white hover:bg-[#C94A9A] transition-all">Verify eligibility</button>
                        <button type="button" @click="eligOpen = true"
                            class="inline-flex items-center justify-center font-semibold rounded-[9px] text-xs px-2.5 py-1.5 bg-white text-[#475569] border border-[#d8e2f0] hover:border-[#94a3b8] hover:text-[#1e293b] transition-all">
                            Record / override
                        </button>
                    </div>
                </div>

                {{-- Coverage log — full verification history (MICH + DHS), newest first. --}}
                <div class="mt-2">
                    <button type="button" @click="logOpen = !logOpen" class="inline-flex items-center gap-1.5 text-[11px] font-bold text-[#475569] hover:text-[#1e293b]">
                        <svg class="w-3 h-3 transition-transform" :class="logOpen ? 'rotate-90' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"/></svg>
                        Eligibility checks ({{ $covLog->count() }})
                    </button>
                    <div x-show="logOpen" x-cloak class="mt-2 rounded-xl border border-[#e6eef9] overflow-hidden">
                        @forelse($covLog as $cv)
                            <div class="flex items-start gap-2.5 px-3.5 py-2.5 {{ ! $loop->last ? 'border-b border-[#eef2f9]' : '' }}">
                                <span class="mt-1 w-2 h-2 rounded-full shrink-0 {{ $cv->coverage_active === true ? 'bg-[#E569B6]' : ($cv->coverage_active === false ? 'bg-[#dc2626]' : 'bg-[#94a3b8]') }}"></span>
                                <div class="min-w-0 flex-1">
                                    <div class="text-xs font-semibold text-[#0f172a]">
                                        {{ $cv->coverage_active === true ? 'Verified — coverage active' : ($cv->coverage_active === false ? 'Coverage inactive' : ($cv->result ?: 'Checked')) }}
                                        @if($cv->program)<span class="text-[10px] font-bold text-[#94a3b8] uppercase tracking-wide ml-1">{{ $cv->program }}</span>@endif
                                    </div>
                                    <div class="text-[11px] text-[#64748b]">{{ \Carbon\Carbon::parse($cv->checked_at)->format('M j, Y g:i A') }} · {{ $covMethodLabel($cv->method) }}@if($cv->checked_by) · {{ $cv->checked_by }}@endif</div>
                                </div>
                            </div>
                        @empty
                            <div class="px-3.5 py-3 text-[11px] text-[#94a3b8] italic">No coverage checks recorded yet. Verify eligibility (or record it) to start the log — it re-checks monthly once Stedi is connected.</div>
                        @endforelse
                    </div>
                </div>

                {{-- Record eligibility modal (manual now, eligibility agent posts here later) --}}
                <template x-teleport="body">
                    <div x-show="eligOpen" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4" @keydown.escape.window="eligOpen = false">
                        <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="eligOpen = false"></div>
                        <div class="relative w-full max-w-md bg-white rounded-[20px] shadow-2xl overflow-hidden" @click.stop>
                            <form method="POST" action="{{ route('clients.eligibility.record', $client->id) }}">
                                @csrf
                                <div class="px-7 py-5 border-b border-[#eef2f9] flex justify-between items-center">
                                    <h3 class="text-base font-bold text-[#0f172a]">Record eligibility check</h3>
                                    <button type="button" @click="eligOpen = false" class="text-[#94a3b8] hover:text-[#475569] text-xl leading-none">&times;</button>
                                </div>
                                <div class="p-7 space-y-4">
                                    <div>
                                        <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Result</label>
                                        <select name="eligibility_result" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                                            @foreach(['Eligible','Ineligible','Pending','Needs review'] as $r)<option @selected($client->eligibility_result === $r)>{{ $r }}</option>@endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-[#94a3b8] uppercase tracking-wide mb-1.5">Verified on</label>
                                        <input type="date" name="eligibility_verified_date" value="{{ $client->eligibility_verified_date ? \Carbon\Carbon::parse($client->eligibility_verified_date)->toDateString() : now()->toDateString() }}" class="w-full px-3.5 py-2.5 rounded-[9px] border border-card-border bg-white text-sm outline-none focus:border-[#E569B6]">
                                    </div>
                                </div>
                                <div class="px-7 py-4 border-t border-[#eef2f9] flex justify-end gap-2.5">
                                    <x-ui.btn variant="outline" type="button" x-on:click="eligOpen = false">Cancel</x-ui.btn>
                                    <button type="submit" class="inline-flex items-center justify-center font-semibold rounded-[9px] text-sm px-4 py-2 bg-[#E569B6] text-white hover:bg-[#C94A9A] transition">Save result</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </template>
            </div>

            <div class="grid grid-cols-2 gap-x-4 gap-y-4">
                <x-clients.efield label="Insurance name" name="mco_name" type="select" :options="$mcoOptions"
                    :value="$client->mco_name" placeholder="Select insurer" dropdown col="2" />
                <x-clients.efield label="Program" name="coverage_type_id" type="select"
                    :options="$coverageOptions" :selected="$client->coverage_type_id"
                    :display="$client->coverageType?->name ?? ($program.' — Medicaid')" placeholder="Select program" dropdown col="2" />
                <x-clients.efield label="Medicaid ID" name="member_id" type="text" :value="$client->member_id" />
                <x-clients.efield label="Health plan ID" name="health_plan_id" type="text" :value="$client->health_plan_id" placeholder="e.g. AET-000000-00" />
                <x-clients.efield label="Medicare ID (dual)" name="medicare_id" type="text" :value="$client->medicare_id" placeholder="e.g. 1AB-CD2-EF34" />
                <x-clients.efield label="Coverage change" editOnly name="coverage_effective_date" type="date" :value="null" col="2"
                    hint="Only used when you change the Program or Insurance above. Leave blank to use today. Months already billed stay locked to the previous coverage; new months use the new coverage from this date forward." />
                {{-- Diagnosis (ICD-10) moved to "Primary Care Physician & Medical" — it's a
                     clinical field. MICH pulls it from the PA; DHS from the medical-needs form. --}}
                {{-- Worker assignment depends on program: DHS clients are served by an
                     Adult Services Worker (who receives Home Help billing); every other
                     program uses a Case Coordinator. Show only the relevant one. --}}
                @if($client->program_label === 'DHS')
                    <x-clients.efield label="DHS ASW (Adult Services Worker)" name="asw_contact_id" type="select"
                        :options="$aswOptions" :selected="$aswLinked?->id"
                        :display="$aswLinked ? $aswLinked->name.($aswLinked->email ? ' · '.$aswLinked->email : '') : null"
                        placeholder="Select ASW from Directory" dropdown col="2" />
                @else
                    <x-clients.efield label="Case coordinator" name="coordinator_contact_id" type="select"
                        :options="$coordinatorOptions" :selected="$coordinator && ($coordinator->type === \App\Models\Contact::TYPE_CASE_COORDINATOR || str_contains(strtolower($coordinator->pivot->role ?? ''), 'coordinator')) ? $coordinator->id : null"
                        :display="$coordinator?->name" placeholder="Select coordinator from Directory" dropdown col="2" />
                @endif
            </div>
        {{-- Coverage change history — timestamped log of program / insurance changes --}}
        @php $coverageChanges = $client->coverageChanges()->with('user')->take(25)->get(); @endphp
        <div x-data="{ ccOpen: false }" class="vx-covhist mt-3 pt-3 border-t border-card-border">
            <button type="button" @click="ccOpen = !ccOpen" class="w-full flex items-center justify-between gap-3 text-left">
                <span class="text-sm font-semibold text-[#E569B6] hover:text-[#C94A9A]">Coverage change history</span>
                <span class="text-xs text-[#94a3b8]">{{ $coverageChanges->count() }} change{{ $coverageChanges->count() == 1 ? '' : 's' }} · <span x-text="ccOpen ? 'hide' : 'view'"></span></span>
            </button>
            <div x-show="ccOpen" x-cloak class="mt-3 space-y-2.5 border-t border-[#eef2f9] pt-3">
                @forelse($coverageChanges as $cc)
                    <div class="flex items-start gap-2.5 text-sm">
                        <span class="w-1.5 h-1.5 rounded-full bg-[#E569B6] mt-2 shrink-0"></span>
                        <div class="min-w-0">
                            <div><span class="font-semibold text-[#0f172a]">{{ $cc->fieldLabel() }}:</span>
                                <span class="text-[#b54708]">{{ $cc->old_value }}</span>
                                <span class="text-[#94a3b8]">→</span>
                                <span class="text-[#067647] font-semibold">{{ $cc->new_value }}</span></div>
                            <div class="text-xs text-[#94a3b8]">@if($cc->effective_date)<span class="font-semibold text-[#334155]">Effective {{ $cc->effective_date->format('M j, Y') }}</span> · @endif recorded {{ $cc->created_at?->format('M j, Y') }} · {{ $cc->user?->name ?? 'System' }}</div>
                            <div class="text-[11px] text-[#94a3b8]">Billing already sent for prior months stays locked to the previous {{ strtolower($cc->fieldLabel()) }}; new months use this one.</div>
                        </div>
                    </div>
                @empty
                    <p class="text-xs text-[#94a3b8]">No coverage changes recorded yet. When the program or insurance is changed above, it's logged here with the previous value, the timestamp, and who changed it.</p>
                @endforelse
            </div>
        </div>
        </x-clients.edit-panel>

        {{-- Household & Live-In moved to the Caregiver Assignment tab (it is a caregiver attribute) — see 3.4. --}}

        @include('pages.clients.partials.household-panel')

{{-- Emergency Contact — sits beside Primary Care Physician & Medical.
             ("At a glance" now lives as a strip under the patient banner.) --}}
        <x-clients.edit-panel title="Emergency Contact" :action="$updateUrl" section="emergency" tab="demographics">
            <div class="grid grid-cols-2 gap-x-4 gap-y-4">
                <x-clients.efield label="Name" name="emergency_name" type="text" :value="$emergencyName" />
                <x-clients.efield label="Relationship" name="emergency_relationship" type="select" :options="$relationshipOptions" :value="$emergencyRelationship" placeholder="Select relationship" dropdown />
                <x-clients.efield label="Phone" name="emergency_phone" type="tel" :value="$emergency?->phone" placeholder="(000) 000-0000" />
                <x-clients.efield label="Email" name="emergency_email" type="email" :value="$emergency?->email" />
            </div>
        </x-clients.edit-panel>
    </div>
    </div>
</div>

{{-- Alpine components for SSN and PCP --}}
@push('scripts')
<script>
function ssnField({ last4, masked, revealUrl }) {
    return {
        ssn: last4 ? '' : '',
        orig: '',
        masked: masked,
        fullSsn: '',
        revealed: false,

        formatSsn(input) {
            let raw = input.value.replace(/\D/g, '').substring(0, 9);
            if (raw.length > 5) {
                input.value = raw.substring(0,3) + '-' + raw.substring(3,5) + '-' + raw.substring(5);
            } else if (raw.length > 3) {
                input.value = raw.substring(0,3) + '-' + raw.substring(3);
            } else {
                input.value = raw;
            }
            this.ssn = input.value;
        },

        async toggleReveal() {
            if (this.revealed) {
                this.revealed = false;
                this.fullSsn = '';
                return;
            }
            try {
                const resp = await fetch(revealUrl, {
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
                });
                const data = await resp.json();
                if (data.ssn) {
                    this.fullSsn = data.ssn;
                    this.revealed = true;
                    // Auto-hide after 8 seconds
                    setTimeout(() => { this.revealed = false; this.fullSsn = ''; }, 8000);
                }
            } catch(e) {}
        }
    };
}

function icd10List({ map, rows }) {
    return {
        map: map || {},
        rows: (rows && rows.length) ? rows : [{ code: '', description: '' }],
        orig: [],
        syncDesc(i) {
            // Auto-fill this row's description when its code is a known one.
            const d = this.map[this.rows[i].code];
            if (d) { this.rows[i].description = d; }
        },
        addRow() { this.rows.push({ code: '', description: '' }); },
        removeRow(i) {
            this.rows.splice(i, 1);
            if (!this.rows.length) { this.rows.push({ code: '', description: '' }); }
        },
    };
}

function pcpPanel({ pcpMap, clientPcp, clientPcpPhone, clientPcpFax, clientPcpNpi }) {
    return {
        selectedId: '',
        selectedPcpName: clientPcp || '',
        pcpPhone: clientPcpPhone || '',
        pcpFax: clientPcpFax || '',
        pcpNpi: clientPcpNpi || '',

        onPcpChange() {
            if (!this.selectedId) {
                this.selectedPcpName = '';
                this.pcpPhone = '';
                this.pcpFax = '';
                this.pcpNpi = '';
                return;
            }
            const pcp = pcpMap[this.selectedId];
            if (pcp) {
                this.selectedPcpName = pcp.name;
                this.pcpPhone = pcp.phone || '';
                this.pcpFax   = pcp.fax   || '';
                this.pcpNpi   = pcp.provider_id || '';
            }
        }
    };
}
</script>
@endpush
