@extends('layouts.app')

@section('content')
@include('pages.staff.partials.staff-styles')
@php
  $isNew = $staff === null;
  $typesJs = collect($types)->map(fn ($t) => ['label' => $t['label'], 'desc' => $t['desc'], 'boxes' => $t['boxes'], 'owner' => $t['role'] === \App\Models\User::ROLE_ADMIN])->all();
  $req2fa = $staff ? ($staff->role === \App\Models\User::ROLE_ADMIN || $staff->two_factor_required === null || (bool) $staff->two_factor_required) : true;
@endphp
<div class="sp" x-data="{
    types: @js($typesJs),
    type: @js($typeKey ?? 'coordinator'),
    boxes: @js(array_values($boxes)),
    get t() { return this.types[this.type] || { boxes: [], desc: '', owner: false } },
    get changed() { const d = this.t.boxes; return [...new Set([...d, ...this.boxes])].filter(b => d.includes(b) !== this.boxes.includes(b)).length },
    pick(k) { this.type = k; this.boxes = [...this.types[k].boxes]; },
  }">
  <div style="display:flex;justify-content:space-between;align-items:flex-end;gap:12px;flex-wrap:wrap;margin-bottom:14px">
    <div>
      <a href="{{ route('staff.index', ['tab' => 'staff']) }}" class="sp-lnk">‹ Staff</a>
      <h1 style="font-size:26px;font-weight:800;letter-spacing:-.02em;margin:4px 0 0">{{ $isNew ? 'Add staff' : $staff->name }}</h1>
      <div class="sp-sub">
        @if($isNew) They get an invite from the office email to set a password and scan the authenticator QR code.
        @else {{ $staff->email }} ·
          @if($invitePending) <span class="sp-pill w">Invite pending{{ $staff->invite_expires_at ? ' · expires '.$staff->invite_expires_at->diffForHumans() : '' }}</span>
          @elseif(! $staff->is_active) <span class="sp-pill r">Deactivated</span>
          @else <span class="sp-pill on">Active</span> @endif
        @endif
      </div>
    </div>
  </div>

  @if(session('success'))<div class="sp-alert ok">{{ session('success') }}</div>@endif
  @if(session('debug_setup_url'))<div class="sp-alert w">Staging only (email is not sent here): invite link <a href="{{ session('debug_setup_url') }}" style="word-break:break-all">{{ session('debug_setup_url') }}</a></div>@endif
  @if($errors->any())<div class="sp-alert err">{{ $errors->first() }}</div>@endif
  @if($isSelf)<div class="sp-alert w">This is your own account. You can update your name and contact details; your staff type and checkboxes are changed by the Owner.</div>@endif

  <form method="POST" action="{{ $isNew ? route('staff.store') : route('staff.update', $staff->id) }}">
    @csrf
    @unless($isNew) @method('PUT') @endunless
    <div class="sp-two">
      <div class="sp-card">
        <div class="sp-h2">Details</div>
        <div class="sp-f2" style="margin-top:10px">
          <label class="sp-field">Full name<input name="name" value="{{ old('name', $staff?->name) }}" required maxlength="120" placeholder="Sara Haddad"></label>
          <label class="sp-field">Mobile phone<input name="phone" value="{{ old('phone', $staff?->phone) }}" maxlength="30" placeholder="(313) 555-0100"></label>
        </div>
        <label class="sp-field" style="margin-top:12px">Email<input type="email" name="email" value="{{ old('email', $staff?->email) }}" required maxlength="190" placeholder="name@supportivesolutions…"></label>
        <label class="sp-field" style="margin-top:12px">Staff type
          <select name="type" x-model="type" x-on:change="pick($event.target.value)" @disabled($isSelf)>
            @foreach($types as $k => $t)<option value="{{ $k }}">{{ $t['label'] }}</option>@endforeach
          </select>
          @if($isSelf)<input type="hidden" name="type" value="{{ $typeKey }}">@endif
        </label>
        <div class="sp-sub" style="margin-top:8px" x-text="t.desc"></div>
      </div>
      <div class="sp-card">
        <div class="sp-h2">Sign-in &amp; access</div>
        <div class="sp-set"><div><b>Authenticator app required</b><small x-text="t.owner ? 'Always on for the Owner' : 'On by default'"></small></div>
          <label class="sp-sw"><input type="checkbox" name="require_2fa" value="1" @checked($req2fa) x-bind:disabled="t.owner" @disabled($isSelf)><span></span></label></div>
        <div class="sp-set"><div><b>Access ends on</b><small>Optional. For temporary or audit access, sign-in stops on this date.</small></div>
          <input type="date" name="access_expires_at" value="{{ old('access_expires_at', $staff?->access_expires_at?->toDateString()) }}" min="{{ now()->addDay()->toDateString() }}" style="border:1px solid var(--line);border-radius:8px;padding:6px" @disabled($isSelf)></div>
        @unless($isNew)
        <div class="sp-set"><div><b>Authenticator</b><small>{{ $enrolled ? 'Set up · '.$recoveryLeft.' backup codes left' : 'Not set up yet. They’ll scan a QR code at next sign-in.' }}</small></div>
          <span class="sp-pill {{ $enrolled ? 'on' : 'w' }}">{{ $enrolled ? 'On' : 'Pending' }}</span></div>
        <div class="sp-set"><div><b>Last sign-in</b><small>{{ $staff->two_factor_verified_at ? $staff->two_factor_verified_at->diffForHumans() : 'Never' }}</small></div></div>
        @endunless
      </div>
    </div>

    <div class="sp-card sp-sec">
      <div class="sp-sech">
        <div><div class="sp-h2">Permissions</div>
          <div class="sp-sub">Checked from the staff type. Check or uncheck for this person only.
            <b style="color:var(--amb)" x-show="changed" x-cloak x-text="changed + ' changed from default'"></b>
            <button type="button" class="sp-lnk" x-show="changed" x-cloak x-on:click="boxes = [...t.boxes]">Reset to default</button></div></div>
      </div>
      @if(! $canPerms)<div class="sp-alert w">You can see these but only someone with staff settings access can change them.</div>@endif
      <template x-if="t.owner"><div class="sp-alert ok">The Owner always has everything.</div></template>
      <div x-show="!t.owner">
        @include('pages.staff.partials.perm-boxes', ['groups' => $groups, 'name' => 'boxes[]', 'model' => 'boxes', 'defaultsExpr' => 't.boxes', 'editable' => $canPerms && ! $isSelf, 'grantable' => $isOwnerActor ? null : $grantable])
      </div>
    </div>

    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:16px">
      <button class="sp-btn" type="submit">{{ $isNew ? 'Send invite' : 'Save changes' }}</button>
      <a class="sp-btn ghost" href="{{ route('staff.index', ['tab' => 'staff']) }}">Cancel</a>
    </div>
  </form>

  @unless($isNew)
  <div class="sp-card sp-sec">
    <div class="sp-h2">Account actions</div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px">
      @if($invitePending)
        <form method="POST" action="{{ route('staff.invite.resend', $staff->id) }}">@csrf<button class="sp-btn ghost sm">Resend invite</button></form>
        <form method="POST" action="{{ route('staff.invite.cancel', $staff->id) }}">@csrf<button class="sp-btn warn sm">Cancel invite</button></form>
      @else
        <form method="POST" action="{{ route('staff.reset-2fa', $staff->id) }}" x-data x-on:submit="if(!$el.dataset.ok){ $event.preventDefault(); $el.dataset.ok=1; $el.querySelector('button').textContent='Click again to reset'; }">@csrf<button class="sp-btn ghost sm">Reset authenticator</button></form>
        <form method="POST" action="{{ route('staff.reset-password', $staff->id) }}">@csrf<button class="sp-btn ghost sm">Send password reset</button></form>
        @unless($isSelf)
        <form method="POST" action="{{ route('staff.revoke-sessions', $staff->id) }}">@csrf<button class="sp-btn ghost sm">Sign out everywhere</button></form>
        @endunless
      @endif
      @unless($isSelf || $staff->role === \App\Models\User::ROLE_ADMIN)
        <form method="POST" action="{{ route('staff.toggle', $staff->id) }}" x-data x-on:submit="if(!$el.dataset.ok){ $event.preventDefault(); $el.dataset.ok=1; $el.querySelector('button').textContent='Click again to confirm'; }">@csrf
          <button class="sp-btn {{ $staff->is_active ? 'warn' : 'ghost' }} sm">{{ $staff->is_active ? 'Deactivate' : 'Reactivate' }}</button></form>
      @endunless
    </div>
  </div>

  <div class="sp-card sp-sec">
    <div class="sp-h2">Recent activity</div>
    <div class="sp-tw" style="margin-top:10px"><table><thead><tr><th>When</th><th>What</th><th>Details</th></tr></thead><tbody>
      @forelse($activity as $a)<tr><td style="white-space:nowrap">{{ $a->created_at?->format('M j, g:i A') }}</td><td>{{ $a->action }}</td><td>{{ $a->description }}</td></tr>
      @empty<tr><td colspan="3" style="color:var(--mute)">Nothing yet.</td></tr>@endforelse
    </tbody></table></div>
  </div>
  @endunless
</div>
@endsection
