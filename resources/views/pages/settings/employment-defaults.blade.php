@extends('pages.settings.shell')

@section('settings_body')
<div class="max-w-3xl mx-auto pb-12 space-y-5 font-['Onest',sans-serif]">

    @include('pages.settings.partials.flash')

    <div>
        <h1 class="text-2xl font-black text-[#1e293b] tracking-tight">Payroll rules</h1>
        <p class="text-sm text-[#64748b] mt-1 font-semibold">The employment values a brand-new caregiver profile starts with. These pre-fill the Add Caregiver flow and the Personal &amp; Employment tab — you can always change them on any individual caregiver.</p>
    </div>

    <form method="POST" action="{{ route('settings.employment-defaults.update') }}" class="space-y-4">
        @csrf

        <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm p-5 space-y-4">
            <div>
                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Employment (pay schedule)</label>
                <select name="pay_schedule" required class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                    @foreach(['Weekly','Bi-weekly','Semi-monthly','Monthly'] as $opt)
                        <option value="{{ $opt }}" @selected(old('pay_schedule', $defaults['pay_schedule']) === $opt)>{{ $opt }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Pay type</label>
                <select name="pay_type" required class="w-full px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                    @foreach(['W-2 · hourly','1099 · contractor'] as $opt)
                        <option value="{{ $opt }}" @selected(old('pay_type', $defaults['pay_type']) === $opt)>{{ $opt }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Hourly pay rate (USD)</label>
                <div class="relative">
                    <span class="absolute left-3.5 top-1/2 -translate-y-1/2 text-sm text-[#94a3b8]">$</span>
                    <input type="number" step="0.01" min="0" name="hourly_wage" value="{{ old('hourly_wage', $defaults['hourly_wage']) }}" required
                        class="w-full pl-7 pr-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6] focus:ring-2 focus:ring-[#E569B6]/10">
                </div>
            </div>
        </div>

        <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm p-5 space-y-4">
            <div>
                <h2 class="text-base font-black text-[#0f172a]">Pay cadence</h2>
                <p class="text-xs text-[#94a3b8] mt-0.5 font-semibold">How the payroll desk builds and pays. These are fixed rules, not settings.</p>
            </div>
            <ul class="text-sm text-[#334155] space-y-1.5 list-disc pl-5">
                <li>Pay period is the <b>calendar month</b>.</li>
                <li>A batch is built <b>every Wednesday</b>. The month's main run is the Wednesday before the <b>2nd Friday</b> of the next month, paid that Friday (e.g. September is built Wed Oct 7 and paid Fri Oct 9).</li>
                <li>A caregiver is only batched once that month's compliance call is <b>verified</b>, with no hold and a PA covering the hours.</li>
                <li>Late calls, reopened months and top-ups go into the <b>next Wednesday</b> batch, which can mix months.</li>
                <li>A second payment for the same caregiver and month is <b>flagged, never blocked</b>. Every deduction waits for your OK.</li>
            </ul>
            <div class="pt-2 border-t border-[#f1f5f9]">
                <label class="block text-xs font-bold text-[#94a3b8] uppercase tracking-wide mb-1.5">Serenity Cares start month (data migration)</label>
                <input type="month" name="valora_start_month" value="{{ old('valora_start_month', $cadence['programs.valora_start_month'] ?? '') }}" data-label="Serenity Cares start month"
                    class="w-56 px-3.5 py-2.5 rounded-[9px] border border-[#e2e8f0] text-sm font-medium text-[#0f172a] bg-white outline-none focus:border-[#E569B6]">
                <p class="text-xs text-[#64748b] mt-1.5 leading-relaxed">The first month Serenity Cares pays and bills on its own. For earlier months (already paid and billed in Smartsheet / Payroll Relief), Serenity Cares never creates pay lines or "not billed" items by itself. You can still add a past payment, import past payroll, or prepare a claim by hand for any month. Leave empty to treat every month as live.</p>
            </div>
        </div>
            <div class="flex justify-end">
                <button type="submit" class="px-5 py-2.5 rounded-[9px] bg-[#E569B6] text-white text-sm font-bold shadow-sm hover:bg-[#C94A9A] transition">Save payroll rules</button>
        </div>
    </form>
</div>
@endsection