@props([
    'page' => '1 / 1',
    'zoom' => '100%',
    'downloadUrl' => null,
    'printUrl' => null,
    'src' => null,
])

<div {{ $attributes->merge(['class' => 'bg-white rounded-2xl border border-[#e5e7eb] shadow-sm overflow-hidden']) }}>
    <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-b border-[#e5e7eb] bg-[#f8fafc]">
        <div class="flex items-center gap-3 text-[12px] font-semibold text-[#475569]">
            <button type="button" class="w-7 h-7 rounded-lg border border-[#e2e8f0] bg-white text-[#94a3b8]" disabled>&lt;</button>
            <span>{{ $page }}</span>
            <button type="button" class="w-7 h-7 rounded-lg border border-[#e2e8f0] bg-white text-[#94a3b8]" disabled>&gt;</button>
            <span class="text-[#cbd5e1]">|</span>
            <span>{{ $zoom }}</span>
        </div>
        <div class="flex items-center gap-2 text-[#64748b]">
            @if($downloadUrl)
                <a href="{{ $downloadUrl }}" class="w-8 h-8 inline-flex items-center justify-center rounded-lg hover:bg-[#FCE8F5] hover:text-[#E569B6]" title="Download">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                </a>
            @endif
            @if($printUrl)
                <a href="{{ $printUrl }}" target="_blank" class="w-8 h-8 inline-flex items-center justify-center rounded-lg hover:bg-[#FCE8F5] hover:text-[#E569B6]" title="Print">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                </a>
            @endif
        </div>
    </div>
    <div class="p-4 flex gap-3">
        <div class="flex-1 min-h-[420px] rounded-xl bg-[#eef1f6] border border-[#e5e7eb] overflow-hidden">
            @if($src)
                <iframe src="{{ $src }}" class="w-full h-[520px] bg-white" title="PDF view"></iframe>
            @else
                {{ $slot }}
            @endif
        </div>
        <div class="hidden lg:flex flex-col gap-2 w-[72px] shrink-0">
            <div class="h-[92px] rounded-lg bg-[#dbe2ea] border border-[#cbd5e1]"></div>
            <div class="h-[92px] rounded-lg bg-[#e8edf3] border border-[#dbe2ea]"></div>
        </div>
    </div>
</div>
