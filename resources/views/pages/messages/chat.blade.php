@extends('layouts.app')

@section('content')
    <x-common.page-breadcrumb pageTitle="Chat with {{ $receiver->name ?? $contact->name ?? 'Contact' }}" />

    @php
        $peer = $receiver ?? $contact;
    @endphp

    <div class="flex flex-col h-[calc(100vh-250px)] max-w-5xl mx-auto bg-white rounded-2xl shadow-[0_1px_3px_rgba(15,23,42,0.04)] border border-gray-100 overflow-hidden bg-white border-gray-100">
        <!-- Chat Header -->
        <div class="p-4 border-b border-gray-50 flex items-center justify-between dark:border-white/[0.02]">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 flex items-center justify-center bg-[#E569B6]/10 text-[#E569B6] rounded-full font-bold">
                    {{ strtoupper(substr($peer->name ?? '?', 0, 1)) }}
                </div>
                <div>
                    <h4 class="font-bold text-gray-800 text-[#0F172A]">{{ $peer->name }}</h4>
                    <span class="text-[10px] text-green-500 font-bold uppercase">Online Now</span>
                </div>
            </div>
            <a href="{{ route('messages.index') }}" class="text-xs text-gray-500 hover:text-[#E569B6]">Back to Contacts</a>
        </div>

        <!-- Messages Area -->
        <div class="flex-1 overflow-y-auto p-6 space-y-4 bg-gray-50/50 dark:bg-transparent">
            @forelse($messages as $msg)
                <div class="flex {{ $msg->sender_id === auth()->id() ? 'justify-end' : 'justify-start' }}">
                    <div class="max-w-[70%] p-3.5 {{ $msg->sender_id === auth()->id() ? 'bg-[#E569B6] text-white rounded-2xl rounded-tr-none' : 'bg-white border border-gray-100 text-gray-800 rounded-2xl rounded-tl-none dark:bg-gray-800 dark:border-white/5 dark:text-white' }} shadow-sm">
                        <p class="text-sm leading-relaxed">{{ $msg->content }}</p>
                        <div class="mt-1.5 flex items-center justify-end gap-1 text-[9px] {{ $msg->sender_id === auth()->id() ? 'text-white/70' : 'text-gray-400' }}">
                            {{ $msg->created_at->format('h:i A') }}
                            @if($msg->sender_id === auth()->id())
                                <svg class="w-3 h-3 {{ $msg->read_at ? 'text-white' : 'text-white/40' }}" fill="currentColor" viewBox="0 0 20 20"><path d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z"></path></svg>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="flex flex-col items-center justify-center h-full text-center">
                    <p class="text-gray-400 italic text-sm">This is the start of your secure conversation.</p>
                </div>
            @endforelse
        </div>

        <!-- Input Area -->
        <div class="p-4 border-t border-gray-50 dark:border-white/[0.02]">
            <form action="{{ route('messages.store') }}" method="POST" class="flex gap-2">
                @csrf
                <input type="hidden" name="receiver_id" value="{{ $peer->id }}">
                <input type="text" name="content" autocomplete="off" required 
                       class="flex-1 p-3 bg-gray-50 border border-gray-100 rounded-xl focus:ring-2 focus:ring-[#E569B6] focus:border-[#E569B6] dark:bg-gray-900/50 border-gray-100" 
                       placeholder="Type your message here...">
                <button type="submit" class="px-6 bg-[#E569B6] text-white rounded-xl font-bold hover:bg-[#C94A9A] transition-all shadow-lg shadow-[#E569B6]/20">
                    Send
                </button>
            </form>
        </div>
    </div>
@endsection
