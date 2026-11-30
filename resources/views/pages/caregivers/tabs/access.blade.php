@php
    use App\Models\CaregiverActivationCode;

    $c = $caregiver;
    $code = $c->currentActivationCode();
    $effStatus = $code?->effectiveStatus();

    $badgeTone = [
        'green' => 'bg-[#ecfdf3] text-[#067647] border-[#d1fadf]',
        'amber' => 'bg-[#fff8eb] text-[#b54708] border-[#fdecc8]',
        'red'   => 'bg-[#fef3f2] text-[#b42318] border-[#fecdca]',
        'gray'  => 'bg-[#f1f5f9] text-[#475569] border-[#e2e8f0]',
    ];

    // CHAMPS automation agent readiness (uses the caregiver's MILogin credentials).
    $hasMiloginId = filled($c->milogin_user_id);
    $hasMiloginPw = filled($c->milogin_password);
    $agentReady = $hasMiloginId && $hasMiloginPw;

    $champsStatus = $c->champs_status ?: 'Pending';
    $champsTone = match (strtolower($champsStatus)) {
        'associated', 'approved' => 'green',
        'pending' => 'amber',
        'denied', 'revoked' => 'red',
        default => 'gray',
    };
    $personalUrl = route('caregivers.show', $c->id).'?tab=personal';
@endphp

<div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
    {{-- Caregiver mobile app access (invite-only activation code) --}}
    <div class="bg-white rounded-[20px] border border-[#e2e8f0] p-6">
        <div class="vcg-ch"><span class="vxp-ic " aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="7" y="2.5" width="10" height="19" rx="2.5"/><path d="M11 18h2"/></svg></span><h3 class="text-base font-bold text-[#0f172a]">Caregiver App Access</h3></div>
        <p class="text-[12px] text-[#64748b] mt-1 mb-4 leading-relaxed">Invite-only. Generate a code; the caregiver enters it in the app to link their account.</p>

        @if($code)
            <div class="rounded-xl border border-[#eef2f9] bg-[#fafcff] px-4 py-3.5">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-[11px] font-bold text-[#94a3b8] uppercase tracking-wider">App access status</span>
                    <span class="px-2.5 py-1 rounded-full border text-[11px] font-bold {{ $badgeTone[$code->statusBadge()] ?? $badgeTone['gray'] }}">{{ $code->statusLabel() }}</span>
                </div>
                @if($effStatus === CaregiverActivationCode::STATUS_PENDING)
                    <div class="mt-3 flex items-center gap-2" x-data="{ copied: false }">
                        <span class="text-[11px] font-bold text-[#94a3b8] uppercase tracking-wider">Code</span>
                        <code class="px-2.5 py-1 rounded-lg bg-[#0f172a] text-white text-[13px] font-mono tracking-widest">{{ $code->code }}</code>
                        <button type="button" @click="navigator.clipboard.writeText('{{ $code->code }}'); copied = true; setTimeout(() => copied = false, 1200)" class="text-[11px] font-bold text-[#E569B6] hover:underline">
                            <span x-show="!copied">Copy</span><span x-show="copied" x-cloak class="text-[#067647]">Copied</span>
                        </button>
                    </div>
                @endif
                <div class="mt-3 grid grid-cols-2 gap-y-1.5 text-[12px]">
                    <span class="text-[#94a3b8]">Issued</span><span class="text-[#0f172a] font-medium text-right">{{ optional($code->issued_at)->format('M j, Y') ?: '—' }}</span>
                    <span class="text-[#94a3b8]">Expires</span><span class="text-[#0f172a] font-medium text-right">{{ optional($code->expires_at)->format('M j, Y') ?: '—' }}</span>
                    @if($code->activated_at)
                        <span class="text-[#94a3b8]">Activated</span><span class="text-[#067647] font-semibold text-right">{{ $code->activated_at->format('M j, Y') }}</span>
                    @endif
                </div>
            </div>

            <div class="mt-4 flex flex-wrap gap-2">
                @if($effStatus === CaregiverActivationCode::STATUS_PENDING)
                    <form method="POST" action="{{ route('caregivers.app-code.resend', ['id' => $c->id, 'code' => $code->id]) }}">
                        @csrf
                        <button type="submit" class="px-3.5 py-2 rounded-[9px] bg-[#E569B6] text-white text-[12px] font-bold hover:bg-[#C94A9A] transition">Re-send code</button>
                    </form>
                    <form method="POST" action="{{ route('caregivers.app-code.revoke', ['id' => $c->id, 'code' => $code->id]) }}">
                        @csrf
                        <button type="submit" class="px-3.5 py-2 rounded-[9px] bg-white text-[#b42318] border border-[#fecdca] text-[12px] font-bold hover:bg-[#fef3f2] transition">Revoke</button>
                    </form>
                @elseif($effStatus === CaregiverActivationCode::STATUS_ACTIVATED)
                    <span class="text-[12px] text-[#067647] font-semibold self-center">App account linked and active.</span>
                @else
                    @if($effStatus === CaregiverActivationCode::STATUS_EXPIRED)
                        <span class="w-full text-[12px] text-[#b54708] mb-1">Previous code expired {{ optional($code->expires_at)->format('M j, Y') }}. Generate a fresh one to re-invite.</span>
                    @endif
                    <form method="POST" action="{{ route('caregivers.app-code.generate', $c->id) }}">
                        @csrf
                        <button type="submit" class="px-3.5 py-2 rounded-[9px] bg-[#E569B6] text-white text-[12px] font-bold hover:bg-[#C94A9A] transition">Generate new code</button>
                    </form>
                @endif
            </div>
        @else
            <div class="rounded-xl border border-dashed border-[#e2e8f0] bg-[#fafcff] px-4 py-5 text-center">
                <p class="text-[12px] text-[#64748b]">No app access code issued yet.</p>
                <form method="POST" action="{{ route('caregivers.app-code.generate', $c->id) }}" class="mt-3 inline-block">
                    @csrf
                    <button type="submit" class="px-4 py-2 rounded-[9px] bg-[#E569B6] text-white text-[12px] font-bold hover:bg-[#C94A9A] transition">Generate app access code</button>
                </form>
            </div>
        @endif
    </div>

    {{-- CHAMPS automation agent — readiness (uses MILogin credentials) --}}
    <div class="bg-white rounded-2xl border border-[#e2e8f0] p-6">
        <div class="flex items-start justify-between gap-3">
            <div class="vcg-ch"><span class="vxp-ic vxp-ic-g" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="7" width="16" height="12" rx="3"/><path d="M12 3v4M9 12h.01M15 12h.01"/></svg></span><h3 class="text-base font-bold text-[#0f172a]">CHAMPS Agent</h3></div>
            <span class="px-2.5 py-1 rounded-full border text-[11px] font-bold {{ $agentReady ? $badgeTone['green'] : $badgeTone['amber'] }}">{{ $agentReady ? 'Ready' : 'Needs credentials' }}</span>
        </div>
        <p class="text-[12px] text-[#64748b] mt-1 mb-4 leading-relaxed">Signs in to CHAMPS with the caregiver’s MILogin to check enrollment and association. Runs only when MILogin is on file.</p>

        <div class="rounded-xl border border-[#eef2f9] bg-[#fafcff] px-4 py-3.5 space-y-2 text-[12px]">
            <div class="flex items-center justify-between gap-3">
                <span class="text-[#94a3b8]">MILogin ID</span>
                <span class="font-semibold {{ $hasMiloginId ? 'text-[#0f172a]' : 'text-[#b54708]' }}">{{ $c->milogin_user_id ?: 'Not on file' }}</span>
            </div>
            <div class="flex items-center justify-between gap-3">
                <span class="text-[#94a3b8]">MILogin password</span>
                <span class="font-semibold {{ $hasMiloginPw ? 'text-[#067647]' : 'text-[#b54708]' }}">{{ $hasMiloginPw ? '•••••• on file' : 'Not on file' }}</span>
            </div>
            <div class="flex items-center justify-between gap-3">
                <span class="text-[#94a3b8]">CHAMPS status</span>
                <span class="px-2 py-0.5 rounded-full border text-[11px] font-bold {{ $badgeTone[$champsTone] }}">{{ $champsStatus }}</span>
            </div>
            <div class="flex items-center justify-between gap-3">
                <span class="text-[#94a3b8]">CHAMPS Provider ID</span>
                <span class="font-semibold {{ filled($c->champs_provider_id) ? 'text-[#0f172a]' : 'text-[#94a3b8]' }}">{{ $c->champs_provider_id ?: '—' }}</span>
            </div>
        </div>

        <div class="mt-4">
            @if($agentReady)
                <p class="text-[12px] text-[#067647] font-semibold">Credentials on file — the agent will run once CHAMPS automation is connected.</p>
            @else
                {{-- Opens the "CHAMPS & Provider" editor on this page (MILogin ID + password live there); falls back to the profile tab when it is not on this page. --}}
                <a href="{{ $personalUrl }}#champs" data-open-section="champs"
                   onclick="var p=document.querySelector('[data-section=champs]'); if(p){ event.preventDefault(); p.scrollIntoView({behavior:'smooth',block:'center'}); var b=p.querySelector('.vxp-edit'); if(b){ b.click(); } }"
                   class="inline-flex px-3.5 py-2 rounded-[9px] bg-[#E569B6] text-white text-[12px] font-bold hover:bg-[#C94A9A] transition">Add MILogin credentials</a>
            @endif
        </div>
    </div>

    {{-- State portal access — caregiver-aware launch links --}}
    <div class="bg-white rounded-2xl border border-[#e2e8f0] p-6 lg:col-span-2">
        <div class="vcg-ch mb-1"><span class="vxp-ic " aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a14 14 0 010 18M12 3a14 14 0 000 18"/></svg></span><h3 class="text-base font-bold text-[#0f172a]">State Portals</h3></div>
        <p class="text-[12px] text-[#64748b] mb-4 leading-relaxed">IDs come from the CHAMPS &amp; Provider card above.</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
            {{-- MILogin --}}
            <div class="rounded-xl border border-[#e2e8f0] px-4 py-3">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-[13px] font-semibold text-[#0f172a]">MILogin (Third Party)</span>
                    <a href="https://milogintp.michigan.gov/" target="_blank" rel="noopener" class="text-[11px] font-bold text-[#E569B6] hover:underline">Open ↗</a>
                </div>
                @if($hasMiloginId)
                    <div class="mt-1.5 flex items-center gap-2" x-data="{ copied: false }">
                        <span class="text-[11px] text-[#94a3b8]">ID</span>
                        <span class="text-[12px] font-semibold text-[#0f172a]">{{ $c->milogin_user_id }}</span>
                        <button type="button" @click="navigator.clipboard.writeText('{{ $c->milogin_user_id }}'); copied = true; setTimeout(() => copied = false, 1200)" class="text-[11px] font-bold text-[#E569B6] hover:underline"><span x-show="!copied">Copy</span><span x-show="copied" x-cloak class="text-[#067647]">Copied</span></button>
                    </div>
                @else
                    <p class="mt-1.5 text-[11px] font-semibold text-[#b54708]">No MILogin ID on file</p>
                @endif
            </div>
            {{-- CHAMPS --}}
            <div class="rounded-xl border border-[#e2e8f0] px-4 py-3">
                <div class="flex items-center justify-between gap-3">
                    <span class="text-[13px] font-semibold text-[#0f172a]">CHAMPS provider portal</span>
                    <a href="https://www.michigan.gov/mdhhs/doing-business/providers/champs" target="_blank" rel="noopener" class="text-[11px] font-bold text-[#E569B6] hover:underline">Open ↗</a>
                </div>
                <div class="mt-1.5 flex flex-wrap items-center gap-2">
                    @if(filled($c->champs_provider_id))
                        <span class="text-[11px] text-[#94a3b8]">Provider ID</span>
                        <span class="text-[12px] font-semibold text-[#0f172a]">{{ $c->champs_provider_id }}</span>
                    @else
                        <span class="text-[11px] font-semibold text-[#b54708]">No Provider ID on file</span>
                    @endif
                    <span class="px-2 py-0.5 rounded-full border text-[10px] font-bold {{ $badgeTone[$champsTone] }}">{{ $champsStatus }}</span>
                </div>
            </div>
        </div>
    </div>
</div>