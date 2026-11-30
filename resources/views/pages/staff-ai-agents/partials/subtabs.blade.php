@props(['tab', 'agentCount', 'staffCount'])

@php
    $tabs = [
        'agents' => ['label' => 'AI Agents', 'count' => $agentCount],
        'staff' => ['label' => 'Staff', 'count' => $staffCount],
        'activity' => [
            'label' => 'Agent activity',
            // proposals from the agents that are waiting for a person to approve them
            'count' => \App\Models\AgentAction::query()
                ->where('organization_id', auth()->user()?->organization_id)
                ->where('outcome', \App\Models\AgentAction::OUTCOME_PENDING_REVIEW)
                ->count(),
        ],
    ];
@endphp

<div class="flex gap-1 border-b border-[#e2e8f0] mb-5">
    @foreach($tabs as $key => $meta)
        <a href="{{ $key === 'activity' ? route('staff.agents.activity') : route('staff.index', ['tab' => $key]) }}"
           class="px-4 py-2.5 text-[13.5px] font-semibold border-b-2 transition -mb-px {{ $tab === $key ? 'text-[#E569B6] border-[#E569B6]' : 'text-[#64748b] border-transparent hover:text-[#334155]' }}">
            {{ $meta['label'] }}
            @if($meta['count'] !== null)
                <span class="ml-1 text-[11px] {{ $tab === $key ? 'text-[#E569B6]' : 'text-[#94a3b8]' }}">{{ $meta['count'] }}</span>
            @endif
        </a>
    @endforeach
</div>
