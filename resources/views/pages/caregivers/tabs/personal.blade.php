@php
    $c = $caregiver;
    $updateUrl = route('caregivers.update', $c->id);

    // SSN — full value stored encrypted, shown masked with an eye-toggle reveal
    // (identical treatment to the client profile).
    $ssnLast4 = $c->ssn_last4;
    if (! $ssnLast4) {
        try {
            $full = preg_replace('/\D/', '', (string) $c->ssn_encrypted);
            $ssnLast4 = strlen($full) >= 4 ? substr($full, -4) : null;
        } catch (\Throwable $e) {
            $ssnLast4 = null;
        }
    }
    $ssnMasked    = $ssnLast4 ? '•••-••-'.$ssnLast4 : '— none on file —';
    $ssnRevealUrl = route('caregivers.ssn.reveal', $c->id);

    // MILogin password — encrypted at rest, masked with reveal.
    $hasMiloginPw   = ! empty($c->milogin_password);
    $miloginRevealUrl = route('caregivers.milogin.reveal', $c->id);

    // CHAMPS enrollment status — dropdown, defaults to Pending.
    $champsStatusOptions = ['Pending'=>'Pending','Associated'=>'Associated','Approved'=>'Approved','Denied'=>'Denied','Revoked'=>'Revoked'];

    // Employment section mirrors the client chart's "Pay Eligibility" panel (editable here).
    $scheduleOptions = ['Weekly'=>'Weekly','Bi-weekly'=>'Bi-weekly','Semi-monthly'=>'Semi-monthly','Monthly'=>'Monthly'];
    $payTypeOptions  = ['W-2 · hourly'=>'W-2 · hourly','1099 · contractor'=>'1099 · contractor'];
    $champsDateDisp  = $c->champs_association_date?->format('F j, Y') ?: '—';
@endphp

<div class="grid grid-cols-1 lg:grid-cols-2 gap-5 items-start">
<div class="space-y-5">

    {{-- Personal Information --}}
    <x-caregivers.edit-panel title="Personal Information" :action="$updateUrl" section="personal" tab="personal">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <x-clients.efield label="First Name" name="first_name" :value="$c->first_name" required />
            <x-clients.efield label="Last Name" name="last_name" :value="$c->last_name" required />
            <x-clients.efield label="Date of Birth" name="date_of_birth" type="date" :value="$c->date_of_birth?->format('Y-m-d')"
                :display="$c->date_of_birth ? $c->date_of_birth->format('m/d/Y').' ('.$c->date_of_birth->age.')' : ''" />
            {{-- SSN — masked by default, eye toggle reveals full via AJAX (matches client profile) --}}
            <div x-data="ssnField({ last4: @js($ssnLast4), masked: @js($ssnMasked), revealUrl: @js($ssnRevealUrl) })"
                 x-init="orig = ssn; if (typeof panelId !== 'undefined') {
                    window.addEventListener('cl-cancel-' + panelId, () => { ssn = orig; revealed = false; prefilled = false; });
                    window.addEventListener('cl-commit-' + panelId, () => { orig = ssn; });
                 }"
                 x-effect="if (editing) ensurePrefilled()">
                <label class="block text-[10px] font-black text-[#94a3b8] uppercase tracking-wider mb-1.5">SSN</label>
                {{-- View mode --}}
                <div x-show="!editing" class="relative">
                    <div class="px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] bg-white text-sm font-medium text-[#0f172a] flex items-center justify-between">
                        <span x-text="revealed ? fullSsn : masked" class="font-mono tracking-widest"></span>
                        <button type="button" @click="toggleReveal()" :title="revealed ? 'Hide SSN' : 'Show full SSN'" class="text-[#94a3b8] hover:text-[#E569B6] transition-colors ml-2">
                            <svg x-show="!revealed" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg x-show="revealed" x-cloak class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                        </button>
                    </div>
                </div>
                {{-- Edit mode --}}
                <div x-show="editing" x-cloak>
                    <input type="text" name="ssn" x-model="ssn" placeholder="###-##-####" maxlength="11"
                        @input="formatSsn($event.target)"
                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] bg-white text-sm font-mono font-medium text-[#0f172a] outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 placeholder-[#94a3b8] tracking-widest">
                    <p class="mt-1 text-[10px] text-[#94a3b8]">Enter the full SSN — only the last four are shown after saving.</p>
                </div>
            </div>
            <x-clients.efield label="Gender" name="gender" :value="$c->gender" />
            <x-clients.efield label="Phone Number" name="phone" type="tel" :value="$c->phone" />
            {{-- Address split like the client profile — Google Maps autocomplete fills city/state/zip/county --}}
            @php $vxNoAddr = ! $c->address && ! $c->city && ! $c->state && ! $c->zip_code; @endphp
@if($vxNoAddr)
<div x-show="!editing" class="col-span-2"><div><span class="text-xs font-semibold text-[#94a3b8] uppercase tracking-wide">Address</span></div><div class="vxf-v" style="color:#849790">Not on file{{ $c->county ? ' · '.$c->county.' County' : '' }}</div></div>
<div x-show="editing" x-cloak class="col-span-2 grid grid-cols-1 md:grid-cols-2 gap-4">
@endif
<x-clients.efield label="Street Address" name="address" :value="$c->address" col="2" data-gmaps autocomplete="off" />
            <x-clients.efield label="City" name="city" :value="$c->city" />
            <x-clients.efield label="State" name="state" :value="$c->state" />
            <x-clients.efield label="ZIP Code" name="zip_code" :value="$c->zip_code" />
            <x-clients.efield label="County" name="county" :value="$c->county" />
@if($vxNoAddr)
</div>
@endif
            @php $fullAddr = trim(collect([$c->address, $c->city, $c->state, $c->zip_code])->filter()->implode(', ')); @endphp
            @if($fullAddr)
                <div class="col-span-2 -mt-2">
                    <a href="https://www.google.com/maps/search/?api=1&query={{ urlencode($fullAddr) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#E569B6] hover:text-[#C94A9A]">
                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                        View on map
                    </a>
                </div>
            @endif
            <x-clients.efield label="Email" name="email" type="email" :value="$c->email" />
            <x-clients.efield label="Preferred Language" name="preferred_language" :value="$c->preferred_language" col="2" />
        </div>
    </x-caregivers.edit-panel>

{{-- Emergency Contact --}}
<x-caregivers.edit-panel title="Emergency Contact" :action="$updateUrl" section="emergency" tab="personal">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <x-clients.efield label="Name" name="emergency_contact_name" :value="$c->emergency_contact_name" />
                <x-clients.efield label="Relationship" name="emergency_contact_relationship" :value="$c->emergency_contact_relationship" />
                <x-clients.efield label="Phone" name="emergency_contact_phone" type="tel" :value="$c->emergency_contact_phone" />
                <x-clients.efield label="Email" name="emergency_contact_email" type="email" :value="$c->emergency_contact_email" />
            </div>
        </x-caregivers.edit-panel>
</div>
<div class="space-y-5">

    

    {{-- Employment — editable; mirrors + feeds the client chart's "Pay Eligibility" panel --}}
    <x-caregivers.edit-panel title="Employment" :action="$updateUrl" section="employment" tab="personal">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <x-clients.efield label="Employment" name="pay_schedule" type="select" :options="$scheduleOptions" :selected="$c->pay_schedule" placeholder="Select schedule" dropdown :value="$c->pay_schedule" />
            <x-clients.efield label="Pay type" name="pay_type" type="select" :options="$payTypeOptions" :selected="$c->pay_type" placeholder="Select pay type" dropdown :value="$c->pay_type" />
            <x-clients.efield label="Hourly pay rate" name="hourly_wage" type="number" :value="$c->hourly_wage"
                :display="$c->hourly_wage !== null ? '$'.number_format((float) $c->hourly_wage, 2).' / hour' : ''" />
            <x-clients.efield label="Hire Date" name="hire_date" type="date" :value="$c->hire_date?->format('Y-m-d')" :display="$c->hire_date?->format('F j, Y') ?? ''" />
            <x-clients.efield label="CHAMPS association date" name="champs_association_date" type="date" :value="$c->champs_association_date?->format('Y-m-d')" :display="$champsDateDisp" col="2" />
        </div>
        <p class="mt-3 text-[11px] text-[#94a3b8]">This is the caregiver's employment record — it feeds the Pay Eligibility shown on each client's chart. Wage and schedule can also be managed on the <a href="{{ route('caregivers.show', $c->id) }}?tab=pay" class="font-semibold text-[#E569B6] hover:underline">Pay &amp; Payroll</a> tab.</p>
    </x-caregivers.edit-panel>

@include('pages.caregivers.partials.application-panel')

{{-- CHAMPS & Provider --}}
    <x-caregivers.edit-panel title="CHAMPS & Provider" :action="$updateUrl" section="champs" tab="personal">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <x-clients.efield label="CHAMPS Provider ID" name="champs_provider_id" :value="$c->champs_provider_id" />
            <x-clients.efield label="CHAMPS Status" name="champs_status" type="select" :options="$champsStatusOptions" :selected="$c->champs_status ?: 'Pending'" placeholder="Select status" dropdown :value="$c->champs_status ?: 'Pending'" />
            <x-clients.efield label="Association Date" name="champs_association_date" type="date" :value="$c->champs_association_date?->format('Y-m-d')"
                :display="$c->champs_association_date?->format('F j, Y') ?? ''" />
            <x-clients.efield label="MILogin User ID" name="milogin_user_id" :value="$c->milogin_user_id" />
            {{-- MILogin password — encrypted at rest, masked with an eye-toggle reveal --}}
            <div x-data="secretField({ hasValue: @js($hasMiloginPw), revealUrl: @js($miloginRevealUrl) })"
                 x-init="if (typeof panelId !== 'undefined') { window.addEventListener('cl-cancel-' + panelId, () => { value = ''; revealed = false; shown = false; prefilled = false; }); }"
                 x-effect="if (editing) ensurePrefilled()">
                <label class="block text-[10px] font-black text-[#94a3b8] uppercase tracking-wider mb-1.5">MILogin Password</label>
                {{-- View mode --}}
                <div x-show="!editing" class="relative">
                    <div class="px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] bg-white text-sm font-medium text-[#0f172a] flex items-center justify-between">
                        <span x-text="revealed ? fullValue : (hasValue ? '••••••••' : '— none on file —')" class="font-mono tracking-widest"></span>
                        <button type="button" x-show="hasValue" @click="toggleReveal()" :title="revealed ? 'Hide password' : 'Show password'" class="text-[#94a3b8] hover:text-[#E569B6] transition-colors ml-2">
                            <svg x-show="!revealed" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg x-show="revealed" x-cloak class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                        </button>
                    </div>
                </div>
                {{-- Edit mode — value prefilled so it doesn't disappear; eye toggles show/hide while typing --}}
                <div x-show="editing" x-cloak>
                    <div class="relative">
                        <input :type="shown ? 'text' : 'password'" name="milogin_password" x-model="value" placeholder="MILogin password" autocomplete="new-password"
                            class="w-full px-3.5 py-2.5 pr-10 rounded-[9px] border border-[#e2e8f0] bg-white text-sm font-mono font-medium text-[#0f172a] outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 placeholder-[#94a3b8]">
                        <button type="button" @click="shown = !shown" :title="shown ? 'Hide' : 'Show'" class="absolute right-3 top-1/2 -translate-y-1/2 text-[#94a3b8] hover:text-[#E569B6] transition-colors">
                            <svg x-show="!shown" class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                            <svg x-show="shown" x-cloak class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                        </button>
                    </div>
                    <p class="mt-1 text-[10px] text-[#94a3b8]">Shown here so you can edit it. Stored encrypted.</p>
                </div>
            </div>
        </div>
        <div class="vcg-linkrow"><span>App access, CHAMPS agent &amp; state portals</span><a href="#apps-access" onclick="document.getElementById('apps-access').scrollIntoView({behavior:'smooth',block:'start'});return false;">Apps &amp; Access ↓</a></div>
    </x-caregivers.edit-panel>
</div>
</div>

    

@push('scripts')
<script>
// SSN field — masked by default, eye toggle reveals the full value via AJAX.
// Mirrors the client profile's ssnField so both charts behave identically.
if (typeof window.ssnField !== 'function') {
    window.ssnField = function ({ last4, masked, revealUrl }) {
        return {
            ssn: '',
            orig: '',
            last4: last4,
            masked: masked,
            fullSsn: '',
            revealed: false,
            prefilled: false,
            prefilling: false,
            // On opening Edit, load the stored SSN into the input so it doesn't
            // look blank/"disappear". Fetches the full value once via the reveal
            // endpoint (a blank save preserves it server-side either way).
            async ensurePrefilled() {
                if (this.prefilled || this.prefilling || !this.last4 || this.ssn) return;
                this.prefilling = true;
                try {
                    const resp = await fetch(revealUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
                    const data = await resp.json();
                    if (data.ssn) { this.ssn = data.ssn; this.orig = data.ssn; }
                } catch (e) {}
                this.prefilled = true;
                this.prefilling = false;
            },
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
                if (this.revealed) { this.revealed = false; this.fullSsn = ''; return; }
                try {
                    const resp = await fetch(revealUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
                    const data = await resp.json();
                    if (data.ssn) {
                        this.fullSsn = data.ssn;
                        this.revealed = true;
                        setTimeout(() => { this.revealed = false; this.fullSsn = ''; }, 8000);
                    }
                } catch (e) {}
            }
        };
    };
}

// Generic masked-secret field (MILogin password) — reveal via AJAX, auto-hide.
if (typeof window.secretField !== 'function') {
    window.secretField = function ({ hasValue, revealUrl }) {
        return {
            value: '',
            hasValue: !!hasValue,
            fullValue: '',
            revealed: false,
            shown: false,
            prefilled: false,
            prefilling: false,
            // On opening Edit, load the stored password into the box so it doesn't
            // look blank/"disappear". Fetched once via the reveal endpoint.
            async ensurePrefilled() {
                if (this.prefilled || this.prefilling || !this.hasValue || this.value) return;
                this.prefilling = true;
                try {
                    const resp = await fetch(revealUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
                    const data = await resp.json();
                    if (data.password) { this.value = data.password; }
                } catch (e) {}
                this.prefilled = true;
                this.prefilling = false;
            },
            async toggleReveal() {
                if (this.revealed) { this.revealed = false; this.fullValue = ''; return; }
                try {
                    const resp = await fetch(revealUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' } });
                    const data = await resp.json();
                    if (data.password) {
                        this.fullValue = data.password;
                        this.revealed = true;
                        setTimeout(() => { this.revealed = false; this.fullValue = ''; }, 8000);
                    }
                } catch (e) {}
            }
        };
    };
}
</script>
@endpush