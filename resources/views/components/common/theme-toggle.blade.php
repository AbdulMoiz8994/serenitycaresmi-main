@props([
    'variant' => 'icon', // icon | menu
])

@if($variant === 'menu')
<button
    type="button"
    @click.prevent="$store.theme.toggle()"
    class="w-full flex items-center justify-between gap-3 px-3 py-2 text-[12px] font-bold rounded-lg text-slate-600 hover:bg-gray-50 dark:text-gray-300 dark:hover:bg-gray-800 transition-colors"
    aria-label="Toggle appearance"
>
    <span class="inline-flex items-center gap-2">
        <svg class="w-4 h-4 dark:hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 14.2A8.5 8.5 0 119.8 3a7 7 0 0011.2 11.2z" />
        </svg>
        <svg class="w-4 h-4 hidden dark:block" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
        </svg>
        Appearance
    </span>
    <span class="font-mono text-[10px] uppercase tracking-wider text-slate-400 dark:text-gray-500">
        <span class="dark:hidden">Light</span>
        <span class="hidden dark:inline">Dark</span>
    </span>
</button>
@else
<button
    type="button"
    @click.prevent="$store.theme.toggle()"
    {{ $attributes->merge(['class' => 'relative flex items-center justify-center text-slate-500 transition-colors bg-white border border-gray-200 rounded-full hover:text-[#E569B6] hover:border-[#E569B6]/50 h-9 w-9 hover:bg-[#FDF5FA] dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800 dark:hover:text-white']) }}
    title="Toggle appearance"
    aria-label="Toggle appearance"
>
    {{-- Icons follow html.dark via CSS (no Alpine x-show flash) --}}
    <svg class="w-[18px] h-[18px] dark:hidden" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 14.2A8.5 8.5 0 119.8 3a7 7 0 0011.2 11.2z" />
    </svg>
    <svg class="w-[18px] h-[18px] hidden dark:block" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 3v1.5M12 19.5V21M21 12h-1.5M4.5 12H3m15.364 6.364-.1-.1M6.736 6.736l-.1-.1m12.728 0-.1.1M6.736 17.264l-.1.1M16.2 12a4.2 4.2 0 11-8.4 0 4.2 4.2 0 018.4 0z" />
    </svg>
</button>
@endif
