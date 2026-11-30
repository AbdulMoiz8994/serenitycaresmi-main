<?php

namespace App\Services;

use App\Models\AgentActivity;
use App\Models\User;
use Illuminate\Support\Collection;

class StaffAiAgentsService
{
    public function __construct(
        protected GlobalSettingsService $globalSettings,
        protected AiAgentRegistryService $registry,
    ) {}

    public function ceiling(): float
    {
        return (float) ($this->globalSettings->get('automation.miss_rate_ceiling')
            ?? config('staff_ai_agents.miss_rate_ceiling', 2.0));
    }

    public function defaultApprovalThreshold(): int
    {
        return (int) ($this->globalSettings->get('automation.approval_threshold') ?? 5000);
    }

    public function organizationId(): ?int
    {
        $user = auth()->user();

        if ($user?->organization_id) {
            return (int) $user->organization_id;
        }

        return app(AgencyIdentityService::class)->primaryOrganization()?->id;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function agents(): Collection
    {
        $orgId = $this->organizationId();
        if ($orgId) {
            $this->registry->migrateLegacySettings($orgId);
        }

        $stats = $this->statsBySlug();

        return $this->registry->agentsForOrganization($orgId)
            ->map(fn (array $a) => $this->decorateWithStats($a, $stats));
    }

    public function agent(string $slug): ?array
    {
        $model = $this->registry->findBySlug($this->organizationId(), $slug);

        return $model ? $this->decorateWithStats($this->registry->present($model), $this->statsBySlug()) : null;
    }

    /** Activity window backing every performance figure on this page. */
    protected function windowStart(): \Carbon\Carbon
    {
        return now()->subDays(30);
    }

    /** @var array<string, array>|null */
    protected ?array $statsCache = null;

    protected function statsBySlug(): array
    {
        return $this->statsCache ??= AgentActivity::perAgentAggregates($this->organizationId(), $this->windowStart());
    }

    /**
     * Replace the (formerly hard-coded) per-agent performance fields with real
     * figures from the activity log. No rows for an agent → honest zeros.
     */
    protected function decorateWithStats(array $agent, array $stats): array
    {
        $s = $stats[$agent['slug']] ?? null;
        $agent['tasks_may'] = $s['tasks'] ?? 0;
        $agent['auto_handled_pct'] = $s ? (int) round($s['auto_pct']) : 0;
        $agent['escalated'] = $s['escalated'] ?? 0;
        $agent['miss_rate_pct'] = $s ? $s['miss_pct'] : 0;
        $agent['last_run'] = ($s && ! empty($s['last_at']))
            ? 'Last action · '.$s['last_at']->diffForHumans()
            : 'No activity yet';

        return $agent;
    }

    protected function agentShortName(string $slug): string
    {
        return config("staff_ai_agents.agents.{$slug}.short_name")
            ?? config("staff_ai_agents.agents.{$slug}.name")
            ?? ucfirst($slug);
    }

    public function agentModel(string $slug): ?\App\Models\AiAgent
    {
        return $this->registry->findBySlug($this->organizationId(), $slug);
    }

    public function agentsOnWatchCount(): int
    {
        return $this->agents()->where('on_watch', true)->count();
    }

    public function activeAgentsCount(): int
    {
        return $this->agents()->filter(fn (array $a) => ($a['is_enabled'] ?? true) && ! ($a['paused'] ?? false))->count();
    }

    public function fleetKpis(string $tab = 'agents'): array
    {
        $orgId = $this->organizationId();
        $fleet = AgentActivity::fleetAggregates($orgId, $this->windowStart());
        $active = $this->activeAgentsCount();
        $ceiling = $this->ceiling();
        $awaitingApproval = app(WorkflowQueueService::class)->approvalCount(
            app(ApprovalQueueMetricsService::class)->approvalOrganizationId()
        );

        $hasData = $fleet['tasks'] > 0;
        $autoVal = $fleet['auto_pct'] !== null ? $fleet['auto_pct'].'%' : '—';
        $missVal = $fleet['miss_pct'] !== null ? $fleet['miss_pct'].'%' : '—';
        $hrsVal = $fleet['minutes_saved'] > 0 ? '~'.round($fleet['minutes_saved'] / 60) : '—';
        $escalations7d = AgentActivity::recentEscalations($orgId, 500, now()->subDays(7))->count();

        if ($tab === 'operations') {
            return [
                ['label' => 'Actions (30d)', 'value' => (string) $fleet['tasks'], 'sub' => $hasData ? 'logged activity' : 'none logged yet', 'tone' => 'ok'],
                ['label' => 'Tasks today', 'value' => (string) $fleet['tasks_today'], 'sub' => $fleet['today_auto_pct'] !== null ? $fleet['today_auto_pct'].'% auto' : 'none today', 'tone' => 'ok'],
                ['label' => 'Fleet miss-rate', 'value' => $missVal, 'sub' => 'ceiling '.$ceiling.'%', 'tone' => 'ok'],
                ['label' => 'Escalations (7d)', 'value' => (string) $escalations7d, 'sub' => 'handed to you', 'tone' => 'alert'],
                ['label' => 'Awaiting approval', 'value' => (string) $awaitingApproval, 'sub' => 'in your queue', 'tone' => 'alert'],
            ];
        }

        return [
            ['label' => 'Agents active', 'value' => (string) $active, 'sub' => 'of '.$this->registry->catalogCount().' in fleet', 'tone' => 'ok'],
            ['label' => 'Automation rate', 'value' => $autoVal, 'sub' => $hasData ? 'tasks handled (30d)' : 'no activity yet', 'tone' => 'ok'],
            ['label' => 'Miss-rate (fleet)', 'value' => $missVal, 'sub' => 'ceiling '.$ceiling.'%', 'tone' => 'ok'],
            ['label' => 'Awaiting your approval', 'value' => (string) $awaitingApproval, 'sub' => 'in Workflow Queues', 'tone' => 'alert'],
            ['label' => 'Hrs saved (est.)', 'value' => $hrsVal, 'sub' => 'last 30 days', 'tone' => 'default'],
        ];
    }

    public function leaderboard(): array
    {
        return $this->agents()
            ->sortByDesc('tasks_may')
            ->map(fn (array $agent) => [
                'name' => $agent['short_name'],
                'slug' => $agent['slug'],
                'tasks' => number_format($agent['tasks_may'] ?? 0),
                'auto_pct' => ($agent['auto_handled_pct'] ?? 0).'%',
                'escalated' => $agent['escalated'] ?? 0,
                'miss_rate' => ($agent['miss_rate_pct'] ?? 0).'%',
                'miss_warn' => ($agent['miss_rate_pct'] ?? 0) >= 1.5,
                'status' => $agent['on_watch'] ? 'On watch' : ($agent['paused'] ? 'Paused' : 'Healthy'),
                'pill' => $agent['on_watch'] ? 'amber' : ($agent['paused'] ? 'gray' : 'green'),
            ])
            ->values()
            ->all();
    }

    public function missRateChart(): array
    {
        $weeks = AgentActivity::weeklyMissRate($this->organizationId(), 12, now());
        if (empty($weeks)) {
            return [];
        }

        $ceiling = $this->ceiling();
        $max = max(array_merge([$ceiling, 1], array_map(fn ($w) => $w['rate'], $weeks)));

        return array_map(fn ($w) => [
            'label' => $w['label'],
            'rate' => $w['rate'],
            'height_pct' => round(($w['rate'] / $max) * 100),
        ], $weeks);
    }

    public function alerts(): array
    {
        $orgId = $this->organizationId();
        $awaiting = app(WorkflowQueueService::class)->approvalCount(
            app(ApprovalQueueMetricsService::class)->approvalOrganizationId()
        );

        $out = [];

        if ($awaiting > 0) {
            $out[] = [
                'tone' => 'now',
                'title' => $awaiting.' item'.($awaiting === 1 ? '' : 's').' awaiting your approval',
                'detail' => 'across the fleet',
                'time' => 'live · open queue',
                'link' => route('workflow-queues'),
            ];
        }

        foreach (AgentActivity::recentEscalations($orgId, 6, now()->subDays(30)) as $esc) {
            $out[] = [
                'tone' => 'esc',
                'title' => $this->agentShortName($esc->agent_slug).' — '.$esc->action,
                'detail' => 'escalated to you',
                'time' => $esc->created_at?->diffForHumans(),
                'link' => null,
            ];
        }

        return $out;
    }

    public function staffUsers(): Collection
    {
        $orgId = $this->organizationId();

        return User::query()
            ->with('roleModel')
            ->when($orgId, fn ($q) => $q->where(function ($inner) use ($orgId) {
                $inner->where('organization_id', $orgId);
                if (auth()->user()?->isSuperAdmin()) {
                    $inner->orWhereNull('organization_id');
                }
            }))
            ->where('role', '!=', User::ROLE_SUPER_ADMIN)
            ->where('role', '!=', User::ROLE_AI_AGENT)
            ->where('role', '!=', User::ROLE_EMPLOYEE)
            ->whereDoesntHave('aiAgent')
            ->orderBy('name')
            ->get();
    }

    public function staffKpis(): array
    {
        $users = $this->staffUsers();
        $owner = $users->first();
        $pendingInvites = $users->where('is_active', false)->whereNotNull('invite_token')->count();
        $require2fa = (bool) $this->globalSettings->get('security.require_2fa');
        $ownerInitials = $owner ? $this->initials($owner->name) : '—';

        return [
            ['label' => 'Human users', 'value' => (string) $users->count(), 'sub' => $users->count() === 1 ? 'you' : 'active accounts', 'tone' => 'default'],
            ['label' => 'Owner / approver', 'value' => $owner ? $this->shortName($owner->name) : '—', 'sub' => 'single approval gate', 'tone' => 'ok'],
            ['label' => 'Pending invites', 'value' => (string) $pendingInvites, 'sub' => $pendingInvites ? 'awaiting setup' : '—', 'tone' => 'default'],
            ['label' => '2FA enabled', 'value' => $require2fa ? 'Yes' : 'No', 'sub' => 'required', 'tone' => $require2fa ? 'ok' : 'alert'],
        ];
    }

    public function staffRoleLabel(User $user): string
    {
        return match ($user->role) {
            User::ROLE_ADMIN => 'Owner',
            User::ROLE_STAFF => 'Admin',
            User::ROLE_AI_AGENT => 'AI Agent',
            default => $user->role,
        };
    }

    public function staffPermissionsSummary(User $user): string
    {
        return match ($user->role) {
            User::ROLE_ADMIN => 'Full access · sole approver · agent config',
            User::ROLE_STAFF => 'Operations access · limited approvals',
            User::ROLE_AI_AGENT => 'Agent-scoped permissions · API runtime',
            default => 'Role-based permissions',
        };
    }

    public function userHas2fa(User $user): bool
    {
        return $user->two_factor_verified_at !== null;
    }

    public function userLastActive(User $user): string
    {
        if ($user->id === auth()->id()) {
            return 'Now';
        }

        return 'Recently';
    }

    /**
     * @param  array<string, mixed>  $config
     */
    public function saveAgentConfig(string $slug, array $config): void
    {
        $agent = $this->agentModel($slug);
        if (! $agent) {
            return;
        }

        app(AiAgentRegistryService::class)->update($agent, [
            'autonomy_mode' => $config['autonomy_mode'] ?? $agent->autonomy_mode,
            'guardrails' => $config['guardrails'] ?? $agent->guardrails,
            'action_autonomy' => $config['action_autonomy'] ?? $agent->action_autonomy,
            'permission_slugs' => $config['permission_slugs'] ?? $agent->permission_slugs,
            'scope_programs' => $config['scope_programs'] ?? $agent->scope_programs,
            'scope_client_ids' => $config['scope_client_ids'] ?? $agent->scope_client_ids,
            'scope_location_ids' => $config['scope_location_ids'] ?? $agent->scope_location_ids,
            'credential_keys' => $config['credential_keys'] ?? $agent->credential_keys,
        ]);
    }

    public function pauseAgent(string $slug, bool $paused = true): void
    {
        $agent = $this->agentModel($slug);
        if ($agent) {
            app(AiAgentRegistryService::class)->setPaused($agent, $paused);
        }
    }

    protected function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        return strtoupper(collect($parts)->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode(''));
    }

    protected function shortName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        if (count($parts) < 2) {
            return $name;
        }

        return $parts[0].' '.mb_substr($parts[1], 0, 1).'.';
    }
}
