<header class="sticky top-0 z-30 bg-white dark:bg-gray-900 flex flex-col border-b border-gray-100 dark:border-gray-800">
    <!-- Top Global Row -->
    <div class="h-[60px] px-8 flex items-center justify-between border-b border-transparent">
        <!-- Left: Toggle & Search Area -->
        <div class="flex items-center gap-4 flex-1">
            <button @click="$store.sidebar.toggle()" class="w-[30px] h-[30px] rounded-[8px] border border-gray-200 dark:border-gray-700 flex items-center justify-center text-slate-500 dark:text-gray-300 hover:text-[#E569B6] hover:border-[#E569B6] transition-colors shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 5a1 1 0 011-1h14a1 1 0 011 1v14a1 1 0 01-1 1H5a1 1 0 01-1-1V5zM4 5h5v14H4z"></path></svg>
            </button>

            @include('components.header.quick-search')
        </div>

        <!-- Right: Actions -->
        <div class="flex items-center gap-1 md:gap-3">
            @php
                $user = auth()->user();
                $locations = $user->isSuperAdmin() ? \App\Models\Location::where('is_active', true)->get() : $user->locations;
            @endphp
            @if(($locations ?? collect())->count() > 1)
            <div class="hidden lg:block relative" x-data="{
                open: false,
                selectedName: '{{ session('selected_location_name', 'Company Wide') }}',
                switchLocation(id) {
                    $refs.locationIdInput.value = id;
                    $refs.locationForm.submit();
                }
            }" @click.away="open = false">
                <button @click="open = !open" type="button"
                    class="flex items-center gap-2 bg-[#FDF5FA] border border-[#F5C6E4]/70 hover:bg-[#FCE8F5] px-3 py-1.5 rounded-full text-[11px] font-bold text-[#C94A9A] transition">
                    <svg class="w-3.5 h-3.5 text-[#E569B6]" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/></svg>
                    <span x-text="selectedName"></span>
                    <svg class="w-3.5 h-3.5 text-slate-400 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"></path></svg>
                </button>

                <form x-ref="locationForm" action="{{ route('location.switch') }}" method="POST" class="hidden">
                    @csrf
                    <input type="hidden" name="location_id" x-ref="locationIdInput">
                </form>

                <div x-show="open" x-cloak
                    x-transition:enter="transition ease-out duration-100"
                    x-transition:enter-start="opacity-0 scale-95"
                    x-transition:enter-end="opacity-100 scale-100"
                    class="absolute right-0 mt-2 w-56 bg-white dark:bg-gray-900 rounded-xl shadow-xl border border-gray-100 dark:border-gray-800 p-2 z-50">
                    <div class="px-3 py-2 text-[10px] font-black text-slate-400 uppercase tracking-widest border-b border-gray-50 dark:border-gray-800 mb-1">Select Context</div>

                    <button @click="switchLocation('all')"
                        class="w-full text-left px-3 py-2 text-[12px] font-bold rounded-lg transition-all {{ !session('selected_location_id') ? 'text-[#E569B6] bg-[#FCE8F5]' : 'text-slate-500 hover:bg-gray-50' }}">
                        Company Wide
                    </button>

                    <div class="my-1 border-t border-gray-50"></div>

                    @foreach($locations as $loc)
                        <button @click="switchLocation('{{ $loc->id }}')"
                            class="w-full text-left px-3 py-2 text-[12px] font-bold rounded-lg transition-all {{ session('selected_location_id') == $loc->id ? 'text-[#E569B6] bg-[#FCE8F5]' : 'text-slate-500 hover:bg-gray-50' }}">
                            {{ $loc->name }}
                        </button>
                    @endforeach
                </div>
            </div>
            @endif

            <div class="flex items-center ml-2">
                <x-common.theme-toggle class="mx-0.5" />

                @include('components.header.bell')

                <a href="{{ \App\Helpers\SettingsHelper::homeUrl() }}" class="p-2 text-slate-500 dark:text-gray-300 hover:text-[#E569B6] transition-colors mx-0.5" title="Settings">
                    <svg class="w-[20px] h-[20px]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"></path><circle cx="12" cy="12" r="3" stroke-width="2"></circle></svg>
                </a>

                <div class="flex items-center gap-2 ml-1 pl-2 border-l border-gray-100 dark:border-gray-800">
                    <x-account.user-menu variant="header" />
                    @auth
                    <div class="hidden sm:block leading-tight">
                        <p class="text-[12px] font-bold text-slate-800 dark:text-gray-100 truncate max-w-[120px]">{{ auth()->user()->name }}</p>
                        <p class="text-[10px] text-slate-400 font-medium">{{ auth()->user()->role ?? 'Administrator' }}</p>
                    </div>
                    @endauth
                </div>

                <form method="POST" action="{{ route('logout') }}" class="m-0 ml-2 border-l border-gray-100 dark:border-gray-800 pl-2">
                    @csrf
                    <button type="submit" class="p-1.5 text-slate-500 dark:text-gray-300 hover:text-[#dc2626] transition-colors" title="Log out">
                        <svg class="w-[22px] h-[22px]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"></path></svg>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Sub-Navigation Row (Dashboard Only) — matches serenity.beydountech.com chrome -->
    @if(Route::is('dashboard'))
    <div class="h-[52px] px-8 flex items-center gap-2 overflow-x-auto no-scrollbar pb-1.5 border-b border-gray-100 dark:border-gray-800 bg-white dark:bg-gray-900">
        @php
            $subItems = [
                ['name' => 'Live Dashboard', 'path' => '/dashboard'],
                ['name' => 'Visit Reports', 'path' => '/visit-reports'],
                ['name' => 'Forms', 'path' => '/forms'],
                ['name' => 'Generate bill', 'path' => '/billing-claims-audit'],
                ['name' => 'Schedules', 'path' => '/calendar'],
                ['name' => 'Run report', 'path' => '/reports'],
                ['name' => 'Activity feed', 'path' => '/workflow-queues'],
            ];
        @endphp

        @foreach($subItems as $subItem)
            @php
                $path = ltrim($subItem['path'], '/');
                $isActive = request()->is($path) || request()->is($path.'/*')
                    || ($subItem['name'] === 'Live Dashboard' && Route::is('dashboard'));
            @endphp
            <a href="{{ $subItem['path'] }}"
               class="px-3.5 py-1.5 text-[12px] font-bold whitespace-nowrap rounded-full transition-all duration-200 border
               {{ $isActive ? 'bg-[#E569B6] text-white border-[#E569B6] shadow-sm shadow-[#E569B6]/25' : 'bg-transparent text-slate-500 dark:text-gray-400 border-gray-200 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-800 hover:text-slate-800 dark:hover:text-gray-100 hover:border-gray-300 dark:hover:border-gray-600' }}">
                {{ $subItem['name'] }}
            </a>
        @endforeach
    </div>
    @endif

</header>
