@extends('layouts.app')

@section('content')
<div class="max-w-full mx-auto pb-12 space-y-5 font-['Onest',sans-serif]">

    @include('pages.settings.partials.flash')

    <div>
        <h1 class="text-2xl font-black text-[#1e293b] tracking-tight">Settings</h1>
        <p class="text-sm text-[#64748b] mt-1 font-semibold">Manage users, roles, integrations, and platform configuration.</p>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
        @if($isSuperAdmin)
            <a href="{{ route('settings.global') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
                <p class="text-sm font-black text-[#1e293b]">Global Settings</p>
                <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Agency identity, security flags, and platform defaults.</p>
            </a>

            <a href="{{ route('settings.global', ['tab' => 'credential-vault']) }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
                <p class="text-sm font-black text-[#1e293b]">Integration Credentials</p>
                <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Availity, AccountantsWorld, HHA, CHAMPS, and RPA agent secrets.</p>
            </a>

            <a href="{{ route('users.index') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
                <p class="text-sm font-black text-[#1e293b]">Users</p>
                <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Platform user accounts, invites, and activation status.</p>
            </a>
        @else
            <a href="{{ route('staff.index') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
                <p class="text-sm font-black text-[#1e293b]">Users & Staff</p>
                <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Manage agency staff accounts, invites, and access.</p>
            </a>
        @endif

        <a href="{{ route('settings.roles') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
            <p class="text-sm font-black text-[#1e293b]">Roles & Permissions</p>
            <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Role templates and permission assignments.</p>
        </a>

        <a href="{{ route('staff.index', ['tab' => 'agents']) }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
            <p class="text-sm font-black text-[#1e293b]">Staff & AI Agents</p>
            <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Agent registry, kill switches, scope, credentials, and human staff.</p>
        </a>

        <a href="{{ route('settings.onboarding-steps') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
            <p class="text-sm font-black text-[#1e293b]">Onboarding / Screening Steps</p>
            <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Configure the intake workflow steps shown on every client's Intake tab.</p>
        </a>

        <a href="{{ route('settings.insurers') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
            <p class="text-sm font-black text-[#1e293b]">Insurance Companies &amp; Steps</p>
            <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Add insurers and the extra MICH checklist steps that apply only to them.</p>
        </a>
        <a href="{{ route('settings.payer-request-rules') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
            <p class="text-sm font-black text-[#1e293b]">Payer request rules</p>
            <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">How each insurance company takes authorization requests: email, fax or portal, who it goes to, and which form.</p>
        </a>

        <a href="{{ route('settings.employment-defaults') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
            <p class="text-sm font-black text-[#1e293b]">Caregiver employment defaults</p>
            <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Set the default pay schedule, pay type and hourly rate a new caregiver profile starts with (e.g. Monthly · W-2 · $17.50).</p>
        </a>

        <a href="{{ route('settings.reassessment-email') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
            <p class="text-sm font-black text-[#1e293b]">Reassessment request email</p>
            <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Edit the email sent to coordinators to request an updated authorization before a DHS 6-month review.</p>
        </a>

        <a href="{{ route('settings.time-task-request-email') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
            <p class="text-sm font-black text-[#1e293b]">Time &amp; Task sheet request email</p>
            <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Edit the email that requests an updated Time &amp; Task sheet (DHS) or authorization (MICH) from the ASW / Case Coordinator.</p>
        </a>

        <a href="{{ route('settings.prior-auth-request-email') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
                <p class="text-sm font-black text-[#1e293b]">Prior Authorization request email</p>
                <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Edit the email that requests prior authorization from the worker on file (ASW for DHS, Case Coordinator for MICH).</p>
            </a>

            <a href="{{ route('settings.live-in-exemption-email') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
            <p class="text-sm font-black text-[#1e293b]">Live-in exemption email</p>
            <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Edit the email that sends the completed Live-In Caregiver Exemption form to the ASW (DHS) or Case Coordinator (MICH).</p>
        </a>

        <a href="{{ route('settings.fax-cover-sheet') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
            <p class="text-sm font-black text-[#1e293b]">Fax cover sheet</p>
            <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Edit the company fax cover sheet — the default message and confidentiality notice sent in front of every fax.</p>
        </a>

        <a href="{{ route('settings.client-statuses') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
            <p class="text-sm font-black text-[#1e293b]">Client Statuses</p>
            <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Add, rename, recolour, and reorder the statuses in a client's Change Status menu.</p>
        </a>

        <a href="{{ route('settings.care-tasks') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
            <p class="text-sm font-black text-[#1e293b]">Care Task Checklist</p>
            <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">The default clock-out task list (synced to the iPad) used when a shift has no client-specific tasks.</p>
        </a>

        <a href="{{ route('settings.document-checklist') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
            <p class="text-sm font-black text-[#1e293b]">Document Checklist</p>
            <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">The list of documents staff tick off on each client's Documents tab.</p>
        </a>

        <a href="{{ route('settings.document-migration') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
            <p class="text-sm font-black text-[#1e293b]">Document Migration</p>
            <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">One-time dry-scan and import of missing chart documents from a local Google Drive folder.</p>
        </a>

        <a href="{{ route('settings.registry-import') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
            <p class="text-sm font-black text-[#1e293b]">CSV Import / Export</p>
            <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Bulk create or update clients, caregivers, staff users, assignments, and compliance forms from CSV.</p>
        </a>

        <a href="{{ route('settings.billing-rates') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
            <p class="text-sm font-black text-[#1e293b]">Billing Rates</p>
            <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">DHS hourly rate and the per-MCO 15-minute unit rates used to price MICH / ICO claims.</p>
        </a>

        <a href="{{ route('settings.diagnosis-codes') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
            <p class="text-sm font-black text-[#1e293b]">Diagnosis Codes (ICD-10)</p>
            <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">The ICD-10 codes offered in the dropdown on a client's Primary Care Physician &amp; Medical section.</p>
        </a>

        @if($isSuperAdmin)
            <a href="{{ route('locations.index') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#e2e8f0] hover:shadow-md transition-all">
                <p class="text-sm font-black text-[#1e293b]">Locations</p>
                <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Office locations and regional context switching.</p>
            </a>
        @endif
    </div>

    <div class="rounded-2xl border border-[#e2e8f0] bg-[#f8fafc] px-4 py-3 text-xs text-[#64748b] leading-relaxed font-semibold">
        <span class="font-black text-[#475569]">Note:</span> Third-party integration secrets live in
        @if($isSuperAdmin)
            <a href="{{ route('settings.global', ['tab' => 'credential-vault']) }}" class="text-[#E569B6] font-black hover:underline">Credential Vault</a>,
        @else
            <span class="font-black text-[#475569]">Credential Vault</span> (platform administrators),
        @endif
        not in a separate API keys screen.
    </div>
</div>

<style>
    @import url('https://fonts.googleapis.com/css2?family=Sora:wght@300..800&family=Instrument+Sans:wght@400..700&display=swap');
</style>
@endsection
