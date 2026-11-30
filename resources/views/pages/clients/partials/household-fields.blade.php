{{--
    Household & benefits fields (Enroll Client step + Demographics tab). Sep 2026.
    Feeds the client-side questions on the state forms: DHS-390 living arrangement and
    benefits, marital status (Client Application), guardian, TTY, MSA-4676 service start.
    Usage: @include('pages.clients.partials.household-fields', ['hh' => $client->household_details ?? []])
--}}
@php
    $hh = $hh ?? [];
    $hhBenefits = \App\Support\ClientHousehold::BENEFITS;
    $hhSel = $hh['benefits'] ?? [];
    $hhIn = 'w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 bg-white';
    $hhLb = 'block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5';
@endphp
<div class="space-y-6" x-data="{ marital: @js($hh['marital_status'] ?? ''), withSpouse: @js(! empty($hh['lives_with_spouse'])), guardian: @js($hh['has_guardian'] ?? '') }">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div>
            <label class="{{ $hhLb }}">Marital status</label>
            <select name="household[marital_status]" x-model="marital" class="{{ $hhIn }}">
                <option value="">Select…</option>
                @foreach(\App\Support\ClientHousehold::MARITAL as $m)<option value="{{ $m }}">{{ $m }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="{{ $hhLb }}">TTY number <span class="text-[#94a3b8] normal-case font-normal">(only if deaf / hard of hearing)</span></label>
            <input type="tel" name="household[tty]" value="{{ $hh['tty'] ?? '' }}" class="{{ $hhIn }}" placeholder="(000) 000-0000">
        </div>
    </div>

    <div>
        <div class="{{ $hhLb }}">Living arrangement <span class="text-[#94a3b8] normal-case font-normal">(check all that apply)</span></div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-3 mt-2">
            <label class="flex items-center gap-2 text-sm font-medium text-[#334155]"><input type="checkbox" name="household[lives_alone]" value="1" @checked(! empty($hh['lives_alone'])) class="w-4 h-4 rounded-[5px] border-[#cbd5e1] text-[#E569B6]"> Lives alone</label>
            <label class="flex items-center gap-2 text-sm font-medium text-[#334155]"><input type="checkbox" name="household[lives_with_spouse]" value="1" x-model="withSpouse" class="w-4 h-4 rounded-[5px] border-[#cbd5e1] text-[#E569B6]"> Lives with spouse</label>
            <label class="flex items-center gap-2 text-sm font-medium text-[#334155]"><input type="checkbox" name="household[in_afc]" value="1" @checked(! empty($hh['in_afc'])) class="w-4 h-4 rounded-[5px] border-[#cbd5e1] text-[#E569B6]"> Lives in adult foster care / home for the aged</label>
            <div class="flex items-center gap-3 text-sm font-medium text-[#334155]">
                <span>Children under 18 in the home</span>
                <input type="number" min="0" max="20" name="household[children_count]" value="{{ $hh['children_count'] ?? '' }}" class="w-20 px-2.5 py-1.5 rounded-[8px] border border-[#e2e8f0] text-sm" placeholder="0">
            </div>
            <div class="flex items-center gap-3 text-sm font-medium text-[#334155]">
                <span>Other people in the home</span>
                <input type="number" min="0" max="20" name="household[others_count]" value="{{ $hh['others_count'] ?? '' }}" class="w-20 px-2.5 py-1.5 rounded-[8px] border border-[#e2e8f0] text-sm" placeholder="0">
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-5 rounded-xl border border-[#eef2f6] bg-[#f8fbfa] p-4" x-show="marital === 'Married' || withSpouse" x-cloak>
        <div>
            <label class="{{ $hhLb }}">Spouse full name</label>
            <input type="text" name="household[spouse_name]" value="{{ $hh['spouse_name'] ?? '' }}" class="{{ $hhIn }}">
        </div>
        <div>
            <label class="{{ $hhLb }}">Spouse date of birth</label>
            <input type="date" name="household[spouse_dob]" value="{{ $hh['spouse_dob'] ?? '' }}" class="{{ $hhIn }}">
        </div>
        <div>
            <label class="{{ $hhLb }}">Is the spouse disabled?</label>
            <select name="household[spouse_disabled]" class="{{ $hhIn }}">
                <option value="">—</option>
                @foreach(['Yes', 'No'] as $o)<option value="{{ $o }}" @selected(($hh['spouse_disabled'] ?? '') === $o)>{{ $o }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="{{ $hhLb }}">Is the spouse working?</label>
            <select name="household[spouse_working]" class="{{ $hhIn }}">
                <option value="">—</option>
                @foreach(['Yes', 'No'] as $o)<option value="{{ $o }}" @selected(($hh['spouse_working'] ?? '') === $o)>{{ $o }}</option>@endforeach
            </select>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
        <div>
            <label class="{{ $hhLb }}">In a hospital or nursing home now?</label>
            <select name="household[in_hospital]" class="{{ $hhIn }}">
                <option value="">—</option>
                @foreach(['No', 'Yes'] as $o)<option value="{{ $o }}" @selected(($hh['in_hospital'] ?? '') === $o)>{{ $o }}</option>@endforeach
            </select>
        </div>
        <div>
            <label class="{{ $hhLb }}">Has a legal guardian?</label>
            <select name="household[has_guardian]" x-model="guardian" class="{{ $hhIn }}">
                <option value="">—</option>
                @foreach(['No', 'Yes'] as $o)<option value="{{ $o }}">{{ $o }}</option>@endforeach
            </select>
        </div>
        <div x-show="guardian === 'Yes'" x-cloak>
            <label class="{{ $hhLb }}">Guardian's name</label>
            <input type="text" name="household[guardian_name]" value="{{ $hh['guardian_name'] ?? '' }}" class="{{ $hhIn }}">
        </div>
    </div>

    <div>
        <div class="{{ $hhLb }}">Other benefits the client receives <span class="text-[#94a3b8] normal-case font-normal">(Medicaid is taken from the Medicaid ID)</span></div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-y-2.5 gap-x-4 mt-2">
            @foreach($hhBenefits as $k => $label)
                <label class="flex items-center gap-2 text-sm font-medium text-[#334155]">
                    <input type="checkbox" name="household[benefits][]" value="{{ $k }}" @checked(in_array($k, $hhSel, true)) class="w-4 h-4 rounded-[5px] border-[#cbd5e1] text-[#E569B6] shrink-0"> {{ $label }}
                </label>
            @endforeach
        </div>
        <input type="text" name="household[benefits_other]" value="{{ $hh['benefits_other'] ?? '' }}" class="{{ $hhIn }} mt-3" placeholder="Other benefit (optional)">
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        <div>
            <label class="{{ $hhLb }}">Planned service start date <span class="text-[#94a3b8] normal-case font-normal">(MSA-4676)</span></label>
            <input type="date" name="household[service_start_date]" value="{{ $hh['service_start_date'] ?? '' }}" class="{{ $hhIn }}">
        </div>
    </div>

    <div x-data="{ cgPicked: @js($hh['cg_identified'] ?? '') }">
        <div class="{{ $hhLb }}">Caregiver <span class="text-[#94a3b8] normal-case font-normal">(if the client already has someone in mind — the Caregiver tab takes over once one is linked)</span></div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5 mt-2">
            <div>
                <label class="{{ $hhLb }}">Is a caregiver already picked?</label>
                <select name="household[cg_identified]" x-model="cgPicked" class="{{ $hhIn }}">
                    <option value="">—</option>
                    @foreach(['Yes', 'No'] as $o)<option value="{{ $o }}">{{ $o }}</option>@endforeach
                </select>
            </div>
            <div x-show="cgPicked === 'Yes'" x-cloak>
                <label class="{{ $hhLb }}">Caregiver's full name</label>
                <input type="text" name="household[cg_name]" value="{{ $hh['cg_name'] ?? '' }}" class="{{ $hhIn }}">
            </div>
            <div x-show="cgPicked === 'Yes'" x-cloak>
                <label class="{{ $hhLb }}">Relationship to the client</label>
                <input type="text" name="household[cg_relationship]" value="{{ $hh['cg_relationship'] ?? '' }}" class="{{ $hhIn }}" placeholder="e.g. Son, niece, friend">
            </div>
            <div x-show="cgPicked === 'Yes'" x-cloak>
                <label class="{{ $hhLb }}">Caregiver's phone</label>
                <input type="tel" name="household[cg_phone]" value="{{ $hh['cg_phone'] ?? '' }}" class="{{ $hhIn }}" placeholder="(000) 000-0000">
            </div>
            <div x-show="cgPicked === 'Yes'" x-cloak>
                <label class="{{ $hhLb }}">Lives at the same address?</label>
                <select name="household[cg_same_address]" class="{{ $hhIn }}">
                    <option value="">—</option>
                    @foreach(['Yes', 'No'] as $o)<option value="{{ $o }}" @selected(($hh['cg_same_address'] ?? '') === $o)>{{ $o }}</option>@endforeach
                </select>
            </div>
        </div>
    </div>

    <div>
        <div class="{{ $hhLb }}">Signing for the client <span class="text-[#94a3b8] normal-case font-normal">(leave blank if the client signs their own forms)</span></div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5 mt-2">
            <div>
                <label class="{{ $hhLb }}">Name of person signing</label>
                <input type="text" name="household[rep_name]" value="{{ $hh['rep_name'] ?? '' }}" class="{{ $hhIn }}" placeholder="e.g. guardian or family member">
            </div>
            <div>
                <label class="{{ $hhLb }}">Relationship to the client</label>
                <input type="text" name="household[rep_relationship]" value="{{ $hh['rep_relationship'] ?? '' }}" class="{{ $hhIn }}" placeholder="e.g. Daughter, legal guardian">
            </div>
        </div>
    </div>
</div>
