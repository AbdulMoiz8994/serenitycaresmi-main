@extends('layouts.app')

@section('content')
<div class="space-y-6">
    @if(session('success'))
        <x-ui.alert variant="success">{{ session('success') }}</x-ui.alert>
    @endif
    @if(session('error'))
        <x-ui.alert variant="danger">{{ session('error') }}</x-ui.alert>
    @endif

    <div class="min-w-0">
        <h1 class="text-[28px] font-extrabold text-[#0f172a] tracking-tight leading-tight">Staff &amp; AI Agents</h1>
        <p class="text-[13px] text-[#64748b] mt-1.5">
            Agent activity · everything the AI agents wrote into the platform. Findings appear as notes straight away;
            changes to real data wait here for your approval.
        </p>
    </div>

    @include('pages.staff-ai-agents.partials.subtabs', [
        'tab' => 'activity',
        'agentCount' => \App\Models\AiAgent::query()->where('organization_id', auth()->user()?->organization_id)->count(),
        'staffCount' => \App\Models\User::query()->where('organization_id', auth()->user()?->organization_id)->where('role', '!=', \App\Models\User::ROLE_AI_AGENT)->count(),
    ])

    <div class="flex flex-wrap gap-2">
        @foreach($filters as $key)
            <a href="{{ route('staff.agents.activity', ['status' => $key]) }}"
               class="px-3 py-1.5 rounded-full text-[12.5px] font-semibold border {{ $filter === $key ? 'bg-[#2563eb] text-white border-[#2563eb]' : 'bg-white text-[#475569] border-[#e2e8f0] hover:bg-[#f8fafc]' }}">
                {{ ['pending' => 'Needs approval', 'applied' => 'Applied', 'recorded' => 'Logged only', 'rejected' => 'Rejected', 'failed' => 'Failed'][$key] }}
                <span class="ml-1 opacity-80">{{ $counts[['pending' => 'pending_review'][$key] ?? $key] ?? 0 }}</span>
            </a>
        @endforeach
    </div>

    <div class="bg-white border border-[#e2e8f0] rounded-xl overflow-hidden">
        @if($actions->isEmpty())
            <p class="p-6 text-[13.5px] text-[#64748b]">Nothing here.</p>
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full text-[13px]">
                    <thead class="bg-[#f8fafc] text-left text-[11.5px] uppercase tracking-wide text-[#64748b]">
                        <tr>
                            <th class="px-4 py-3">When</th>
                            <th class="px-4 py-3">Agent</th>
                            <th class="px-4 py-3">About</th>
                            <th class="px-4 py-3">What it wrote</th>
                            <th class="px-4 py-3">Result</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#e2e8f0]">
                        @foreach($actions as $action)
                            @php
                                $who = $action->subject_type === 'client'
                                    ? ($clients[$action->subject_id] ?? null)
                                    : ($caregivers[$action->subject_id] ?? null);
                                $name = $who ? trim($who->first_name.' '.$who->last_name) : null;
                            @endphp
                            <tr class="align-top">
                                <td class="px-4 py-3 whitespace-nowrap text-[#475569]">{{ $action->created_at?->format('M j, g:i A') }}</td>
                                <td class="px-4 py-3 font-semibold text-[#0f172a]">{{ $action->agent ?: '—' }}</td>
                                <td class="px-4 py-3">
                                    @if($name)
                                        @if($action->subject_type === 'client')
                                            <a class="text-[#2563eb] hover:underline" href="{{ route('clients.show', $action->subject_id) }}">{{ $name }}</a>
                                        @else
                                            {{ $name }}
                                        @endif
                                        <div class="text-[11.5px] text-[#94a3b8]">{{ $action->subject_type }}</div>
                                    @else
                                        <span class="text-[#64748b]">{{ $action->record_key }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 max-w-[420px]">
                                    <div class="font-semibold text-[#0f172a]">{{ str_replace('_', ' ', $action->table_name) }}</div>
                                    <div class="text-[12px] text-[#475569] break-words">
                                        {{ collect($action->fields ?? [])->map(fn ($v, $k) => $k.': '.(is_scalar($v) ? $v : json_encode($v)))->take(6)->implode(' · ') }}
                                    </div>
                                    @if($action->table_name === 'files')
                                        <a class="text-[12px] text-[#2563eb] hover:underline" href="{{ route('staff.agents.activity.file', $action) }}">Download file</a>
                                    @endif
                                    @if($action->apply_error)
                                        <div class="text-[12px] text-[#b45309] mt-1">{{ $action->apply_error }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    @php
                                        $tone = match($action->outcome) {
                                            'applied' => 'bg-[#dcfce7] text-[#166534]',
                                            'pending_review' => 'bg-[#fef3c7] text-[#92400e]',
                                            'rejected' => 'bg-[#f1f5f9] text-[#475569]',
                                            'failed' => 'bg-[#fee2e2] text-[#991b1b]',
                                            default => 'bg-[#e0f2fe] text-[#075985]',
                                        };
                                        $label = ['pending_review' => 'Needs approval', 'recorded' => 'Logged only'][$action->outcome] ?? ucfirst($action->outcome);
                                    @endphp
                                    <span class="inline-block px-2 py-0.5 rounded-full text-[11.5px] font-semibold {{ $tone }}">{{ $label }}</span>
                                    @if($action->reviewed_at)
                                        <div class="text-[11.5px] text-[#94a3b8] mt-1">{{ $action->reviewer?->name }} · {{ $action->reviewed_at->format('M j') }}</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    @if($action->outcome === 'pending_review' && auth()->user()?->hasPermission('manage_ai_agents'))
                                        <form method="POST" action="{{ route('staff.agents.activity.approve', $action) }}" class="inline">
                                            @csrf
                                            <button class="h-8 px-3 rounded-lg bg-[#2563eb] text-white text-[12.5px] font-semibold hover:bg-[#1d4ed8]">Approve</button>
                                        </form>
                                        <form method="POST" action="{{ route('staff.agents.activity.reject', $action) }}" class="inline ml-1">
                                            @csrf
                                            <button class="h-8 px-3 rounded-lg border border-[#e2e8f0] text-[#475569] text-[12.5px] font-semibold hover:bg-[#f8fafc]">Reject</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-4">{{ $actions->links() }}</div>
        @endif
    </div>
</div>
@endsection
