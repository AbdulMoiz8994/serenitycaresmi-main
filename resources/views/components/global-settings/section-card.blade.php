@props([
    'title' => null,
    'subtitle' => null,
    'class' => '',
    'errorPrefixes' => [],
    'errorKeys' => [],
])

<div {{ $attributes->merge(['class' => trim(($settingsCard ?? 'rounded-2xl border border-[#e5e7eb] bg-white shadow-sm').' p-5 sm:p-6 '.$class)]) }}>
    @if($title)
        <h3 class="{{ $settingsSectionTitle ?? 'text-lg font-black text-[#0F172A] tracking-tight' }}">{{ $title }}</h3>
        @if($subtitle)
            <p class="{{ $settingsSectionDesc ?? 'text-sm text-[#64748b] mt-1.5 font-semibold' }} mb-5">{{ $subtitle }}</p>
        @else
            <div class="mb-5"></div>
        @endif
    @endif

    @if(filled($errorPrefixes) || filled($errorKeys))
        <x-global-settings.validation-errors
            :prefixes="$errorPrefixes"
            :keys="$errorKeys"
            class="{{ $title ? 'mb-4' : 'mb-4' }}"
        />
    @endif

    {{ $slot }}
</div>
