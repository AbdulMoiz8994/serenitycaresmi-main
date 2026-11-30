@props([
    'label' => '',
    'value' => '',
    'sub' => null,
    'trend' => null,
    'trendUp' => true,
    'icon' => null,
    'accent' => 'pink', // pink | teal | soft | navy
    'href' => null,
])

@php
    // Figma accent set: website pink + teal secondary (no Material purple leftovers)
    $accents = [
        'pink'   => ['icon' => 'bg-[#FCE8F5] text-[#E569B6]', 'spark' => '#E569B6'],
        'teal'   => ['icon' => 'bg-[#e0f7fa] text-[#6ECED9]', 'spark' => '#6ECED9'],
        'soft'   => ['icon' => 'bg-[#FDF5FA] text-[#C94A9A]', 'spark' => '#F5C6E4'],
        'navy'   => ['icon' => 'bg-[#F8F9FB] text-[#0F172A]', 'spark' => '#426F9B'],
        // Aliases kept for older call sites
        'purple' => ['icon' => 'bg-[#FDF5FA] text-[#C94A9A]', 'spark' => '#F5C6E4'],
        'blue'   => ['icon' => 'bg-[#e0f7fa] text-[#6ECED9]', 'spark' => '#6ECED9'],
    ];
    $a = $accents[$accent] ?? $accents['pink'];
    $tag = $href ? 'a' : 'div';
@endphp

{{-- KPI / metric tile used across dashboards and list headers. --}}
<{{ $tag }} @if($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'block rounded-2xl border border-gray-100 bg-white px-4 py-3.5 shadow-[0_1px_3px_rgba(15,23,42,0.04)]'.($href ? ' hover:border-[#E569B6]/40 transition-colors' : '')]) }}>
    <div class="flex items-center gap-2 mb-2.5">
        <span class="w-7 h-7 rounded-[8px] {{ $a['icon'] }} flex items-center justify-center">
            @if($icon)
                {!! $icon !!}
            @else
                <svg class="w-[15px] h-[15px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="4" rx="1.5"/><rect x="14" y="11" width="7" height="10" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/></svg>
            @endif
        </span>
        <span class="text-xs font-medium text-slate-500 leading-tight">{{ $label }}</span>
    </div>
    <div class="flex items-end justify-between gap-2">
        <div class="text-2xl font-extrabold text-[#0F172A] leading-none tracking-tight">{{ $value }}</div>
        @if($trend)
            <span class="text-[11px] font-bold leading-none mb-0.5 {{ $trendUp ? 'text-[#12B76A]' : 'text-[#F04438]' }}">{{ $trend }}</span>
        @endif
    </div>
    @if($sub)
        <div class="text-xs font-medium text-slate-400 mt-2">{!! $sub !!}</div>
    @endif
    <svg class="mt-3 w-full h-6" viewBox="0 0 120 24" preserveAspectRatio="none" aria-hidden="true">
        <path d="M0 18 C20 16, 30 8, 45 12 S70 22, 85 10 S105 4, 120 8" fill="none" stroke="{{ $a['spark'] }}" stroke-width="2" stroke-linecap="round" opacity="0.85"/>
    </svg>
</{{ $tag }}>
