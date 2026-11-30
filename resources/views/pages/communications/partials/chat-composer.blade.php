<div class="flex items-center gap-2 rounded-2xl border border-[#e2e8f0] bg-white px-3 py-2 shadow-[0_1px_2px_rgba(15,23,42,0.04)]">
    <button type="button" @click="showMessage = true" class="w-8 h-8 rounded-lg text-[#94a3b8] hover:bg-[#f8fafc] flex items-center justify-center" aria-label="Attach" title="Attach from compose">
        <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m21.44 11.05-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
    </button>
    <button type="button" @click="insertMention()" class="w-8 h-8 rounded-lg text-[#94a3b8] hover:bg-[#f8fafc] flex items-center justify-center" aria-label="Insert link or mention">
        <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/></svg>
    </button>
    <button type="button" @click="insertMention()" class="w-8 h-8 rounded-lg text-[#94a3b8] hover:bg-[#f8fafc] flex items-center justify-center" aria-label="Mention">
        <span class="text-[15px] font-bold leading-none">@</span>
    </button>
    <textarea name="body" rows="1" required x-model="composerBody" x-ref="composer"
              @keydown.enter.prevent="if (!$event.shiftKey) { if (composerBody.trim()) $refs.chatForm.submit() }"
              placeholder="Type your message here..."
              class="flex-1 resize-none border-0 bg-transparent py-2 text-[13px] text-[#0F172A] placeholder-[#94a3b8] focus:ring-0 outline-none max-h-32"></textarea>
    <div class="relative" @click.away="emojiOpen = false">
        <button type="button" @click="emojiOpen = !emojiOpen" class="w-8 h-8 rounded-lg text-[#94a3b8] hover:bg-[#f8fafc] flex items-center justify-center" aria-label="Emoji">
            <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><line x1="9" x2="9.01" y1="9" y2="9"/><line x1="15" x2="15.01" y1="9" y2="9"/></svg>
        </button>
        <div x-show="emojiOpen" x-cloak class="absolute bottom-10 right-0 rounded-xl border border-[#e2e8f0] bg-white shadow-xl p-2 grid grid-cols-6 gap-1 z-20">
            <template x-for="emoji in emojis" :key="emoji">
                <button type="button" class="w-8 h-8 rounded-lg hover:bg-[#f8fafc] text-base" @click="insertEmoji(emoji)" x-text="emoji"></button>
            </template>
        </div>
    </div>
    <button type="submit" :disabled="!composerBody.trim()" class="w-10 h-10 rounded-full bg-[#E569B6] text-white flex items-center justify-center hover:bg-[#C94A9A] disabled:opacity-40 disabled:cursor-not-allowed" aria-label="Send">
        <svg class="w-[18px] h-[18px]" viewBox="0 0 24 24" fill="currentColor"><path d="M2.01 21 23 12 2.01 3 2 10l15 2-15 2z"/></svg>
    </button>
</div>
