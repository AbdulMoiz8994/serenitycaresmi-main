@php
    $sign = \App\Support\Access::signIn();
    $modeLabel = ['app' => 'Authenticator app', 'code' => 'Code by email or text', 'off' => 'Password only'][$sign['mode']] ?? 'Authenticator app';
    $checks = \App\Support\GoLiveChecks::all();
    $retentionYears = app(\App\Services\GlobalSettingsService::class)->retentionYears();
    $timeout = (int) old('security.session_timeout_minutes', $settings['security.session_timeout_minutes'] ?? 60);
    $reauth = (int) old('security.reauth_minutes', $settings['security.reauth_minutes'] ?? 10);
    $upload = (int) old('uploads.max_file_size_kb', $settings['uploads.max_file_size_kb'] ?? 10240);
    $recent = \Illuminate\Support\Facades\DB::table('activity_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')
        ->where(function ($q) {
            $q->where('a.action', 'like', '%login%')->orWhere('a.action', 'like', '%logged%')->orWhere('a.action', 'like', '%2FA%')->orWhere('a.action', 'like', '%sign%')->orWhere('a.description', 'like', '%logged into%');
        })
        ->select('a.action', 'a.description', 'a.created_at', 'u.name as user_name')->orderByDesc('a.id')->limit(8)->get();
@endphp

<div class="st-card">
    <h2>Go-live checks</h2>
    <p class="d">Read from the live system every time this page opens.</p>
    <div class="st-tw"><table class="st-table">
        <thead><tr><th>Check</th><th style="width:44%">Status</th></tr></thead>
        <tbody>
        @foreach($checks as $c)
            <tr><td>{{ $c['label'] }}</td><td><span class="st-chip {{ $c['ok'] ? 'ok' : 'bad' }}">{{ $c['ok'] ? 'OK' : 'Fix' }}</span> <span style="color:#5f716d;font-size:12.5px">{{ $c['ok'] ? '' : $c['detail'] }}</span></td></tr>
        @endforeach
        </tbody>
    </table></div>
</div>

<div class="st-card">
    <h2>Sign-in &amp; sessions</h2>
    <p class="d">How people sign in is set on the Staff tab, next to the people it applies to.</p>

    <div class="st-row">
        <div><b>Sign-in</b><small>Set on Staff › Sign-in security</small></div>
        <div>{{ $modeLabel }}@if($sign['mode'] !== 'off') · {{ $sign['every_login'] ? 'code at every sign-in' : 'remembers a device for 30 days' }} · {{ $sign['lockout'] ? 'lock after 5 wrong codes' : 'no lockout' }}@endif
            <a href="{{ route('staff.index', ['tab' => 'staff']) }}" style="color:#E569B6;font-weight:700;margin-left:6px">Change on Staff tab ›</a></div>
    </div>
    <div class="st-row">
        <div><b>Sign out after inactivity</b><small>Applies to every office user</small></div>
        <div>
            <select name="security[session_timeout_minutes]" class="{{ $settingsSelect }} max-w-[220px]">
                @foreach([15 => '15 minutes', 30 => '30 minutes', 60 => '1 hour', 120 => '2 hours', 240 => '4 hours'] as $v => $l)
                    <option value="{{ $v }}" @selected($timeout === $v)>{{ $l }}</option>
                @endforeach
                @if(! in_array($timeout, [15, 30, 60, 120, 240], true))<option value="{{ $timeout }}" selected>{{ $timeout }} minutes</option>@endif
            </select>
        </div>
    </div>
    <div class="st-row">
        <div><b>Ask for the code again to save</b><small>How long one authenticator code unlocks the locked Settings sections</small></div>
        <div>
            <select name="security[reauth_minutes]" class="{{ $settingsSelect }} max-w-[220px]">
                @foreach([10 => '10 minutes', 5 => '5 minutes', 15 => '15 minutes', 30 => '30 minutes', 0 => 'Every save'] as $v => $l)
                    <option value="{{ $v }}" @selected($reauth === $v)>{{ $l }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="st-row">
        <div><b>Largest upload</b><small>Documents, photos and faxes</small></div>
        <div>
            <select name="uploads[max_file_size_kb]" class="{{ $settingsSelect }} max-w-[220px]">
                @foreach([5120 => '5 MB', 10240 => '10 MB', 25600 => '25 MB', 51200 => '50 MB'] as $v => $l)
                    <option value="{{ $v }}" @selected($upload === $v)>{{ $l }}</option>
                @endforeach
                @if(! in_array($upload, [5120, 10240, 25600, 51200], true))<option value="{{ $upload }}" selected>{{ round($upload / 1024, 1) }} MB</option>@endif
            </select>
        </div>
    </div>
    <div class="st-row">
        <div><b>Maintenance mode</b><small>While on, only the platform admin can use the portal. Everyone else sees a maintenance page.</small></div>
        <div>
            <label style="display:inline-flex;align-items:center;gap:8px;cursor:pointer">
                <input type="hidden" name="flags[maintenance_mode]" value="0">
                <input type="checkbox" name="flags[maintenance_mode]" value="1" data-label="Maintenance mode" @checked(old('flags.maintenance_mode', $settings['flags.maintenance_mode'] ?? false)) style="width:17px;height:17px">
                <span style="color:#5f716d;font-size:13px">On</span>
            </label>
        </div>
    </div>
    @php $esignTesting = (bool) old('flags.esign_testing_mode', $settings['flags.esign_testing_mode'] ?? false); @endphp
    <div class="st-row">
        <div><b>E-sign API testing mode</b><small>When Enabled, Swagger sandbox helpers work. Live partner keys are issued under <a href="{{ route('settings.esign-api-keys') }}" style="color:#E569B6;font-weight:700">Settings → Partner e-sign API</a>. Production <code>/send</code> works either way.</small></div>
        <div>
            <select name="flags[esign_testing_mode]" class="{{ $settingsSelect }} max-w-[220px]" data-label="E-sign API testing mode">
                <option value="0" @selected(! $esignTesting)>Disabled</option>
                <option value="1" @selected($esignTesting)>Enabled</option>
            </select>
        </div>
    </div>
</div>

<div class="st-card">
    <h2>Records &amp; privacy</h2>
    <p class="d">Fixed protections, shown so you can see them. Not switches.</p>
    <div class="st-row"><div><b>Who opened what</b><small>Every time someone opens a client or caregiver record it is logged with their name</small></div><div><span class="st-chip ok">Always on</span></div></div>
    <div class="st-row"><div><b>Record retention</b><small>Medicaid records are kept at least this long</small></div><div><b>{{ $retentionYears }} years</b> <span class="st-chip">Required</span></div></div>
    <div class="st-row"><div><b>Logins and keys</b><small>Credential vault</small></div><div>Encrypted, never shown again after saving, every use logged</div></div>
    <div class="st-row"><div><b>Change history</b><small>Every settings change, old → new, with undo</small></div><div><a href="{{ route('settings.history') }}" style="color:#E569B6;font-weight:700">Open Change history ›</a></div></div>
</div>

<div class="st-card">
    <h2>Recent sign-in activity</h2>
    <p class="d">Sign-ins, authenticator setups, wrong codes and lockouts.</p>
    <div class="st-tw"><table class="st-table">
        <thead><tr><th style="width:170px">When</th><th style="width:190px">Who</th><th>What</th></tr></thead>
        <tbody>
        @forelse($recent as $r)
            <tr><td>{{ \Illuminate\Support\Carbon::parse($r->created_at)->format('M j · g:i a') }}</td><td>{{ $r->user_name ?? '—' }}</td><td>{{ $r->action }}@if($r->description) <span style="color:#7b8b87">· {{ \Illuminate\Support\Str::limit($r->description, 90) }}</span>@endif</td></tr>
        @empty
            <tr><td colspan="3" style="color:#7b8b87">Nothing yet.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    <div style="margin-top:10px"><a href="{{ route('settings.global.audit-log') }}" style="color:#E569B6;font-weight:700">Full activity log ›</a></div>
</div>
