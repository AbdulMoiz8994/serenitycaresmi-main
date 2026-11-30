@extends('pages.settings.shell')

@section('settings_body')
<div class="max-w-3xl mx-auto pb-12 space-y-5 font-['Onest',sans-serif]">

    @include('pages.settings.partials.flash')

    <div>
        <h1 class="text-2xl font-black text-[#1e293b] tracking-tight">Onboarding / Screening Steps</h1>
        <p class="text-sm text-[#64748b] mt-1 font-semibold">Define the steps shown on a client's <span class="font-bold text-[#475569]">Intake &amp; Screening</span> tab. Set a <span class="font-bold text-[#475569]">Default</span> list for everyone, or a program-specific list for DHS or MICH — a client uses its program's list, falling back to Default.</p>
    </div>

    {{-- Program selector — each program can carry its own step list --}}
    <div class="flex items-center gap-2 flex-wrap">
        @foreach($programs as $key => $label)
            <a href="{{ route('settings.onboarding-steps', $key === 'default' ? [] : ['program' => $key]) }}"
               class="text-sm font-semibold rounded-full px-3.5 py-1.5 border transition {{ ($program ?? 'default') === $key ? 'bg-[#E569B6] text-white border-[#E569B6]' : 'bg-white text-[#475569] border-[#e2e8f0] hover:border-[#94a3b8]' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>

    <form method="POST" action="{{ route('settings.onboarding-steps.update') }}"
          x-data="onboardingStepsEditor(@js(array_values($steps)))"
          class="space-y-4">
        @csrf
        <input type="hidden" name="program" value="{{ $program === 'default' ? '' : $program }}">

        {{-- Rule box — states the active program → steps rule in plain language so
             it's clear this list is what a client of this program will see. --}}
        <div class="rounded-2xl border-2 border-[#F5C6E4] bg-[#FDF5FA] px-5 py-4">
            <div class="flex items-center gap-2 mb-1.5">
                <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-[#E569B6] text-white shrink-0">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                </span>
                <span class="text-xs font-black uppercase tracking-wide text-[#E569B6]">Rule</span>
            </div>
            @if(($program ?? 'default') === 'default')
                <p class="text-sm font-semibold text-[#1e293b] leading-relaxed">
                    <span class="font-black">Every client</span> uses the steps below on their Intake &amp; Screening tab —
                    <span class="font-bold">unless</span> their program (DHS or MICH) has its own list configured. Pick a program tab above to give that program a different set of steps.
                </p>
            @else
                <p class="text-sm font-semibold text-[#1e293b] leading-relaxed">
                    When a client's program is <span class="font-black text-[#C94A9A]">{{ $programs[$program] ?? $program }}</span>,
                    their Intake &amp; Screening tab shows <span class="font-bold">these steps</span>. Any client whose program changes to
                    <span class="font-bold">{{ $program }}</span> switches to this list automatically; programs without their own list fall back to <span class="font-bold">Default</span>.
                </p>
            @endif
        </div>

        <p class="text-xs font-semibold text-[#64748b]">Editing rule for: <span class="text-[#E569B6] font-black">{{ $programs[$program] ?? $programs['default'] }}</span></p>

        <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-[#eef2f9] flex items-center justify-between">
                <div>
                    <h2 class="text-base font-black text-[#0f172a]">Workflow steps</h2>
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
                    <div class="flex items-start gap-3 px-5 py-4">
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
                        <div class="flex-1 min-w-0 space-y-2">
                            <input type="text" :name="'steps['+i+'][label]'" x-model="row.label" maxlength="150"
                                placeholder="Step name — e.g. Prior Authorization received"
                                class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-semibold text-[#0f172a] outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                            <input type="text" :name="'steps['+i+'][sub]'" x-model="row.sub" maxlength="250"
                                placeholder="Short description (optional) — shown under the step"
                                class="w-full px-3.5 py-2 rounded-[9px] border border-[#e2e8f0] text-xs text-[#475569] outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                        </div>
                        <button type="button" @click="removeRow(i)"
                            class="mt-2 text-[#94a3b8] hover:text-[#dc2626] shrink-0" title="Remove step">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                        </button>
                    </div>
                </template>

                <div x-show="rows.length === 0" class="px-5 py-8 text-center text-sm text-[#94a3b8] font-semibold">
                    No steps yet — click “Add step” to build your workflow.
                </div>
            </div>
        </div>

        <div class="flex items-center justify-between gap-3">
            <button type="button" @click="resetDefaults()"
                class="text-sm font-bold text-[#64748b] hover:text-[#475569]">Reset to defaults</button>
            <button type="submit"
                class="inline-flex items-center gap-2 bg-[#E569B6] text-white text-sm font-bold rounded-[10px] px-6 py-2.5 hover:bg-[#C94A9A] transition-colors shadow-[0_2px_8px_rgba(229,105,182,0.2)]">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                Save steps
            </button>
        </div>

        <div class="rounded-2xl border border-[#e2e8f0] bg-[#f8fafc] px-4 py-3 text-xs text-[#64748b] leading-relaxed font-semibold">
            <span class="font-black text-[#475569]">Note:</span> These steps drive the checklist shown on each client's Intake &amp; Screening tab. Per-client progress (Pending / Active / Done) is tracked on the client. Adding or reordering steps applies to all clients going forward.
        </div>
    </form>
</div>

@push('scripts')
<script>
function onboardingStepsEditor(initial) {
    let counter = 0;
    const wrap = (s) => ({ uid: ++counter, label: s.label || '', sub: s.sub || '' });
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
            this.rows = @js(array_values(\App\Support\OnboardingSteps::defaults($program === 'default' ? null : $program))).map(wrap);
        },
    };
}
</script>
@endpush

<style>
    @import url('https://fonts.googleapis.com/css2?family=Sora:wght@300..800&family=Instrument+Sans:wght@400..700&display=swap');
</style>
@endsection
