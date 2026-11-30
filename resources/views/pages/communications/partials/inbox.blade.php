@php
    $groups = $inbox['groups'] ?? [];
    $directs = $inbox['directs'] ?? [];
    $selectedKey = $selected['key'] ?? null;
    $messages = $selected['messages'] ?? [];
    $reply = $selected['reply'] ?? ['mode' => 'none'];
    $canSend = auth()->user()?->can('send', \App\Models\Communication::class);
@endphp

<div class="-mx-4 lg:-mx-8 -my-5 flex h-[calc(100vh-60px)] min-h-[540px] bg-white overflow-hidden">
    {{-- Conversations list --}}
    <aside class="w-full max-w-full md:w-[340px] md:max-w-[340px] border-r border-[#eef2f7] flex flex-col bg-white shrink-0 {{ $selectedKey ? 'hidden md:flex' : 'flex' }}">
        <div class="flex items-center justify-between px-5 pt-5 pb-3">
            <h1 class="text-[18px] font-extrabold text-[#0F172A]">Conversations</h1>
            <div class="flex items-center gap-2">
                <button type="button" @click="listSearchOpen = !listSearchOpen; $nextTick(() => $refs.listSearch?.focus())"
                        class="w-8 h-8 rounded-lg text-[#94a3b8] hover:bg-[#f8fafc] flex items-center justify-center" aria-label="Search conversations">
                    <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                </button>
                <div class="relative" @click.away="newMenuOpen = false">
                    <button type="button" @click="newMenuOpen = !newMenuOpen"
                            class="w-8 h-8 rounded-full bg-[#E569B6] text-white flex items-center justify-center shadow-sm hover:bg-[#C94A9A] transition" aria-label="New conversation">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 5v14M5 12h14"/></svg>
                    </button>
                    <div x-show="newMenuOpen" x-cloak x-transition
                         class="absolute right-0 mt-2 w-52 rounded-xl border border-[#e2e8f0] bg-white shadow-xl z-20 py-1">
                        @can('send', \App\Models\Communication::class)
                            <button type="button" @click="showMessage = true; newMenuOpen = false" class="w-full text-left px-3.5 py-2 text-[13px] font-semibold text-[#0F172A] hover:bg-[#FDF5FA]">New message</button>
                            <button type="button" @click="showEfax = true; newMenuOpen = false" class="w-full text-left px-3.5 py-2 text-[13px] font-semibold text-[#0F172A] hover:bg-[#FDF5FA]">New eFax</button>
                        @endcan
                        @can('create', \App\Models\SecureMessageThread::class)
                            <button type="button" @click="showSecure = true; newMenuOpen = false" class="w-full text-left px-3.5 py-2 text-[13px] font-semibold text-[#0F172A] hover:bg-[#FDF5FA]">New secure thread</button>
                        @endcan
                        @can('send', \App\Models\Communication::class)
                            <button type="button" @click="showLogCall = true; newMenuOpen = false" class="w-full text-left px-3.5 py-2 text-[13px] font-semibold text-[#0F172A] hover:bg-[#FDF5FA]">Log call / note</button>
                        @endcan
                        <a href="{{ route('communications.index', ['view' => 'log']) }}" class="block px-3.5 py-2 text-[13px] font-semibold text-[#0F172A] hover:bg-[#FDF5FA]">Activity log</a>
                        <a href="{{ route('communications.export') }}{{ $exportQuery ? '?'.$exportQuery : '' }}" class="block px-3.5 py-2 text-[13px] font-semibold text-[#0F172A] hover:bg-[#FDF5FA]">Export</a>
                    </div>
                </div>
            </div>
        </div>

        <div x-show="listSearchOpen" x-cloak class="px-4 pb-3">
            <input type="text" x-ref="listSearch" x-model="listSearch" placeholder="Search conversations..."
                   class="w-full rounded-xl border border-[#e2e8f0] px-3.5 py-2 text-[13px] outline-none focus:border-[#E569B6]">
        </div>

        @if(session('success'))
            <div class="px-4 pb-2">
                <x-ui.alert variant="success">{{ session('success') }}</x-ui.alert>
            </div>
        @endif

        <div class="flex-1 overflow-y-auto custom-scrollbar pb-6">
            <button type="button" @click="groupsOpen = !groupsOpen" class="w-full flex items-center justify-between px-5 py-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-[#94a3b8]">Groups</span>
                <svg class="w-3.5 h-3.5 text-[#cbd5e1] transition" :class="groupsOpen ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m6 9 6 6 6-6"/></svg>
            </button>
            <div x-show="groupsOpen">
                @forelse($groups as $item)
                    @include('pages.communications.partials.conversation-item', ['item' => $item, 'selected' => $selected, 'filters' => $filters])
                @empty
                    <p class="px-5 py-3 text-[12px] text-[#94a3b8]">No group inboxes yet.</p>
                @endforelse
            </div>

            <button type="button" @click="dmsOpen = !dmsOpen" class="w-full flex items-center justify-between px-5 py-2 mt-2">
                <span class="text-[11px] font-bold uppercase tracking-wider text-[#94a3b8]">Direct Messages</span>
                <svg class="w-3.5 h-3.5 text-[#cbd5e1] transition" :class="dmsOpen ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m6 9 6 6 6-6"/></svg>
            </button>
            <div x-show="dmsOpen">
                @forelse($directs as $item)
                    @include('pages.communications.partials.conversation-item', ['item' => $item, 'selected' => $selected, 'filters' => $filters])
                @empty
                    <p class="px-5 py-6 text-[12px] text-[#94a3b8]">No direct messages this period. Use + to start one.</p>
                @endforelse
            </div>
        </div>
    </aside>

    {{-- Chat pane --}}
    <section class="flex-1 min-w-0 flex flex-col bg-white {{ $selectedKey ? 'flex' : 'hidden md:flex' }}">
        @if($selected)
            <header class="h-[72px] px-5 border-b border-[#eef2f7] flex items-center justify-between gap-3 shrink-0">
                <div class="flex items-center gap-3 min-w-0">
                    <a href="{{ route('communications.index') }}" class="md:hidden w-8 h-8 rounded-lg flex items-center justify-center text-[#64748b] hover:bg-[#f8fafc]" aria-label="Back to conversations">
                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="m15 18-6-6 6-6"/></svg>
                    </a>
                    @if(($selected['kind'] ?? '') === 'group')
                        <span class="w-10 h-10 rounded-[12px] flex items-center justify-center shrink-0 text-white" style="background: {{ $selected['icon_color'] ?? '#E569B6' }}">
                            <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                        </span>
                    @else
                        <span class="w-10 h-10 rounded-full bg-[#FCE8F5] text-[#C94A9A] text-[12px] font-bold flex items-center justify-center shrink-0">{{ $selected['initials'] ?? '?' }}</span>
                    @endif
                    <div class="min-w-0">
                        <p class="text-[15px] font-bold text-[#0F172A] truncate">{{ $selected['name'] }}</p>
                        <p class="text-[12px] text-[#94a3b8] truncate">{{ $selected['role'] ?? '' }}</p>
                    </div>
                </div>
                <div class="flex items-center gap-1">
                    <button type="button" @click="chatSearchOpen = !chatSearchOpen; $nextTick(() => $refs.chatSearch?.focus())"
                            class="w-9 h-9 rounded-lg text-[#94a3b8] hover:bg-[#f8fafc] flex items-center justify-center" aria-label="Search in conversation">
                        <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>
                    </button>
                    @if(($reply['mode'] ?? '') === 'compose')
                        <button type="button" @click="showEfax = true" class="w-9 h-9 rounded-lg text-[#94a3b8] hover:bg-[#f8fafc] flex items-center justify-center" aria-label="Send eFax">
                            <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/></svg>
                        </button>
                    @endif
                    <div class="relative" @click.away="headerMenuOpen = false">
                        <button type="button" @click="headerMenuOpen = !headerMenuOpen" class="w-9 h-9 rounded-lg text-[#94a3b8] hover:bg-[#f8fafc] flex items-center justify-center" aria-label="More">
                            <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="5" r="1.6"/><circle cx="12" cy="12" r="1.6"/><circle cx="12" cy="19" r="1.6"/></svg>
                        </button>
                        <div x-show="headerMenuOpen" x-cloak x-transition class="absolute right-0 mt-2 w-48 rounded-xl border border-[#e2e8f0] bg-white shadow-xl z-20 py-1">
                            <a href="{{ route('communications.index', ['view' => 'log']) }}" class="block px-3.5 py-2 text-[13px] font-semibold text-[#334155] hover:bg-[#FDF5FA]">Activity log</a>
                            <a href="{{ route('communications.secure-messages.index') }}" class="block px-3.5 py-2 text-[13px] font-semibold text-[#334155] hover:bg-[#FDF5FA]">Secure messages</a>
                            <a href="{{ route('communications.templates.index') }}" class="block px-3.5 py-2 text-[13px] font-semibold text-[#334155] hover:bg-[#FDF5FA]">Templates</a>
                        </div>
                    </div>
                </div>
            </header>

            <div x-show="chatSearchOpen" x-cloak class="px-5 py-2 border-b border-[#eef2f7]">
                <input type="text" x-ref="chatSearch" x-model="chatSearch" placeholder="Search in this conversation..."
                       class="w-full rounded-xl border border-[#e2e8f0] px-3.5 py-2 text-[13px] outline-none focus:border-[#E569B6]">
            </div>

            <div class="flex-1 overflow-y-auto custom-scrollbar px-5 py-6 space-y-5" x-ref="messageFeed" x-init="$el.scrollTop = $el.scrollHeight">
                @php $lastDate = null; @endphp
                @forelse($messages as $message)
                    @if(($message['date'] ?? null) && $message['date'] !== $lastDate)
                        @php $lastDate = $message['date']; @endphp
                        <div class="flex items-center gap-3 py-2">
                            <span class="flex-1 h-px bg-[#eef2f7]"></span>
                            <span class="text-[11px] font-semibold text-[#94a3b8]">{{ $message['date'] }}</span>
                            <span class="flex-1 h-px bg-[#eef2f7]"></span>
                        </div>
                    @endif
                    <article class="flex items-start gap-3 max-w-[720px]"
                             x-show="messageMatches(@js($message['body'] ?? ''), @js($message['author'] ?? ''))">
                        <span class="w-9 h-9 rounded-full bg-[#FCE8F5] text-[#C94A9A] text-[11px] font-bold flex items-center justify-center shrink-0 mt-0.5">
                            {{ $message['initials'] }}
                        </span>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-baseline gap-2">
                                <span class="text-[13px] font-semibold text-[#0F172A]">{{ $message['author'] }}</span>
                                <span class="text-[11px] text-[#94a3b8]">{{ $message['time'] }}</span>
                                @if(!empty($message['channel']))
                                    <span class="text-[10px] font-bold uppercase tracking-wide text-[#94a3b8]">{{ $message['channel'] }}</span>
                                @endif
                            </div>
                            <p class="mt-1 text-[13.5px] leading-relaxed text-[#334155] whitespace-pre-wrap">{{ $message['body'] }}</p>
                            @if(!empty($message['chip']))
                                <a href="{{ $message['chip']['url'] }}" class="mt-2 inline-flex items-center gap-1.5 rounded-lg bg-[#e8f4ff] text-[#2563eb] px-2.5 py-1 text-[11px] font-bold hover:bg-[#dbeafe]">
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
                                    {{ $message['chip']['label'] }}
                                </a>
                            @endif
                            @if(!empty($message['mark_handled_id']) && $canSend)
                                <form method="POST" action="{{ route('communications.mark-handled', $message['mark_handled_id']) }}" class="mt-2">
                                    @csrf
                                    <button type="submit" class="text-[11px] font-bold text-[#E569B6] hover:text-[#C94A9A]">Mark handled</button>
                                    @if(!empty($message['open_url']))
                                        <a href="{{ $message['open_url'] }}" class="ml-3 text-[11px] font-bold text-[#64748b] hover:text-[#0F172A]">Open</a>
                                    @endif
                                </form>
                            @elseif(!empty($message['open_url']))
                                <a href="{{ $message['open_url'] }}" class="mt-2 inline-block text-[11px] font-bold text-[#64748b] hover:text-[#0F172A]">Open</a>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="h-full flex items-center justify-center">
                        <p class="text-[13px] text-[#94a3b8]">No messages in this conversation yet.</p>
                    </div>
                @endforelse
            </div>

            @if(($reply['mode'] ?? '') === 'secure' && !empty($reply['thread_id']))
                <form method="POST" action="{{ route('communications.secure-messages.reply', $reply['thread_id']) }}" x-ref="chatForm" class="shrink-0 px-4 pb-4 pt-2">
                    @csrf
                    <input type="hidden" name="inbox" value="1">
                    @include('pages.communications.partials.chat-composer')
                </form>
            @elseif(($reply['mode'] ?? '') === 'compose' && $canSend)
                <form method="POST" action="{{ route('communications.compose.message.store') }}" x-ref="chatForm" class="shrink-0 px-4 pb-4 pt-2">
                    @csrf
                    <input type="hidden" name="conversation" value="{{ $selected['key'] }}">
                    <input type="hidden" name="recipient_type" value="{{ $reply['recipient_type'] }}">
                    <input type="hidden" name="recipient_id" value="{{ $reply['recipient_id'] }}">
                    <input type="hidden" name="channel" value="{{ $reply['channel'] ?? 'sms' }}">
                    <input type="hidden" name="language" value="en">
                    @include('pages.communications.partials.chat-composer')
                </form>
            @else
                <div class="shrink-0 px-4 pb-4 pt-2">
                    <div class="rounded-2xl border border-[#e2e8f0] bg-[#f8fafc] px-4 py-3 text-[12px] text-[#64748b]">
                        This inbox is read-only.
                        @can('send', \App\Models\Communication::class)
                            <button type="button" @click="showMessage = true" class="ml-1 font-bold text-[#E569B6]">New message</button>
                            or
                            <button type="button" @click="showEfax = true" class="font-bold text-[#E569B6]">New eFax</button>
                        @endcan
                    </div>
                </div>
            @endif
        @else
            <div class="flex-1 flex items-center justify-center">
                <div class="text-center px-6">
                    <p class="text-[15px] font-bold text-[#0F172A]">Select a conversation</p>
                    <p class="text-[13px] text-[#94a3b8] mt-1">Groups and direct messages from this period appear on the left.</p>
                    @can('send', \App\Models\Communication::class)
                        <button type="button" @click="showMessage = true" class="mt-4 inline-flex items-center px-4 py-2.5 text-[12px] font-semibold text-white bg-[#E569B6] rounded-xl">New message</button>
                    @endcan
                </div>
            </div>
        @endif
    </section>
</div>
