@php
    $sum = isset($agentModel) && $agentModel ? app(\App\Services\AgentInboxService::class)->agentSummary($agentModel) : null;
    $seen = $sum['last_seen'] ?? null;
    $live = $seen && $seen->gt(now()->subHours(2));
    $apiBase = url('/api/agent/v1');
@endphp
@if($sum)
<div class="rounded-xl border border-[#e2e8f0] bg-white p-4" style="display:flex;flex-direction:column;gap:12px">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
        <h4 class="text-[12px] font-bold uppercase tracking-wide text-[#64748b]" style="margin:0">Connection</h4>
        <span style="display:inline-flex;align-items:center;gap:6px;font-size:11.5px;font-weight:700;border-radius:999px;padding:2px 9px;{{ $live ? 'background:#e8f5ec;color:#E569B6' : ($sum['connected'] ? 'background:#fdf3de;color:#8a6516' : 'background:#eef1f4;color:#334155') }}">
            <span style="width:6px;height:6px;border-radius:50%;background:currentColor"></span>{{ $live ? 'Reporting' : ($sum['connected'] ? 'Quiet' : 'Not connected') }}
        </span>
    </div>
    <dl class="space-y-2 text-[12.5px]" style="margin:0">
        <div class="flex justify-between gap-2"><dt class="text-[#94a3b8]">Last seen</dt><dd class="font-semibold text-[#0f172a]">{{ $seen ? $seen->diffForHumans() : '—' }}</dd></div>
        <div class="flex justify-between gap-2"><dt class="text-[#94a3b8]">Token issued</dt><dd class="font-semibold text-[#0f172a]">{{ $sum['token_created'] ? $sum['token_created']->timezone(config('app.timezone'))->format('M j, Y') : 'Not yet' }}</dd></div>
        <div class="flex justify-between gap-2"><dt class="text-[#94a3b8]">Actions this week</dt><dd class="font-semibold text-[#0f172a]">{{ $sum['week_total'] }}</dd></div>
        <div class="flex justify-between gap-2"><dt class="text-[#94a3b8]">Instant decisions</dt><dd class="font-semibold text-[#0f172a]">{{ app(\App\Services\AgentNotifier::class)->webhookEnabled() ? 'On (webhook)' : 'Off — agent checks' }}</dd></div>
        <div class="flex justify-between gap-2"><dt class="text-[#94a3b8]">Slack approvals</dt><dd class="font-semibold text-[#0f172a]">{{ app(\App\Services\AgentNotifier::class)->slackEnabled() ? 'On' : 'Not set up' }}</dd></div>
        <div class="flex justify-between gap-2"><dt class="text-[#94a3b8]">Open tasks</dt><dd class="font-semibold text-[#0f172a]"><a href="{{ route('tasks') }}" class="text-[#E569B6] hover:underline">{{ $sum['open_tasks'] }}</a></dd></div>
    </dl>

    <div>
        <p class="text-[12px] font-semibold text-[#0f172a]" style="margin:0 0 6px">Waiting on you · {{ $sum['waiting'] }}</p>
        @forelse($sum['waiting_items'] as $w)
            <a href="{{ route('workflow-queues', ['item' => $w['slug']]) }}" class="flex justify-between gap-2 text-[12.5px] py-1.5 border-t border-[#f1f5f9] hover:text-[#E569B6]" style="text-decoration:none;color:#0f172a">
                <span class="truncate">{{ $w['title'] }}</span>
                <span style="font-family:ui-monospace,Menlo,monospace;font-size:11px;color:{{ $w['sla']['tone'] === 'now' ? '#b42318' : '#64748b' }};white-space:nowrap">{{ \Illuminate\Support\Str::after($w['sla']['label'], 'Due in ') }}</span>
            </a>
        @empty
            <p class="text-[12px] text-[#94a3b8]" style="margin:0">Nothing right now.</p>
        @endforelse
    </div>

    <details class="text-[12px]">
        <summary class="cursor-pointer font-semibold text-[#E569B6]">How the agent connects</summary>
        <div style="margin-top:8px;display:flex;flex-direction:column;gap:6px;color:#334155">
            <p style="margin:0">Give the agent its token (Regenerate API token below; shown once). It sends <code>Authorization: Bearer &lt;token&gt;</code> to:</p>
            <code class="block break-all" style="background:#f7faf9;border:1px solid #e3eae7;border-radius:6px;padding:6px 8px;font-size:11px">{{ $apiBase }}</code>
            <ul style="margin:0;padding-left:16px;font-family:ui-monospace,Menlo,monospace;font-size:10.5px;line-height:1.7">
                <li>GET /me · POST /heartbeat</li>
                <li>POST /activity</li>
                <li>POST /queue-items · GET /queue-items/{id}</li>
                <li>GET /decisions?since=</li>
                <li>GET /tasks · POST /tasks/{id}/claim · /complete</li>
            </ul>
            <p style="margin:0">Paused or turned-off agents are refused until you turn them back on.</p>
        </div>
    </details>
</div>
@endif