@extends('pages.settings.shell')

@section('settings_body')
<div class="max-w-3xl mx-auto pb-12 space-y-5 font-['Onest',sans-serif]">

    @include('pages.settings.partials.flash')

    <div>
        <h1 class="text-2xl font-black text-[#1e293b] tracking-tight">Client Statuses</h1>
        <p class="text-sm text-[#64748b] mt-1 font-semibold">Manage the statuses a client can be set to. Anything listed here appears in the <span class="font-bold text-[#475569]">Change Status</span> menu on every client's profile. Give each one a colour so its badge reads at a glance.</p>
    </div>

    @php
        // Tone keyword → swatch + label, matching the x-ui.pill variants used on
        // the client banner and Change Status modal.
        $toneSwatch = [
            'gray'  => ['#94a3b8', 'Gray'],
            'blue'  => ['#E569B6', 'Blue'],
            'green' => ['#C94A9A', 'Green'],
            'amber' => ['#d97706', 'Amber'],
            'red'   => ['#dc2626', 'Red'],
        ];
    @endphp

    <form method="POST" action="{{ route('settings.client-statuses.update') }}"
          x-data="clientStatusesEditor(@js($statuses->map(fn($s) => ['id' => $s->id, 'name' => $s->name, 'color' => in_array($s->color, $tones) ? $s->color : 'gray', 'clients_count' => $s->clients_count])->values()))"
          class="space-y-4">
        @csrf

        {{-- Rule box --}}
        <div class="rounded-2xl border-2 border-[#F5C6E4] bg-[#FDF5FA] px-5 py-4">
            <div class="flex items-center gap-2 mb-1.5">
                <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-[#E569B6] text-white shrink-0">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                </span>
                <span class="text-xs font-black uppercase tracking-wide text-[#E569B6]">Rule</span>
            </div>
            <p class="text-sm font-semibold text-[#1e293b] leading-relaxed">
                Every status below is <span class="font-black">selectable</span> when you change a client's status. The order here is the order shown in the menu. A status that's <span class="font-bold">currently assigned to a client</span> can't be removed until those clients are moved to another status.
            </p>
        </div>

        <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-[#eef2f9] flex items-center justify-between">
                <div>
                    <h2 class="text-base font-black text-[#0f172a]">Statuses</h2>
                    <p class="text-xs text-[#94a3b8] mt-0.5 font-semibold"><span x-text="rows.length"></span> status<span x-show="rows.length !== 1">es</span></p>
                </div>
                <button type="button" @click="addRow()"
                    class="inline-flex items-center gap-1.5 bg-[#FCE8F5] text-[#E569B6] text-sm font-bold rounded-[9px] px-3.5 py-2 hover:bg-[#F9D0EB] transition-colors">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    Add status
                </button>
            </div>

            <div class="divide-y divide-[#f1f5f9]">
                <template x-for="(row, i) in rows" :key="row.uid">
                    <div class="flex items-start gap-3 px-5 py-4">
                        {{-- Reorder --}}
                        <div class="flex flex-col items-center gap-1 pt-2 shrink-0">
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

                        {{-- Name + tone --}}
                        <div class="flex-1 min-w-0 space-y-2.5">
                            <input type="hidden" :name="'statuses['+i+'][id]'" :value="row.id || ''">
                            <div class="flex items-center gap-2.5">
                                <span class="w-2.5 h-2.5 rounded-full shrink-0" :style="'background:'+toneHex(row.color)"></span>
                                <input type="text" :name="'statuses['+i+'][name]'" x-model="row.name" maxlength="60"
                                    placeholder="Status name — e.g. Suspended"
                                    class="flex-1 min-w-0 px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-semibold text-[#0f172a] outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                                <span x-show="row.clients_count > 0" x-cloak
                                    class="text-[11px] font-bold text-[#64748b] bg-[#f1f5f9] rounded-full px-2.5 py-1 shrink-0"
                                    x-text="row.clients_count + ' client' + (row.clients_count === 1 ? '' : 's')"></span>
                            </div>
                            {{-- Tone picker --}}
                            <div class="flex items-center gap-2 flex-wrap">
                                <input type="hidden" :name="'statuses['+i+'][color]'" :value="row.color">
                                @foreach($toneSwatch as $key => [$hex, $label])
                                    <button type="button" @click="row.color = '{{ $key }}'"
                                        :style="row.color === '{{ $key }}' ? 'border-color:{{ $hex }};box-shadow:0 0 0 2px #fff,0 0 0 4px {{ $hex }}59' : ''"
                                        class="inline-flex items-center gap-1.5 rounded-full border border-[#e2e8f0] hover:border-[#cbd5e1] pl-2 pr-2.5 py-1 text-xs font-bold text-[#475569] transition-all">
                                        <span class="w-2.5 h-2.5 rounded-full" style="background:{{ $hex }}"></span>
                                        {{ $label }}
                                    </button>
                                @endforeach
                            </div>
                        </div>

                        {{-- Remove --}}
                        <button type="button" @click="removeRow(i)"
                            :disabled="row.clients_count > 0"
                            :title="row.clients_count > 0 ? 'In use — reassign clients first' : 'Remove status'"
                            class="mt-2 text-[#94a3b8] hover:text-[#dc2626] shrink-0 disabled:opacity-30 disabled:hover:text-[#94a3b8] disabled:cursor-not-allowed">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                        </button>
                    </div>
                </template>

                <div x-show="rows.length === 0" class="px-5 py-8 text-center text-sm text-[#94a3b8] font-semibold">
                    No statuses yet — click “Add status” to create one.
                </div>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <button type="submit"
                class="inline-flex items-center gap-2 bg-[#E569B6] text-white text-sm font-bold rounded-[10px] px-6 py-2.5 hover:bg-[#C94A9A] transition-colors shadow-[0_2px_8px_rgba(229,105,182,0.2)]">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                Save statuses
            </button>
        </div>

        <div class="rounded-2xl border border-[#e2e8f0] bg-[#f8fafc] px-4 py-3 text-xs text-[#64748b] leading-relaxed font-semibold">
            <span class="font-black text-[#475569]">Note:</span> Built-in statuses (Pending, Active, On Hold, Recovery, Discharged, Deceased, Denied) carry extra automation — e.g. Discharged and Deceased stop billing and end caregiver assignments. Statuses you add here appear in the menu and are logged to the audit trail, but don't trigger that built-in automation.
        </div>
    </form>
</div>

@push('scripts')
<script>
function clientStatusesEditor(initial) {
    let counter = 0;
    const TONES = { gray: '#94a3b8', blue: '#E569B6', green: '#C94A9A', amber: '#d97706', red: '#dc2626' };
    const wrap = (s) => ({
        uid: ++counter,
        id: s.id || null,
        name: s.name || '',
        color: TONES[s.color] ? s.color : 'gray',
        clients_count: s.clients_count || 0,
    });
    return {
        rows: (initial || []).map(wrap),
        toneHex(c) { return TONES[c] || TONES.gray; },
        addRow() { this.rows.push(wrap({ color: 'gray' })); },
        removeRow(i) {
            if (this.rows[i] && this.rows[i].clients_count > 0) return;
            this.rows.splice(i, 1);
        },
        move(i, dir) {
            const j = i + dir;
            if (j < 0 || j >= this.rows.length) return;
            const tmp = this.rows[i]; this.rows[i] = this.rows[j]; this.rows[j] = tmp;
        },
    };
}
</script>
@endpush

<style>
    @import url('https://fonts.googleapis.com/css2?family=Sora:wght@300..800&family=Instrument+Sans:wght@400..700&display=swap');
</style>
@endsection
