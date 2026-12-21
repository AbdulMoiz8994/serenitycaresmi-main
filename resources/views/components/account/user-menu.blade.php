@props(['variant' => 'sidebar'])

@php
    $user = auth()->user();
    $canSettings = \App\Helpers\SettingsHelper::canAccessHome($user);
    $vxInitials = collect(preg_split('/\s+/', trim($user->name ?? 'U')))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
    $vxType = \App\Http\Controllers\ProfileController::typeLabel($user);
@endphp

<style>
.vx-um a{color:#2A3632!important}
.vx-um a:hover{color:#C94A9A!important;background:#FCE8F5!important}
html.dark .vx-um a{color:#d1d5db!important}
html.dark .vx-um a:hover{color:#fff!important;background:rgba(55,65,81,.85)!important}
html.dark .vx-um button{color:#d1d5db!important}
html.dark .vx-um button:hover{color:#fff!important;background:rgba(55,65,81,.85)!important}
/* Inside the navy sidebar, "#sidebar a" would otherwise paint these links light grey on white. */
#sidebar .vx-um a{color:#2A3632!important}
#sidebar .vx-um a:hover{color:#C94A9A!important;background:#FCE8F5!important}
#sidebar .vx-um a svg,#sidebar .vx-um a:hover svg{color:inherit!important}
html.dark #sidebar .vx-um a{color:#d1d5db!important}
html.dark #sidebar .vx-um a:hover{color:#fff!important;background:rgba(55,65,81,.85)!important}
</style>
<div class="relative" x-data="{ open: false }" @keydown.escape.window="open = false">
    @if($variant === 'sidebar')
        <button type="button"
            @click="open = !open"
            @click.away="open = false"
            class="w-full bg-white dark:bg-gray-800 border border-[#e2e8f0]/80 dark:border-gray-700 rounded-[12px] p-2 flex items-center gap-3 shadow-[0_2px_10px_rgba(0,0,0,0.02)] cursor-pointer hover:border-[#cbd5e1] dark:hover:border-gray-600 transition-colors overflow-hidden sidebar-icon-center text-left"
            :class="$store.sidebar.expanded ? '' : 'justify-center p-0 w-[46px] h-[46px] mx-auto'">
            <div class="w-8 h-8 rounded-full bg-[#E569B6] shrink-0 overflow-hidden relative">
                <span class="w-full h-full flex items-center justify-center text-white text-[11px] font-black bg-[#E569B6]" aria-hidden="true">{{ $vxInitials }}</span>
            </div>
            <div x-cloak x-show="$store.sidebar.expanded" class="flex-1 min-w-0 sidebar-text-hide" x-transition:enter="opacity-0">
                <div class="text-[11px] font-black text-[#1e293b] dark:text-gray-100 truncate leading-tight">{{ $user->name ?? 'User' }}</div>
                <div class="text-[9.5px] font-medium text-[#64748b] dark:text-gray-400 truncate leading-tight">{{ $vxType }}</div>
            </div>
            <div x-cloak x-show="$store.sidebar.expanded" class="text-[#94a3b8] pr-1 shrink-0 sidebar-text-hide">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 9l4-4 4 4m0 6l-4 4-4-4"></path>
                </svg>
            </div>
        </button>

        <div x-show="open" x-cloak
            x-transition:enter="transition ease-out duration-100"
            class="bg-white dark:bg-gray-900 rounded-xl shadow-2xl border border-[#e5e7eb] dark:border-gray-700 z-50 overflow-hidden"
            :class="$store.sidebar.expanded ? 'absolute left-0 right-0 bottom-full mb-2' : 'fixed left-[88px] bottom-6 w-52'">
            <div class="vx-um">@include('components.account.user-menu-items')</div>
        </div>
    @else
        <div @click="open = !open" @click.away="open = false" class="flex items-center cursor-pointer">
            <div class="w-[32px] h-[32px] rounded-full overflow-hidden shrink-0 ml-1.5 shadow-sm border border-[#e2e8f0] dark:border-gray-700">
                <span class="w-full h-full flex items-center justify-center text-white text-[11px] font-black bg-[#E569B6]" aria-hidden="true">{{ $vxInitials }}</span>
            </div>
        </div>

        <div x-show="open" x-cloak
            x-transition:enter="transition ease-out duration-100"
            class="absolute right-0 mt-2 w-56 bg-white dark:bg-gray-900 rounded-xl shadow-2xl border border-[#e5e7eb] dark:border-gray-700 z-50 overflow-hidden">
            <div class="px-4 py-3 border-b border-gray-50 dark:border-gray-800 bg-[#f8fafc] dark:bg-gray-950">
                <p class="text-[13px] font-bold text-[#1e293b] dark:text-gray-100 truncate">{{ $user->name }}</p>
                <p class="text-[11px] text-[#64748b] dark:text-gray-400 truncate">{{ $vxType }} · {{ $user->email }}</p>
            </div>
            <div class="vx-um">@include('components.account.user-menu-items')</div>
        </div>
    @endif
</div>
