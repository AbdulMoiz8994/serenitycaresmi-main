@extends('pages.settings.shell')

@section('settings_body')
<div class="max-w-3xl mx-auto pb-12 space-y-5 font-['Onest',sans-serif]">

    @include('pages.settings.partials.flash')

    <div>
        <h1 class="text-2xl font-black text-[#1e293b] tracking-tight">Diagnosis Codes (ICD-10)</h1>
        <p class="text-sm text-[#64748b] mt-1 font-semibold">These codes fill the <span class="font-bold text-[#475569]">Diagnosis (ICD-10)</span> dropdown on a client's <span class="font-bold text-[#475569]">Primary Care Physician &amp; Medical</span> section. Staff can still type any code that isn't on the list. Picking a code here auto-fills its description on the chart.</p>
    </div>

    <div class="rounded-2xl border-2 border-[#F5C6E4] bg-[#FDF5FA] px-5 py-4">
        <div class="flex items-center gap-2 mb-1.5">
            <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-[#E569B6] text-white shrink-0">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
            </span>
            <span class="text-xs font-black uppercase tracking-wide text-[#E569B6]">How this is used</span>
        </div>
        <p class="text-sm font-semibold text-[#1e293b] leading-relaxed">
            For <span class="font-black text-[#C94A9A]">MICH</span> patients the diagnosis comes from the Prior Authorization; for <span class="font-black">DHS</span> it comes from the doctor's medical-needs form. Add the codes you use most so they're one click away — anything not listed can still be typed in manually on the chart.
        </p>
    </div>

    <form method="POST" action="{{ route('settings.diagnosis-codes.update') }}"
          x-data="diagnosisCodesEditor(@js(array_values($codes)))"
          class="space-y-4">
        @csrf

        <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-[#eef2f9] flex items-center justify-between">
                <div>
                    <h2 class="text-base font-black text-[#0f172a]">ICD-10 codes</h2>
                    <p class="text-xs text-[#94a3b8] mt-0.5 font-semibold"><span x-text="rows.length"></span> code<span x-show="rows.length !== 1">s</span></p>
                </div>
                <button type="button" @click="addRow()"
                    class="inline-flex items-center gap-1.5 bg-[#FCE8F5] text-[#E569B6] text-sm font-bold rounded-[9px] px-3.5 py-2 hover:bg-[#F9D0EB] transition-colors">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    Add code
                </button>
            </div>

            <div class="divide-y divide-[#f1f5f9]">
                <template x-for="(row, i) in rows" :key="row.uid">
                    <div class="flex items-start gap-3 px-5 py-4">
                        <span class="text-xs font-black text-[#cbd5e1] pt-3 w-5 text-right shrink-0" x-text="i + 1"></span>
                        <div class="w-32 shrink-0">
                            <input type="text" :name="'codes['+i+'][code]'" x-model="row.code" maxlength="15"
                                placeholder="Z74.1"
                                class="w-full px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-black text-[#0f172a] outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10 uppercase tracking-wide">
                        </div>
                        <div class="flex-1 min-w-0">
                            <input type="text" :name="'codes['+i+'][description]'" x-model="row.description" maxlength="200"
                                placeholder="Description — e.g. Need for assistance with personal care"
                                class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-semibold text-[#0f172a] outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                        </div>
                        <button type="button" @click="removeRow(i)"
                            class="mt-2 text-[#94a3b8] hover:text-[#dc2626] shrink-0" title="Remove code">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                        </button>
                    </div>
                </template>

                <div x-show="rows.length === 0" class="px-5 py-8 text-center text-sm text-[#94a3b8] font-semibold">
                    No codes yet — click “Add code”. Staff can still type any code on the chart.
                </div>
            </div>
        </div>

        <div class="flex items-center justify-between gap-3">
            <button type="button" @click="resetDefaults()"
                class="text-sm font-bold text-[#64748b] hover:text-[#475569]">Reset to default</button>
            <button type="submit"
                class="inline-flex items-center gap-2 bg-[#E569B6] text-white text-sm font-bold rounded-[10px] px-6 py-2.5 hover:bg-[#C94A9A] transition-colors shadow-[0_2px_8px_rgba(229,105,182,0.2)]">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                Save codes
            </button>
        </div>

        <div class="rounded-2xl border border-[#e2e8f0] bg-[#f8fafc] px-4 py-3 text-xs text-[#64748b] leading-relaxed font-semibold">
            <span class="font-black text-[#475569]">Note:</span> This list only powers the dropdown suggestions — it never blocks a code. On a client chart, choosing a code auto-fills the description, and any code not listed here can still be entered by hand.
        </div>
    </form>
</div>

@push('scripts')
<script>
function diagnosisCodesEditor(initial) {
    let counter = 0;
    const wrap = (r) => ({ uid: ++counter, code: (r.code || '').toString(), description: (r.description || '').toString() });
    return {
        rows: (initial || []).map(wrap),
        addRow() { this.rows.push(wrap({})); },
        removeRow(i) { this.rows.splice(i, 1); },
        resetDefaults() {
            this.rows = @js(array_values(\App\Support\DiagnosisCodes::defaults())).map(wrap);
        },
    };
}
</script>
@endpush

<style>
    @import url('https://fonts.googleapis.com/css2?family=Sora:wght@300..800&family=Instrument+Sans:wght@400..700&display=swap');
</style>
@endsection
