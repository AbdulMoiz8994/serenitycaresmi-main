<?php

namespace App\Http\Controllers;

use App\Mail\WelcomeStaff;
use App\Models\ActivityLog;
use App\Models\AiAgent;
use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use App\Services\StaffAiAgentsService;
use App\Services\TotpAuthService;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Staff tab (Sep 29 2026): add / manage people with checkbox permissions,
 * staff-type defaults, sign-in security, Away mode and the agent kill switch.
 *
 * Guard rails:
 *  - only the Owner (or super admin) can touch the Owner, security, Away mode or type defaults;
 *  - nobody can give a box they don't have themselves (no privilege escalation);
 *  - nobody changes their own type or checkboxes (no self-promotion, no lock-out);
 *  - nothing is deleted: people are deactivated, invites are cancelled.
 */
class StaffAccessController extends Controller
{
    public function __construct(
        protected StaffAiAgentsService $staffAgents,
        protected TotpAuthService $totp,
    ) {}

    protected function isOwner(?User $u): bool
    {
        return $u && ($u->isSuperAdmin() || $u->role === User::ROLE_ADMIN);
    }

    protected function actorBoxes(User $actor): array
    {
        return $this->isOwner($actor) ? Access::allBoxes() : Access::boxesFor($actor);
    }

    protected function typeOptions(User $actor, ?User $target = null): array
    {
        $types = Access::types();
        if (! $this->isOwner($actor)) {
            unset($types['owner']);
        }
        if ($target && ($t = Access::typeForRole($target->role)) && ! isset($types[$t['key']])) {
            $types[$t['key']] = config('staff_access.types.'.$t['key']);
        }
        $out = [];
        foreach ($types as $k => $t) {
            $out[$k] = [
                'label' => $t['label'], 'desc' => $t['desc'] ?? '', 'role' => $t['role'],
                'boxes' => ! empty($t['all']) ? Access::allBoxes() : Access::defaultBoxesForRole($t['role']),
            ];
        }

        return $out;
    }

    protected function viewData(User $actor, ?User $staff): array
    {
        $types = $this->typeOptions($actor, $staff);
        $typeKey = $staff ? (Access::typeForRole($staff->role)['key'] ?? null) : 'coordinator';

        return [
            'staff' => $staff,
            'types' => $types,
            'typeKey' => $typeKey,
            'groups' => Access::groups(),
            'boxes' => $staff ? Access::boxesFor($staff) : ($types[$typeKey]['boxes'] ?? []),
            'grantable' => $this->actorBoxes($actor),
            'canPerms' => $this->isOwner($actor) || $actor->hasPermission('manage_permissions'),
            'isOwnerActor' => $this->isOwner($actor),
            'isSelf' => $staff && $staff->id === $actor->id,
            'enrolled' => $staff ? $this->totp->isEnrolled($staff) : false,
            'recoveryLeft' => $staff ? $this->totp->recoveryLeft($staff) : 0,
            'invitePending' => $staff && filled($staff->invite_token),
            'activity' => $staff ? ActivityLog::where('subject_type', User::class)->where('subject_id', $staff->id)->latest()->take(12)->get() : collect(),
            'signIn' => Access::signIn(),
        ];
    }

    public function create(Request $request)
    {
        $this->authorize('create', User::class);

        return view('pages.staff.manage', $this->viewData($request->user(), null) + ['title' => 'Add staff']);
    }

    public function show(Request $request, int $id)
    {
        if ($request->boolean('classic')) {
            return app(StaffController::class)->show($id);
        }
        $staff = User::findOrFail($id);
        $this->authorize('view', $staff);
        abort_if($staff->isAiAgent(), 404);

        return view('pages.staff.manage', $this->viewData($request->user(), $staff) + ['title' => $staff->name.' · Staff']);
    }

    protected function rules(?User $staff, User $actor): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($staff?->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'type' => ['required', Rule::in(array_keys($this->typeOptions($actor, $staff)))],
            'boxes' => ['array'],
            'boxes.*' => ['string', Rule::in(Access::allBoxes())],
            'require_2fa' => ['nullable', 'boolean'],
            'access_expires_at' => ['nullable', 'date', 'after:today'],
        ];
    }

    /** Boxes to save: requested ∩ what the actor may grant, keeping boxes the actor can't touch as they were. */
    protected function resolveBoxes(User $actor, array $requested, array $current): array
    {
        $grantable = array_flip($this->actorBoxes($actor));
        $out = [];
        foreach (Access::allBoxes() as $b) {
            $out[$b] = isset($grantable[$b]) ? in_array($b, $requested, true) : in_array($b, $current, true);
        }

        return array_keys(array_filter($out));
    }

    public function store(Request $request)
    {
        $actor = $request->user();
        $this->authorize('create', User::class);
        $v = $request->validate($this->rules(null, $actor));
        $type = config('staff_access.types.'.$v['type']);

        $user = DB::transaction(function () use ($v, $type, $actor, $request) {
            $user = User::create([
                'name' => $v['name'],
                'email' => strtolower($v['email']),
                'phone' => $v['phone'] ?? null,
                'role' => $type['role'],
                'organization_id' => $this->staffAgents->organizationId() ?? $actor->organization_id,
                'password' => Hash::make(Str::random(40)),
                'is_active' => false,
            ]);
            $user->forceFill([
                'two_factor_required' => ($type['role'] === User::ROLE_ADMIN || $request->boolean('require_2fa', true)) ? null : 0,
                'access_expires_at' => $v['access_expires_at'] ?? null,
            ])->save();
            $user->locations()->sync(Location::where('is_active', true)->pluck('id')->all());

            $defaults = ! empty($type['all']) ? Access::allBoxes() : Access::defaultBoxesForRole($type['role']);
            if ($this->isOwner($actor) || $actor->hasPermission('manage_permissions')) {
                $boxes = $this->resolveBoxes($actor, $v['boxes'] ?? [], $defaults);
                if (array_values(array_diff($boxes, $defaults)) || array_values(array_diff($defaults, $boxes))) {
                    Access::applyBoxes($user, $boxes);
                }
            }

            return $user;
        });

        $url = $this->sendInvite($user, $request);
        $this->log($actor, $user, 'Staff Invited', "Invited {$user->name} as {$type['label']}.", $request);

        $r = redirect()->route('staff.show', $user->id)->with('success', "Invite sent to {$user->email}. The link works for ".config('staff_access.invite_hours', 72).' hours.');
        if (config('app.debug')) {
            $r->with('debug_setup_url', $url);
        }

        return $r;
    }

    public function update(Request $request, int $id)
    {
        $actor = $request->user();
        $staff = User::findOrFail($id);
        $this->authorize('update', $staff);
        abort_if($staff->isSuperAdmin() || $staff->isAiAgent(), 403);
        abort_if($staff->role === User::ROLE_ADMIN && ! $this->isOwner($actor), 403, 'Only the Owner can change the Owner account.');
        $v = $request->validate($this->rules($staff, $actor));
        $type = config('staff_access.types.'.$v['type']);
        $self = $staff->id === $actor->id && ! $actor->isSuperAdmin();

        DB::transaction(function () use ($v, $type, $staff, $actor, $self, $request) {
            $staff->fill(['name' => $v['name'], 'email' => strtolower($v['email']), 'phone' => $v['phone'] ?? null]);
            if (! $self) {
                $staff->role = $type['role'];
                $staff->forceFill([
                    'two_factor_required' => ($type['role'] === User::ROLE_ADMIN || $request->boolean('require_2fa')) ? null : 0,
                    'access_expires_at' => $v['access_expires_at'] ?? null,
                ]);
            }
            $staff->save();

            if (! $self && ($this->isOwner($actor) || $actor->hasPermission('manage_permissions'))) {
                if ($type['role'] === User::ROLE_ADMIN) {
                    Access::clearOverrides($staff);
                } else {
                    $current = Access::boxesFor($staff);
                    Access::applyBoxes($staff, $this->resolveBoxes($actor, $v['boxes'] ?? [], $current));
                }
            }
        });

        $this->log($actor, $staff, 'Staff Updated', "Updated {$staff->name} ({$type['label']}).", $request);

        return redirect()->route('staff.show', $staff->id)->with('success', 'Saved.');
    }

    public function resendInvite(Request $request, int $id)
    {
        $staff = User::findOrFail($id);
        $this->authorize('update', $staff);
        abort_if($staff->isSuperAdmin() || $staff->isAiAgent() || ! filled($staff->invite_token), 422, 'This person already activated their account.');
        $url = $this->sendInvite($staff, $request);
        $this->log($request->user(), $staff, 'Invite Resent', "New invite sent to {$staff->email}.", $request);
        $r = back()->with('success', 'New invite sent. The old link no longer works.');

        return config('app.debug') ? $r->with('debug_setup_url', $url) : $r;
    }

    public function cancelInvite(Request $request, int $id)
    {
        $staff = User::findOrFail($id);
        $this->authorize('update', $staff);
        abort_if(! filled($staff->invite_token), 422);
        $staff->forceFill(['invite_token' => null, 'invite_expires_at' => null, 'is_active' => false])->save();
        $this->log($request->user(), $staff, 'Invite Cancelled', "Invite for {$staff->email} cancelled.", $request);

        return back()->with('success', 'Invite cancelled. The link no longer works.');
    }

    public function resetTwoFactor(Request $request, int $id)
    {
        $actor = $request->user();
        $staff = User::findOrFail($id);
        $this->authorize('update', $staff);
        abort_if($staff->role === User::ROLE_ADMIN && ! $this->isOwner($actor), 403);
        $this->totp->reset($staff, $actor, $request);
        if ($staff->id !== $actor->id) {
            DB::table('sessions')->where('user_id', $staff->id)->delete();
        }

        return back()->with('success', 'Authenticator reset. They will scan a new QR code at next sign-in.');
    }

    public function updateTypeDefaults(Request $request, string $type)
    {
        $actor = $request->user();
        abort_unless($this->isOwner($actor), 403, 'Only the Owner can change staff type defaults.');
        $t = config('staff_access.types.'.$type);
        abort_if(! $t || ! empty($t['all']), 422);
        $request->validate(['boxes' => ['array'], 'boxes.*' => [Rule::in(Access::allBoxes())]]);
        $role = Role::where('name', $t['role'])->firstOrFail();
        Access::setRoleBoxes($role, $request->input('boxes', []));
        $n = User::where('role', $t['role'])->count();
        $this->log($actor, null, 'Staff Type Updated', "Changed default permissions for {$t['label']} ({$n} people).", $request);

        return redirect()->route('staff.index', ['tab' => 'staff', 'type' => $type])->with('success', "{$t['label']} defaults saved. Applies to {$n} ".Str::plural('person', $n).' of that type, except their personal changes.');
    }

    public function updateSecurity(Request $request)
    {
        $actor = $request->user();
        abort_unless($this->isOwner($actor), 403, 'Only the Owner can change sign-in security.');
        $request->validate(['mode' => ['required', Rule::in(['app', 'code', 'off'])]]);
        Access::setSetting('security.2fa_mode', $request->input('mode'));
        Access::setSetting('security.2fa_every_login', $request->boolean('every_login'));
        Access::setSetting('security.2fa_email_fallback', $request->boolean('email_fallback'));
        Access::setSetting('security.2fa_lockout', $request->boolean('lockout'));
        $this->log($actor, null, 'Sign-in Security Updated', 'Mode '.$request->input('mode').', every sign-in '.($request->boolean('every_login') ? 'on' : 'off').', email fallback '.($request->boolean('email_fallback') ? 'on' : 'off').'.', $request);

        return redirect()->route('staff.index', ['tab' => 'staff'])->with('success', 'Sign-in security saved.');
    }

    public function updateAway(Request $request)
    {
        $actor = $request->user();
        abort_unless($this->isOwner($actor), 403, 'Only the Owner can turn Away mode on or off.');
        $request->validate(['until' => ['nullable', 'date', 'after_or_equal:today']]);
        $on = $request->boolean('away');
        Access::setSetting('approvals.away_mode', $on, 'approvals');
        Access::setSetting('approvals.away_until', $on ? $request->input('until') : null, 'approvals');
        $this->log($actor, null, $on ? 'Away Mode On' : 'Away Mode Off', $on ? 'Office Manager can approve'.($request->input('until') ? ' until '.$request->input('until') : '').'.' : 'Only the Owner approves.', $request);

        return redirect()->route('staff.index', ['tab' => 'staff'])->with('success', $on ? 'Away mode is on. The Office Manager can approve.' : 'Away mode is off. Only you approve.');
    }

    public function pauseAll(Request $request)
    {
        $actor = $request->user();
        abort_unless($this->isOwner($actor) || $actor->hasPermission('manage_ai_agents'), 403);
        $org = $this->staffAgents->organizationId();
        $resume = $request->boolean('resume');
        $q = AiAgent::query()->when($org, fn ($x) => $x->where('organization_id', $org));
        if ($resume) {
            $ids = (array) Access::setting('agents.paused_by_kill_switch', []);
            $n = AiAgent::whereIn('id', $ids)->update(['is_paused' => false]);
            Access::setSetting('agents.paused_by_kill_switch', [], 'agents');
        } else {
            $ids = (clone $q)->where('is_paused', false)->pluck('id')->all();
            $n = AiAgent::whereIn('id', $ids)->update(['is_paused' => true]);
            Access::setSetting('agents.paused_by_kill_switch', array_values(array_unique(array_merge((array) Access::setting('agents.paused_by_kill_switch', []), $ids))), 'agents');
        }
        $this->log($actor, null, $resume ? 'All Agents Resumed' : 'All Agents Paused', "$n agents ".($resume ? 'resumed' : 'paused').' by '.$actor->name.'.', $request);

        return redirect()->route('staff.index', ['tab' => 'agents'])->with('success', $resume ? "$n agents resumed." : "All agents paused ($n). They can't act until you resume them.");
    }

    // ───────────────────────────── helpers
    protected function sendInvite(User $user, Request $request): string
    {
        $token = Str::random(64);
        $user->forceFill(['invite_token' => $token, 'invite_expires_at' => now()->addHours((int) config('staff_access.invite_hours', 72))])->save();
        $url = route('setup-account', ['email' => $user->email, 'token' => $token]);
        try {
            Mail::to($user->email)->send(new WelcomeStaff($user, $url));
        } catch (\Throwable $e) {
            report($e);
        }

        return $url;
    }

    protected function log(User $actor, ?User $subject, string $action, string $desc, Request $request): void
    {
        try {
            ActivityLog::create([
                'user_id' => $actor->id,
                'organization_id' => $subject?->organization_id ?? $actor->organization_id ?? 1,
                'action' => $action,
                'subject_type' => User::class,
                'subject_id' => $subject?->id ?? $actor->id,
                'description' => $desc,
                'ip_address' => $request->ip(),
            ]);
        } catch (\Throwable) {
        }
    }
}
