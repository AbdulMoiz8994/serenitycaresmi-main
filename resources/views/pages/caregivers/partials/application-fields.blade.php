{{--
    Caregiver "Forms details" (Add Caregiver step + Personal tab card). Sep 2026.
    The answers the caregiver packet asks for that the rest of the chart doesn't hold:
    I-9, MSA-204, SSHC Employment Application work history, W-4 steps 2–4, Direct Deposit, Insurance Waiver.
    Usage: @include('pages.caregivers.partials.application-fields', ['app' => $caregiver->application_details ?? [], 'inWizard' => false])
--}}
@php
    $app = $app ?? [];
    $inWizard = $inWizard ?? false;
    $apIn = 'w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm text-[#0f172a] outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 bg-white';
    $apLb = 'block text-[11px] font-bold text-[#64748b] uppercase tracking-wide mb-1.5';
    $apHint = 'text-[#94a3b8] normal-case font-normal tracking-normal';
    $apSec = $inWizard ? 'bg-[#F8F9FB] rounded-[20px] border border-[#e2e8f0] p-6' : 'pt-5 border-t border-[#eef2f6] first:pt-0 first:border-t-0';
    $apH = $inWizard ? 'text-[16px] font-bold text-[#1e293b]' : 'text-[14px] font-bold text-[#0f172a]';
    $apSub = 'text-[12px] text-[#94a3b8] mt-0.5 mb-4';
    $v = fn ($k) => $app[$k] ?? '';
@endphp
<div class="space-y-6" x-data="{
        i9: @js($app['i9_status'] ?? ''),
        docs: @js($app['i9_docs'] ?? ''),
        waiver: @js($app['waiver_reason'] ?? ''),
        excluded: @js($app['excluded'] ?? ''),
        convicted: @js($app['convicted'] ?? ''),
    }">

    {{-- 1 · Name & contact extras --}}
    <div class="{{ $apSec }}">
        <h3 class="{{ $apH }}">Name &amp; contact extras</h3>
        <p class="{{ $apSub }}">Asked on the I-9 and the MSA-204</p>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-5">
            <div>
                <label class="{{ $apLb }}">Middle initial</label>
                <input type="text" name="application[middle_initial]" value="{{ $v('middle_initial') }}" maxlength="1" class="{{ $apIn }}">
            </div>
            <div class="md:col-span-3">
                <label class="{{ $apLb }}">Other last names used <span class="{{ $apHint }}">(maiden name, etc.)</span></label>
                <input type="text" name="application[other_last_names]" value="{{ $v('other_last_names') }}" class="{{ $apIn }}" placeholder="Leave blank if none">
            </div>
            <div>
                <label class="{{ $apLb }}">Apt / unit #</label>
                <input type="text" name="application[apt]" value="{{ $v('apt') }}" class="{{ $apIn }}">
            </div>
            <div class="md:col-span-3">
                <label class="{{ $apLb }}">Home phone <span class="{{ $apHint }}">(only if different from the cell)</span></label>
                <input type="tel" name="application[home_phone]" value="{{ $v('home_phone') }}" class="{{ $apIn }}" placeholder="(000) 000-0000">
            </div>
            <div class="md:col-span-4">
                <label class="{{ $apLb }}">Accommodations needed <span class="{{ $apHint }}">(only if they said yes)</span></label>
                <input type="text" name="application[accommodations_text]" value="{{ $v('accommodations_text') }}" class="{{ $apIn }}">
            </div>
        </div>
    </div>

    {{-- 2 · Background disclosures --}}
    <div class="{{ $apSec }}">
        <h3 class="{{ $apH }}">Background disclosures</h3>
        <p class="{{ $apSub }}">Employment Application and MSA-204 Section 4</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
            @unless($inWizard)
            <div>
                <label class="{{ $apLb }}">Ever convicted of a felony or misdemeanor?</label>
                <select name="application[convicted]" x-model="convicted" class="{{ $apIn }}">
                    <option value="">—</option><option value="No">No</option><option value="Yes">Yes</option>
                </select>
            </div>
            @endunless
            <div class="{{ $inWizard ? 'md:col-span-2' : '' }}" @if($inWizard) x-show="form.convicted" x-cloak @else x-show="convicted === 'Yes'" x-cloak @endif>
                <label class="{{ $apLb }}">Conviction — please explain</label>
                <input type="text" name="application[convicted_text]" value="{{ $v('convicted_text') }}" class="{{ $apIn }}">
            </div>
            <div>
                <label class="{{ $apLb }}">Ever removed from / barred from a state or federal program?</label>
                <select name="application[excluded]" x-model="excluded" class="{{ $apIn }}">
                    <option value="">—</option><option value="No">No</option><option value="Yes">Yes</option>
                </select>
            </div>
            <div x-show="excluded === 'Yes'" x-cloak>
                <label class="{{ $apLb }}">Which program and why</label>
                <input type="text" name="application[excluded_text]" value="{{ $v('excluded_text') }}" class="{{ $apIn }}">
            </div>
        </div>
    </div>

    {{-- 3 · I-9 --}}
    <div class="{{ $apSec }}">
        <h3 class="{{ $apH }}">I-9 — citizenship / work status</h3>
        <p class="{{ $apSub }}">Section 1 of the I-9. The caregiver still signs it.</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-2.5">
            @foreach(\App\Support\CaregiverApplication::I9_STATUS as $k => $label)
            <label class="flex items-center gap-2 text-sm font-medium text-[#334155] cursor-pointer">
                <input type="radio" name="application[i9_status]" value="{{ $k }}" x-model="i9" class="w-4 h-4 border-[#cbd5e1] text-[#E569B6] focus:ring-[#E569B6]"> {{ $label }}
            </label>
            @endforeach
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-5 mt-4" x-show="i9 === 'lpr' || i9 === 'alien'" x-cloak>
            <div>
                <label class="{{ $apLb }}">USCIS / A-Number</label>
                <input type="text" name="application[a_number]" value="{{ $v('a_number') }}" class="{{ $apIn }}">
            </div>
            <div x-show="i9 === 'alien'">
                <label class="{{ $apLb }}">Authorized to work until</label>
                <input type="date" name="application[work_auth_exp]" value="{{ $v('work_auth_exp') }}" class="{{ $apIn }}">
            </div>
            <div x-show="i9 === 'alien'">
                <label class="{{ $apLb }}">OR Form I-94 admission #</label>
                <input type="text" name="application[i94_number]" value="{{ $v('i94_number') }}" class="{{ $apIn }}">
            </div>
            <div x-show="i9 === 'alien'">
                <label class="{{ $apLb }}">OR foreign passport # and country</label>
                <input type="text" name="application[passport]" value="{{ $v('passport') }}" class="{{ $apIn }}">
            </div>
        </div>

        <div class="mt-5 pt-4 border-t border-[#e2e8f0]/70">
            <div class="{{ $apLb }}">ID documents the office reviewed <span class="{{ $apHint }}">(I-9 Section 2 — optional, can be done later)</span></div>
            <div class="flex flex-wrap gap-2 mt-1">
                <label class="flex items-center gap-2 text-sm font-medium text-[#334155] cursor-pointer px-3 py-1.5 rounded-lg border border-[#e2e8f0] bg-white">
                    <input type="radio" name="application[i9_docs]" value="A" x-model="docs" class="w-4 h-4 border-[#cbd5e1] text-[#E569B6]"> One List A document <span class="text-[#94a3b8] text-xs">(passport, green card)</span></label>
                <label class="flex items-center gap-2 text-sm font-medium text-[#334155] cursor-pointer px-3 py-1.5 rounded-lg border border-[#e2e8f0] bg-white">
                    <input type="radio" name="application[i9_docs]" value="BC" x-model="docs" class="w-4 h-4 border-[#cbd5e1] text-[#E569B6]"> List B + List C <span class="text-[#94a3b8] text-xs">(driver's license + SSN card)</span></label>
                <button type="button" x-show="docs" x-cloak @click="docs = ''" class="text-xs font-semibold text-[#64748b] hover:text-[#E569B6] px-2">Clear</button>
            </div>
            <input type="hidden" name="application[i9_docs]" value="" :disabled="docs !== ''">
            <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mt-4" x-show="docs === 'A'" x-cloak>
                <div><label class="{{ $apLb }}">Document title</label><input type="text" name="application[a_title]" value="{{ $v('a_title') }}" class="{{ $apIn }}" placeholder="U.S. Passport"></div>
                <div><label class="{{ $apLb }}">Issuing authority</label><input type="text" name="application[a_issuer]" value="{{ $v('a_issuer') }}" class="{{ $apIn }}" placeholder="U.S. Dept. of State"></div>
                <div><label class="{{ $apLb }}">Document #</label><input type="text" name="application[a_number_doc]" value="{{ $v('a_number_doc') }}" class="{{ $apIn }}"></div>
                <div><label class="{{ $apLb }}">Expiration</label><input type="date" name="application[a_exp]" value="{{ $v('a_exp') }}" class="{{ $apIn }}"></div>
            </div>
            <div class="space-y-4 mt-4" x-show="docs === 'BC'" x-cloak>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div><label class="{{ $apLb }}">List B title</label><input type="text" name="application[b_title]" value="{{ $v('b_title') }}" class="{{ $apIn }}" placeholder="Driver's license"></div>
                    <div><label class="{{ $apLb }}">Issuing authority</label><input type="text" name="application[b_issuer]" value="{{ $v('b_issuer') }}" class="{{ $apIn }}" placeholder="State of Michigan"></div>
                    <div><label class="{{ $apLb }}">Document #</label><input type="text" name="application[b_number]" value="{{ $v('b_number') }}" class="{{ $apIn }}"></div>
                    <div><label class="{{ $apLb }}">Expiration</label><input type="date" name="application[b_exp]" value="{{ $v('b_exp') }}" class="{{ $apIn }}"></div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                    <div><label class="{{ $apLb }}">List C title</label><input type="text" name="application[c_title]" value="{{ $v('c_title') }}" class="{{ $apIn }}" placeholder="Social Security card"></div>
                    <div><label class="{{ $apLb }}">Issuing authority</label><input type="text" name="application[c_issuer]" value="{{ $v('c_issuer') }}" class="{{ $apIn }}" placeholder="Social Security Admin."></div>
                    <div><label class="{{ $apLb }}">Document #</label><input type="text" name="application[c_number]" value="{{ $v('c_number') }}" class="{{ $apIn }}"></div>
                    <div><label class="{{ $apLb }}">Expiration <span class="{{ $apHint }}">(if any)</span></label><input type="date" name="application[c_exp]" value="{{ $v('c_exp') }}" class="{{ $apIn }}"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- 4 · Work history --}}
    <div class="{{ $apSec }}">
        <h3 class="{{ $apH }}">Work history</h3>
        <p class="{{ $apSub }}">Employment Application — last two employers (leave blank if none)</p>
        @foreach(['emp1' => 'Most recent employer', 'emp2' => 'Employer before that'] as $p => $title)
        <div class="{{ $loop->first ? '' : 'mt-5' }}">
            <div class="text-[12.5px] font-bold text-[#334155] mb-2">{{ $title }}</div>
            <div class="grid grid-cols-1 md:grid-cols-6 gap-4">
                <div class="md:col-span-3"><label class="{{ $apLb }}">Employer</label><input type="text" name="application[{{ $p }}_name]" value="{{ $v($p.'_name') }}" class="{{ $apIn }}"></div>
                <div class="md:col-span-3"><label class="{{ $apLb }}">Position</label><input type="text" name="application[{{ $p }}_position]" value="{{ $v($p.'_position') }}" class="{{ $apIn }}"></div>
                <div class="md:col-span-1"><label class="{{ $apLb }}">Start</label><input type="text" name="application[{{ $p }}_start]" value="{{ $v($p.'_start') }}" class="{{ $apIn }}" placeholder="MM/YYYY"></div>
                <div class="md:col-span-1"><label class="{{ $apLb }}">End</label><input type="text" name="application[{{ $p }}_end]" value="{{ $v($p.'_end') }}" class="{{ $apIn }}" placeholder="MM/YYYY"></div>
                <div class="md:col-span-2"><label class="{{ $apLb }}">Supervisor &amp; phone</label><input type="text" name="application[{{ $p }}_supervisor]" value="{{ $v($p.'_supervisor') }}" class="{{ $apIn }}"></div>
                <div class="md:col-span-2"><label class="{{ $apLb }}">Reason for leaving</label><input type="text" name="application[{{ $p }}_reason]" value="{{ $v($p.'_reason') }}" class="{{ $apIn }}"></div>
            </div>
        </div>
        @endforeach
        <div class="mt-5">
            <label class="{{ $apLb }}">Caregiving experience <span class="{{ $apHint }}">(if any — who they cared for and how long)</span></label>
            <textarea name="application[experience_text]" rows="2" class="{{ $apIn }} resize-none">{{ $v('experience_text') }}</textarea>
        </div>
    </div>

    {{-- 5 · W-4, deposit, insurance --}}
    <div class="{{ $apSec }}">
        <h3 class="{{ $apH }}">W-4, direct deposit &amp; insurance</h3>
        <p class="{{ $apSub }}">Filing status is set with pay. These fill the rest of the W-4 and the other pay forms.</p>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
            <label class="md:col-span-3 flex items-center gap-2 text-sm font-medium text-[#334155] cursor-pointer">
                <input type="checkbox" name="application[w4_multiple_jobs]" value="1" @checked(! empty($app['w4_multiple_jobs'])) class="w-4 h-4 rounded-[5px] border-[#cbd5e1] text-[#E569B6]">
                Has more than one job, or is married filing jointly and the spouse also works <span class="text-[#94a3b8] text-xs">(W-4 Step 2c)</span>
            </label>
            <div><label class="{{ $apLb }}">Children under 17 <span class="{{ $apHint }}">(× $2,000)</span></label><input type="number" min="0" max="20" name="application[w4_children]" value="{{ $v('w4_children') }}" class="{{ $apIn }}" placeholder="0"></div>
            <div><label class="{{ $apLb }}">Other dependents <span class="{{ $apHint }}">(× $500)</span></label><input type="number" min="0" max="20" name="application[w4_other_dependents]" value="{{ $v('w4_other_dependents') }}" class="{{ $apIn }}" placeholder="0"></div>
            <div><label class="{{ $apLb }}">Extra withholding / pay period</label><input type="text" name="application[w4_extra]" value="{{ $v('w4_extra') }}" class="{{ $apIn }}" placeholder="$0"></div>
            <div><label class="{{ $apLb }}">Other income / year <span class="{{ $apHint }}">(4a)</span></label><input type="text" name="application[w4_other_income]" value="{{ $v('w4_other_income') }}" class="{{ $apIn }}" placeholder="$0"></div>
            <div><label class="{{ $apLb }}">Deductions <span class="{{ $apHint }}">(4b)</span></label><input type="text" name="application[w4_deductions]" value="{{ $v('w4_deductions') }}" class="{{ $apIn }}" placeholder="$0"></div>
            <div class="hidden md:block"></div>
            <div><label class="{{ $apLb }}">Bank name</label><input type="text" name="application[bank_name]" value="{{ $v('bank_name') }}" class="{{ $apIn }}"></div>
            <div><label class="{{ $apLb }}">Routing number</label><input type="text" inputmode="numeric" maxlength="9" name="application[routing]" value="{{ $v('routing') }}" class="{{ $apIn }}" placeholder="9 digits"></div>
            <div class="flex items-end"><p class="text-[11.5px] text-[#94a3b8] pb-2.5">The account number isn't stored here — the caregiver writes it on the Direct Deposit form.</p></div>
        </div>

        <div class="mt-5 pt-4 border-t border-[#e2e8f0]/70">
            <div class="{{ $apLb }}">Why they're waiving the agency health plan <span class="{{ $apHint }}">(Insurance Waiver)</span></div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-x-6 gap-y-2.5 mt-1">
                @foreach(\App\Support\CaregiverApplication::WAIVER as $k => $label)
                <label class="flex items-center gap-2 text-sm font-medium text-[#334155] cursor-pointer">
                    <input type="radio" name="application[waiver_reason]" value="{{ $k }}" x-model="waiver" class="w-4 h-4 border-[#cbd5e1] text-[#E569B6]"> {{ $label }}
                </label>
                @endforeach
            </div>
            <div class="flex flex-wrap gap-4 mt-3" x-show="waiver === 'own'" x-cloak>
                @foreach(\App\Support\CaregiverApplication::WAIVER_TYPES as $t)
                <label class="flex items-center gap-2 text-sm font-medium text-[#334155]"><input type="checkbox" name="application[waiver_own_types][]" value="{{ $t }}" @checked(in_array($t, $app['waiver_own_types'] ?? [], true)) class="w-4 h-4 rounded-[5px] border-[#cbd5e1] text-[#E569B6]"> {{ $t }}</label>
                @endforeach
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-3" x-show="waiver === 'group'" x-cloak>
                <div>
                    <label class="{{ $apLb }}">Through</label>
                    <select name="application[waiver_group_via]" class="{{ $apIn }}">
                        <option value="">—</option>
                        @foreach(\App\Support\CaregiverApplication::GROUP_VIA as $o)<option value="{{ $o }}" @selected(($app['waiver_group_via'] ?? '') === $o)>{{ $o }}</option>@endforeach
                    </select>
                </div>
                <div class="md:col-span-2"><label class="{{ $apLb }}">Plan / employer</label><input type="text" name="application[waiver_group_text]" value="{{ $v('waiver_group_text') }}" class="{{ $apIn }}" placeholder="e.g. Blue Cross through spouse's job"></div>
            </div>
            <div class="mt-3" x-show="waiver === 'not_enroll'" x-cloak>
                <label class="{{ $apLb }}">Reason</label>
                <input type="text" name="application[waiver_not_enroll_text]" value="{{ $v('waiver_not_enroll_text') }}" class="{{ $apIn }}">
            </div>
        </div>
    </div>
</div>
@once
<style>
    /* Utilities this partial uses that the compiled Tailwind build doesn't include. */
    @media (min-width:768px){.md\:col-span-1{grid-column:span 1 / span 1}.md\:col-span-3{grid-column:span 3 / span 3}.md\:col-span-4{grid-column:span 4 / span 4}}
    .first\:border-t-0:first-child{border-top-width:0}
    .pb-2\.5{padding-bottom:.625rem}
    .border-\[\#e2e8f0\]\/70{border-color:rgb(226 232 240 / .7)}
    .bg-\[\#DFEEE9\]\/60{background-color:rgb(223 238 233 / .6)}
    .border-\[\#cfe3dc\]{border-color:#cfe3dc}
    .text-\[\#3f6b61\]{color:#2A3632}
</style>
@endonce
