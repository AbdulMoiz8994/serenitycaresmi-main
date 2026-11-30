@extends('pages.settings.shell')

@section('settings_body')
<div class="max-w-3xl mx-auto pb-12 space-y-5 font-['Onest',sans-serif]">

    @include('pages.settings.partials.flash')

    <div>
        <h1 class="text-2xl font-black text-[#1e293b] tracking-tight">Live-in exemption email</h1>
        <p class="text-sm text-[#64748b] mt-1 font-semibold">The email used to send a completed Live-In Caregiver Exemption form to the worker on file — the Adult Services Worker (DHS) or the Case Coordinator (MICH). This is the default — you can still edit any individual message before it is staged.</p>
    </div>

    <div class="rounded-2xl border-2 border-[#F5C6E4] bg-[#FDF5FA] px-5 py-4">
        <p class="text-sm font-semibold text-[#1e293b] leading-relaxed">
            <span class="font-black">Placeholders</span> are filled in automatically per client:
            <code class="text-[#E569B6]">{recipient_name}</code>,
            <code class="text-[#E569B6]">{recipient_role}</code>,
            <code class="text-[#E569B6]">{client_name}</code>,
            <code class="text-[#E569B6]">{caregiver_name}</code>,
            <code class="text-[#E569B6]">{sender_name}</code>,
            <code class="text-[#E569B6]">{agency_name}</code>.
        </p>
    </div>

    <form method="POST" action="{{ route('settings.live-in-exemption-email.update') }}" class="space-y-4">
        @csrf

        <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm p-5 space-y-4">
            <div>
                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Subject</label>
                <input type="text" name="subject" value="{{ old('subject', $subject) }}" required maxlength="250"
                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
            </div>
            <div>
                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Body</label>
                <textarea name="body" rows="12" required maxlength="5000"
                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 leading-relaxed">{{ old('body', $body) }}</textarea>
            </div>
        </div>

        <div class="flex justify-end">
            <button type="submit" class="inline-flex items-center gap-2 px-5 py-2.5 rounded-[10px] bg-[#E569B6] text-white text-sm font-bold hover:bg-[#C94A9A] transition shadow-sm">
                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="20 6 9 17 4 12"/></svg>
                Save template
            </button>
        </div>
    </form>
</div>
@endsection
