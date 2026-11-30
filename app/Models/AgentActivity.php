<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * One row per AI-agent action. This is the fleet's activity log — the single
 * source of truth behind every number on the Staff & AI Agents page. Agents
 * (or the code acting on their behalf) call AgentActivity::record() whenever
 * they do a unit of work; the Staff & AI Agents service reads aggregates back
 * out of here. Empty table = honest "no activity yet", never fabricated stats.
 */
class AgentActivity extends Model
{
    protected $fillable = [
        'organization_id', 'agent_slug', 'action', 'status',
        'minutes_saved', 'subject_type', 'subject_id', 'detail',
    ];

    protected $casts = [
        'minutes_saved' => 'integer',
    ];

    public const STATUS_SUCCESS = 'success';
    public const STATUS_MISS = 'miss';
    public const STATUS_ESCALATED = 'escalated';

    /**
     * Log an agent action. Never throws — logging must not break the work it
     * describes. organization_id is resolved from the caller's context when
     * not supplied.
     *
     * @param  array{minutes_saved?:int,subject?:Model,detail?:string,organization_id?:int}  $opts
     */
    public static function record(string $agentSlug, string $action, string $status = self::STATUS_SUCCESS, array $opts = []): void
    {
        try {
            $orgId = $opts['organization_id'] ?? self::resolveOrganizationId();
            $subject = $opts['subject'] ?? null;

            static::create([
                'organization_id' => $orgId,
                'agent_slug' => $agentSlug,
                'action' => mb_substr($action, 0, 160),
                'status' => in_array($status, [self::STATUS_SUCCESS, self::STATUS_MISS, self::STATUS_ESCALATED], true) ? $status : self::STATUS_SUCCESS,
                'minutes_saved' => $opts['minutes_saved'] ?? null,
                'subject_type' => $subject ? $subject->getMorphClass() : null,
                'subject_id' => $subject?->getKey(),
                'detail' => isset($opts['detail']) ? mb_substr((string) $opts['detail'], 0, 1000) : null,
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    protected static function resolveOrganizationId(): ?int
    {
        if (auth()->check() && auth()->user()->organization_id) {
            return (int) auth()->user()->organization_id;
        }

        try {
            return app(\App\Services\AgencyIdentityService::class)->primaryOrganization()?->id;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Base window query scoped to an organization. */
    protected static function windowQuery(?int $orgId, Carbon $since)
    {
        return static::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('created_at', '>=', $since);
    }

    /**
     * Fleet-wide aggregates over a window.
     *
     * @return array{tasks:int,auto_pct:?float,miss_pct:?float,escalated:int,tasks_today:int,today_auto_pct:?int,minutes_saved:int}
     */
    public static function fleetAggregates(?int $orgId, Carbon $since): array
    {
        $rows = self::windowQuery($orgId, $since)->get(['status', 'minutes_saved', 'created_at']);
        $today = $rows->filter(fn ($r) => $r->created_at->isToday());

        return [
            'tasks' => $rows->count(),
            'auto_pct' => self::autoPct($rows),
            'miss_pct' => self::missPct($rows),
            'escalated' => $rows->where('status', self::STATUS_ESCALATED)->count(),
            'tasks_today' => $today->count(),
            'today_auto_pct' => $today->count() ? (int) round(self::autoPct($today) ?? 0) : null,
            'minutes_saved' => (int) $rows->sum('minutes_saved'),
        ];
    }

    /**
     * Per-agent aggregates keyed by slug.
     *
     * @return array<string, array{tasks:int,auto_pct:float,miss_pct:float,escalated:int}>
     */
    public static function perAgentAggregates(?int $orgId, Carbon $since): array
    {
        return self::windowQuery($orgId, $since)
            ->get(['agent_slug', 'status', 'created_at'])
            ->groupBy('agent_slug')
            ->map(fn (Collection $rows) => [
                'tasks' => $rows->count(),
                'auto_pct' => self::autoPct($rows) ?? 0.0,
                'miss_pct' => self::missPct($rows) ?? 0.0,
                'escalated' => $rows->where('status', self::STATUS_ESCALATED)->count(),
                'last_at' => $rows->max('created_at'),
            ])
            ->all();
    }

    /**
     * Miss-rate per ISO week for the last N weeks (oldest first).
     * Returns [] when there is no activity at all in the window.
     *
     * @return array<int, array{label:string,rate:float,total:int}>
     */
    public static function weeklyMissRate(?int $orgId, int $weeks, Carbon $now): array
    {
        $since = $now->copy()->subWeeks($weeks)->startOfWeek();
        $rows = self::windowQuery($orgId, $since)->get(['status', 'created_at']);

        if ($rows->isEmpty()) {
            return [];
        }

        $out = [];
        for ($i = $weeks - 1; $i >= 0; $i--) {
            $weekStart = $now->copy()->subWeeks($i)->startOfWeek();
            $weekEnd = $weekStart->copy()->endOfWeek();
            $inWeek = $rows->filter(fn ($r) => $r->created_at->betweenIncluded($weekStart, $weekEnd));
            $out[] = [
                'label' => 'W'.($weeks - $i),
                'rate' => self::missPct($inWeek) ?? 0.0,
                'total' => $inWeek->count(),
            ];
        }

        return $out;
    }

    /** Recent escalations (agent handed work to a human) for the alerts feed. */
    public static function recentEscalations(?int $orgId, int $limit, Carbon $since): Collection
    {
        return self::windowQuery($orgId, $since)
            ->where('status', self::STATUS_ESCALATED)
            ->latest()
            ->limit($limit)
            ->get();
    }

    protected static function autoPct(Collection $rows): ?float
    {
        $total = $rows->count();
        if ($total === 0) {
            return null;
        }

        return round($rows->where('status', self::STATUS_SUCCESS)->count() / $total * 100, 1);
    }

    protected static function missPct(Collection $rows): ?float
    {
        $total = $rows->count();
        if ($total === 0) {
            return null;
        }

        return round($rows->where('status', self::STATUS_MISS)->count() / $total * 100, 1);
    }
}
