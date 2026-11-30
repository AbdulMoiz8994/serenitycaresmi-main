@php
    $lockedRules = $presenter['lockedRules'] ?? [];
@endphp

<div class="st-card">
    <h2>Fleet-wide limits</h2>
    <p class="d">Apply to every AI agent. Each agent's own settings (autonomy, scope, logins) live on the AI Agents tab.</p>
    <div class="st-row">
        <div><b>Miss-rate ceiling</b><small>An agent above this is paused and you're alerted</small></div>
        <div style="display:flex;align-items:center;gap:8px">
            <input type="number" step="0.1" min="0.1" max="100" name="automation[miss_rate_ceiling]" data-label="Miss-rate ceiling (%)" value="{{ old('automation.miss_rate_ceiling', $settings['automation.miss_rate_ceiling']) }}" class="{{ $settingsInput }} max-w-[110px]">
            <span style="color:#5f716d;font-weight:700">%</span>
        </div>
    </div>
    <div class="st-row">
        <div><b>Approval above</b><small>Claims or pay above this amount always wait for you</small></div>
        <div style="display:flex;align-items:center;gap:8px">
            <span style="color:#5f716d;font-weight:700">$</span>
            <input type="number" min="0" name="automation[approval_threshold]" data-label="Approval above ($)" value="{{ old('automation.approval_threshold', $settings['automation.approval_threshold']) }}" class="{{ $settingsInput }} max-w-[150px]">
        </div>
    </div>
    <div class="st-row">
        <div><b>Who approves</b><small>Set on the Staff tab</small></div>
        <div>You approve. The Office Manager can approve only while Away mode is on. <a href="{{ route('staff.index', ['tab' => 'staff']) }}" style="color:#E569B6;font-weight:700">Staff tab ›</a></div>
    </div>
</div>

<div class="st-card">
    <h2>Hard rules</h2>
    <p class="d">Agents can never override these. They are part of the system, not switches.</p>
    @foreach($lockedRules as $rule)
        <div class="st-row"><div><b>{{ $rule['label'] }}</b>@if(! empty($rule['hint']))<small>{{ $rule['hint'] }}</small>@endif</div><div><span class="st-chip">Always on</span></div></div>
    @endforeach
</div>
