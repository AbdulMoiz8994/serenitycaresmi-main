@props(['card'])

@php
    $slug = $card['slug'] ?? '';
    $accent = $card['accent'] ?? '#E569B6';
    $slaClass = match($card['sla']['tone'] ?? 'ok') {
        'now' => 'bg-[#FCE8F5] text-[#C94A9A]',
        'soon' => 'bg-[#fff7ed] text-[#c2410c]',
        default => 'bg-[#f1f5f9] text-[#475569]',
    };
    $reasonClass = ($card['reason_tone'] ?? 'info') === 'warn'
        ? 'bg-[#eff6ff] border-[#bfdbfe] text-[#1e40af]'
        : 'bg-[#FDF5FA] border-[#F5C6E4] text-[#475569]';
    $jsSlug = e($slug);
@endphp

<article class="rounded-[12px] border border-[#e8eef5] bg-white overflow-hidden mb-2.5 shadow-[0_1px_2px_rgba(15,23,42,0.03)]"
         data-queue-slug="{{ $slug }}"
         :class="expandedSlug === '{{ $jsSlug }}' ? 'ring-1 ring-[#E569B6]/20 bg-[#FDF5FA]/40' : ''">
    <button type="button"
            class="w-full text-left px-4 py-3 flex items-start gap-3"
            @click="expandedSlug = expandedSlug === '{{ $jsSlug }}' ? null : '{{ $jsSlug }}'">
        <span class="w-[3px] self-stretch rounded-full shrink-0 mt-0.5" style="background: {{ $accent }}; min-height: 28px;"></span>
        <div class="flex-1 min-w-0">
            <h4 class="text-[13.5px] font-bold text-[#0F172A] leading-snug">{{ $card['title'] }}</h4>
            <p class="text-[11px] text-[#94a3b8] mt-0.5 truncate" x-show="expandedSlug !== '{{ $jsSlug }}'">{{ $card['category'] ?? '' }}</p>
        </div>
        <span class="shrink-0 text-[11px] font-bold px-2.5 py-1 rounded-full {{ $slaClass }}">{{ $card['sla']['label'] ?? 'Due soon' }}</span>
    </button>

    <div x-show="expandedSlug === '{{ $jsSlug }}'" x-cloak>
        <div class="px-4 pb-3 pl-[27px]">
            <div class="text-[10.5px] uppercase tracking-wide text-[#94a3b8] font-bold mb-2">{{ $card['category'] }}</div>
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1.5 mb-2.5">
                @foreach($card['context'] ?? [] as $row)
                    <div>
                        <dt class="text-[11px] text-[#94a3b8]">{{ $row['label'] }}</dt>
                        <dd class="text-[12.5px] font-semibold text-[#0F172A]">
                            @if(str_starts_with($row['value'] ?? '', 'badge:'))
                                @php
                                    [, $variant, $text] = explode(':', $row['value'], 3);
                                    $pill = match($variant) {
                                        'red' => 'bg-[#fee2e2] text-[#991b1b]',
                                        'green' => 'bg-[#d1fae5] text-[#065f46]',
                                        default => 'bg-[#f1f5f9] text-[#475569]',
                                    };
                                @endphp
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $pill }}">{{ $text }}</span>
                            @else
                                {{ $row['value'] }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
            @if(!empty($card['reason']))
                <div class="text-[12.5px] border border-l-[3px] rounded-[8px] px-3 py-2.5 leading-relaxed {{ $reasonClass }}">
                    {{ $card['reason'] }}
                </div>
            @endif
        </div>

        <div class="px-4 py-2.5 border-t border-[#f1f5f9] bg-white flex flex-wrap gap-2 items-center">
            @foreach($card['actions'] ?? [] as $action)
                @if(($action['action'] ?? '') === 'review')
                    @continue
                @endif
                @php
                    $btnClass = match($action['variant'] ?? 'secondary') {
                        'success' => 'bg-[#E569B6] text-white border-transparent hover:bg-[#C94A9A]',
                        'primary' => 'bg-white text-[#E569B6] border-[#E569B6] hover:bg-[#FDF5FA]',
                        'danger' => 'bg-[#E569B6] text-white border-transparent hover:bg-[#C94A9A]',
                        default => 'bg-white text-[#334155] border-[#e2e8f0] hover:bg-[#f8fafc]',
                    };
                @endphp
                <form action="{{ route('workflow-queues.action', $card['slug']) }}" method="POST" class="inline queue-action-form" data-queue-slug="{{ $card['slug'] }}">
                    @csrf
                    <input type="hidden" name="queue_action" value="{{ $action['action'] }}">
                    @if(!empty($card['approve_type']))
                        <input type="hidden" name="approve_type" value="{{ $card['approve_type'] }}">
                        <input type="hidden" name="approve_id" value="{{ $card['approve_id'] }}">
                    @endif
                    <button type="submit" class="inline-flex items-center px-3.5 py-1.5 rounded-full text-[12px] font-semibold border transition {{ $btnClass }}">
                        {{ $action['label'] }}
                    </button>
                </form>
            @endforeach
            @if(!empty($card['review_url']))
                <a href="{{ $card['review_url'] }}" class="ml-auto text-[12px] text-[#E569B6] font-semibold hover:underline">{{ $card['review_label'] ?? 'Open →' }}</a>
            @elseif(!empty($card['review_label']))
                <span class="ml-auto text-[12px] text-[#94a3b8]">{{ $card['review_label'] }}</span>
            @endif
        </div>
    </div>
</article>
