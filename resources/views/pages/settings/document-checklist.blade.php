@extends('pages.settings.shell')

@section('settings_body')
<div class="max-w-3xl mx-auto pb-12 space-y-5 font-['Onest',sans-serif]">

    @include('pages.settings.partials.flash')

    <div>
        <h1 class="text-2xl font-black text-[#1e293b] tracking-tight">Document Checklist</h1>
        <p class="text-sm text-[#64748b] mt-1 font-semibold">The documents staff tick off on each client's <span class="font-bold text-[#475569]">Documents</span> tab. Edit the list here — it applies to every client's checklist.</p>
    </div>

    <form method="POST" action="{{ route('settings.document-checklist.update') }}"
          x-data="docChecklistEditor(@js(array_values($items)))"
          class="space-y-4">
        @csrf

        <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-[#eef2f9] flex items-center justify-between">
                <div>
                    <h2 class="text-base font-black text-[#0f172a]">Checklist items</h2>
                    <p class="text-xs text-[#94a3b8] mt-0.5 font-semibold"><span x-text="rows.length"></span> item<span x-show="rows.length !== 1">s</span></p>
                </div>
                <button type="button" @click="addRow()"
                    class="inline-flex items-center gap-1.5 bg-[#FCE8F5] text-[#E569B6] text-sm font-bold rounded-[9px] px-3.5 py-2 hover:bg-[#F9D0EB] transition-colors">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    Add item
                </button>
            </div>

            <div class="divide-y divide-[#f1f5f9]">
                <template x-for="(row, i) in rows" :key="row.uid">
                    <div class="flex items-center gap-3 px-5 py-4">
                        <div class="flex flex-col items-center gap-1 shrink-0">
                            <button type="button" @click="move(i, -1)" :disabled="i === 0"
                                class="text-[#94a3b8] hover:text-[#E569B6] disabled:opacity-30 disabled:hover:text-[#94a3b8]" title="Move up">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="18 15 12 9 6 15"/></svg>
                            </button>
                            <span class="text-xs font-black text-[#cbd5e1]" x-text="i + 1"></span>
                            <button type="button" @click="move(i, 1)" :disabled="i === rows.length - 1"
                                class="text-[#94a3b8] hover:text-[#E569B6] disabled:opacity-30 disabled:hover:text-[#94a3b8]" title="Move down">
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><polyline points="6 9 12 15 18 9"/></svg>
                            </button>
                        </div>
                        <input type="hidden" :name="'items['+i+'][key]'" :value="row.key">
                        <input type="text" :name="'items['+i+'][label]'" x-model="row.label" maxlength="150"
                            placeholder="Document — e.g. Prior Authorization Letter"
                            class="flex-1 min-w-0 w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-semibold text-[#0f172a] outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                        <button type="button" @click="removeRow(i)"
                            class="text-[#94a3b8] hover:text-[#dc2626] shrink-0" title="Remove item">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                        </button>
                    </div>
                </template>

                <div x-show="rows.length === 0" class="px-5 py-8 text-center text-sm text-[#94a3b8] font-semibold">
                    No items yet — click “Add item” to build the checklist.
                </div>
            </div>
        </div>

        <div class="flex items-center justify-between gap-3">
            <button type="button" @click="resetDefaults()"
                class="text-sm font-bold text-[#64748b] hover:text-[#475569]">Reset to defaults</button>
            <button type="submit"
                class="inline-flex items-center gap-2 bg-[#E569B6] text-white text-sm font-bold rounded-[10px] px-6 py-2.5 hover:bg-[#C94A9A] transition-colors shadow-[0_2px_8px_rgba(229,105,182,0.2)]">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                Save checklist
            </button>
        </div>
    </form>
</div>

@push('scripts')
<script>
function docChecklistEditor(initial) {
    let counter = 0;
    const slug = (s) => (s || '').toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
    const wrap = (t) => ({ uid: ++counter, label: t.label || '', key: t.key || slug(t.label || ('item-' + counter)) });
    return {
        rows: (initial || []).map(wrap),
        addRow() { this.rows.push(wrap({})); },
        removeRow(i) { this.rows.splice(i, 1); },
        move(i, dir) {
            const j = i + dir;
            if (j < 0 || j >= this.rows.length) return;
            const tmp = this.rows[i]; this.rows[i] = this.rows[j]; this.rows[j] = tmp;
        },
        resetDefaults() {
            this.rows = @js(array_values(\App\Support\DocumentChecklistItems::defaults())).map(wrap);
        },
    };
}
</script>
@endpush

<style>
    @import url('https://fonts.googleapis.com/css2?family=Sora:wght@300..800&family=Instrument+Sans:wght@400..700&display=swap');
</style>
@endsection
