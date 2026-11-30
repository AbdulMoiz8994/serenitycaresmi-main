{{-- Forms details (caregiver Personal tab) — the answers the caregiver packet asks for. Sep 2026. --}}
@php
    try {
        $apv = $caregiver->application_details ?? [];
    } catch (\Throwable $e) {
        $apv = [];
    }
    $apSummary = \App\Support\CaregiverApplication::summary($apv);
@endphp
<div class="bg-white rounded-[16px] border border-[#e2e8f0] overflow-hidden" x-data="{ open: false }" id="forms-details">
    <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-[#eef2f6]">
        <div class="flex items-center gap-3">
            <span class="w-9 h-9 rounded-[10px] bg-[#DFEEE9] text-[#E569B6] flex items-center justify-center shrink-0"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M9 13h6M9 17h4"/></svg></span>
            <div>
                <h3 class="text-lg font-bold text-[#0f172a]">Forms details</h3>
                <p class="text-xs text-[#94a3b8] mt-0.5">Fills the I-9, MSA-204, W-4, Employment Application, Direct Deposit and Insurance Waiver</p>
            </div>
        </div>
        <button type="button" @click="open = true" class="inline-flex items-center gap-1.5 text-sm font-semibold text-[#E569B6] hover:text-[#C94A9A]"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>Edit</button>
    </div>
    <div class="px-5 py-3 text-sm text-[#334155]">{{ $apSummary ?: 'Nothing recorded yet.' }}</div>

    <template x-teleport="body">
        <div x-show="open" x-cloak class="fixed inset-0 z-[999999] flex items-center justify-center p-4" @keydown.escape.window="open = false">
            <div class="fixed inset-0 bg-black/40 backdrop-blur-sm" @click="open = false"></div>
            <form method="POST" action="{{ route('caregivers.application.update', $caregiver->id) }}" class="relative w-full max-w-4xl bg-white rounded-[20px] shadow-2xl overflow-hidden flex flex-col" style="max-height:90vh" @click.stop>
                @csrf
                <div class="px-7 py-5 border-b border-[#eef2f9] flex justify-between items-center">
                    <div>
                        <h3 class="text-lg font-bold text-[#0f172a]">Forms details — {{ trim($caregiver->first_name.' '.$caregiver->last_name) }}</h3>
                        <p class="text-sm text-[#64748b] mt-0.5">Anything left blank stays blank on the forms, to fill by hand.</p>
                    </div>
                    <button type="button" @click="open = false" class="w-8 h-8 rounded-full border border-[#eef2f9] flex items-center justify-center text-[#94a3b8] hover:bg-[#f8fafc]">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
                    </button>
                </div>
                <div class="p-7 overflow-y-auto">
                    @include('pages.caregivers.partials.application-fields', ['app' => $apv, 'inWizard' => false])
                </div>
                <div class="px-7 py-4 border-t border-[#eef2f9] flex justify-end gap-2">
                    <button type="button" @click="open = false" class="px-4 py-2 rounded-[9px] border border-[#d8e2f0] text-[#475569] text-sm font-semibold hover:bg-[#f8fafc]">Cancel</button>
                    <button type="submit" class="px-5 py-2 rounded-[9px] bg-[#E569B6] text-white text-sm font-semibold hover:bg-[#C94A9A]">Save</button>
                </div>
            </form>
        </div>
    </template>
</div>
