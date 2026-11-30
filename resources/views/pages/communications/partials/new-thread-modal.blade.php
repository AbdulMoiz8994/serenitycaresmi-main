<div x-show="showSecure" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true">
    <div class="absolute inset-0 bg-[#0F172A]/50" @click="showSecure = false"></div>
    <div class="relative z-10 w-full max-w-lg rounded-2xl border border-[#e2e8f0] bg-white p-6 shadow-xl">
        <h3 class="text-[18px] font-extrabold text-[#0F172A] mb-1">New secure thread</h3>
        <p class="text-[12px] text-[#64748b] mb-4">HIPAA-safe messaging for office staff and caregivers.</p>
        <form method="POST" action="{{ route('communications.secure-messages.store') }}" class="space-y-3">
            @csrf
            <input type="hidden" name="inbox" value="1">
            <input type="text" name="subject" required placeholder="Subject" class="w-full rounded-xl border border-[#e2e8f0] px-3.5 py-2.5 text-[13px] outline-none focus:border-[#E569B6]">
            <textarea name="body" rows="4" required placeholder="Type your message here..." class="w-full rounded-xl border border-[#e2e8f0] px-3.5 py-2.5 text-[13px] outline-none focus:border-[#E569B6]"></textarea>
            <label class="block text-[10px] font-bold uppercase tracking-wider text-[#64748b]">Participants</label>
            <select name="participant_ids[]" multiple required class="w-full rounded-xl border border-[#e2e8f0] min-h-[120px] text-[13px]">
                @foreach($staffUsers as $user)
                    <option value="{{ $user->id }}">{{ $user->name }}{{ $user->role ? ' · '.$user->role : '' }}</option>
                @endforeach
            </select>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" @click="showSecure = false" class="rounded-xl border border-[#e2e8f0] px-4 py-2 text-[12px] font-semibold text-[#475569]">Cancel</button>
                <button type="submit" class="rounded-full bg-[#E569B6] text-white px-4 py-2 text-[12px] font-semibold">Create</button>
            </div>
        </form>
    </div>
</div>
