@extends('pages.settings.shell')

@section('settings_body')
<div class="max-w-3xl mx-auto pb-12 space-y-5 font-['Onest',sans-serif]">

    @include('pages.settings.partials.flash')

    <div>
        <h1 class="text-2xl font-black text-[#1e293b] tracking-tight">Insurance Companies &amp; Steps</h1>
        <p class="text-sm text-[#64748b] mt-1 font-semibold">The base <span class="font-bold text-[#475569]">MICH</span> checklist stays the same for everyone. Here you add <span class="font-bold text-[#475569]">insurer-specific extra steps</span> — they're inserted into a client's Intake &amp; Screening checklist automatically when their insurance matches, at the point you choose (e.g. right after <span class="font-bold text-[#475569]">Health Risk Assessment requested</span>).</p>
    </div>

    <div class="rounded-2xl border-2 border-[#F5C6E4] bg-[#FDF5FA] px-5 py-4">
        <p class="text-sm font-semibold text-[#1e293b] leading-relaxed">
            <span class="font-black">How it works:</span> pick the insurance company, the base step to insert <span class="font-bold">after</span>, then the extra step. A MICH client on that insurer sees the base checklist with these steps woven in — everyone else is unaffected.
        </p>
    </div>

    <form method="POST" action="{{ route('settings.insurers.update') }}"
          x-data="insurerStepsEditor(@js(array_values($rows)), @js($insurers), @js($michSteps))"
          class="space-y-4">
        @csrf

        <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-[#eef2f9] flex items-center justify-between">
                <div>
                    <h2 class="text-base font-black text-[#0f172a]">Insurer-specific steps</h2>
                    <p class="text-xs text-[#94a3b8] mt-0.5 font-semibold"><span x-text="rows.length"></span> step<span x-show="rows.length !== 1">s</span></p>
                </div>
                <button type="button" @click="addRow()"
                    class="inline-flex items-center gap-1.5 bg-[#FCE8F5] text-[#E569B6] text-sm font-bold rounded-[9px] px-3.5 py-2 hover:bg-[#F9D0EB] transition-colors">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    Add step
                </button>
            </div>

            <div class="divide-y divide-[#f1f5f9]">
                <template x-for="(row, i) in rows" :key="row.uid">
                    <div class="px-5 py-4 space-y-2">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <div>
                                <label class="block text-[10px] font-black text-gray-400 uppercase tracking-widest mb-1">Insurance company</label>
                                <input type="text" list="insurer-list" :name="'rows['+i+'][insurer]'" x-model="row.insurer" maxlength="150"
                                    placeholder="e.g. Molina Healthcare"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-semibold text-[#0f172a] outline-none focus:border-[#E569B6]">
                            </div>
                            <div>
                                <label class="block text-[10px] font-black text-gray-400 uppercase tracking-widest mb-1">Insert after</label>
                                <select :name="'rows['+i+'][after]'" x-model="row.after"
                                    class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-semibold text-[#0f172a] outline-none focus:border-[#E569B6] bg-white">
                                    <option value="">— End of checklist —</option>
                                    <template x-for="s in michSteps" :key="s">
                                        <option :value="s" x-text="s"></option>
                                    </template>
                                </select>
                            </div>
                        </div>
                        <input type="text" :name="'rows['+i+'][label]'" x-model="row.label" maxlength="150"
                            placeholder="Extra step name — e.g. Molina care-plan review submitted"
                            class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-semibold text-[#0f172a] outline-none focus:border-[#E569B6]">
                        <div class="flex items-center gap-2">
                            <input type="text" :name="'rows['+i+'][sub]'" x-model="row.sub" maxlength="250"
                                placeholder="Short description (optional)"
                                class="flex-1 px-3.5 py-2 rounded-[9px] border border-[#e2e8f0] text-xs text-[#475569] outline-none focus:border-[#E569B6]">
                            <button type="button" @click="removeRow(i)"
                                class="text-[#94a3b8] hover:text-[#dc2626] shrink-0" title="Remove step">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                            </button>
                        </div>
                    </div>
                </template>

                <div x-show="rows.length === 0" class="px-5 py-8 text-center text-sm text-[#94a3b8] font-semibold">
                    No insurer-specific steps yet — click “Add step” to add one.
                </div>
            </div>
        </div>

        <datalist id="insurer-list">
            @foreach($insurers as $ins)<option value="{{ $ins }}">@endforeach
        </datalist>

        <div class="flex items-center justify-end gap-3">
            <button type="submit"
                class="inline-flex items-center gap-2 bg-[#E569B6] text-white text-sm font-bold rounded-[10px] px-6 py-2.5 hover:bg-[#C94A9A] transition-colors shadow-[0_2px_8px_rgba(229,105,182,0.2)]">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                Save
            </button>
        </div>
    </form>
</div>

@push('scripts')
<script>
function insurerStepsEditor(initial, insurers, michSteps) {
    let uid = 0;
    const wrap = (r) => ({ uid: ++uid, insurer: r.insurer || '', after: r.after || '', label: r.label || '', sub: r.sub || '' });
    return {
        insurers: insurers || [],
        michSteps: michSteps || [],
        rows: (initial || []).map(wrap),
        addRow() { this.rows.push(wrap({})); },
        removeRow(i) { this.rows.splice(i, 1); },
    };
}
</script>
@endpush
@endsection
