@extends('pages.settings.shell')

@section('settings_body')
<div class="max-w-3xl mx-auto pb-12 space-y-5 font-['Onest',sans-serif]">

    @include('pages.settings.partials.flash')

    <div>
        <h1 class="text-2xl font-black text-[#1e293b] tracking-tight">Billing Rates</h1>
        <p class="text-sm text-[#64748b] mt-1 font-semibold">The rates the billing engine uses. <span class="font-bold text-[#475569]">DHS Home Help</span> bills hourly; <span class="font-bold text-[#475569]">MICH / ICO</span> bills per 15-minute unit (T1019) at a rate that varies by insurance company (MCO).</p>
    </div>

    <form method="POST" action="{{ route('settings.billing-rates.update') }}"
          x-data="billingRatesEditor(@js(array_values($michRates)))"
          class="space-y-5">
        @csrf

                    {{-- MICH default hourly (moved here from the old Programs & Rates tab, Sep 30 2026) --}}
            <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm p-5">
                <div class="flex items-center justify-between gap-4 flex-wrap">
                    <div>
                        <h2 class="text-base font-black text-[#0f172a]">MICH / MCO — default hourly rate</h2>
                        <p class="text-xs text-[#94a3b8] mt-0.5 font-semibold">Used when a MICH client or payer has no rate of its own (T1019). Changing a rate only affects bills not yet generated.</p>
                    </div>
                    <div class="flex items-center gap-1.5 shrink-0">
                        <span class="text-lg font-black text-[#475569]">$</span>
                        <input type="number" name="mich_hourly" min="1" max="500" step="0.01" data-label="MICH default hourly rate" value="{{ number_format($michHourly, 2, '.', '') }}"
                               class="w-28 px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-black text-[#0f172a] text-right outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                        <span class="text-sm font-bold text-[#475569]">/ hour</span>
                    </div>
                </div>
            </div>

            {{-- DHS hourly --}}
        <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm p-5">
            <div class="flex items-center justify-between gap-4">
                <div>
                    <h2 class="text-base font-black text-[#0f172a]">DHS Home Help — hourly rate</h2>
                    <p class="text-xs text-[#94a3b8] mt-0.5 font-semibold">Billed amount = verified hours × this rate. Applies to every DHS client.</p>
                </div>
                <div class="flex items-center gap-1.5 shrink-0">
                    <span class="text-lg font-black text-[#475569]">$</span>
                    <input type="number" name="dhs_hourly" data-label="DHS Home Help hourly rate" min="0" step="0.01" value="{{ number_format($dhsHourly, 2, '.', '') }}"
                        class="w-28 px-3 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-black text-[#0f172a] text-right outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                    <span class="text-sm font-bold text-[#475569]">/ hour</span>
                </div>
            </div>
        </div>

        {{-- MICH per-MCO unit rates --}}
        <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm overflow-hidden">
            <div class="px-5 py-4 border-b border-[#eef2f9] flex items-center justify-between">
                <div>
                    <h2 class="text-base font-black text-[#0f172a]">MICH / ICO — per-unit rate by MCO</h2>
                    <p class="text-xs text-[#94a3b8] mt-0.5 font-semibold">Per 15-minute unit (4 units = 1 hour). <span x-text="rows.length"></span> MCO<span x-show="rows.length !== 1">s</span> · a client with no rate on file is held with a “missing rate” flag.</p>
                </div>
                <button type="button" @click="addRow()"
                    class="inline-flex items-center gap-1.5 bg-[#FCE8F5] text-[#E569B6] text-sm font-bold rounded-[9px] px-3.5 py-2 hover:bg-[#F9D0EB] transition-colors shrink-0">
                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    Add MCO
                </button>
            </div>

            <div class="px-5 py-2 grid gap-3 text-[10px] font-black uppercase tracking-wide text-[#94a3b8] border-b border-[#f1f5f9]" style="grid-template-columns:1fr 7rem 5rem 5.5rem 1.5rem;">
                <span>Insurance company (MCO)</span>
                <span class="text-right">Rate / unit</span>
                <span>Payer ID</span>
                <span>Modifier</span>
                <span></span>
            </div>

            <div class="divide-y divide-[#f1f5f9]">
                <template x-for="(row, i) in rows" :key="row.uid">
                    <div class="grid items-center gap-3 px-5 py-3" style="grid-template-columns:1fr 7rem 5rem 5.5rem 1.5rem;">
                        <div class="min-w-0">
                            <input type="text" :name="'mich_rates['+i+'][mco]'" x-model="row.mco" maxlength="100"
                                placeholder="e.g. Molina Healthcare"
                                class="w-full min-w-0 px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-semibold text-[#0f172a] outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                            <input type="hidden" :name="'mich_rates['+i+'][channel]'" :value="row.channel">
                            <span x-show="row.channel === 'manual_portal'" class="inline-block mt-1 text-[10px] font-bold text-[#b45309] bg-[#fff7ed] px-2 py-0.5 rounded">Manual · DAAA portal (not auto-submittable)</span>
                        </div>
                        <div class="flex items-center gap-1 justify-end">
                            <span class="text-sm font-bold text-[#94a3b8]">$</span>
                            <input type="number" :name="'mich_rates['+i+'][rate]'" x-model="row.rate" min="0" step="0.0001"
                                placeholder="0.00"
                                class="w-20 px-2 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-bold text-[#0f172a] text-right outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                        </div>
                        <input type="text" :name="'mich_rates['+i+'][payer_id]'" x-model="row.payer_id" maxlength="30"
                            placeholder="e.g. 38334"
                            class="min-w-0 px-2.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-semibold text-[#0f172a] outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                        <input type="text" :name="'mich_rates['+i+'][modifier]'" x-model="row.modifier" maxlength="10"
                            placeholder="e.g. U1"
                            class="min-w-0 px-2.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-semibold text-[#0f172a] uppercase outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                        <button type="button" @click="removeRow(i)"
                            class="text-[#94a3b8] hover:text-[#dc2626] shrink-0 flex justify-center" title="Remove MCO">
                            <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>
                        </button>
                    </div>
                </template>
                <div x-show="rows.length === 0" class="px-5 py-8 text-center text-sm text-[#94a3b8] font-semibold">
                    No MCOs yet — click “Add MCO” to add one.
                </div>
            </div>
        </div>

        <div class="flex items-center justify-between gap-3">
            <button type="button" @click="resetDefaults()"
                class="text-sm font-bold text-[#64748b] hover:text-[#475569]">Reset MCO list to defaults</button>
            <button type="submit"
                class="inline-flex items-center gap-2 bg-[#E569B6] text-white text-sm font-bold rounded-[10px] px-6 py-2.5 hover:bg-[#C94A9A] transition-colors shadow-[0_2px_8px_rgba(229,105,182,0.2)]">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                Save rates
            </button>
        </div>

        <div class="rounded-2xl border border-[#e2e8f0] bg-[#f8fafc] px-4 py-3 text-xs text-[#64748b] leading-relaxed font-semibold">
            <span class="font-black text-[#475569]">How it's used:</span> MICH billed amount = (verified hours × 4) units × the MCO's per-unit rate. DHS billed amount = verified hours × the hourly rate. Every billing rate is set here, in one place. <span class="font-bold text-[#475569]">Payer ID</span> is the MCO's electronic routing number for 837P claims (look it up on your clearinghouse's payer list) and <span class="font-bold text-[#475569]">Modifier</span> is the plan's T1019 modifier — both confirmed from each plan's enrollment packet; leave blank until you have them.
        </div>
    </form>
</div>

@push('scripts')
<script>
function billingRatesEditor(initial) {
    let counter = 0;
    const wrap = (r) => ({ uid: ++counter, mco: r.mco || '', rate: (r.rate ?? '') === 0 ? '' : (r.rate ?? ''), payer_id: r.payer_id || '', modifier: r.modifier || '', channel: r.channel || 'clearinghouse' });
    return {
        rows: (initial || []).map(wrap),
        addRow() { this.rows.push(wrap({})); },
        removeRow(i) { this.rows.splice(i, 1); },
        resetDefaults() {
            this.rows = @js(array_values(\App\Support\BillingRates::defaultMcoRates())).map(wrap);
        },
    };
}
</script>
@endpush

<style>
    @import url('https://fonts.googleapis.com/css2?family=Sora:wght@300..800&family=Instrument+Sans:wght@400..700&display=swap');
</style>
@if(! empty($programRules))
<div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm p-5 mt-5">
    <h2 class="text-base font-black text-[#0f172a]">How each program bills</h2>
    <p class="text-xs text-[#94a3b8] mt-0.5 mb-3 font-semibold">For reference. These are program rules, not settings.</p>
    <div class="st-tw"><table class="st-table">
        <thead><tr><th>Program</th><th>Compliance basis</th><th>Authorization</th><th>Expiry</th><th>Payment</th></tr></thead>
        <tbody>
        @foreach($programRules as $rule)
            <tr><td><b>{{ $rule['program'] }}</b></td><td>{{ $rule['compliance_basis'] }}</td><td>{{ $rule['auth_type'] }}</td><td>{{ $rule['auth_expiry'] }}</td><td>{{ $rule['payment'] }}</td></tr>
        @endforeach
        </tbody>
    </table></div>
</div>
@endif
@endsection
