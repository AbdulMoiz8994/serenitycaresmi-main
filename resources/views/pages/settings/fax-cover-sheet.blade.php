@extends('pages.settings.shell')

@section('settings_body')
<div class="max-w-3xl mx-auto pb-12 space-y-5 font-['Onest',sans-serif]">

    @include('pages.settings.partials.flash')

    <div>
        <h1 class="text-2xl font-black text-[#1e293b] tracking-tight">Fax cover sheet</h1>
        <p class="text-sm text-[#64748b] mt-1 font-semibold">The cover page that goes out in front of every fax — to a doctor's office, the DHS county office, or anyone else. The company details come from your agency profile; the message and confidentiality notice below are editable.</p>
    </div>

    {{-- From block preview (read-only — edited under Agency profile) --}}
    <div class="rounded-2xl border-2 border-[#F5C6E4] bg-[#FDF5FA] px-5 py-4">
        <p class="text-xs font-black text-[#E569B6] uppercase tracking-wide mb-1.5">From (from your agency profile)</p>
        <p class="text-sm font-bold text-[#1e293b]">{{ $from['name'] }}</p>
        <p class="text-xs text-[#475569] mt-0.5 whitespace-pre-line">{{ trim(($from['address'] ? $from['address']."\n" : '').($from['phone'] ? 'Phone: '.$from['phone'] : '').($from['fax'] ? '   ·   Fax: '.$from['fax'] : '')) ?: 'Add your address, phone and eFax under Agency profile so they appear on the cover sheet.' }}</p>
        <a href="{{ route('settings.global') }}" class="text-xs font-bold text-[#E569B6] hover:underline mt-2 inline-block">Edit agency profile →</a>
    </div>

    <form method="POST" action="{{ route('settings.fax-cover-sheet.update') }}" class="space-y-4">
        @csrf

        <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm p-5 space-y-4">
            <div>
                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Default message</label>
                <textarea name="message" rows="4" required maxlength="2000"
                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 leading-relaxed">{{ old('message', $message) }}</textarea>
                <p class="text-[11px] text-[#94a3b8] mt-1">Shown in the message box on the cover sheet. You can still change it for an individual fax before staging.</p>
            </div>
            <div>
                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Confidentiality notice</label>
                <textarea name="confidentiality" rows="5" required maxlength="2000"
                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 leading-relaxed">{{ old('confidentiality', $confidentiality) }}</textarea>
                <p class="text-[11px] text-[#94a3b8] mt-1">Printed at the bottom of every cover sheet (HIPAA notice).</p>
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-[10px] bg-[#E569B6] text-white text-sm font-bold hover:bg-[#C94A9A] transition shadow-sm">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="20 6 9 17 4 12"/></svg>
                Save cover sheet
            </button>
        </div>
    </form>
</div>
@endsection
