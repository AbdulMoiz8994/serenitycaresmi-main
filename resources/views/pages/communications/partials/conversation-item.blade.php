@php
    $item = $item ?? [];
    $isActive = ($selected['key'] ?? null) === ($item['key'] ?? null);
    $href = route('communications.index', array_filter([
        'c' => $item['key'] ?? null,
        'period' => $filters['period'] ?? null,
    ]));
    $isGroup = ($item['kind'] ?? 'dm') === 'group';
@endphp
<a href="{{ $href }}"
   class="relative flex items-center gap-3 px-4 py-2.5 transition {{ $isActive ? 'bg-[#FDF5FA]' : 'hover:bg-[#f8fafc]' }}"
   x-show="matchesSearch(@js($item['name'] ?? ''), @js($item['preview'] ?? ''))">
    @if($isGroup)
        <span class="w-10 h-10 rounded-[12px] flex items-center justify-center shrink-0 text-white"
              style="background: {{ $item['icon_color'] ?? '#E569B6' }}">
            <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        </span>
    @else
        <span class="w-10 h-10 rounded-full bg-[#FCE8F5] text-[#C94A9A] text-[12px] font-bold flex items-center justify-center shrink-0">
            {{ $item['initials'] ?? '?' }}
        </span>
    @endif
    <div class="min-w-0 flex-1">
        <div class="flex items-center justify-between gap-2">
            <p class="text-[13px] font-semibold text-[#0F172A] truncate">{{ $item['name'] ?? 'Conversation' }}</p>
            <span class="text-[11px] text-[#94a3b8] shrink-0">{{ $item['time'] ?? '' }}</span>
        </div>
        <p class="text-[12px] text-[#94a3b8] truncate mt-0.5">{{ $item['preview'] ?? '' }}</p>
    </div>
    @if(($item['unread'] ?? 0) > 0)
        <span class="shrink-0 min-w-[20px] h-5 px-1.5 rounded-full bg-[#E569B6] text-white text-[10px] font-bold flex items-center justify-center">{{ $item['unread'] > 99 ? '99+' : $item['unread'] }}</span>
    @endif
    @if($isActive)
        <span class="absolute right-0 top-2 bottom-2 w-[3px] rounded-l-full bg-[#E569B6]"></span>
    @endif
</a>
