@extends('layouts.app')

@section('content')
@php
    $transcript = $presenter->transcript();
    $concern = $presenter->concern();
    $acknowledgments = $presenter->acknowledgments();
    $linkedRecords = $presenter->linkedRecords();
    $at = $communication->sent_at ?? $communication->created_at;
    $audio = $communication->attachments->first(fn ($a) => str_starts_with((string) $a->mime_type, 'audio/'));
    $files = $communication->attachments->reject(fn ($a) => $audio && $a->id === $audio->id);
    $replyPhone = $communication->direction === \App\Models\Communication::DIRECTION_INBOUND
        && in_array($communication->channel, [\App\Models\Communication::CHANNEL_SMS, \App\Models\Communication::CHANNEL_CALL], true)
        ? data_get($communication->metadata, 'inbound_from')
        : null;
@endphp

<div class="space-y-5" x-data="{ bilingual: true }">
    {{-- Breadcrumb + header --}}
    <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
        <div class="min-w-0">
            <div class="flex items-center gap-2 text-[12px] text-[#64748b] mb-2">
                <a href="{{ route('reports.communications') }}" class="hover:text-[#E569B6]">Communications report</a>
                <span>›</span>
                <span>{{ $periodLabel ?? 'Detail' }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <h1 class="text-[24px] font-extrabold text-[#0f172a] tracking-tight">
                    {{ $presenter->partyName() }} — {{ $presenter->isWellnessCall() ? 'wellness call' : strtolower($presenter->channelLabel()) }}
                </h1>
                @if($presenter->concernFlagged())
                    <span class="inline-flex items-center rounded-full bg-[#fff7ed] text-[#c2410c] border border-[#fed7aa] px-3 py-1 text-[11px] font-bold">
                        Concern flagged → your review
                    </span>
                @endif
            </div>
            <p class="text-[13px] text-[#64748b] mt-1.5">{{ $presenter->contextLine() }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            @if(count($transcript) > 0 || $canViewBody)
                <button type="button" @click="$refs.transcriptBlock?.scrollIntoView({ behavior: 'smooth', block: 'center' })" class="inline-flex items-center px-4 py-2 text-[12px] font-semibold text-[#475569] bg-white border border-[#e2e8f0] rounded-xl hover:bg-[#f8fafc]">
                    Jump to transcript
                </button>
            @endif
            @if($communication->related_type === \App\Models\Client::class && $communication->related)
                <a href="{{ route('clients.show', $communication->related_id) }}" class="inline-flex items-center px-4 py-2 text-[12px] font-semibold text-[#475569] bg-white border border-[#e2e8f0] rounded-xl hover:bg-[#f8fafc]">
                    Open {{ $communication->related->first_name }}'s chart
                </a>
            @endif
            @if(in_array(data_get($communication->metadata, 'handled_by'), ['needs_review', 'concern'], true))
                @can('update', $communication)
                    <form method="POST" action="{{ route('communications.mark-handled', $communication->id) }}">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 text-[12px] font-semibold text-white bg-[#E569B6] rounded-xl hover:bg-[#C94A9A]">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                            Mark handled
                        </button>
                    </form>
                @endcan
            @endif
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-[minmax(0,1fr)_320px] gap-5 items-start">
        {{-- Main thread --}}
        <div class="space-y-4">
            <div class="rounded-2xl border border-[#e2e8f0] bg-white overflow-hidden shadow-sm">
                <div class="px-5 py-4 border-b border-[#f1f5f9] flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-[15px] font-bold text-[#0f172a]">
                            {{ $presenter->isWellnessCall() ? 'Monthly wellness call' : ($communication->subject ?: 'Communication thread') }}
                        </h2>
                        <p class="text-[12px] text-[#64748b] mt-1">
                            {{ $at?->format('M j, Y') }} · {{ $at?->format('g:i A') }}
                            @if($presenter->durationLabel())
                                · {{ $presenter->durationLabel() }}
                            @endif
                            @if($presenter->hasArabicTag())
                                · conducted in Arabic by VA
                            @endif
                        </p>
                    </div>
                    @if($presenter->hasArabicTag())
                        <button type="button" @click="bilingual = !bilingual"
                                class="inline-flex items-center rounded-full bg-[#F8F9FB] text-[#E569B6] border border-[#bfdbfe] px-3 py-1 text-[11px] font-bold">
                            Bilingual AR ⇄ EN
                        </button>
                    @endif
                </div>

                <div class="p-5 space-y-4" x-ref="transcriptBlock">
                    @if($presenter->aiSummary())
                        <div class="rounded-xl border border-[#bfdbfe] bg-[#F8F9FB] p-4">
                            <div class="flex items-start gap-3">
                                <span class="w-8 h-8 rounded-lg bg-white border border-[#bfdbfe] flex items-center justify-center text-[#E569B6] shrink-0">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 8V4H8"/><rect width="16" height="12" x="4" y="8" rx="2"/></svg>
                                </span>
                                <div>
                                    <p class="text-[11px] font-bold uppercase tracking-wide text-[#E569B6] mb-1">AI call summary (auto)</p>
                                    <p class="text-[13px] text-[#1e3a8a] leading-relaxed">{{ $presenter->aiSummary() }}</p>
                                </div>
                            </div>
                        </div>
                    @endif

                    @if(count($transcript) > 0)
                        <div class="space-y-3 max-h-[52vh] overflow-y-auto pr-1">
                            @foreach($transcript as $line)
                                @php
                                    $outbound = ($line['direction'] ?? 'in') === 'out';
                                @endphp
                                <div class="flex {{ $outbound ? 'justify-end' : 'justify-start' }}">
                                    <div class="max-w-[85%] rounded-2xl px-4 py-3 {{ $outbound ? 'bg-[#E569B6] text-white rounded-br-md' : 'bg-[#f1f5f9] text-[#0f172a] rounded-bl-md' }}">
                                        <div class="text-[10px] opacity-80 mb-1.5">
                                            {{ $line['sender'] ?? ($outbound ? 'VA' : $presenter->partyName()) }}
                                            · {{ $line['at'] ?? '' }}
                                        </div>
                                        @if(!empty($line['en']))
                                            <p class="text-[13px] leading-relaxed">{{ e($line['en']) }}</p>
                                        @endif
                                        @if($presenter->hasArabicTag() && !empty($line['ar']))
                                            <p class="text-[13px] leading-relaxed mt-1 {{ $outbound ? 'text-blue-100' : 'text-[#64748b]' }}" x-show="bilingual" x-cloak dir="rtl">{{ e($line['ar']) }}</p>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @elseif($canViewBody && $communication->body)
                        <div class="rounded-xl bg-[#f8fafc] border border-[#e2e8f0] p-4">
                            <p class="text-[13px] text-[#334155] whitespace-pre-wrap leading-relaxed">{{ e($communication->body) }}</p>
                        </div>
                    @else
                        <p class="text-[13px] text-[#94a3b8] italic">Message content is not available for your role.</p>
                    @endif

                    @if($audio && $canViewBody)
                        <div id="voicemail-player" class="rounded-xl border border-[#e2e8f0] bg-white p-4">
                            <p class="text-[11px] font-bold uppercase tracking-wide text-[#64748b] mb-2">Voicemail recording</p>
                            <audio controls preload="none" class="w-full" src="{{ route('communications.attachments.download', $audio) }}"></audio>
                        </div>
                    @endif

                    @if($files->isNotEmpty() && $canViewBody)
                        <div class="rounded-xl border border-[#e2e8f0] bg-white divide-y divide-[#f1f5f9]">
                            @foreach($files as $file)
                                <a href="{{ route('communications.attachments.download', $file) }}" class="flex items-center justify-between gap-3 px-4 py-3 text-[13px] text-[#2563eb] font-semibold hover:bg-[#f8fafc]">
                                    <span class="truncate">{{ $file->original_name }}</span>
                                    <span class="text-[11px] text-[#94a3b8] shrink-0">{{ number_format($file->file_size / 1024, 0) }} KB · Download</span>
                                </a>
                            @endforeach
                        </div>
                    @endif

                    @if($thread->count() > 1)
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-wide text-[#64748b] mb-2">Text conversation with this number</p>
                            <div class="space-y-2 max-h-[40vh] overflow-y-auto pr-1">
                                @foreach($thread as $msg)
                                    @php $out = $msg->direction === \App\Models\Communication::DIRECTION_OUTBOUND; @endphp
                                    <div class="flex {{ $out ? 'justify-end' : 'justify-start' }}">
                                        <div class="max-w-[85%] rounded-2xl px-4 py-2.5 {{ $out ? 'bg-[#2563eb] text-white rounded-br-md' : 'bg-[#f1f5f9] text-[#0f172a] rounded-bl-md' }} {{ $msg->id === $communication->id ? 'ring-2 ring-[#93c5fd]' : '' }}">
                                            <p class="text-[13px] leading-relaxed whitespace-pre-wrap">{{ $msg->body }}</p>
                                            <p class="text-[10px] opacity-75 mt-1">{{ ($msg->sent_at ?? $msg->created_at)?->format('M j, g:i A') }}@if($out && $msg->status === \App\Models\Communication::STATUS_FAILED) · not delivered @endif</p>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if($replyPhone)
                        @can('send', \App\Models\Communication::class)
                            <form method="POST" action="{{ route('communications.reply', $communication) }}" class="rounded-xl border border-[#bfdbfe] bg-[#f8fbff] p-4 space-y-3">
                                @csrf
                                <label for="reply-body" class="text-[11px] font-bold uppercase tracking-wide text-[#2563eb]">Reply by text to {{ $replyPhone }}</label>
                                <textarea id="reply-body" name="body" rows="3" maxlength="1000" required
                                          class="w-full rounded-xl border border-[#e2e8f0] bg-white px-3 py-2.5 text-[13px] text-[#0f172a] focus:border-[#2563eb] focus:ring-2 focus:ring-[#dbeafe] outline-none"
                                          placeholder="Type your reply…">{{ old('body') }}</textarea>
                                @error('body') <p class="text-[12px] text-[#dc2626]">{{ $message }}</p> @enderror
                                <button type="submit" class="inline-flex items-center px-4 py-2 text-[12px] font-semibold text-white bg-[#2563eb] rounded-xl hover:bg-[#1d4ed8]">Send reply</button>
                            </form>
                        @endcan
                    @endif
                </div>

                @if($presenter->concernFlagged())
                    <div class="px-5 py-4 border-t border-[#fde68a] bg-[#fffbeb] flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div class="flex items-start gap-2 text-[12px] text-[#92400e]">
                            <svg class="w-4 h-4 shrink-0 mt-0.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
                            <span>AI raised a concern note for your awareness — confirm no follow-up needed, or send a check-in.</span>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            @can('update', $communication)
                                <form method="POST" action="{{ route('communications.mark-handled', $communication->id) }}">
                                    @csrf
                                    <button type="submit" class="px-3 py-1.5 text-[12px] font-semibold rounded-full bg-[#E569B6] text-white hover:bg-[#C94A9A]">Acknowledge — no follow-up needed</button>
                                </form>
                            @endcan
                        </div>
                    </div>
                @endif
            </div>

        </div>

        {{-- Right sidebar --}}
        <aside class="space-y-4 xl:sticky xl:top-4">
            @if($concern)
                <div class="rounded-2xl border border-[#fed7aa] bg-[#fff7ed] p-4">
                    <p class="text-[11px] font-bold uppercase tracking-wide text-[#c2410c] mb-2">AI concern note</p>
                    <p class="text-[13px] text-[#9a3412] leading-relaxed">{{ e($concern['text'] ?? '') }}</p>
                    <div class="mt-3 pt-3 border-t border-[#fed7aa] flex items-center justify-between text-[12px]">
                        <span class="text-[#9a3412]">Billing impact:</span>
                        <span class="inline-flex rounded-full bg-[#ecfdf5] text-[#047857] px-2 py-0.5 text-[10px] font-bold uppercase">{{ e($concern['billing_impact'] ?? 'None') }}</span>
                    </div>
                </div>
            @endif

            @if(count($acknowledgments) > 0)
                <div class="rounded-2xl border border-[#bfdbfe] bg-[#F8F9FB] p-4">
                    <p class="text-[11px] font-bold uppercase tracking-wide text-[#E569B6] mb-3">Monthly acknowledgments</p>
                    <ul class="space-y-2.5">
                        @foreach($acknowledgments as $item)
                            <li class="flex items-center justify-between gap-3 text-[12px]">
                                <span class="text-[#1e40af]">{{ e($item['label'] ?? '') }}</span>
                                <span class="inline-flex items-center gap-1 text-[#047857] font-semibold">
                                    <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
                                    {{ e($item['value'] ?? 'Confirmed') }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @if(count($linkedRecords) > 0)
                <div class="rounded-2xl border border-[#bfdbfe] bg-[#F8F9FB] p-4">
                    <p class="text-[11px] font-bold uppercase tracking-wide text-[#E569B6] mb-3">Linked records</p>
                    <ul class="space-y-2">
                        @foreach($linkedRecords as $record)
                            <li>
                                @if(!empty($record['url']))
                                    <a href="{{ $record['url'] }}" class="flex items-center justify-between gap-2 rounded-lg bg-white/70 border border-[#dce9e4] px-3 py-2.5 text-[12px] font-semibold text-[#C94A9A] hover:bg-white transition">
                                        <span class="truncate">{{ e($record['label'] ?? 'Record') }}</span>
                                        <span class="shrink-0 text-[11px]">{{ ($record['icon'] ?? '') === 'recording' ? 'Play' : 'Open' }} ›</span>
                                    </a>
                                @else
                                    <div class="flex items-center justify-between gap-2 rounded-lg bg-white/40 border border-[#e2e8f0] px-3 py-2.5 text-[12px] font-medium text-[#94a3b8]">
                                        <span class="truncate">{{ e($record['label'] ?? 'Record') }}</span>
                                        <span class="shrink-0 text-[11px]">{{ ($record['icon'] ?? '') === 'recording' ? 'No recording' : '—' }}</span>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="rounded-2xl border border-[#e2e8f0] bg-white p-4 text-[12px] text-[#64748b] space-y-2">
                <div class="flex justify-between"><span>Status</span><span class="font-semibold text-[#0f172a] capitalize">{{ $communication->status }}</span></div>
                <div class="flex justify-between"><span>Direction</span><span class="font-semibold text-[#0f172a] uppercase">{{ $presenter->directionLabel() }}</span></div>
                <div class="flex justify-between"><span>Sender</span><span class="font-semibold text-[#0f172a]">{{ $communication->sender?->name ?? 'System' }}</span></div>
                @if($communication->failure_reason)
                    <div class="pt-2 border-t border-[#f1f5f9] text-[#dc2626]">{{ $communication->failure_reason }}</div>
                @endif
            </div>
        </aside>
    </div>
</div>
@endsection
