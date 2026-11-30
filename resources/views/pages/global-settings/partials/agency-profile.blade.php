@php
    $org = $organization;
    $summaries = $presenter['sectionSummaries'] ?? [];
    $btnPrimary = 'bg-[#E569B6] text-white px-8 py-3 rounded-xl text-xs font-black uppercase tracking-wide hover:bg-[#C94A9A] transition-colors shadow-[0_8px_20px_rgba(229,105,182,0.2)]';
@endphp

<div class="space-y-6">
    <form method="POST" action="{{ route('settings.global.agency') }}">
        @csrf
        <x-global-settings.section-card title="Agency Profile" subtitle="Legal identity used on claims, invoices and correspondence" :error-keys="['name', 'agency_npi', 'tax_id_ein', 'medicaid_provider_id', 'champs_provider_number', 'contact_person', 'rendering_npi', 'taxonomy_code', 'legal_business_name', 'legal_address_street', 'legal_address_city', 'legal_address_state', 'legal_address_zip', 'main_phone', 'efax_number', 'service_state']">
            <x-global-settings.field-row label="Legal name">
                <input type="text" name="legal_business_name" value="{{ old('legal_business_name', $org?->legal_business_name) }}" class="{{ $settingsInput }}">
            </x-global-settings.field-row>

            <x-global-settings.field-row label="NPI" hint="Type 2 / organizational">
                <input type="text" name="agency_npi" value="{{ old('agency_npi', $org?->agency_npi) }}" class="{{ $settingsInput }} max-w-sm">
            </x-global-settings.field-row>

            <x-global-settings.field-row label="Tax ID (EIN)">
                <input type="text" name="tax_id_ein" value="{{ old('tax_id_ein', $org?->tax_id_ein) }}" placeholder="{{ \App\Services\GlobalSettingsPresenterService::maskTaxId($org?->tax_id_ein) }}" class="{{ $settingsInput }} max-w-sm">
            </x-global-settings.field-row>

            <x-global-settings.field-row label="Medicaid provider ID">
                <input type="text" name="medicaid_provider_id" value="{{ old('medicaid_provider_id', $org?->medicaid_provider_id) }}" class="{{ $settingsInput }} max-w-sm">
            </x-global-settings.field-row>

            <x-global-settings.field-row label="CHAMPS provider number" hint="Prints as “Agency Provider Number” on the MSA-1904 Home Help invoice">
                <input type="text" name="champs_provider_number" value="{{ old('champs_provider_number', $org?->champs_provider_number) }}" class="{{ $settingsInput }} max-w-sm">
            </x-global-settings.field-row>

            <x-global-settings.field-row label="Organization name" hint="Prints as “Agency Name” on the MSA-1904 invoice">
                <input type="text" name="name" value="{{ old('name', $org?->name) }}" class="{{ $settingsInput }}">
            </x-global-settings.field-row>

            <x-global-settings.field-row label="Contact person" hint="Prints as “Contact Person” on the MSA-1904 invoice">
                <input type="text" name="contact_person" value="{{ old('contact_person', $org?->contact_person) }}" class="{{ $settingsInput }} max-w-sm">
            </x-global-settings.field-row>

            <x-global-settings.field-row label="Rendering NPI" hint="Agency-level rendering provider for MICH / insurance (837P) claims — defaults to the NPI above if blank">
                <input type="text" name="rendering_npi" value="{{ old('rendering_npi', $org?->rendering_npi) }}" placeholder="10-digit NPI" class="{{ $settingsInput }} max-w-sm">
            </x-global-settings.field-row>

            <x-global-settings.field-row label="Taxonomy code" hint="Provider taxonomy for claims (e.g. 253Z00000X — personal care)">
                <input type="text" name="taxonomy_code" value="{{ old('taxonomy_code', $org?->taxonomy_code) }}" placeholder="e.g. 253Z00000X" class="{{ $settingsInput }} max-w-sm">
            </x-global-settings.field-row>

            <x-global-settings.field-row label="Address" align="start">
                <div class="space-y-2.5">
                    <input type="text" name="legal_address_street" value="{{ old('legal_address_street', $org?->legal_address_street) }}" placeholder="Street" class="{{ $settingsInput }}">
                    <div class="grid grid-cols-3 gap-2.5">
                        <input type="text" name="legal_address_city" value="{{ old('legal_address_city', $org?->legal_address_city) }}" placeholder="City" class="{{ $settingsInput }}">
                        <input type="text" name="legal_address_state" value="{{ old('legal_address_state', $org?->legal_address_state) }}" placeholder="State" maxlength="2" class="{{ $settingsInput }}">
                        <input type="text" name="legal_address_zip" value="{{ old('legal_address_zip', $org?->legal_address_zip) }}" placeholder="ZIP" class="{{ $settingsInput }}">
                    </div>
                </div>
            </x-global-settings.field-row>

            <x-global-settings.field-row label="Main phone / eFax" hint="RingCentral · main phone prints as “Agency Phone Number” on the MSA-1904 invoice">
                <div class="flex flex-wrap gap-2.5">
                    <input type="text" name="main_phone" value="{{ old('main_phone', $org?->main_phone) }}" placeholder="(313) 555-0100" class="{{ $settingsInput }} max-w-[180px]">
                    <input type="text" name="efax_number" value="{{ old('efax_number', $org?->efax_number) }}" placeholder="eFax (313) 555-0101" class="{{ $settingsInput }} max-w-[200px]">
                </div>
            </x-global-settings.field-row>

            <x-global-settings.field-row label="Service state">
                <div class="flex flex-wrap items-center gap-2.5">
                    <select name="service_state" class="{{ $settingsSelect }} max-w-[200px]">
                        @foreach(config('global_settings.us_states', []) as $code => $label)
                            <option value="{{ $code }}" @selected(old('service_state', $org?->service_state ?? 'MI') === $code)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <span class="text-[10px] font-bold text-[#94a3b8] uppercase tracking-wide">single-state · single-tenant</span>
                </div>
            </x-global-settings.field-row>

            <div class="mt-6 pt-2 flex flex-col sm:flex-row sm:items-center gap-3">
                <button type="submit" class="{{ $btnPrimary }}">Save agency identity</button>
                <p class="text-xs text-[#94a3b8] font-bold">HHAeXchange: {{ $hhaConnection['message'] ?? 'Status unknown' }}</p>
            </div>
        </x-global-settings.section-card>
    </form>

    {{-- Authorized-representative signature — auto-stamped on the MSA-1904 invoice
         and the MICH CMS-1500 claim at the signature line. --}}
    @if($org?->rep_signature_path)
        <form id="removeAgencySignature" method="POST" action="{{ route('settings.global.agency.signature.remove') }}" class="hidden">@csrf @method('DELETE')</form>
    @endif
    <form method="POST" action="{{ route('settings.global.agency.signature') }}" enctype="multipart/form-data" class="mt-4">
        @csrf
        <x-global-settings.section-card title="Authorized Representative Signature" subtitle="Kept on file and auto-stamped on invoices &amp; claims at the signature line">
            <x-global-settings.field-row label="Signature on file">
                @if($org?->rep_signature_path)
                    <div class="flex items-center gap-4 flex-wrap">
                        <img src="{{ route('settings.global.agency.signature.preview') }}" alt="Signature" class="h-14 bg-white border border-[#e2e8f0] rounded-lg px-3 py-1 object-contain">
                        <span class="inline-flex items-center gap-1.5 text-xs font-bold text-[#067647]"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M20 6 9 17l-5-5"/></svg>On file</span>
                    </div>
                @else
                    <span class="text-sm font-semibold text-[#94a3b8]">No signature uploaded yet</span>
                @endif
            </x-global-settings.field-row>

            <x-global-settings.field-row label="Upload signature (PNG/JPG)">
                <input type="file" name="signature" accept="image/png,image/jpeg" required
                    class="block w-full max-w-sm text-xs text-[#475569] file:mr-3 file:py-2 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-[#FCE8F5] file:text-[#E569B6] hover:file:bg-[#F9D0EB] cursor-pointer">
            </x-global-settings.field-row>
            <x-global-settings.field-row label="Representative name">
                <input type="text" name="rep_signature_name" value="{{ old('rep_signature_name', $org?->rep_signature_name) }}" placeholder="e.g. Agency Administrator" class="{{ $settingsInput }} max-w-sm">
            </x-global-settings.field-row>
            <x-global-settings.field-row label="Title">
                <input type="text" name="rep_signature_title" value="{{ old('rep_signature_title', $org?->rep_signature_title) }}" placeholder="e.g. Administrator" class="{{ $settingsInput }} max-w-sm">
            </x-global-settings.field-row>

            <div class="mt-6 pt-2 flex items-center gap-3">
                <button type="submit" class="{{ $btnPrimary }}">Save signature</button>
                @if($org?->rep_signature_path)
                    <button type="submit" form="removeAgencySignature" class="text-xs font-bold text-[#b42318] hover:text-[#7a271a]">Remove signature</button>
                @endif
            </div>
        </x-global-settings.section-card>
    </form>
</div>
