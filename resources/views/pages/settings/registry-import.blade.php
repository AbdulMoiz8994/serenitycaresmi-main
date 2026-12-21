@extends('pages.settings.shell')

@section('settings_body')
<div class="max-w-3xl mx-auto pb-12 space-y-5 font-['Onest',sans-serif]">

    @include('pages.settings.partials.flash')

    <div>
        <h1 class="text-2xl font-black text-[#1e293b] tracking-tight">CSV Import / Export</h1>
        <p class="text-sm text-[#64748b] mt-1 font-semibold leading-relaxed">
            Upload a CSV to create or update registry records. Matching rows are upserted
            (clients by Medicaid ID / email, caregivers by CHAMPS ID / email, staff by email,
            assignments by client+caregiver, compliance by client+caregiver+period).
        </p>
    </div>

    <div class="flex flex-wrap gap-2">
        @foreach($types as $key => $label)
            <a href="{{ route('settings.registry-import', ['type' => $key]) }}"
               class="inline-flex items-center rounded-full px-3.5 py-1.5 text-xs font-bold transition-colors
                      {{ $type === $key ? 'bg-[#E569B6] text-white' : 'bg-[#FCE8F5] text-[#C94A9A] hover:bg-[#F9D0EB]' }}">
                {{ $label }}
            </a>
        @endforeach
    </div>

    <div class="rounded-2xl border-2 border-[#F5C6E4] bg-[#FDF5FA] px-5 py-4">
        <p class="text-xs font-black uppercase tracking-wide text-[#E569B6] mb-1.5">How it works</p>
        <ol class="text-sm font-semibold text-[#1e293b] leading-relaxed list-decimal list-inside space-y-1">
            <li>Download the template for <span class="font-black">{{ $types[$type] }}</span> — headers are tagged <span class="font-black">(required)</span> / <span class="font-black">(optional)</span>, plus a guide row and <span class="font-black">3 example rows</span>.</li>
            <li>Replace the examples with real records (keep the header names, tags included). You can delete the <span class="font-black"># GUIDE</span> row; it is skipped automatically.</li>
            <li>Upload the CSV below. Import order tip: Clients → Caregivers → Assignments → Compliance → Users.</li>
        </ol>
    </div>

    @if(!empty($fieldRequirements['required']) || !empty($fieldRequirements['optional']))
        <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm p-5 space-y-3">
            <div>
                <h2 class="text-base font-black text-[#0f172a]">Required vs optional — {{ $types[$type] }}</h2>
                <p class="text-xs text-[#94a3b8] mt-0.5 font-semibold">Same tags appear in the CSV header row so Excel makes it obvious.</p>
            </div>
            <div class="grid sm:grid-cols-2 gap-3">
                <div class="rounded-xl border border-[#fecaca] bg-[#fef2f2] px-3.5 py-3">
                    <p class="text-[11px] font-black uppercase tracking-wide text-[#b91c1c] mb-2">Required</p>
                    <ul class="text-sm font-semibold text-[#7f1d1d] space-y-1">
                        @foreach($fieldRequirements['required'] as $field)
                            <li><code class="text-[12px] font-bold">{{ $field }}</code></li>
                        @endforeach
                    </ul>
                </div>
                <div class="rounded-xl border border-[#bbf7d0] bg-[#ecfdf3] px-3.5 py-3">
                    <p class="text-[11px] font-black uppercase tracking-wide text-[#067647] mb-2">Optional</p>
                    <ul class="text-sm font-semibold text-[#14532d] space-y-1">
                        @foreach($fieldRequirements['optional'] as $field)
                            <li><code class="text-[12px] font-bold">{{ $field }}</code></li>
                        @endforeach
                    </ul>
                </div>
            </div>
            @if(!empty($fieldRequirements['note']))
                <p class="text-xs font-semibold text-[#64748b] leading-relaxed">{{ $fieldRequirements['note'] }}</p>
            @endif
        </div>
    @endif

    @if(!empty($selectionFields))
        <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm p-5 space-y-3">
            <div>
                <h2 class="text-base font-black text-[#0f172a]">Selection fields — {{ $types[$type] }}</h2>
                <p class="text-xs text-[#94a3b8] mt-0.5 font-semibold">Use only these values in the columns below (shown with different options across the 3 template examples).</p>
            </div>
            <dl class="grid sm:grid-cols-2 gap-3">
                @foreach($selectionFields as $field => $choices)
                    <div class="rounded-xl border border-[#eef2f9] bg-[#f8fafc] px-3.5 py-3">
                        <dt class="text-[11px] font-black uppercase tracking-wide text-[#E569B6]">{{ $field }}</dt>
                        <dd class="text-sm font-semibold text-[#334155] mt-1 leading-snug">{{ $choices }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    @endif

    <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm p-5 space-y-4">
        <div class="flex items-center justify-between gap-3 flex-wrap">
            <div>
                <h2 class="text-base font-black text-[#0f172a]">Import {{ $types[$type] }}</h2>
                <p class="text-xs text-[#94a3b8] mt-0.5 font-semibold">CSV only · max 10&nbsp;MB</p>
            </div>
            <a href="{{ route('settings.registry-import.template', ['type' => $type]) }}"
               class="inline-flex items-center gap-1.5 text-sm font-bold text-[#E569B6] hover:text-[#C94A9A]">
                <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                Download template
            </a>
        </div>

        <form method="POST" action="{{ route('settings.registry-import.store') }}" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <input type="hidden" name="type" value="{{ $type }}">
            <div>
                <label class="block text-xs font-black text-[#475569] mb-1.5">CSV file</label>
                <input type="file" name="file" accept=".csv,text/csv" required
                       class="block w-full text-sm font-semibold text-[#334155] file:mr-3 file:rounded-lg file:border-0 file:bg-[#FCE8F5] file:px-3 file:py-2 file:text-sm file:font-bold file:text-[#E569B6] hover:file:bg-[#F9D0EB]">
            </div>
            <button type="submit"
                    class="inline-flex items-center justify-center rounded-[9px] bg-[#E569B6] px-5 py-2.5 text-sm font-bold text-white hover:bg-[#C94A9A] transition-colors shadow-sm shadow-[#E569B6]/25">
                Import {{ $types[$type] }}
            </button>
        </form>
    </div>

    @if(!empty($result))
        <div class="rounded-2xl border border-[#e2e8f0] bg-white shadow-sm p-5 space-y-3">
            <h2 class="text-base font-black text-[#0f172a]">Last import</h2>
            <div class="grid grid-cols-3 gap-3 text-center">
                <div class="rounded-xl bg-[#ecfdf3] px-3 py-3">
                    <p class="text-2xl font-black text-[#067647]">{{ $result['created'] ?? 0 }}</p>
                    <p class="text-[11px] font-bold uppercase tracking-wide text-[#067647]/80">Created</p>
                </div>
                <div class="rounded-xl bg-[#eff6ff] px-3 py-3">
                    <p class="text-2xl font-black text-[#1d4ed8]">{{ $result['updated'] ?? 0 }}</p>
                    <p class="text-[11px] font-bold uppercase tracking-wide text-[#1d4ed8]/80">Updated</p>
                </div>
                <div class="rounded-xl bg-[#fffbeb] px-3 py-3">
                    <p class="text-2xl font-black text-[#92400e]">{{ $result['skipped'] ?? 0 }}</p>
                    <p class="text-[11px] font-bold uppercase tracking-wide text-[#92400e]/80">Skipped</p>
                </div>
            </div>
            @if(!empty($result['errors']))
                <div class="rounded-xl border border-[#fecaca] bg-[#fef2f2] px-4 py-3 max-h-48 overflow-y-auto">
                    <p class="text-xs font-black text-[#b91c1c] mb-1">Row issues</p>
                    <ul class="text-xs font-medium text-[#b91c1c] space-y-0.5 list-disc list-inside">
                        @foreach(array_slice($result['errors'], 0, 40) as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                        @if(count($result['errors']) > 40)
                            <li>…and {{ count($result['errors']) - 40 }} more</li>
                        @endif
                    </ul>
                </div>
            @endif
        </div>
    @endif

    <div class="rounded-2xl border border-[#e2e8f0] bg-[#f8fafc] px-5 py-4 space-y-2">
        <p class="text-xs font-black uppercase tracking-wide text-[#64748b]">Related exports</p>
        <div class="flex flex-wrap gap-3 text-sm font-bold">
            <a href="{{ route('clients.export') }}" class="text-[#E569B6] hover:text-[#C94A9A]">Clients CSV export</a>
            <span class="text-[#cbd5e1]">·</span>
            <a href="{{ route('caregivers.export') }}" class="text-[#E569B6] hover:text-[#C94A9A]">Caregivers CSV export</a>
        </div>
    </div>
</div>
@endsection
