<div x-show="showLogCall" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true">
    <div class="absolute inset-0 bg-[#0F172A]/50" @click="showLogCall = false"></div>
    <div class="relative z-10 w-full max-w-lg">
        <button type="button" @click="showLogCall = false" class="absolute -top-2 -right-2 z-10 w-8 h-8 rounded-full bg-white border border-[#e2e8f0] text-[#64748b]">&times;</button>
        @include('pages.communications.partials.manual-log-form')
    </div>
</div>
