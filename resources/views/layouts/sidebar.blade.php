@php
    use App\Helpers\MenuHelper;
    $menuGroups = MenuHelper::getMenuGroups();
@endphp

<aside 
    id="sidebar"
    class="fixed left-0 top-0 h-screen bg-[#0F172A] border-r border-white/5 z-40 transition-[width] duration-300 flex flex-col overflow-hidden"
    :class="$store.sidebar.expanded ? 'w-[260px]' : 'w-[80px]'">
    
    <!-- Sidebar Branding -->
    <div class="pt-6 pb-4 flex items-center justify-between gap-2 px-5 flex-shrink-0 relative"
        :class="$store.sidebar.expanded ? '' : 'flex-col'">
        <div x-cloak x-show="$store.sidebar.expanded" class="flex-shrink-0 sidebar-text-hide" x-transition:enter="delay-100 duration-200 opacity-0" x-transition:enter-end="opacity-100">
            <a href="{{ url('/dashboard') }}" class="flex items-center gap-2.5 min-w-0">
                <img src="{{ asset('images/serenity-cares-logo.svg') }}" alt="Serenity Cares" class="h-10 w-10 rounded-full object-cover shrink-0 bg-white shadow-md">
                <span class="text-[12px] tracking-[0.12em] uppercase leading-tight">
                    <span class="text-white font-black block">Serenity</span>
                    <span class="text-[#E569B6] font-bold">Cares</span>
                </span>
            </a>
        </div>
        <a x-cloak x-show="!$store.sidebar.expanded" href="{{ url('/dashboard') }}" class="mx-auto shrink-0" title="Serenity Cares">
            <img src="{{ asset('images/serenity-cares-logo.svg') }}" alt="Serenity Cares" class="h-10 w-10 rounded-full object-cover bg-white shadow-md">
        </a>
        <button type="button" @click="$store.sidebar.toggle()"
            class="w-[34px] h-[34px] rounded-[10px] border border-white/10 bg-white/5 flex items-center justify-center text-slate-300 hover:text-white hover:border-[#E569B6] transition-colors shrink-0"
            :title="$store.sidebar.expanded ? 'Collapse menu' : 'Expand menu'"
            :aria-label="$store.sidebar.expanded ? 'Collapse menu' : 'Expand menu'"
            :aria-expanded="$store.sidebar.expanded.toString()">
            <svg class="w-4 h-4" :class="$store.sidebar.expanded ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"></path></svg>
        </button>
    </div>

    <!-- Sidebar Search -->
    <div x-cloak x-show="$store.sidebar.expanded" class="px-5 mb-6 sidebar-text-hide" x-transition:enter="delay-100 opacity-0" x-transition:enter-end="opacity-100">
        <form action="{{ route('search.global') }}" method="GET" class="relative flex items-center w-full bg-white/5 border border-white/10 rounded-[10px] px-3.5 py-2 focus-within:border-[#E569B6]/60 transition-colors">
            <svg class="w-4 h-4 text-slate-400 mr-2.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"></path></svg>
            <input type="search" name="query" value="{{ request('query') }}" placeholder="Search..." class="w-full text-[12px] font-medium text-slate-200 placeholder-slate-500 bg-transparent outline-none">
        </form>
    </div>

    <!-- Navigation -->
    <div class="sidebar-scroll flex-1 overflow-y-auto pb-6 px-4">
        <div class="flex flex-col gap-5 border-t border-transparent">
            @foreach ($menuGroups as $group)
                <div class="{{ $loop->first ? '' : 'pt-2' }}">
                    <h3 x-cloak x-show="$store.sidebar.expanded" 
                        class="px-3 text-[10px] font-black text-slate-500 uppercase tracking-[0.12em] mb-2.5 whitespace-nowrap sidebar-text-hide"
                        x-transition:enter="delay-75 opacity-0" x-transition:enter-end="opacity-100">
                        {{ $group['name'] }}
                    </h3>
                    <ul class="space-y-1">
                        @foreach ($group['items'] as $item)
                            @php
                                $path = ltrim($item['path'] ?? 'NOMATCH', '/');
                                $activePatterns = $item['active'] ?? [$path, $path.'/*'];
                                $isActive = collect($activePatterns)->contains(fn ($pattern) => request()->is($pattern))
                                    || (request()->is('/') && $item['name'] === 'Dashboard');
                            @endphp

                            <li>
                                <a href="{{ $item['path'] ?? '#' }}" 
                                   class="group flex items-center rounded-full transition-all duration-200 {{ $isActive ? 'bg-[#E569B6] text-white shadow-[0_4px_14px_rgba(229,105,182,0.35)]' : 'text-slate-300 hover:bg-white/5 hover:text-white' }} sidebar-icon-center"
                                   :class="$store.sidebar.expanded ? 'px-3 py-2.5 gap-3.5' : 'justify-center w-[46px] h-[46px] mx-auto rounded-xl'">
                                    
                                    <span class="flex-shrink-0 {{ $isActive ? 'text-white' : 'text-slate-400 group-hover:text-[#E569B6]' }}">
                                        {!! \App\Helpers\MenuHelper::getIconSvg($item['icon'] ?? '') !!}
                                    </span>

                                    <span x-cloak x-show="$store.sidebar.expanded" class="text-[12.5px] font-bold whitespace-nowrap overflow-hidden sidebar-text-hide" x-transition:enter="delay-100 opacity-0" x-transition:enter-end="opacity-100">
                                        {{ $item['name'] }}
                                    </span>

                                    @if(array_key_exists('badge', $item))
                                        {{-- Badge stays in the DOM so it can live-refresh after approve actions (A9). --}}
                                        <span x-cloak x-show="$store.sidebar.expanded" data-sidebar-badge="{{ $item['path'] }}"
                                            class="ml-auto {{ $isActive ? 'bg-white/25 text-white' : 'bg-[#E569B6] text-white' }} text-[10px] font-bold px-2 py-0.5 rounded-full shadow-sm shrink-0 sidebar-text-hide {{ empty($item['badge']) ? 'hidden' : '' }}">{{ $item['badge'] }}</span>
                                    @elseif($isActive)
                                        <span x-cloak x-show="$store.sidebar.expanded" class="ml-auto w-1 h-4 rounded-full bg-white/80 shrink-0 sidebar-text-hide"></span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </div>

    <!-- Bottom Actions -->
    <div class="mt-auto px-4 pb-6 flex flex-col gap-4 relative border-t border-white/5 pt-4">
        <!-- Dark Mode Toggle -->
        <div x-cloak x-show="$store.sidebar.expanded" class="px-2 flex items-center justify-between sidebar-text-hide" x-transition:enter="opacity-0">
            <div class="flex items-center gap-2 text-slate-400">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"></path></svg>
                <span class="text-[12px] font-bold">
                    <span class="dark:hidden">Light Mode</span>
                    <span class="hidden dark:inline">Dark Mode</span>
                </span>
            </div>
            <button type="button"
                @click.prevent="$store.theme.toggle()"
                class="relative inline-flex h-5 w-9 shrink-0 cursor-pointer items-center rounded-full bg-[#E569B6] dark:bg-white/20 focus:outline-none focus:ring-2 focus:ring-[#E569B6] focus:ring-offset-2 focus:ring-offset-[#0F172A]"
                aria-label="Toggle appearance">
                <span aria-hidden="true"
                    class="pointer-events-none inline-block h-4 w-4 translate-x-0.5 dark:translate-x-4 rounded-full bg-white shadow ring-0 transition-transform duration-200 ease-in-out"></span>
            </button>
        </div>

        <!-- Log Out -->
        <form method="POST" action="{{ route('logout') }}" x-cloak x-show="$store.sidebar.expanded" class="px-2 sidebar-text-hide">
            @csrf
            <button type="submit" class="flex items-center gap-2.5 text-[12px] font-bold text-slate-400 hover:text-[#E569B6] transition-colors w-full text-left">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                Log Out
            </button>
        </form>

        <!-- User Profile Menu -->
        <x-account.user-menu variant="sidebar" />
    </div>
</aside>

<!-- Mobile Overlay -->
<div x-show="$store.sidebar.isMobileOpen" @click="$store.sidebar.setMobile(false)" class="fixed z-50 h-screen w-full bg-gray-900/50" x-cloak></div>

{{-- Live badge refresh (A9): pages dispatch `sidebar-badges:refresh` after
     approve/resolve actions, and a quiet poll keeps counts in sync.
     Skips hidden tabs and overlapping fetches so the app does not hang. --}}
<script>
    let sidebarBadgesInFlight = false;
    let sidebarBadgesTimer = null;

    async function refreshSidebarBadges() {
        if (sidebarBadgesInFlight || document.hidden) return;
        if (!document.querySelector('[data-sidebar-badge]')) return;
        sidebarBadgesInFlight = true;
        try {
            const response = await fetch(@js(route('sidebar.badges')), {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!response.ok) return;
            const counts = await response.json();

            document.querySelectorAll('[data-sidebar-badge]').forEach((el) => {
                const key = el.dataset.sidebarBadge;
                if (!(key in counts)) return;
                const count = Number(counts[key] ?? 0);
                el.textContent = count;
                el.classList.toggle('hidden', count <= 0);
            });
        } catch (e) { /* badge refresh is best-effort */ }
        finally { sidebarBadgesInFlight = false; }
    }

    window.addEventListener('sidebar-badges:refresh', refreshSidebarBadges);

    if (document.querySelector('[data-sidebar-badge]')) {
        sidebarBadgesTimer = setInterval(refreshSidebarBadges, 120000);
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) refreshSidebarBadges();
        });
    }
</script>
