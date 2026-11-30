@props([
    'variant' => 'gray',   // gray | blue | green | amber | red | indigo
    'size' => 'sm',        // xs | sm
])

@php
    $variants = [
        'gray'   => 'bg-[#f1f5f9] text-[#475569] border-[#e2e8f0]',
        'blue'   => 'bg-[#FCE8F5] text-[#E569B6] border-[#F5C6E4]',
        'pink'   => 'bg-[#FCE8F5] text-[#E569B6] border-[#F5C6E4]',
        'green'  => 'bg-[#ecfdf3] text-[#067647] border-[#d1fadf]',
        'amber'  => 'bg-[#fff8eb] text-[#b54708] border-[#fdecc8]',
        'red'    => 'bg-[#fef3f2] text-[#d92d20] border-[#fee4e2]',
        'indigo' => 'bg-[#FCE8F5] text-[#E569B6] border-[#F5C6E4]',
        'teal'   => 'bg-[#e0f7fa] text-[#00838F] border-[#b2ebf2]',
        'soft'   => 'bg-[#FDF5FA] text-[#C94A9A] border-[#F5C6E4]',
    ];
    $sizes = [
        'xs' => 'text-[10px] px-2 py-0.5',
        'sm' => 'text-[11px] px-2.5 py-0.5',
    ];
    $classes = ($variants[$variant] ?? $variants['gray']).' '.($sizes[$size] ?? $sizes['sm']);
@endphp

<span {{ $attributes->merge(['class' => "inline-flex items-center gap-1 font-semibold rounded-full border whitespace-nowrap $classes"]) }}>
    {{ $slot }}
</span>
