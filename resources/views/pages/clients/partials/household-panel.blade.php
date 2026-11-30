{{-- Household & benefits (Demographics tab) — the answers the state forms ask for. Sep 2026. --}}
<div class="bg-white rounded-[16px] border border-[#e2e8f0] overflow-hidden" x-data="{ open: false }">
    <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-[#eef2f6]">
        <div class="flex items-center gap-3">
            <span class="w-9 h-9 rounded-[10px] bg-[#DFEEE9] text-[#E569B6] flex items-center justify-center shrink-0"><svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/></svg></span>
            <div>
            <h3 class="text-lg font-bold text-[#0f172a]">Household &amp; benefits</h3>
            <p class="text-xs text-[#94a3b8] mt-0.5">Used on the DHS-390, the Client Application, the MSA-4676 and the MDHHS-6200</p>
            </div>
        </div>
        <button type="button" @click="open = !open" class="inline-flex items-center gap-1.5 text-sm font-semibold text-[#E569B6] hover:text-[#C94A9A]"><svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg><span x-text="open ? 'Close' : 'Edit'"></span></button>
    </div>
    @php
        $hhv = $client->household_details ?? [];
        $hhSummary = collect([
            $hhv['marital_status'] ?? null,
            ! empty($hhv['lives_alone']) ? 'Lives alone' : null,
            ! empty($hhv['lives_with_spouse']) ? 'Lives with spouse' : null,
            ! empty($hhv['has_guardian']) && $hhv['has_guardian'] === 'Yes' ? 'Guardian: '.($hhv['guardian_name'] ?? 'yes') : null,
            count($hhv['benefits'] ?? []) ? count($hhv['benefits']).' other '.(count($hhv['benefits']) === 1 ? 'benefit' : 'benefits') : null,
            ($hhv['cg_identified'] ?? null) === 'Yes' ? 'Caregiver picked: '.($hhv['cg_name'] ?? 'yes') : null,
            ! empty($hhv['rep_name']) ? 'Signed by '.$hhv['rep_name'].(! empty($hhv['rep_relationship']) ? ' ('.$hhv['rep_relationship'].')' : '') : null,
        ])->filter()->implode(' · ');
    @endphp
    <div class="px-5 py-3 text-sm text-[#334155]" x-show="!open">{{ $hhSummary ?: 'Nothing recorded yet.' }}</div>
    <form method="POST" action="{{ route('clients.household.update', $client->id) }}" class="p-5 space-y-5" x-show="open" x-cloak>
        @csrf
        @include('pages.clients.partials.household-fields', ['hh' => $hhv])
        <div class="flex justify-end gap-2">
            <button type="button" @click="open = false" class="px-4 py-2 rounded-[9px] border border-[#d8e2f0] text-[#475569] text-sm font-semibold hover:bg-[#f8fafc]">Cancel</button>
            <button type="submit" class="px-5 py-2 rounded-[9px] bg-[#E569B6] text-white text-sm font-semibold hover:bg-[#C94A9A]">Save</button>
        </div>
    </form>
</div>
