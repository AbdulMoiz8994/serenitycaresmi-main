@props([
    'title' => null,
    'subtitle' => null,
    'link' => null,
    'linkLabel' => null,
    'bodyClass' => '',
])

{{-- White surface card on the Figma canvas with optional header. --}}
<div {{ $attributes->merge(['class' => 'rounded-2xl border border-gray-100 bg-white shadow-[0_1px_3px_rgba(15,23,42,0.04)] '.($bodyClass !== '' ? '' : 'p-5')]) }}>
    @if($title || $linkLabel)
        <div class="flex items-center justify-between {{ $bodyClass !== '' ? 'px-5 pt-5 pb-3' : 'mb-4' }}">
            <div>
                @if($title)<h3 class="text-base font-bold text-slate-900 leading-tight">{{ $title }}</h3>@endif
                @if($subtitle)<p class="text-sm font-medium text-slate-400 mt-0.5">{{ $subtitle }}</p>@endif
            </div>
            @if($linkLabel)
                <a href="{{ $link ?? '#' }}" class="text-sm font-semibold text-[#E569B6] hover:text-[#C94A9A] transition-colors whitespace-nowrap inline-flex items-center gap-0.5">
                    {{ $linkLabel }} <span class="text-sm">&rsaquo;</span>
                </a>
            @endif
        </div>
    @endif
    <div class="{{ $bodyClass !== '' ? $bodyClass : '' }}">
        {{ $slot }}
    </div>
</div>
