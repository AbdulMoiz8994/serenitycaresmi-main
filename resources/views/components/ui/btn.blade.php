@props([
    'variant' => 'outline',   // primary | outline | ghost | danger | success
    'size' => 'md',           // sm | md
    'href' => null,
    'type' => 'button',
    'icon' => null,
])

@php
    $base = 'inline-flex items-center justify-center gap-1.5 font-semibold rounded-full transition-all duration-150 whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed';

    $sizes = [
        'sm' => 'text-xs px-3 py-1.5',
        'md' => 'text-sm px-4 py-2',
    ];

    // Figma primary pink using website pink #E569B6
    $variants = [
        'primary' => 'bg-[#E569B6] text-white border border-[#E569B6] hover:bg-[#C94A9A] shadow-[0_2px_8px_rgba(229,105,182,0.28)]',
        'outline' => 'bg-white text-[#475569] border border-[#e2e8f0] hover:border-[#E569B6]/40 hover:text-[#E569B6]',
        'ghost'   => 'bg-transparent text-[#475569] border border-transparent hover:bg-[#FCE8F5] hover:text-[#E569B6]',
        'danger'  => 'bg-white text-[#dc2626] border border-[#fbd5d5] hover:bg-[#fef2f2]',
        'success' => 'bg-[#E569B6] text-white border border-[#E569B6] hover:bg-[#C94A9A] shadow-[0_2px_8px_rgba(22,163,74,0.25)]',
        'teal'    => 'bg-white text-[#0F766E] border border-[#6ECED9]/60 hover:bg-[#e0f7fa] hover:border-[#6ECED9]',
    ];

    $classes = $base.' '.($sizes[$size] ?? $sizes['md']).' '.($variants[$variant] ?? $variants['outline']);
@endphp

@if($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if($icon)<span class="shrink-0">{!! $icon !!}</span>@endif{{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if($icon)<span class="shrink-0">{!! $icon !!}</span>@endif{{ $slot }}
    </button>
@endif
