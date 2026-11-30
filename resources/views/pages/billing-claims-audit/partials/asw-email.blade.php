@if($claim->isDhs())
@php $aswMail = app(\App\Services\Billing\DhsHomeHelpSubmissionService::class)->preview($claim); @endphp
<div class="rounded-xl border border-[#dce9e4] bg-[#FDF5FA] p-4 space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h4 class="text-[13px] font-semibold text-[#1e40af]">ASW invoice email · Home Help</h4>
            <p class="text-[11px] text-[#64748b] mt-0.5">Manually emailed to the MDHHS Adult Services Worker; payment confirmation posts via Sigma Portal.</p>
        </div>
        @can('update', $claim)
            <form action="{{ route('billing-claims-audit.submit', $claim) }}" method="POST">
                @csrf
                <button type="submit" class="inline-flex items-center px-3 py-1.5 text-[12px] font-semibold text-white bg-[#E569B6] rounded-lg hover:bg-[#C94A9A] transition">
                    {{ $claim->submitted_at ? 'Re-send to ASW' : 'Send to ASW' }}
                </button>
            </form>
        @endcan
    </div>

    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-2 text-[12px]">
        <div>
            <dt class="text-[#94a3b8]">Recipient (ASW)</dt>
            <dd class="font-medium text-[#0f172a]">
                {{ $aswMail['recipient_name'] }}
                @if($aswMail['recipient_email'])
                    <span class="text-[#64748b]">· {{ $aswMail['recipient_email'] }}</span>
                    @if($aswMail['using_default'])<span class="text-[#94a3b8]"> (default)</span>@endif
                @else
                    <span class="text-[#94a3b8]">· no email on file</span>
                @endif
            </dd>
        </div>
        <div>
            <dt class="text-[#94a3b8]">Email status</dt>
            <dd class="font-medium text-[#0f172a]">
                @if($claim->submitted_at)
                    <x-ui.pill variant="green" size="xs">Sent {{ $claim->submitted_at->format('M j, Y') }}</x-ui.pill>
                    <span class="text-[#64748b]"> to {{ $aswMail['recipient_name'] }}</span>
                @else
                    <span class="text-[#64748b]">Not sent yet</span>
                @endif
            </dd>
        </div>
    </dl>

    <div class="rounded-lg border border-[#e2e8f0] bg-white">
        <div class="px-3 py-2 border-b border-[#e2e8f0] text-[11px] text-[#475569]">
            <span class="font-semibold text-[#334155]">Subject:</span> {{ $aswMail['subject'] }}
        </div>
        <pre class="px-3 py-2 text-[11px] leading-relaxed text-[#334155] whitespace-pre-wrap font-sans m-0">{{ $aswMail['body'] }}</pre>
    </div>

    @if($aswMail['simulated'])
        <p class="text-[11px] text-[#64748b]">Demo mode — "Send / Re-send to ASW" records the invoice email and stamps the timeline; no live email is sent to the ASW. Set <span class="font-semibold">AVAILITY_ENV=production</span> and connect Google Workspace to send for real.</p>
    @endif
</div>
@endif
