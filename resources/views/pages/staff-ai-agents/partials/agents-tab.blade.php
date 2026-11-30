@php
    $pausedByKill = (array) \App\Support\Access::setting('agents.paused_by_kill_switch', []);
    $canKill = auth()->user()?->isSuperAdmin()
        || auth()->user()?->role === \App\Models\User::ROLE_ADMIN
        || auth()->user()?->hasPermission('manage_ai_agents');
    $connected = $agents->filter(function ($a) {
        $m = \App\Models\AiAgent::where('slug', $a['slug'])->first();

        return $m && $m->user_id && \Illuminate\Support\Facades\DB::table('personal_access_tokens')
            ->where('tokenable_type', \App\Models\User::class)
            ->where('tokenable_id', $m->user_id)
            ->whereNotNull('last_used_at')
            ->exists();
    })->count();
@endphp

{{-- Connection / kill-switch band --}}
<div class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-gradient-to-br from-[#3f1830] to-[#C94A9A] px-4 py-3.5 text-[13px] text-[#d6ece7]">
    <div>
        <b class="text-white">{{ $connected }} of {{ $agents->count() }} connected.</b>
        The AWS jobs connect at production go-live using each agent’s key. Until then nothing runs.
    </div>
    @if($canKill)
        <form method="POST" action="{{ route('staff.agents.pause-all') }}"
              x-data
              x-on:submit="if(!$el.dataset.ok){ $event.preventDefault(); $el.dataset.ok=1; $el.querySelector('button').textContent='Click again to confirm'; }">
            @csrf
            @if(count($pausedByKill))
                <input type="hidden" name="resume" value="1">
                <button type="submit"
                        class="rounded-lg border border-[#9fd1c7] px-3 py-1.5 text-[13px] font-semibold text-[#FDF5FA] hover:bg-white/10 transition-colors">
                    Resume all agents
                </button>
            @else
                <button type="submit"
                        class="rounded-lg border border-[#f0b7b0] px-3 py-1.5 text-[13px] font-semibold text-[#ffe1dc] hover:bg-white/10 transition-colors">
                    Pause all agents
                </button>
            @endif
        </form>
    @endif
</div>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-3.5">
    @foreach($agents as $agent)
        @include('pages.staff-ai-agents.partials.agent-card', ['agent' => $agent])
    @endforeach

    {{-- Serenity Cares-owned (runs in-app; not an AWS orchestrator agent) --}}
    <a href="{{ route('staff.id-photo-agent') }}"
       class="block bg-white border border-[#e2e8f0] rounded-xl p-4 hover:border-[#F5C6E4] transition group">
        <div class="flex items-start gap-3 mb-3">
            <div class="w-11 h-11 rounded-[11px] bg-[#FDF5FA] border border-[#F5C6E4] flex items-center justify-center text-[#3f1830] shrink-0">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <rect x="3" y="4" width="18" height="16" rx="2"/>
                    <circle cx="9" cy="10" r="2.5"/>
                    <path d="M14 8h4M14 12h4M7 16h10"/>
                </svg>
            </div>
            <div class="min-w-0 flex-1">
                <h3 class="text-[14.5px] font-semibold text-[#0F172A] leading-tight">ID Photo agent</h3>
                <p class="text-[11.5px] text-[#94a3b8] mt-0.5">Serenity Cares · front ID → chart photo</p>
            </div>
            <span class="shrink-0 text-[10.5px] font-bold px-2 py-1 rounded-full bg-[#d1fae5] text-[#065f46]">On</span>
        </div>
        <ul class="text-[12.5px] text-[#46615c] space-y-1 mb-3 border-t border-[#f1f5f9] pt-2.5">
            <li>Finds front IDs on client &amp; caregiver charts</li>
            <li>Crops the portrait and sets the profile icon</li>
            <li>Keeps a run history (no AWS / no approval queue)</li>
        </ul>
        <div class="flex items-center justify-between pt-2.5 border-t border-[#f1f5f9] text-[11.5px] text-[#64748b]">
            <span class="inline-flex items-center gap-1.5">
                <i class="inline-block w-1.5 h-1.5 rounded-full bg-[#E569B6]"></i>
                Runs in Serenity Cares
            </span>
            <span class="text-[#E569B6] font-semibold group-hover:underline">Open ›</span>
        </div>
    </a>
</div>
