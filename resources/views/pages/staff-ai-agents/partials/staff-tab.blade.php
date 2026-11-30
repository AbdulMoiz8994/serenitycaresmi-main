{{-- Staff tab: office users + types/permissions + sign-in security + away mode --}}
@include('pages.staff.partials.staff-styles')
@php
    $me = auth()->user();
    $isOwner = $me->isSuperAdmin() || $me->role === \App\Models\User::ROLE_ADMIN;
    $types = collect(\App\Support\Access::types())->map(fn ($t, $k) => [
        'key' => $k,
        'label' => $t['label'],
        'desc' => $t['desc'] ?? '',
        'all' => ! empty($t['all']),
        'boxes' => ! empty($t['all']) ? \App\Support\Access::allBoxes() : \App\Support\Access::defaultBoxesForRole($t['role']),
        'n' => \App\Models\User::where('role', $t['role'])->count(),
    ])->all();
    $selType = array_key_exists(request('type'), $types) ? request('type') : 'coordinator';
    $sign = \App\Support\Access::signIn();
    $away = (bool) \App\Support\Access::setting('approvals.away_mode', false);
    $awayUntil = \App\Support\Access::setting('approvals.away_until');
    $totp = app(\App\Services\TotpAuthService::class);
    $allBoxCount = count(\App\Support\Access::allBoxes());
@endphp

<div class="space-y-4">
    @if(session('success'))
        <div class="rounded-xl border border-[#d1fadf] bg-[#ecfdf3] px-4 py-3 text-sm font-semibold text-[#067647]">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="rounded-xl border border-[#fee4e2] bg-[#fef3f2] px-4 py-3 text-sm font-semibold text-[#d92d20]">{{ $errors->first() }}</div>
    @endif

    {{-- Users table (Figma chrome + richer authenticator column) --}}
    <div class="rounded-xl border border-[#e2e8f0] bg-white overflow-hidden">
        <div class="px-4 py-3 border-b border-[#f1f5f9] flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-[14px] font-semibold text-[#0F172A]">Office users</h3>
                <p class="text-[12px] text-[#94a3b8] mt-0.5">Caregivers use the phone app. AI agents are on the AI Agents tab.</p>
            </div>
            @can('create', \App\Models\User::class)
                <a href="{{ route('staff.create') }}" class="inline-flex items-center gap-1.5 rounded-full bg-[#E569B6] text-white text-sm font-semibold px-4 py-2 hover:bg-[#C94A9A] transition-colors">+ Add staff</a>
            @endcan
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead>
                    <tr class="text-[11px] uppercase tracking-wide text-[#94a3b8] bg-[#fcfdfe] border-b border-[#e2e8f0]">
                        <th class="px-4 py-2.5">User</th>
                        <th class="px-4 py-2.5">Staff type</th>
                        <th class="px-4 py-2.5">Access</th>
                        <th class="px-4 py-2.5">Authenticator</th>
                        <th class="px-4 py-2.5">Last sign-in</th>
                        <th class="px-4 py-2.5"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($staffUsers as $u)
                        @php
                            $t = \App\Support\Access::typeForRole($u->role);
                            $isO = $u->role === \App\Models\User::ROLE_ADMIN;
                            $boxes = $isO ? \App\Support\Access::allBoxes() : \App\Support\Access::boxesFor($u);
                            $def = $isO ? $boxes : \App\Support\Access::defaultBoxesForRole($u->role);
                            $chg = count(array_diff($boxes, $def)) + count(array_diff($def, $boxes));
                            $enrolled = $totp->isEnrolled($u);
                            $initials = collect(explode(' ', $u->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('');
                        @endphp
                        <tr class="border-b border-[#f1f5f9] hover:bg-[#f8fafc]">
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2">
                                    <span class="inline-flex w-8 h-8 rounded-lg bg-gradient-to-br from-[#E569B6] to-[#C94A9A] text-white text-[11px] font-bold items-center justify-center">{{ strtoupper($initials) }}</span>
                                    <div>
                                        <div class="font-semibold text-[#0F172A] text-[13px]">{{ $u->name }}</div>
                                        <div class="text-[10.5px] text-[#94a3b8]">{{ $u->email }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex px-2 py-0.5 rounded-full text-[11.5px] font-semibold {{ $isO ? 'bg-[#ede9fe] text-[#5b21b6]' : 'bg-[#f1f5f9] text-[#475569]' }}">
                                    {{ $isO ? 'Owner' : ($t['label'] ?? $u->role) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-[13px] text-[#334155]">
                                {{ $isO ? 'Everything · sole approver' : count($boxes).' of '.$allBoxCount.' permissions'.($chg ? ' · '.$chg.' changed' : '') }}
                                @if($u->access_expires_at)
                                    <span class="block text-[11px] text-amber-700">Ends {{ $u->access_expires_at->format('M j, Y') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if(filled($u->invite_token))
                                    <x-ui.pill variant="amber" size="sm">Invite pending</x-ui.pill>
                                @elseif(! $u->is_active)
                                    <x-ui.pill variant="red" size="sm">Deactivated</x-ui.pill>
                                @elseif($enrolled)
                                    <x-ui.pill variant="green" size="sm">On</x-ui.pill>
                                @elseif($u->two_factor_required === 0 && ! $isO)
                                    <x-ui.pill variant="gray" size="sm">Not required</x-ui.pill>
                                @else
                                    <x-ui.pill variant="amber" size="sm">Set up at next sign-in</x-ui.pill>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-[13px] text-[#334155]">
                                {{ $u->two_factor_verified_at ? $u->two_factor_verified_at->diffForHumans() : '—' }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('staff.show', $u->id) }}" class="text-[#E569B6] font-semibold text-[12px] hover:underline">Manage ›</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-8 text-center text-sm text-[#94a3b8]">No office users yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Staff types & default checkboxes (uses existing sp-* styles) --}}
    <div class="sp">
        <div class="sp-card sp-sec" x-data="{ sel: @js($selType), types: @js($types), boxes: @js($types[$selType]['boxes'] ?? []),
              choose(k) { this.sel = k; this.boxes = [...this.types[k].boxes]; } }">
            <div class="sp-h2">Staff types &amp; permissions</div>
            <div class="sp-sub">Pick a type to see its default checkboxes. When you add or manage a person, these start checked and you can change them for that one person.</div>
            <div class="sp-typebar">
                @foreach($types as $k => $t)
                    <button type="button" x-on:click="choose('{{ $k }}')" x-bind:class="sel === '{{ $k }}' ? 'on' : ''">{{ $t['label'] }}</button>
                @endforeach
            </div>
            <div class="sp-sub" style="margin-bottom:10px">
                <span x-text="types[sel]?.desc"></span>
                <span style="color:var(--mute)" x-text="types[sel] ? ('· ' + types[sel].n + (types[sel].n === 1 ? ' person' : ' people')) : ''"></span>
            </div>
            <template x-if="types[sel]?.all"><div class="sp-alert ok">The Owner always has every permission.</div></template>
            @foreach($types as $k => $t)
                @continue($t['all'])
                <form method="POST" action="{{ route('staff.types.update', $k) }}" x-show="sel === '{{ $k }}'" x-cloak data-secure-save data-lock="1" data-section="Staff type defaults">
                    @csrf
                    @include('pages.staff.partials.perm-boxes', ['groups' => \App\Support\Access::groups(), 'name' => 'boxes[]', 'model' => 'boxes', 'defaultsExpr' => null, 'editable' => $isOwner, 'grantable' => null])
                    @if($isOwner)
                        <div style="display:flex;gap:10px;align-items:center;margin-top:12px;flex-wrap:wrap">
                            <button class="sp-btn sm" type="submit">Save {{ $t['label'] }} defaults</button>
                            <span class="sp-sub" style="font-size:12px">Applies to everyone of this type, except their personal changes.</span>
                        </div>
                    @endif
                </form>
            @endforeach
        </div>

        <div class="sp-two sp-sec">
            <form class="sp-card" method="POST" action="{{ route('staff.security') }}" x-data="{ mode: @js($sign['mode']) }" data-secure-save data-lock="1" data-section="Sign-in security">
                @csrf
                <div class="sp-h2">Sign-in security</div>
                <div class="sp-sub">Applies to every office user.{{ $isOwner ? '' : ' Only the Owner can change it.' }}</div>
                <div class="sp-radio">
                    <label><input type="radio" name="mode" value="app" x-model="mode" @disabled(! $isOwner)><div><b>Authenticator app</b> <span class="sp-pill on" style="margin-left:4px">Recommended</span><small>Scan a QR code once, then enter the 6-digit code from Google Authenticator, Microsoft Authenticator or Authy.</small></div></label>
                    <label><input type="radio" name="mode" value="code" x-model="mode" @disabled(! $isOwner)><div><b>Code by email or text</b><small>A code is sent at each sign-in.</small></div></label>
                    <label><input type="radio" name="mode" value="off" x-model="mode" @disabled(! $isOwner)><div><b>Password only</b><small>Not recommended while the portal holds client records. The platform super admin still uses the app.</small></div></label>
                </div>
                <div x-show="mode === 'app'" style="margin-top:6px">
                    <div class="sp-set"><div><b>Code at every sign-in</b><small>Off = remember the device for 30 days.</small></div><label class="sp-sw"><input type="checkbox" name="every_login" value="1" @checked($sign['every_login']) @disabled(! $isOwner)><span></span></label></div>
                    <div class="sp-set"><div><b>Email code fallback</b><small>Off by default. Backup codes cover a lost phone.</small></div><label class="sp-sw"><input type="checkbox" name="email_fallback" value="1" @checked($sign['email_fallback']) @disabled(! $isOwner)><span></span></label></div>
                    <div class="sp-set"><div><b>Lock after 5 wrong codes</b><small>15 minutes, and it’s logged on the person’s page.</small></div><label class="sp-sw"><input type="checkbox" name="lockout" value="1" @checked($sign['lockout']) @disabled(! $isOwner)><span></span></label></div>
                </div>
                <template x-if="mode !== 'app'"><div><input type="hidden" name="every_login" value="{{ $sign['every_login'] ? 1 : 0 }}"><input type="hidden" name="lockout" value="{{ $sign['lockout'] ? 1 : 0 }}"></div></template>
                @if($isOwner)<button class="sp-btn sm" type="submit" style="margin-top:10px">Save sign-in security</button>@endif
            </form>

            <form class="sp-card" method="POST" action="{{ route('staff.away') }}" data-secure-save data-lock="1" data-section="Approvals & Away mode">
                @csrf
                <div class="sp-h2">Approvals</div>
                <div class="sp-sub">You’re the only approver unless Away mode is on.</div>
                <div class="sp-set"><div><b>Away mode</b><small>While on, people with “Approve, only while Away mode is on” (the Office Manager) can approve Workflow Queue items. Each approval is logged with their name.</small></div>
                    <label class="sp-sw"><input type="checkbox" name="away" value="1" @checked($away) @disabled(! $isOwner)><span></span></label></div>
                <div class="sp-set"><div><b>Turn off automatically on</b><small>Optional, so it’s never left on by mistake.</small></div>
                    <input type="date" name="until" value="{{ $awayUntil }}" min="{{ now()->toDateString() }}" style="border:1px solid var(--line);border-radius:8px;padding:6px" @disabled(! $isOwner)></div>
                <div class="sp-set"><div><b>Invites</b><small>Sent from the office email (info@ on production). The link works for {{ config('staff_access.invite_hours', 72) }} hours and can be resent.</small></div></div>
                @if($isOwner)<button class="sp-btn sm" type="submit" style="margin-top:10px">Save approvals</button>@endif
                @if($away)<div class="sp-alert w" style="margin-top:10px;margin-bottom:0">Away mode is on{{ $awayUntil ? ' until '.\Carbon\Carbon::parse($awayUntil)->format('M j') : '' }}.</div>@endif
            </form>
        </div>

        <div class="sp-card sp-sec">
            <div class="sp-h2">What a new person sees</div>
            <div class="sp-steps">
                <div class="sp-step"><span class="sp-num">1</span><b>Invite email</b>They set their own password.</div>
                <div class="sp-step"><span class="sp-num">2</span><b>Scan the QR code</b>With an authenticator app on their phone.</div>
                <div class="sp-step"><span class="sp-num">3</span><b>Type the 6-digit code</b>That turns the app on.</div>
                <div class="sp-step"><span class="sp-num">4</span><b>Save 10 backup codes</b>Then every sign-in is password + app code.</div>
            </div>
        </div>
    </div>
</div>

@include('pages.settings.partials.secure-save')
