@extends('layouts.app')

@section('title', 'Blank Forms')

@section('content')
@php
    $flGroups = [
        ['key' => 'client', 'title' => 'Client packet', 'sub' => 'DHS intake forms, in packet order', 'forms' => $clientForms],
        ['key' => 'caregiver', 'title' => 'Caregiver packet', 'sub' => 'Hiring & onboarding forms, in packet order', 'forms' => $caregiverForms],
    ];
    $flBlank = route('forms-library.blank', ['code' => '__CODE__']);
@endphp

<div class="w-full px-2 pb-20" x-data="blankForms(@js($flBlank))">
    <div class="flex flex-wrap items-end justify-between gap-4 pt-3 pb-5">
        <div>
            <h1 class="text-[26px] font-black text-[#0f172a] tracking-tight">Blank forms</h1>
            <p class="text-[13px] text-[#64748b] mt-1">Every form in the packets, empty. Print one, print a whole packet, or download a copy. To get a form pre-filled for someone, open their chart → Documents.</p>
        </div>
    </div>

    <p class="vbf-err" x-show="err" x-cloak x-text="err"></p>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-5 items-start">
        @foreach($flGroups as $g)
        <div class="vbf-card">
            <div class="vbf-h">
                <span class="vbf-ic" aria-hidden="true">
                    @if($g['key'] === 'client')
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
                    @else
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="2" width="12" height="20" rx="2"/><circle cx="12" cy="10" r="2.5"/><path d="M8.5 17.5a3.5 3.5 0 0 1 7 0"/></svg>
                    @endif
                </span>
                <div class="vbf-ht">
                    <h3>{{ $g['title'] }}</h3>
                    <p>{{ $g['sub'] }} · {{ count($g['forms']) }} forms</p>
                </div>
                <button type="button" class="vbf-btn vbf-pri" @click="printAll(@js(collect($g['forms'])->where('available', true)->pluck('code')->values()), @js($g['key']))" :disabled="busy === @js($g['key'])">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
                    <span x-text="busy === @js($g['key']) ? 'Preparing…' : 'Print whole packet'"></span>
                </button>
            </div>
            <div>
                @foreach($g['forms'] as $i => $f)
                <div class="vbf-row">
                    <span class="vbf-n">{{ $i + 1 }}</span>
                    <div class="vbf-l">
                        <b>{{ $f['title'] }}</b>
                        <small>{{ $f['pages'] }} {{ $f['pages'] == 1 ? 'page' : 'pages' }} · signed by {{ strtolower($f['signers']) }}@if(! empty($f['live_in_only'])) · live-in caregivers only @endif</small>
                    </div>
                    @if($f['available'])
                    <div class="vbf-acts">
                        <a class="vbf-btn vbf-xs" href="{{ route('forms-library.blank', ['code' => $f['code']]) }}" target="_blank" rel="noopener" title="Open to view or print">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 9V2h12v7"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>Open / print</a>
                        <a class="vbf-btn vbf-xs" href="{{ route('forms-library.blank', ['code' => $f['code'], 'download' => 1]) }}" title="Download the fillable PDF">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v12M7 11l5 5 5-5M5 20h14"/></svg>Download</a>
                    </div>
                    @else
                    <span class="vbf-miss">Not uploaded yet</span>
                    @endif
                </div>
                @endforeach
            </div>
        </div>
        @endforeach
    </div>

    <p class="text-[12px] text-[#94a3b8] mt-5">These are the fillable versions — they can be typed into on a computer or printed and filled by hand. Department-use boxes are left for the state.</p>
</div>

<style>
    .vbf-card{background:#fff;border:1px solid #e2e8f0;border-radius:16px;overflow:hidden}
    .vbf-h{display:flex;align-items:center;gap:12px;padding:16px 20px;border-bottom:1px solid #eef2f6;flex-wrap:wrap}
    .vbf-ic{width:36px;height:36px;border-radius:10px;background:#DFEEE9;color:#E569B6;display:flex;align-items:center;justify-content:center;flex:none}
    .vbf-ic svg{width:18px;height:18px}
    .vbf-ht{flex:1;min-width:200px}
    .vbf-ht h3{font-size:16px;font-weight:700;color:#0f172a;line-height:1.2}
    .vbf-ht p{font-size:13px;color:#64748b;margin-top:2px}
    .vbf-btn{display:inline-flex;align-items:center;gap:6px;font-size:13px;font-weight:600;color:#334155;background:#fff;border:1px solid #d5dee8;border-radius:9px;padding:7px 12px;transition:background .15s,border-color .15s;white-space:nowrap}
    .vbf-btn:hover:not(:disabled){border-color:#E569B6;color:#E569B6}
    .vbf-btn:disabled{opacity:.55;cursor:not-allowed}
    .vbf-btn svg{width:14px;height:14px}
    .vbf-pri{background:#E569B6;border-color:#E569B6;color:#fff}
    .vbf-pri:hover:not(:disabled){background:#C94A9A;color:#fff}
    .vbf-xs{padding:5px 10px;font-size:12px}
    .vbf-row{display:grid;grid-template-columns:auto minmax(0,1fr) auto;align-items:center;gap:14px;padding:11px 20px;border-bottom:1px solid #f1f5f9}
    .vbf-row:last-child{border-bottom:0}
    .vbf-n{width:22px;height:22px;border-radius:50%;background:#f1f5f9;color:#64748b;font-size:11px;font-weight:700;display:flex;align-items:center;justify-content:center}
    .vbf-l b{display:block;font-size:14px;color:#0f172a;font-weight:600}
    .vbf-l small{display:block;font-size:12px;color:#94a3b8;margin-top:1px}
    .vbf-acts{display:flex;gap:6px;flex-wrap:wrap;justify-content:flex-end}
    .vbf-miss{font-size:12px;color:#94a3b8}
    .vbf-err{margin:0 0 12px;font-size:13px;font-weight:600;color:#b42318}
    @media (max-width:640px){.vbf-row{grid-template-columns:auto minmax(0,1fr)}.vbf-acts{grid-column:1 / -1;justify-content:flex-start}}
</style>
@endsection

@push('scripts')
<script src="{{ asset('vendor/pdf-lib/pdf-lib.min.js') }}?v=1.17.1"></script>
<script src="{{ asset('js/serenitycaresmi-forms.js') }}?v=4"></script>
<script>
function blankForms(blankUrl) {
    return {
        busy: '', err: '',
        async printAll(codes, key) {
            this.err = '';
            if (!codes.length) { this.err = 'No forms uploaded for this packet yet.'; return; }
            const w = window.open('', '_blank');
            this.busy = key;
            try {
                const parts = [];
                // Download all blanks at once, then flatten each (keeps the merged packet light).
                const blobs = await Promise.all(codes.map(async (c) => {
                    const r = await fetch(blankUrl.replace('__CODE__', encodeURIComponent(c)));
                    if (!r.ok) throw new Error('Could not load ' + c + '.');
                    return new Uint8Array(await r.arrayBuffer());
                }));
                for (const b of blobs) parts.push((await VeloraForms.fillPdf(b, {}, { flatten: true })).bytes);
                const bytes = await VeloraForms.mergePdfs(parts);
                const url = URL.createObjectURL(new Blob([bytes], { type: 'application/pdf' }));
                if (w && !w.closed) w.location.href = url; else window.open(url, '_blank');
            } catch (e) {
                this.err = e.message || 'Something went wrong.';
                if (w && !w.closed) w.close();
            } finally { this.busy = ''; }
        },
    };
}
</script>
@endpush
