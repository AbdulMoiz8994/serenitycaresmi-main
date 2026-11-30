@props([
    'title' => 'Document',
    'meta' => '',
    'downloadUrl' => null,
    'openUrl' => null,
    'tone' => 'blue',
])

@php
    $iconBg = $tone === 'green' ? 'bg-[#ecfdf3] text-[#067647]' : 'bg-[#e0f7fa] text-[#0e7490]';
@endphp

<div {{ $attributes->merge(['class' => 'flex items-center gap-3 rounded-xl border border-[#e5e7eb] bg-white px-4 py-3']) }}>
    <span class="w-10 h-10 rounded-lg {{ $iconBg }} flex items-center justify-center shrink-0">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
    </span>
    <div class="min-w-0 flex-1">
        <p class="text-[13px] font-semibold text-[#0F172A] truncate">{{ $title }}</p>
        <p class="text-[11px] text-[#94a3b8]">{{ $meta }}</p>
    </div>
    <div class="flex items-center gap-1 shrink-0">
        @if($downloadUrl)
            <a href="{{ $downloadUrl }}" class="w-8 h-8 inline-flex items-center justify-center rounded-lg text-[#64748b] hover:bg-[#FCE8F5] hover:text-[#E569B6]" title="Download">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
            </a>
        @endif
        @if($openUrl)
            <a href="{{ $openUrl }}" class="w-8 h-8 inline-flex items-center justify-center rounded-lg text-[#64748b] hover:bg-[#FCE8F5] hover:text-[#E569B6]" title="Open">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
            </a>
        @endif
    </div>
</div>
