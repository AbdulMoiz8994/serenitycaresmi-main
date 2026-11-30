@if($claim->usesClaimMd())
@php $claimMdConnected = app(\App\Services\Billing\ClaimMdClient::class)->isConfigured(); @endphp
<div class="rounded-xl border border-[#dce9e4] bg-[#FDF5FA] p-4 space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h4 class="text-[13px] font-semibold text-[#1e40af]">Claim.MD claim status &amp; ERA</h4>
            <p class="text-[11px] text-[#64748b] mt-0.5">Clearinghouse response poll (837P) + ERA/835 payment reconciliation for this MICH claim.</p>
        </div>
        @can('update', $claim)
            @if($claimMdConnected)
                <form action="{{ route('billing-claims-audit.refresh-claimmd-status.claim', $claim) }}" method="POST">
                    @csrf
                    <button type="submit" class="inline-flex items-center px-3 py-1.5 text-[12px] font-semibold text-white bg-[#E569B6] rounded-lg hover:bg-[#C94A9A] transition">
                        Check Claim.MD status
                    </button>
                </form>
            @else
                <a href="{{ route('settings.api-keys') }}" class="inline-flex items-center px-3 py-1.5 text-[12px] font-semibold text-[#E569B6] bg-white border border-[#bfdbfe] rounded-lg hover:bg-[#F8F9FB] transition">
                    Connect Claim.MD
                </a>
            @endif
        @endcan
    </div>

    @unless($claimMdConnected)
        <p class="text-[11px] text-[#64748b]">
            Claim.MD is not connected. Add your <span class="font-semibold">AccountKey</span> in
            <span class="font-semibold">Settings → Credential Vault</span> to enable 837P submission,
            status polling, and ERA reconciliation. Until then this claim stays in prepare-only mode.
        </p>
    @endunless

    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-2 text-[12px]">
        <div>
            <dt class="text-[#94a3b8]">Claim.MD status</dt>
            <dd class="font-medium text-[#0f172a]">
                @if($claim->claimmd_status)
                    <x-ui.pill variant="blue" size="xs">{{ $claim->claimMdStatusLabel() }}</x-ui.pill>
                @else
                    <span class="text-[#64748b]">Not checked yet</span>
                @endif
            </dd>
        </div>
        <div>
            <dt class="text-[#94a3b8]">Response ID</dt>
            <dd class="font-medium text-[#0f172a] font-mono text-[11px]">{{ $claim->claimmd_reference_id ?? '—' }}</dd>
        </div>
        <div>
            <dt class="text-[#94a3b8]">ERA ID</dt>
            <dd class="font-medium text-[#0f172a] font-mono text-[11px]">{{ $claim->claimmd_era_id ?? '—' }}</dd>
        </div>
        <div>
            <dt class="text-[#94a3b8]">Last checked</dt>
            <dd class="font-medium text-[#0f172a]">{{ $claim->claimmd_status_checked_at?->format('M j, Y g:i A') ?? '—' }}</dd>
        </div>
    </dl>
</div>
@endif
