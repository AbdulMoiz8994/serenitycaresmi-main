@extends('layouts.app')

@section('content')
@include('partials.wizard-brand')
@php
    $steps = [
        ['01', 'Basic Information',     'Name · DOB · Medicaid ID · SSN'],
        ['02', 'Contact & Address',     'Phone · Email · Address · County'],
        ['03', 'Program & Coverage',    'Coverage type · Insurance · IDs'],
        ['04', 'Primary Care Physician','PCP · Phone · Fax · NPI'],
        ['05', 'Emergency Contact',     'Name · Relationship · Phone · Email'],
        ['06', 'Household & Benefits', 'Living situation · Benefits · Guardian'],
        ['07', 'Review & Enroll',        'Confirm details and create profile'],
    ];

    $coverageOptions   = $coverageTypes->pluck('name', 'id')->toArray();
    $genderOptions     = ['Male', 'Female', 'Other', 'Prefer not to say'];
    $languageOptions   = ['English', 'Arabic', 'Spanish', 'French', 'Other'];
    $translatorOptions = ['No', 'Yes'];
    // Directory → Payers / MCOs drives the insurer list (fallback until payers exist).
    $mcoOptions        = $mcoOptions ?? \App\Support\DirectoryMcoOptions::list();
    $relOptions        = ['Son', 'Daughter', 'Spouse', 'Parent', 'Sibling', 'Friend', 'Guardian', 'Other'];
    $michiganCounties  = ['Alcona','Alger','Allegan','Alpena','Antrim','Arenac','Baraga','Barry','Bay','Benzie','Berrien','Branch','Calhoun','Cass','Charlevoix','Cheboygan','Chippewa','Clare','Clinton','Crawford','Delta','Dickinson','Eaton','Emmet','Genesee','Gladwin','Gogebic','Grand Traverse','Gratiot','Hillsdale','Houghton','Huron','Ingham','Ionia','Iosco','Iron','Isabella','Jackson','Kalamazoo','Kalkaska','Kent','Keweenaw','Lake','Lapeer','Leelanau','Lenawee','Livingston','Luce','Mackinac','Macomb','Manistee','Marquette','Mason','Mecosta','Menominee','Midland','Missaukee','Monroe','Montcalm','Montmorency','Muskegon','Newaygo','Oakland','Oceana','Ogemaw','Ontonagon','Osceola','Oscoda','Otsego','Ottawa','Presque Isle','Roscommon','Saginaw','St. Clair','St. Joseph','Sanilac','Schoolcraft','Shiawassee','Tuscola','Van Buren','Washtenaw','Wayne','Wexford'];
@endphp

<div class="w-full px-2 pb-20 vx-brand" x-data="clientWizard()"
     x-on:id-scanned.window="
        const d = $event.detail;
        if (d.first_name) form.first_name = d.first_name;
        if (d.last_name) form.last_name = d.last_name;
        const dob = window.idScanDob(d.date_of_birth); if (dob) form.dob = dob;
        // Street goes in Address; city / state / ZIP go in their own fields.
        if (d.address) form.address = String(d.address).trim();
        if (d.city) form.city = String(d.city).trim();
        if (d.state) { const st = String(d.state).trim().toUpperCase().slice(0, 2); if (/^[A-Z]{2}$/.test(st)) form.state = st; }
        if (d.zip) form.zip = String(d.zip).trim().slice(0, 10);
        const g = window.idScanSex(d.sex); if (g) form.gender = g;
     ">

    {{-- Header --}}
    <div class="flex items-center justify-between pt-3 pb-4">
        <div>
            <h1 class="text-[26px] font-black text-[#1e293b] tracking-tight">Enroll Client</h1>
            <p class="text-[12px] font-medium text-[#64748b] mt-1">Direct enrollment workflow · step <span x-text="step"></span> of 7 — <span x-text="steps[step-1][2]"></span></p>
        </div>
        <a href="{{ route('clients.index') }}" class="px-4 py-2 bg-white border border-[#e2e8f0] rounded-xl text-[12px] font-bold text-[#475569] shadow-sm hover:bg-gray-50">Cancel</a>
    </div>

    @if($errors->any())
    <div class="bg-red-50 border border-red-200 rounded-2xl px-6 py-4 mb-6 text-[12px] font-bold text-red-700">
        Please fix: {{ implode(' · ', $errors->all()) }}
    </div>
    @endif

    {{-- Client-side validation errors --}}
    <div x-show="Object.keys(errors).length > 0" x-cloak
         class="bg-red-50 border border-red-200 rounded-2xl px-6 py-4 mb-6 text-[12px] font-bold text-red-700">
        <template x-for="(msg, field) in errors" :key="field">
            <div x-text="msg"></div>
        </template>
    </div>

<form method="POST" action="{{ route('clients.store') }}" id="clientForm" autocomplete="off" x-ref="clientForm" @submit.prevent="submitForm()"
      @keydown.enter="if ($event.target.tagName !== 'TEXTAREA' && $event.target.type !== 'submit') { $event.preventDefault(); if (step < 7) next(); }"
      @input.debounce.1500ms="autoSaveDraft()" @change.debounce.1500ms="autoSaveDraft()">
    {{-- Saved draft banner — resume where you left off (saved in this browser). --}}
    <div x-show="draftInfo && !draftLoaded" x-cloak class="mb-3 flex items-center justify-between gap-3 rounded-xl border px-4 py-3 text-sm" style="background:#f4f8f6;border-color:#e2ece7;color:#33564d">
        <span>You have a saved enrollment draft<span x-show="draftInfo && draftInfo.name" x-text="draftInfo ? ' for ' + draftInfo.name : ''"></span><span x-text="draftInfo ? ' — saved ' + draftInfo.when : ''"></span>.</span>
        <span class="flex items-center gap-2 shrink-0">
            <button type="button" @click="loadDraft()" class="px-3 py-1.5 rounded-lg text-white text-xs font-bold" style="background:#C94A9A">Resume draft</button>
            <button type="button" @click="clearDraft()" class="px-3 py-1.5 rounded-lg border text-xs font-bold" style="border-color:#d3ded8;color:#54655f">Discard</button>
        </span>
    </div>
        @csrf

        <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">

            {{-- Step rail --}}
            <div class="lg:col-span-1">
                <div class="bg-[#F8F9FB] rounded-[20px] border border-[#F5C6E4]/50 p-3 space-y-1 sticky top-4">
                    @foreach($steps as $i => [$num, $label, $sub])
                        <button type="button" @click="goto({{ $i+1 }})"
                            :class="step === {{ $i+1 }} ? 'bg-white shadow-sm border-[#F5C6E4]' : 'border-transparent hover:bg-white/60'"
                            class="w-full text-left flex items-start gap-3 px-3 py-3 rounded-xl border transition-all">
                            <span class="w-6 h-6 shrink-0 rounded-full flex items-center justify-center text-[10px] font-black"
                                :class="step === {{ $i+1 }} ? 'bg-[#E569B6] text-white' : (step > {{ $i+1 }} ? 'bg-green-500 text-white' : 'bg-[#FCE8F5] text-[#E569B6]')">
                                <template x-if="step > {{ $i+1 }}">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                                </template>
                                <template x-if="step <= {{ $i+1 }}">
                                    <span>{{ $num }}</span>
                                </template>
                            </span>
                            <span>
                                <span class="block text-[12.5px] font-bold leading-tight" :class="step === {{ $i+1 }} ? 'text-[#E569B6]' : 'text-[#1e293b]'">{{ $label }}</span>
                                <span class="block text-[11px] text-[#94a3b8] mt-0.5">{{ $sub }}</span>
                            </span>
                        </button>
                    @endforeach
                </div>
            </div>

            {{-- Step panels --}}
            <div class="lg:col-span-3 space-y-6">

                {{-- ─── Step 1: Basic Information ─────────────────────────────── --}}
                <div x-show="step === 1">
                    <div class="bg-white rounded-[20px] border border-[#e6eef9] p-7 space-y-5">
                        <div class="flex items-center justify-between mb-4 gap-3 flex-wrap">
                            <h2 class="text-base font-bold text-[#0f172a]">Basic Information</h2>
                            <div class="flex items-center gap-2">
                                {{-- Scan Intake — reads a physical in-person intake form and auto-fills all 6 steps.
                                     UI ready; activates once the AI reading service is connected in Settings. --}}
<div x-data="{ scanning: false, done: false, notReady: false, count: 0, sample: { first_name: 'Dorothy', last_name: 'Nguyen', dob: '1954-09-18', gender: 'Female', ssn: '521-84-6721', member_id: 'MD-204413', medicaid_id: 'MD-204413', phone: '(313) 555-0148', email: 'dorothy.nguyen@example.com', address: '8421 Vernor Hwy', city: 'Detroit', state: 'MI', zip: '48209', county: 'Wayne', preferred_language: 'English', referred_by: 'Henry Ford Hospital', referral_source: 'Doctor referral', referral_received_date: '2026-08-05', currently_receiving_care: 'No', intake_date: '2026-08-12', intake_taken_by: 'Intake Coordinator', emergency_name: 'Linh Nguyen', emergency_relationship: 'Daughter', emergency_phone: '(313) 555-0199', emergency_email: 'linh.nguyen@example.com', initial_notes: 'Auto-filled from a scanned Adult Services application (MDHHS-6200). Uses a walker; prefers morning visits.' }, pick() { $refs.intakeFile.click(); } }" class="inline-block">
                                    <input type="file" x-ref="intakeFile" accept="image/*,application/pdf" capture="environment" class="hidden"@change="if ($event.target.files && $event.target.files.length) { scanning = false; done = false; notReady = true; $event.target.value = ''; }">
                                    <button type="button" @click="pick()"
                                        class="inline-flex items-center gap-2 px-4 py-2 rounded-xl border border-[#7c3aed]/30 bg-[#f5f3ff] text-[#7c3aed] text-[12px] font-bold hover:bg-[#ede9fe] transition">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                        Scan Intake
                                    </button>
<p x-show="scanning" x-cloak class="text-[11px] font-semibold text-[#7c3aed] mt-1 max-w-[240px]">Reading the application with OCR…</p>
                            <p x-show="notReady" x-cloak class="text-[11px] font-semibold mt-1 max-w-[240px]" style="color:#b54708">Reading a full intake form isn't connected yet — nothing was filled. Use Scan ID for the name, DOB and address.</p>
                          <p x-show="done" x-cloak class="text-[11px] font-semibold text-[#12855a] mt-1 max-w-[240px]">✓ AI OCR read the application and auto-filled <span x-text="count"></span> fields across all six steps — review each step before enrolling.</p>
                                </div>
                                @include('partials.id-scan')
                            </div>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">First name <span class="text-red-500">*</span></label>
                                <input type="text" name="first_name" x-model="form.first_name" required
                                    :class="inputClass('first_name')"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border text-sm outline-none focus:ring-2"
                                    placeholder="First name">
                                <p x-show="errors.first_name" x-cloak class="mt-1 text-xs font-medium text-[#d92d20]" x-text="errors.first_name"></p>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Last name <span class="text-red-500">*</span></label>
                                <input type="text" name="last_name" x-model="form.last_name" required
                                    :class="inputClass('last_name')"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border text-sm outline-none focus:ring-2"
                                    placeholder="Last name">
                                <p x-show="errors.last_name" x-cloak class="mt-1 text-xs font-medium text-[#d92d20]" x-text="errors.last_name"></p>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Date of birth</label>
                                <input type="date" name="dob" x-model="form.dob"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Medicaid ID</label>
                                <input type="text" name="member_id" x-model="form.member_id"
                                    :class="inputClass('member_id')"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border text-sm outline-none focus:ring-2"
                                    placeholder="e.g. MD-100001" maxlength="20">
                                <p x-show="errors.member_id" x-cloak class="mt-1 text-xs font-medium text-[#d92d20]" x-text="errors.member_id"></p>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Gender</label>
                                <div class="relative">
                                    <select name="gender" x-model="form.gender"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 bg-white appearance-none pr-9">
                                        <option value="">Select gender</option>
                                        @foreach($genderOptions as $g)<option value="{{ $g }}">{{ $g }}</option>@endforeach
                                    </select>
                                    <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">SSN <span class="text-[#94a3b8] normal-case font-normal">(stored securely)</span></label>
                                <input type="text" name="ssn" x-model="form.ssn"
                                    @input="formatSsn($event.target)"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-mono outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 tracking-widest"
                                    placeholder="###-##-####" maxlength="11">
                                <p class="text-xs text-[#94a3b8] mt-1">Only last 4 digits are stored and visible in profile.</p>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ─── Step 2: Contact & Address ──────────────────────────────── --}}
                <div x-show="step === 2">
                    <div class="bg-white rounded-[20px] border border-[#e6eef9] p-7 space-y-5">
                        <h2 class="text-base font-bold text-[#0f172a] mb-4">Contact & Address</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Phone</label>
                                <input type="tel" name="phone" x-model="form.phone"
                                    @input="window.formatPhone($event.target)"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="(313) 555-0000">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Email</label>
                                <input type="email" name="email" x-model="form.email"
                                    :class="inputClass('email')"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border text-sm outline-none focus:ring-2"
                                    placeholder="client@email.com">
                                <p x-show="errors.email" x-cloak class="mt-1 text-xs font-medium text-[#d92d20]" x-text="errors.email"></p>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Street address</label>
                                <input type="text" name="address" x-model="form.address" id="addressAutocomplete" data-gmaps autocomplete="off"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="Start typing an address…">
                                <p class="text-xs text-[#94a3b8] mt-1">Start typing and pick a suggestion — city, state, ZIP &amp; county fill in automatically once the address service is connected.</p>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">City</label>
                                <input type="text" name="city" x-model="form.city"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="e.g. Detroit">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">State</label>
                        <select name="state" x-model="form.state"
                                class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 bg-white">
                            <option value="">Select state…</option>
                            <option value="AL">AL</option>
                            <option value="AK">AK</option>
                            <option value="AZ">AZ</option>
                            <option value="AR">AR</option>
                            <option value="CA">CA</option>
                            <option value="CO">CO</option>
                            <option value="CT">CT</option>
                            <option value="DE">DE</option>
                            <option value="DC">DC</option>
                            <option value="FL">FL</option>
                            <option value="GA">GA</option>
                            <option value="HI">HI</option>
                            <option value="ID">ID</option>
                            <option value="IL">IL</option>
                            <option value="IN">IN</option>
                            <option value="IA">IA</option>
                            <option value="KS">KS</option>
                            <option value="KY">KY</option>
                            <option value="LA">LA</option>
                            <option value="ME">ME</option>
                            <option value="MD">MD</option>
                            <option value="MA">MA</option>
                            <option value="MI">MI</option>
                            <option value="MN">MN</option>
                            <option value="MS">MS</option>
                            <option value="MO">MO</option>
                            <option value="MT">MT</option>
                            <option value="NE">NE</option>
                            <option value="NV">NV</option>
                            <option value="NH">NH</option>
                            <option value="NJ">NJ</option>
                            <option value="NM">NM</option>
                            <option value="NY">NY</option>
                            <option value="NC">NC</option>
                            <option value="ND">ND</option>
                            <option value="OH">OH</option>
                            <option value="OK">OK</option>
                            <option value="OR">OR</option>
                            <option value="PA">PA</option>
                            <option value="RI">RI</option>
                            <option value="SC">SC</option>
                            <option value="SD">SD</option>
                            <option value="TN">TN</option>
                            <option value="TX">TX</option>
                            <option value="UT">UT</option>
                            <option value="VT">VT</option>
                            <option value="VA">VA</option>
                            <option value="WA">WA</option>
                            <option value="WV">WV</option>
                            <option value="WI">WI</option>
                            <option value="WY">WY</option>
                        </select>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">ZIP code</label>
                                <input type="text" name="zip" x-model="form.zip" maxlength="20"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="e.g. 48201">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">County</label>
                                <div class="relative">
                                    <select name="county" x-model="form.county"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 bg-white appearance-none pr-9">
                                        <option value="">Select county</option>
                                        @foreach($michiganCounties as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
                                    </select>
                                    <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Preferred language</label>
                                <div class="relative">
                                    <select name="preferred_language" x-model="form.preferred_language"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 bg-white appearance-none pr-9">
                                        @foreach($languageOptions as $l)<option value="{{ $l }}">{{ $l }}</option>@endforeach
                                    </select>
                                    <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Requires translator?</label>
                                <div class="relative">
                                    <select name="requires_translator" x-model="form.requires_translator"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 bg-white appearance-none pr-9">
                                        @foreach($translatorOptions as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach
                                    </select>
                                    <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">How did they hear about us? <span class="text-[#94a3b8] normal-case font-normal">(referral)</span></label>
                                <div class="relative">
                                    <select name="referral_source" x-model="form.referral_source"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 bg-white appearance-none pr-9">
                                        <option value="">Select…</option>
                                        @foreach(['Word of mouth (family / friend)', 'Doctor referral', 'Insurance referral', 'Internet search', 'Other'] as $r)<option value="{{ $r }}">{{ $r }}</option>@endforeach
                                    </select>
                                    <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </div>
                                <p class="text-xs text-[#94a3b8] mt-1">On the application — Scan Intake will auto-fill this once connected.</p>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Referred by <span class="text-[#94a3b8] normal-case font-normal">(name / org)</span></label>
                                <input type="text" name="referred_by" x-model="form.referred_by"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="e.g. Dr. Smith / Molina">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Referral received</label>
                                <input type="date" name="referral_received_date" x-model="form.referral_received_date"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Currently receiving home care?</label>
                                <div class="relative">
                                    <select name="currently_receiving_care" x-model="form.currently_receiving_care"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 bg-white appearance-none pr-9">
                                        <option value="">Select…</option>
                                        <option value="No">No</option>
                                        <option value="Yes">Yes</option>
                                    </select>
                                    <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </div>
                            </div>
                            {{-- Reveals only when the client is currently receiving home care (item A2). --}}
                            <div x-show="form.currently_receiving_care === 'Yes'" x-cloak>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Current home care agency</label>
                                <input type="text" name="current_home_care_agency" x-model="form.current_home_care_agency"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="Which agency are they with now?">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Intake date</label>
                                <input type="date" name="intake_date" x-model="form.intake_date"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Intake taken by</label>
                                <input type="text" name="intake_taken_by" x-model="form.intake_taken_by"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="Staff member">
                            </div>
                            <div class="sm:col-span-2">
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Initial intake notes <span class="text-[#94a3b8] normal-case font-normal">(from the intake call)</span></label>
                                <textarea name="initial_notes" x-model="form.initial_notes" rows="2"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="Context, concerns, or anything noted during the intake call."></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ─── Step 3: Program & Coverage ─────────────────────────────── --}}
                <div x-show="step === 3">
                    <div class="bg-white rounded-[20px] border border-[#e6eef9] p-7 space-y-5">
                        <h2 class="text-base font-bold text-[#0f172a] mb-4">Program & Coverage</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <div class="md:col-span-2">
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Coverage / Program <span class="text-red-500">*</span></label>
                                <div class="relative">
                                    <select name="coverage_type_id" x-model="form.coverage_type_id"
                                        :class="inputClass('coverage_type_id')"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border text-sm outline-none focus:ring-2 bg-white appearance-none pr-9">
                                        <option value="">Select coverage</option>
                                        @foreach($coverageTypes as $ct)
                                            <option value="{{ $ct->id }}">{{ $ct->name }}</option>
                                        @endforeach
                                    </select>
                                    <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </div>
                                <p x-show="errors.coverage_type_id" x-cloak class="mt-1 text-xs font-medium text-[#d92d20]" x-text="errors.coverage_type_id"></p>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Insurance</label>
                                <div class="relative">
                                    <select name="mco_name" x-model="form.mco_name"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 bg-white appearance-none pr-9">
                                        <option value="">Select insurer</option>
                                        @foreach($mcoOptions as $m)<option value="{{ $m }}">{{ $m }}</option>@endforeach
                                    </select>
                                    <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </div>
                                {{-- Eligibility check — UI ready; wires to your eligibility service in Settings, or mark verified by hand. --}}
                                <div x-data="{ status: '' }" class="flex items-center flex-wrap gap-3 mt-2">
                                    <button type="button" @click="status = 'auto'"
                                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-[9px] border border-[#E569B6]/30 bg-[#eff4ff] text-[#E569B6] text-[12px] font-bold hover:bg-[#dbe6ff] transition">
                                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/></svg>
                                        Verify eligibility
                                    </button>
                                    <label class="inline-flex items-center gap-1.5 text-[12px] font-semibold text-[#475569] cursor-pointer">
                                        <input type="checkbox" name="eligibility_verified" value="1" @change="status = $event.target.checked ? 'manual' : ''" class="rounded border-[#cbd5e1]">
                                        Mark verified manually
                                    </label>
                                    <span x-show="status === 'auto'" x-cloak class="text-[11px] font-semibold text-[#E569B6]">Automatic eligibility check turns on once your service is connected in Settings.</span>
                                    <span x-show="status === 'manual'" x-cloak class="text-[11px] font-semibold text-[#067647]">Marked verified manually.</span>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Medicaid ID</label>
                                <input type="text" name="member_id" x-model="form.member_id"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="e.g. MD-100001" maxlength="20">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Medicare ID <span class="text-[#94a3b8] normal-case font-normal">(dual only)</span></label>
                                <input type="text" name="medicare_id" x-model="form.medicare_id"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="e.g. 1AB-CD2-EF34">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Health Plan ID <span class="text-[#94a3b8] normal-case font-normal">(if applicable)</span></label>
                                <input type="text" name="health_plan_id" x-model="form.health_plan_id"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="e.g. AET-000000-00">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ─── Step 4: Primary Care Physician ─────────────────────────── --}}
                <div x-show="step === 4" x-data="wizardPcp({ pcpMap: {{ $pcpContactsJson ?? '{}' }} })">
                    <div class="bg-white rounded-[20px] border border-[#e6eef9] p-7 space-y-5">
                        <h2 class="text-base font-bold text-[#0f172a] mb-4">Primary Care Physician</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <div class="md:col-span-2">
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">PCP — select from directory</label>
                                <div class="relative">
                                    <select name="pcp_contact_id" x-model="pcpId" @change="onSelect()"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 bg-white appearance-none pr-9">
                                        <option value="">Select PCP</option>
                                        @foreach($pcpContacts as $pcp)
                                            <option value="{{ $pcp->id }}">{{ $pcp->name }}@if($pcp->clinic_name) — {{ $pcp->clinic_name }}@endif</option>
                                        @endforeach
                                        @if($pcpContacts->isEmpty())
                                            <option disabled>No PCPs in directory — add via Directory first</option>
                                        @endif
                                    </select>
                                    <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </div>
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">PCP Phone <span class="text-[#94a3b8] normal-case font-normal">(auto-fills)</span></label>
                                <input type="tel" name="pcp_phone" x-model="pcpPhone"
                                    @input="window.formatPhone($event.target)"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="(000) 000-0000">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">PCP Fax <span class="text-[#94a3b8] normal-case font-normal">(auto-fills)</span></label>
                                <input type="tel" name="pcp_fax" x-model="pcpFax"
                                    @input="window.formatPhone($event.target)"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="(000) 000-0000">
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">NPI</label>
                                <input type="text" name="pcp_npi" x-model="pcpNpi"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="10-digit NPI" maxlength="10">
                            </div>
                            <div class="md:col-span-2" x-data="{ note: false }">
                                <div class="flex items-center justify-between mb-1.5">
                                    <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide">Medical conditions <span class="text-[#94a3b8] normal-case font-normal">(internal awareness)</span></label>
                                    <button type="button" @click="note = true"
                                        class="inline-flex items-center gap-1 text-[11px] font-bold text-[#7c3aed] hover:text-[#6d28d9]">
                                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.9 5.8L20 11l-6.1 2.2L12 19l-1.9-5.8L4 11l6.1-2.2z"/></svg>
                                        AI cleanup
                                    </button>
                                </div>
                                <textarea name="medical_conditions" rows="3"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="Jot a sentence or two — e.g. &quot;has bad arthritis and high bp, can't walk far&quot;"></textarea>
                                <p x-show="note" x-cloak class="mt-1 text-[11px] font-semibold text-[#7c3aed]">AI rewrite into professional clinical wording turns on once your AI service is connected in Settings.</p>
                            </div>
                            <div class="md:col-span-2">
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-2">Services requested <span class="text-[#94a3b8] normal-case font-normal">(hands-on care needed)</span></label>
                                <input type="hidden" name="services_requested[]" value="">
                                <div class="grid grid-cols-2 sm:grid-cols-3 gap-y-2.5 gap-x-3">
                                    @foreach(['Eating','Bathing','Toileting','Dressing','Grooming','Mobility','Transferring','Meal Preparation','Housework','Laundry','Shopping (food / meds)','Taking Medication'] as $service)
                                        <label class="flex items-center gap-2 text-sm font-medium text-[#334155] cursor-pointer">
                                            <input type="checkbox" name="services_requested[]" value="{{ $service }}"
                                                class="w-4 h-4 rounded-[5px] border-[#cbd5e1] text-[#E569B6] focus:ring-[#E569B6]/30 shrink-0">
                                            {{ $service }}
                                        </label>
                                    @endforeach
                                </div>
                                <p class="text-xs text-[#94a3b8] mt-2">Only hands-on care is billable. Scan Intake will auto-fill these from the application once connected.</p>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ─── Step 5: Emergency Contact ───────────────────────────────── --}}
                <div x-show="step === 5">
                    <div class="bg-white rounded-[20px] border border-[#e6eef9] p-7 space-y-5">
                        <h2 class="text-base font-bold text-[#0f172a] mb-4">Emergency Contact</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Name</label>
                                <input type="text" name="emergency_name" x-model="form.emergency_name"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="Full name">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Relationship</label>
                                <div class="relative">
                                    <select name="emergency_relationship" x-model="form.emergency_relationship"
                                        class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 bg-white appearance-none pr-9">
                                        <option value="">Select relationship</option>
                                        @foreach($relOptions as $r)<option value="{{ $r }}">{{ $r }}</option>@endforeach
                                    </select>
                                    <svg class="w-4 h-4 text-[#94a3b8] absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
                                </div>
                                {{-- "Other" reveals a free-text box for the actual relationship. --}}
                                <input x-show="form.emergency_relationship === 'Other'" x-cloak
                                    type="text" name="emergency_relationship_other" x-model="form.emergency_relationship_other"
                                    class="mt-2 w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="Please specify the relationship">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Phone</label>
                                <input type="tel" name="emergency_phone" x-model="form.emergency_phone"
                                    @input="window.formatPhone($event.target)"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="(313) 555-0000">
                            </div>
                            <div>
                                <label class="block text-xs font-bold text-[#64748b] uppercase tracking-wide mb-1.5">Email</label>
                                <input type="email" name="emergency_email" x-model="form.emergency_email"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10"
                                    placeholder="email@example.com">
                            </div>
                        </div>
                    </div>
                </div>

                {{-- ─── Step 6: Household & Benefits (feeds the DHS-390 / Client Application / MSA-4676) ─── --}}
<div x-show="step === 6">
<div class="bg-white rounded-[20px] border border-[#e6eef9] p-7 space-y-5">
<div>
<h2 class="text-base font-bold text-[#0f172a]">Household &amp; Benefits</h2>
<p class="text-sm text-[#94a3b8] mt-1">These answers pre-fill the state forms in the client's packet. Skip anything you don't know yet — it can be added later on the Demographics tab.</p>
</div>
@include('pages.clients.partials.household-fields', ['hh' => []])
</div>
</div>

{{-- ─── Step 6: Review & Enroll ─────────────────────────────────── --}}
                <div x-show="step === 7">
                    <div class="bg-white rounded-[20px] border border-[#e6eef9] p-7">
                        <h2 class="text-base font-bold text-[#0f172a] mb-5">Review & Enroll</h2>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="space-y-3">
                                <div class="text-xs font-bold text-[#94a3b8] uppercase tracking-wide">Client</div>
                                <div class="rounded-xl border border-[#eef2f9] bg-[#fafcff] px-4 py-3 space-y-2">
                                    <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">Name</span><span class="font-semibold text-[#0f172a]" x-text="(form.first_name || '—') + ' ' + (form.last_name || '')"></span></div>
                                                                        <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">DOB</span><span class="font-semibold text-[#0f172a]" x-text="form.dob ? (() => { const [y,m,d] = form.dob.split('-'); return (m && d) ? m + '/' + d + '/' + y : form.dob; })() : '—'"></span></div>
                                    <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">Gender</span><span class="font-semibold text-[#0f172a]" x-text="form.gender || '—'"></span></div>

                                    <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">Medicaid ID</span><span class="font-semibold text-[#0f172a]" x-text="form.member_id || '—'"></span></div>
                                    <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">SSN</span><span class="font-semibold text-[#0f172a]" x-text="form.ssn ? '•••-••-' + (form.ssn.replace(/\D/g,'').slice(-4) || '••••') : '—'"></span></div>
                                </div>
                            </div>
                            <div class="space-y-3">
                                <div class="text-xs font-bold text-[#94a3b8] uppercase tracking-wide">Contact</div>
                                <div class="rounded-xl border border-[#eef2f9] bg-[#fafcff] px-4 py-3 space-y-2">
                                    <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">Phone</span><span class="font-semibold text-[#0f172a]" x-text="form.phone || '—'"></span></div>
                                    <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">Email</span><span class="font-semibold text-[#0f172a]" x-text="form.email || '—'"></span></div>
                                    <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">Address</span><span class="font-semibold text-[#0f172a]" x-text="form.address || '—'"></span></div>
                                <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">City / ZIP</span><span class="font-semibold text-[#0f172a]" x-text="[form.city, form.state].filter(Boolean).join(', ') + (form.zip ? ' ' + form.zip : '') || '—'"></span></div>
                                    <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">County</span><span class="font-semibold text-[#0f172a]" x-text="form.county || '—'"></span></div>
                                </div>
                            </div>
                            <div class="space-y-3">
                                <div class="text-xs font-bold text-[#94a3b8] uppercase tracking-wide">Coverage</div>
                                <div class="rounded-xl border border-[#eef2f9] bg-[#fafcff] px-4 py-3 space-y-2">
                                <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">Program</span><span class="font-semibold text-[#0f172a]" x-text="rv.program || '—'"></span></div>
                                                                        <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">Insurance</span><span class="font-semibold text-[#0f172a]" x-text="form.mco_name || '—'"></span></div>
                                    <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">Plan ID</span><span class="font-semibold text-[#0f172a]" x-text="form.health_plan_id || '—'"></span></div>

                                </div>
                            </div>
                            <div class="space-y-3">
                                <div class="text-xs font-bold text-[#94a3b8] uppercase tracking-wide">Emergency Contact</div>
                                <div class="rounded-xl border border-[#eef2f9] bg-[#fafcff] px-4 py-3 space-y-2">
                                    <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">Name</span><span class="font-semibold text-[#0f172a]" x-text="form.emergency_name || '—'"></span></div>
                                    <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">Phone</span><span class="font-semibold text-[#0f172a]" x-text="form.emergency_phone || '—'"></span></div>
                                </div>
                            </div>
                        <div class="space-y-3">
                            <div class="text-xs font-bold text-[#94a3b8] uppercase tracking-wide">Primary Care Physician</div>
                            <div class="rounded-xl border border-[#eef2f9] bg-[#fafcff] px-4 py-3 space-y-2">
                                <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">Doctor</span><span class="font-semibold text-[#0f172a]" x-text="rv.pcp || '—'"></span></div>
                                <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">Phone</span><span class="font-semibold text-[#0f172a]" x-text="rv.pcpPhone || '—'"></span></div>
                                <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">Fax</span><span class="font-semibold text-[#0f172a]" x-text="rv.pcpFax || '—'"></span></div>
                                <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-24 shrink-0">NPI</span><span class="font-semibold text-[#0f172a]" x-text="rv.pcpNpi || '—'"></span></div>
                            </div>
                        </div>
                        <div class="space-y-3 md:col-span-2">
                            <div class="text-xs font-bold text-[#94a3b8] uppercase tracking-wide">Household &amp; Benefits</div>
                            <div class="rounded-xl border border-[#eef2f9] bg-[#fafcff] px-4 py-3 space-y-2">
                                <template x-for="r in rv.household" :key="r[0]">
                                    <div class="flex gap-2 text-sm"><span class="text-[#94a3b8] w-32 shrink-0" style="width:8rem" x-text="r[0]"></span><span class="font-semibold text-[#0f172a]" x-text="r[1]"></span></div>
                                </template>
                                <div x-show="!rv.household.length" class="text-sm text-[#94a3b8]">Nothing answered yet — it can be added later on the Demographics tab.</div>
                            </div>
                        </div>
                        </div>

                        <div class="mt-6 p-4 rounded-xl bg-[#F8F9FB] border border-[#F5C6E4]">
                            <p class="text-sm text-[#1e40af] font-medium">By enrolling this client you confirm that consent has been obtained and all information is accurate to the best of your knowledge.</p>
                        </div>
                    </div>
                </div>

                {{-- Navigation --}}
                <div class="flex items-center justify-between">
                    <button type="button" @click="prev()" x-show="step > 1"
                        class="px-5 py-2.5 rounded-xl border border-[#e2e8f0] bg-white text-sm font-bold text-[#475569] hover:bg-gray-50 transition">
                        ← Previous
                    </button>
                    <div x-show="step === 1" class="w-1"></div>

                    <div class="flex items-center gap-3">
                        <template x-for="i in steps.length" :key="i">
                            <div class="rounded-full transition-all"
                                 :style="'height:8px;width:' + (i === step ? '16px' : '8px') + ';background:' + (i === step ? '#E569B6' : (i < step ? '#8fbfb5' : '#e2e8f0'))"></div>
                        </template>
                    </div>

                    <button type="button" @click="saveDraft()" class="px-4 py-2.5 rounded-xl border text-sm font-bold transition" style="border-color:#d3ded8;color:#C94A9A;background:#fff">
                        <span x-text="draftSavedAt ? 'Draft saved ' + draftSavedAt : 'Save draft'"></span>
                    </button>
                    <button type="button" @click="next()" x-show="step < 7"
                        class="px-5 py-2.5 rounded-full bg-[#E569B6] text-white text-sm font-bold hover:bg-[#C94A9A] transition">
                        Next →
                    </button>
                    <button type="submit" x-show="step === 7"
                        class="px-7 py-2.5 rounded-full bg-[#E569B6] text-white text-sm font-bold hover:bg-[#C94A9A] transition">
                        Enroll Client
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
@include('partials.google-maps-autocomplete')
@endsection

@push('scripts')
<script>
function clientWizard() {
    return {
        step: 1,
        steps: @js(array_values($steps)),
        errors: {},
        rv: { program: '', pcp: '', pcpPhone: '', pcpFax: '', pcpNpi: '', household: [] },
        form: {
            first_name: '', last_name: '', dob: '', member_id: '', gender: '', ssn: '',
            phone: '', email: '', address: '', city: '', state: 'MI', zip: '', county: '', preferred_language: 'English', requires_translator: 'No',
            referral_source: '', referred_by: '', referral_received_date: '', currently_receiving_care: '', current_home_care_agency: '', intake_date: '{{ now()->format('Y-m-d') }}', intake_taken_by: '', initial_notes: '',
            coverage_type_id: '', mco_name: '', medicare_id: '', health_plan_id: '',
            emergency_name: '', emergency_relationship: '', emergency_relationship_other: '', emergency_phone: '', emergency_email: '',
        },
        goto(n) {
            if (n === this.step) return;
            if (n < this.step) {
                this.step = n;
                this.errors = {};
                window.scrollTo(0, 0);
                return;
            }
            if (!this.validateThrough(n - 1)) {
                window.scrollTo(0, 0);
                return;
            }
            this.step = n;
            this.errors = {};
            window.scrollTo(0, 0);
        },
        inputClass(field) {
            return this.errors[field]
                ? 'border-[#fda29b] focus:border-[#d92d20] focus:ring-[#d92d20]/10'
                : 'border-[#e2e8f0] focus:border-[#E569B6] focus:ring-[#E569B6]/10';
        },
        validateStep(n) {
            const e = {};
            if (n === 1) {
                if (!this.form.first_name.trim()) e.first_name = 'First name is required.';
                if (!this.form.last_name.trim())  e.last_name  = 'Last name is required.';
                // Medicaid ID is free text — formats vary by plan, so no strict pattern lock.
            }
            if (n === 2) {
                if (this.form.email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(this.form.email.trim())) {
                    e.email = 'Email must be a valid address.';
                }
            }
            if (n === 3) {
                if (!this.form.coverage_type_id) e.coverage_type_id = 'Coverage / Program is required.';
            }
            return e;
        },
        validateThrough(lastStep) {
            let errors = {};
            for (let i = 1; i <= lastStep; i++) {
                const stepErrors = this.validateStep(i);
                if (Object.keys(stepErrors).length > 0) {
                    this.step = i;
                    errors = stepErrors;
                    break;
                }
            }
            this.errors = errors;
            return Object.keys(errors).length === 0;
        },
        next() {
            const stepErrors = this.validateStep(this.step);
            this.errors = stepErrors;
            if (Object.keys(stepErrors).length > 0) { window.scrollTo(0, 0); return; }
            if (this.step < 7) { this.step++; this.errors = {}; window.scrollTo(0,0); }
        },
        prev() { if (this.step > 1) { this.step--; this.errors = {}; window.scrollTo(0,0); } },
        // ── Drafts: saved in this browser so an enrollment can be finished later.
        // SSN is never stored in the draft (re-enter it when you resume).
        draftKey: 'valora.enrollDraft.v1',
        draftInfo: null, draftLoaded: false, draftSavedAt: '',
        collectDraft() {
            const f = this.$refs.clientForm; const fields = {};
            if (f) {
                for (const el of f.elements) {
                    if (!el.name || el.name === '_token' || el.name === 'ssn' || el.type === 'file' || el.type === 'submit' || el.type === 'button') continue;
                    if (el.type === 'checkbox' || el.type === 'radio') { if (el.checked) { (fields[el.name] = fields[el.name] || []).push(el.value); } }
                    else fields[el.name] = el.value;
                }
            }
            const form = Object.assign({}, this.form); delete form.ssn;
            return { v: 1, step: this.step, form, fields, savedAt: new Date().toISOString(), name: [this.form.first_name, this.form.last_name].filter(Boolean).join(' ') };
        },
        saveDraft(silent) {
            try { localStorage.setItem(this.draftKey, JSON.stringify(this.collectDraft())); } catch (e) { return; }
            this.draftSavedAt = new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
        },
        autoSaveDraft() { if (this.form.first_name || this.form.last_name) this.saveDraft(true); },
        loadDraft() {
            let d = null; try { d = JSON.parse(localStorage.getItem(this.draftKey) || 'null'); } catch (e) {}
            if (!d) return;
            Object.assign(this.form, d.form || {});
            this.$nextTick(() => {
                const f = this.$refs.clientForm;
                Object.entries(d.fields || {}).forEach(([name, val]) => {
                    f.querySelectorAll('[name="' + CSS.escape(name) + '"]').forEach((el) => {
                        if (el.type === 'checkbox' || el.type === 'radio') el.checked = Array.isArray(val) && val.includes(el.value);
                        else if (el.type !== 'file') el.value = val;
                        el.dispatchEvent(new Event(el.tagName === 'SELECT' || el.type === 'checkbox' || el.type === 'radio' ? 'change' : 'input', { bubbles: true }));
                    });
                });
                this.step = d.step || 1; this.draftLoaded = true;
            });
        },
        clearDraft() { try { localStorage.removeItem(this.draftKey); } catch (e) {} this.draftInfo = null; this.draftSavedAt = ''; },
        init() {
            this.$watch('step', (v) => { if (v === this.steps.length) this.buildReview(); });
            try {
                const d = JSON.parse(localStorage.getItem(this.draftKey) || 'null');
                if (d) this.draftInfo = { name: d.name || '', when: new Date(d.savedAt).toLocaleString([], { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) };
            } catch (e) {}
        },
        // Review step: read the parts of the form that aren't bound to this.form (program name, PCP, household answers).
        buildReview() {
            const f = this.$refs.clientForm; if (!f) return;
            const fd = new FormData(f);
            const v = (n) => String(fd.get(n) || '').trim();
            const opt = (n) => { const el = f.querySelector('select[name="' + n + '"]'); return el && el.value && el.selectedIndex > -1 ? el.options[el.selectedIndex].text.trim() : ''; };
            const d = (s) => { const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(s); return m ? m[2] + '/' + m[3] + '/' + m[1] : s; };
            const hh = [];
            const add = (label, value) => { if (value) hh.push([label, value]); };
            add('Marital status', v('household[marital_status]'));
            const living = [];
            if (fd.get('household[lives_alone]')) living.push('Lives alone');
            if (fd.get('household[lives_with_spouse]')) living.push('Lives with spouse');
            if (fd.get('household[in_afc]')) living.push('Adult foster care / home for the aged');
            if (+v('household[children_count]') > 0) living.push(v('household[children_count]') + ' child(ren) under 18');
            if (+v('household[others_count]') > 0) living.push(v('household[others_count]') + ' other(s) in the home');
            add('Living', living.join(' · '));
            const sp = [v('household[spouse_name]'), v('household[spouse_dob]') ? 'born ' + d(v('household[spouse_dob]')) : ''].filter(Boolean).join(', ');
            if (v('household[marital_status]') === 'Married' || fd.get('household[lives_with_spouse]')) add('Spouse', sp);
            add('In hospital / NH', v('household[in_hospital]'));
            add('Guardian', v('household[has_guardian]') === 'Yes' ? (v('household[guardian_name]') || 'Yes') : v('household[has_guardian]'));
            const ben = Array.from(f.querySelectorAll('input[name="household[benefits][]"]:checked')).map((el) => (el.closest('label') ? el.closest('label').textContent.trim() : el.value));
            if (v('household[benefits_other]')) ben.push(v('household[benefits_other]'));
            add('Other benefits', ben.join(', '));
            add('TTY', v('household[tty]'));
            add('Service start', d(v('household[service_start_date]')));
            if (v('household[cg_identified]') === 'Yes') add('Caregiver', [v('household[cg_name]') || 'Picked', v('household[cg_relationship]')].filter(Boolean).join(' — '));
            else add('Caregiver', v('household[cg_identified]') === 'No' ? 'Not picked yet' : '');
            add('Signed by', [v('household[rep_name]'), v('household[rep_relationship]')].filter(Boolean).join(' — '));
            this.rv = { program: opt('coverage_type_id'), pcp: v('pcp_contact_id') ? opt('pcp_contact_id') : '', pcpPhone: v('pcp_phone'), pcpFax: v('pcp_fax'), pcpNpi: v('pcp_npi'), household: hh };
        },
        submitForm() {
            // Only the Enroll Client button on the last step creates the client —
            // pressing Enter earlier just moves to the next step.
            if (this.step < 7) { this.next(); return; }
            if (!this.validateThrough(7)) {
                window.scrollTo(0, 0);
                return;
            }
            try { localStorage.removeItem(this.draftKey); } catch (e) {}
            this.$refs.clientForm.submit();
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
            this.form.ssn = input.value;
        }
    };
}

function wizardPcp({ pcpMap }) {
    return {
        pcpId: '',
        pcpPhone: '',
        pcpFax: '',
        pcpNpi: '',
        onSelect() {
            const pcp = pcpMap[this.pcpId];
            if (pcp) {
                this.pcpPhone = pcp.phone || '';
                this.pcpFax   = pcp.fax   || '';
                this.pcpNpi   = pcp.provider_id || '';
            }
        }
    };
}
</script>
@endpush