@extends('layouts.app')

@section('content')
@include('pages.settings.partials.shell-styles')
<style>
.ac-in{width:100%;border:1px solid #e5e7eb;border-radius:9px;padding:8px 11px;background:#fbfcfc;font-size:14px;color:#0F172A;outline:none}
.ac-in:focus{border-color:#E569B6;background:#fff;box-shadow:0 0 0 3px rgba(229,105,182,.12)}
.ac-code{max-width:150px;letter-spacing:.2em;font-weight:800;text-align:center}
.ac-err{color:#a8321f;font-size:12.5px;margin-top:4px}
.ac-codes{display:grid;grid-template-columns:repeat(auto-fill,minmax(120px,1fr));gap:8px;font:700 15px ui-monospace,SFMono-Regular,Menlo,monospace;background:#F8F9FB;border-radius:10px;padding:14px;margin:8px 0}
.ac-av{width:54px;height:54px;border-radius:50%;background:#E569B6;color:#fff;display:grid;place-items:center;font-weight:800;font-size:19px;flex:none}
.ac-tg{display:flex;align-items:center;gap:10px;cursor:pointer}
.ac-tg input{width:17px;height:17px;accent-color:#E569B6}
</style>
@php
    $initials = collect(preg_split('/\s+/', trim($user->name ?? 'U')))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
@endphp
<div class="st-wrap" style="max-width:980px">
    <div class="st-head">
        <div style="display:flex;gap:14px;align-items:center">
            <div class="ac-av">{{ $initials }}</div>
            <div>
                <h1>My account</h1>
                <p style="margin-top:2px">{{ $user->name }} · <span class="st-chip">{{ $typeLabel }}</span> · {{ $user->email }}</p>
            </div>
        </div>
    </div>

    @include('pages.settings.partials.flash')

    <div class="st-card">
        <h2>Profile</h2>
        <p class="d">Your name as it shows on the Staff tab, the name card and activity logs.</p>
        <form method="POST" action="{{ route('profile.update') }}">
            @csrf @method('PUT')
            <div class="st-row"><div><b>Full name</b></div><div><input class="ac-in" name="name" value="{{ old('name', $user->name) }}" required maxlength="120"></div></div>
            <div class="st-row"><div><b>Mobile phone</b><small>Used for the office directory</small></div><div><input class="ac-in" name="phone" value="{{ old('phone', $user->phone) }}" maxlength="30" placeholder="(313) 555-0100"></div></div>
            <div class="st-row"><div><b>Email signature</b><small>Added to emails you send from Serenity Cares</small></div><div><textarea class="ac-in" name="signature" rows="3" maxlength="2000">{{ old('signature', $user->signature) }}</textarea></div></div>
            <div class="st-row"><div><b>Staff type</b></div><div><span class="st-chip">{{ $typeLabel }}</span> <small style="color:#7b8b87">Set by the Owner on the Staff tab</small></div></div>
            <div style="display:flex;justify-content:flex-end;margin-top:10px"><button class="st-btn pri" type="submit">Save profile</button></div>
        </form>
    </div>

    <div class="st-card">
        <h2>Sign-in email</h2>
        <p class="d">Changing it needs your current password{{ $enrolled ? ' and a code from your authenticator app' : '' }}. A notice goes to the old address.</p>
        <form method="POST" action="{{ route('profile.email') }}" autocomplete="off">
            @csrf
            <div class="st-row"><div><b>New email</b></div><div><input class="ac-in" type="email" name="email" value="{{ old('email', $user->email) }}" required maxlength="190">@error('email')<div class="ac-err">{{ $message }}</div>@enderror</div></div>
            <div class="st-row"><div><b>Current password</b></div><div><input class="ac-in" type="password" name="current_password" autocomplete="current-password" required></div></div>
            @if($enrolled)
                <div class="st-row"><div><b>Authenticator code</b></div><div><input class="ac-in ac-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="9" placeholder="000000" required></div></div>
            @endif
            <div style="display:flex;justify-content:flex-end;margin-top:10px"><button class="st-btn" type="submit">Change email</button></div>
        </form>
    </div>

    <div class="st-card">
        <h2>Password</h2>
        <p class="d">At least 12 characters. Changing it signs you out on every other device.</p>
        <form method="POST" action="{{ route('profile.password') }}" autocomplete="off">
            @csrf
            <div class="st-row"><div><b>Current password</b></div><div><input class="ac-in" type="password" name="current_password" autocomplete="current-password" required>@error('current_password')<div class="ac-err">{{ $message }}</div>@enderror</div></div>
            <div class="st-row"><div><b>New password</b></div><div><input class="ac-in" type="password" name="password" autocomplete="new-password" minlength="12" required>@error('password')<div class="ac-err">{{ $message }}</div>@enderror</div></div>
            <div class="st-row"><div><b>New password again</b></div><div><input class="ac-in" type="password" name="password_confirmation" autocomplete="new-password" minlength="12" required></div></div>
            <div style="display:flex;justify-content:flex-end;margin-top:10px"><button class="st-btn pri" type="submit">Change password</button></div>
        </form>
    </div>

    <div class="st-card">
        <h2>Authenticator</h2>
        <p class="d">The app on your phone that gives the 6-digit sign-in code.</p>
        @if($newCodes)
            <div class="warn" style="background:#fbf1dc;color:#6d4a09;border-radius:10px;padding:12px 14px;margin-bottom:10px">
                <b>Your new backup codes.</b> Each works once if you lose your phone. They won’t be shown again.
                <div class="ac-codes">@foreach($newCodes as $c)<span>{{ $c }}</span>@endforeach</div>
            </div>
        @endif
        @if($enrolled)
            <div class="st-row"><div><b>Status</b></div><div><span class="st-chip ok">On · set up {{ optional($user->two_factor_confirmed_at)->format('M j, Y') }}</span></div></div>
            <div class="st-row">
                <div><b>Backup codes</b><small>{{ $recoveryLeft }} of 10 left. Making new ones cancels the old ones.</small></div>
                <form method="POST" action="{{ route('profile.2fa.codes') }}" style="display:flex;gap:8px;align-items:flex-start;flex-wrap:wrap">
                    @csrf
                    <input class="ac-in ac-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="9" placeholder="000000" required aria-label="Authenticator code">
                    <button class="st-btn" type="submit">Make new backup codes</button>
                    @error('code')<div class="ac-err" style="flex-basis:100%">{{ $message }}</div>@enderror
                </form>
            </div>
            <div class="st-row">
                <div><b>New phone</b><small>Enter a code from your current phone, then scan a new QR code</small></div>
                <form method="POST" action="{{ route('profile.2fa.move') }}" style="display:flex;gap:8px;flex-wrap:wrap">
                    @csrf
                    <input class="ac-in ac-code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="9" placeholder="000000" required aria-label="Authenticator code">
                    <button class="st-btn" type="submit">Move to a new phone</button>
                </form>
            </div>
            <p style="color:#7b8b87;font-size:12.5px;margin:10px 0 0">Lost your phone and your backup codes? The Owner can reset your authenticator from the Staff tab.</p>
        @else
            <div class="st-row"><div><b>Status</b></div><div><span class="st-chip bad">Not set up</span> <small style="color:#7b8b87">You’ll scan a QR code at your next sign-in.</small></div></div>
            <form method="POST" action="{{ route('profile.2fa.move') }}" style="margin-top:8px">@csrf<button class="st-btn pri" type="submit">Set it up now</button></form>
        @endif
    </div>

    <div class="st-card">
        <h2>Where you’re signed in</h2>
        <p class="d">Sign out any device you don’t recognise.</p>
        <div class="st-tw"><table class="st-table">
            <thead><tr><th>Device</th><th>Network address</th><th>Last active</th><th></th></tr></thead>
            <tbody>
            @forelse($devices as $d)
                <tr>
                    <td><b>{{ $d->label }}</b></td>
                    <td>{{ $d->ip }}</td>
                    <td>{{ \Illuminate\Support\Carbon::parse($d->last)->diffForHumans() }} @if($d->current)<span class="st-chip ok">This device</span>@endif</td>
                    <td style="text-align:right">
                        @unless($d->current)
                            <form method="POST" action="{{ route('profile.devices.revoke', $d->id) }}">@csrf<button class="st-btn sm" type="submit">Sign out</button></form>
                        @endunless
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" style="color:#7b8b87">Only this device.</td></tr>
            @endforelse
            </tbody>
        </table></div>
        <form method="POST" action="{{ route('profile.devices.revoke-others') }}" style="margin-top:10px">@csrf<button class="st-btn" type="submit">Sign out everywhere else</button></form>
    </div>

    <div class="st-card" id="notices">
        <h2>What reaches me</h2>
        <p class="d">What shows in your bell. Everything always follows your permissions.</p>
        <form method="POST" action="{{ route('profile.notices') }}">
            @csrf
            <div class="st-row"><div><b>Approvals waiting on me</b><small>Workflow Queue items you can approve</small></div><div><label class="ac-tg"><input type="checkbox" name="approvals" value="1" @checked($prefs['approvals'])> In my bell</label></div></div>
            <div class="st-row"><div><b>Messages</b><small>Message notices sent to you</small></div><div><label class="ac-tg"><input type="checkbox" name="messages" value="1" @checked($prefs['messages'])> In my bell</label></div></div>
            @if($isOwner)
                <div class="st-row"><div><b>System</b><small>Connection failures, paused agents, settings changed by someone else, go-live checks</small></div><div><label class="ac-tg"><input type="checkbox" name="system" value="1" @checked($prefs['system'])> In my bell</label></div></div>
                <div class="st-row"><div><b>Email me when someone else changes money, connection or security settings</b></div><div><span class="st-chip">Always on for the Owner</span></div></div>
            @endif
            <div style="display:flex;justify-content:flex-end;margin-top:10px"><button class="st-btn pri" type="submit">Save</button></div>
        </form>
    </div>
</div>
@endsection
