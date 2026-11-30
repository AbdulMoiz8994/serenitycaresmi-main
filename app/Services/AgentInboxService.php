<?php

namespace App\Services;

use App\Models\AgentActivity;
use App\Models\AiAgent;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkflowQueueItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Agent-raised queue items (approvals, problems, human tasks), the owner's
 * decisions sent back to agents, built-in problem checks and snoozes.
 *
 * Agent items live in workflow_queue_items with slug "agent-{agent}-{hash}"
 * and meta.source = "agent". Snoozes use queue_type "snooze".
 */
class AgentInboxService
{
    public const SOURCE = 'agent';

    public const TYPE_SNOOZE = 'snooze';

    /** Actions Valora runs itself when the owner approves an agent item. */
    public const RUNNABLE_ACTIONS = ['task.complete', 'task.create'];

    public function createItem(AiAgent $agent, array $data): WorkflowQueueItem
    {
        $type = $data['type'];
        $ref = $data['external_ref'] ?? null;
        $hash = $ref ? substr(sha1($agent->id.'|'.$ref), 0, 20) : Str::lower(Str::random(20));
        $slug = mb_substr('agent-'.$agent->slug.'-'.$hash, 0, 120);

        $existing = WorkflowQueueItem::query()
            ->where('organization_id', $agent->organization_id)
            ->where('slug', $slug)
            ->first();

        if ($existing) {
            return $existing;
        }

        $hours = (int) ($data['due_in_hours'] ?? match ($type) {
            WorkflowQueueItem::TYPE_EXCEPTION => 8,
            WorkflowQueueItem::TYPE_HUMAN_TASK => 48,
            default => 24,
        });

        $subjectType = null;
        $subjectId = null;
        if (! empty($data['client_id'])) {
            $subjectType = (new Client)->getMorphClass();
            $subjectId = (int) $data['client_id'];
        } elseif (! empty($data['employee_id'])) {
            $subjectType = (new Employee)->getMorphClass();
            $subjectId = (int) $data['employee_id'];
        }

        $item = WorkflowQueueItem::create([
            'organization_id' => $agent->organization_id,
            'queue_type' => $type,
            'slug' => $slug,
            'status' => WorkflowQueueItem::STATUS_PENDING,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'sla_due_at' => now()->addHours(max(1, $hours)),
            'meta' => [
                'source' => self::SOURCE,
                'agent_id' => $agent->id,
                'agent_slug' => $agent->slug,
                'agent_name' => $this->agentLabel($agent),
                'title' => $data['title'],
                'description' => $data['summary'] ?? null,
                'summary' => $data['summary'] ?? null,
                'severity' => $data['severity'] ?? 'normal',
                'facts' => array_values($data['facts'] ?? []),
                'evidence' => $data['evidence'] ?? null,
                'on_approve' => $data['on_approve'] ?? null,
                'on_reject' => $data['on_reject'] ?? null,
                'action' => $data['action'] ?? null,
                'client_id' => $data['client_id'] ?? null,
                'employee_id' => $data['employee_id'] ?? null,
                'external_ref' => $ref,
                'link_url' => $data['link_url'] ?? null,
                'link_label' => $data['link_label'] ?? null,
                'assignee' => $data['assignee'] ?? 'Anyone',
                'raised_at' => now()->toIso8601String(),
            ],
        ]);

        AgentActivity::record($agent->slug, 'Sent to your queue: '.$data['title'], AgentActivity::STATUS_ESCALATED, [
            'organization_id' => $agent->organization_id,
            'detail' => ucfirst(str_replace('_', ' ', $type)),
        ]);

        try {
            app(AgentNotifier::class)->itemRaised($item);
        } catch (\Throwable $e) {
            report($e);
        }

        return $item;
    }

    public function agentLabel(AiAgent $agent): string
    {
        return (string) ($agent->short_name ?: $agent->name);
    }

    public function isAgentItem(?WorkflowQueueItem $item): bool
    {
        return $item !== null && (($item->meta['source'] ?? null) === self::SOURCE);
    }

    public function findPendingBySlug(?int $orgId, string $slug): ?WorkflowQueueItem
    {
        $item = WorkflowQueueItem::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('slug', $slug)
            ->where('status', WorkflowQueueItem::STATUS_PENDING)
            ->where('queue_type', '!=', self::TYPE_SNOOZE)
            ->first();

        return $this->isAgentItem($item) ? $item : null;
    }

    /**
     * Pending agent items of one queue type, most urgent first.
     */
    public function pending(?int $orgId, string $type): Collection
    {
        return WorkflowQueueItem::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('queue_type', $type)
            ->where('status', WorkflowQueueItem::STATUS_PENDING)
            ->where('slug', 'like', 'agent-%')
            ->orderBy('sla_due_at')
            ->get()
            ->filter(fn (WorkflowQueueItem $i) => $this->isAgentItem($i))
            ->values();
    }

    /**
     * Record the owner's decision. decision: approve|reject|complete|dismiss|hold
     *
     * @return array{status:string,message:string}
     */
    public function decide(WorkflowQueueItem $item, string $decision, ?string $note = null, ?int $userId = null): array
    {
        $userId ??= auth()->id();
        $who = $item->meta['agent_name'] ?? 'The agent';

        if ($decision === 'hold' || $decision === 'snooze') {
            $this->snoozeUntilMorning($item->organization_id, $item->slug, $userId);

            return ['status' => WorkflowQueueItem::STATUS_PENDING, 'message' => 'Snoozed until tomorrow. '.$who.' keeps waiting.'];
        }

        $status = match ($decision) {
            'approve' => WorkflowQueueItem::STATUS_APPROVED,
            'complete' => WorkflowQueueItem::STATUS_COMPLETED,
            'reject' => WorkflowQueueItem::STATUS_REJECTED,
            default => WorkflowQueueItem::STATUS_DISMISSED,
        };

        $execution = in_array($status, [WorkflowQueueItem::STATUS_APPROVED, WorkflowQueueItem::STATUS_COMPLETED], true)
            ? $this->runAction($item)
            : null;

        $meta = $item->meta ?? [];
        $meta['decision'] = [
            'status' => $status,
            'note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 1000) : null,
            'by' => $userId ? User::query()->find($userId)?->name : null,
            'at' => now()->toIso8601String(),
            'execution' => $execution,
        ];

        $item->update([
            'status' => $status,
            'resolved_at' => now(),
            'resolved_by' => $userId,
            'meta' => $meta,
        ]);

        try {
            app(AgentNotifier::class)->decisionMade($item->fresh());
        } catch (\Throwable $e) {
            report($e);
        }

        $message = match ($status) {
            WorkflowQueueItem::STATUS_APPROVED => 'Approved. '.$who.' will pick it up.',
            WorkflowQueueItem::STATUS_COMPLETED => 'Marked done. '.$who.' has been told.',
            WorkflowQueueItem::STATUS_REJECTED => 'Sent back to '.$who.($meta['decision']['note'] ? ' with your note.' : '.'),
            default => 'Dismissed.',
        };

        if (is_array($execution) && ($execution['ok'] ?? true) === false) {
            $message .= ' Note: '.$execution['message'];
        }

        return ['status' => $status, 'message' => $message];
    }

    /**
     * Run the small set of actions Valora can execute itself. Anything else
     * is carried out by the agent after it reads the decision.
     */
    protected function runAction(WorkflowQueueItem $item): ?array
    {
        $action = $item->meta['action'] ?? null;
        $key = is_array($action) ? ($action['key'] ?? null) : null;
        $p = is_array($action) ? (array) ($action['payload'] ?? []) : [];

        if (! $key) {
            return null;
        }

        try {
            switch ($key) {
                case 'task.complete':
                    $task = Task::query()->where('organization_id', $item->organization_id)->find((int) ($p['task_id'] ?? 0));
                    if (! $task) {
                        return ['key' => $key, 'ok' => false, 'message' => 'the linked task was not found.'];
                    }
                    $task->markDone();

                    return ['key' => $key, 'ok' => true, 'task_id' => $task->id];

                case 'task.create':
                    $priority = in_array($p['priority'] ?? '', ['low', 'medium', 'high'], true) ? $p['priority'] : 'medium';
                    $task = Task::create([
                        'organization_id' => $item->organization_id,
                        'title' => mb_substr((string) ($p['title'] ?? ($item->meta['title'] ?? 'Follow-up')), 0, 191),
                        'description' => $p['description'] ?? ($item->meta['summary'] ?? null),
                        'status' => Task::STATUS_TODO,
                        'priority' => $priority,
                        'due_date' => ! empty($p['due_date']) ? Carbon::parse($p['due_date'])->toDateString() : null,
                        'assignee_type' => Task::ASSIGNEE_USER,
                        'assignee_user_id' => $p['assignee_user_id'] ?? null,
                        'client_id' => $item->meta['client_id'] ?? null,
                        'employee_id' => $item->meta['employee_id'] ?? null,
                        'source' => Task::SOURCE_SYSTEM,
                        'awaiting_approval' => false,
                    ]);

                    return ['key' => $key, 'ok' => true, 'task_id' => $task->id];

                default:
                    return ['key' => $key, 'ok' => true, 'runs_in' => 'agent'];
            }
        } catch (\Throwable $e) {
            report($e);

            return ['key' => $key, 'ok' => false, 'message' => 'Valora could not run '.$key.'.'];
        }
    }

    public function snooze(?int $orgId, string $key, int $hours = 24, ?int $userId = null): void
    {
        WorkflowQueueItem::updateOrCreate(
            ['organization_id' => $orgId, 'queue_type' => self::TYPE_SNOOZE, 'slug' => mb_substr($key, 0, 120)],
            [
                'status' => WorkflowQueueItem::STATUS_PENDING,
                'sla_due_at' => now()->addHours(max(1, $hours)),
                'resolved_by' => $userId ?? auth()->id(),
                'resolved_at' => null,
            ],
        );
    }

    /** Snooze until 8:00 tomorrow morning (agency time). */

    public function snoozeUntilMorning(?int $orgId, string $key, ?int $userId = null): void

    {

        $mins = (int) now()->diffInMinutes(now()->addDay()->setTime(8, 0), false);

        $this->snooze($orgId, $key, max(1, (int) ceil($mins / 60)), $userId);

    }


    /** @return list<string> */
    public function snoozedKeys(?int $orgId): array
    {
        return WorkflowQueueItem::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('queue_type', self::TYPE_SNOOZE)
            ->where('sla_due_at', '>', now())
            ->pluck('slug')
            ->all();
    }

    /** @return array{label:string,tone:string} */
    public function slaFor(?WorkflowQueueItem $item): array
    {
        if (! $item || ! $item->sla_due_at) {
            return ['label' => 'Due in 24h', 'tone' => 'ok'];
        }

        $mins = (int) now()->diffInMinutes($item->sla_due_at, false);
        if ($mins <= 0) {
            return ['label' => 'Overdue', 'tone' => 'now'];
        }

        $h = (int) ceil($mins / 60);

        return [
            'label' => $h >= 48 ? 'Due in '.intdiv($h, 24).'d' : 'Due in '.$h.'h',
            'tone' => $h <= 3 ? 'now' : ($h <= 8 ? 'soon' : 'ok'),
        ];
    }

    /**
     * Agent approval in the shape buildLegacyApprovalQueue() uses, so the
     * dashboard, sidebar badge and queue counts all include it.
     */
    public function legacyApproval(WorkflowQueueItem $item): array
    {
        $m = $item->meta ?? [];

        return [
            'key' => $item->slug,
            'kind' => 'Agent request',
            'title' => $m['title'] ?? 'Agent request',
            'subtitle' => ($m['agent_name'] ?? 'Agent').' · '.($m['summary'] ?? 'waiting for your decision'),
            'approveType' => 'agent_item',
            'approveId' => $item->id,
            'approveUrl' => route('dashboard.approve', ['type' => 'agent_item', 'id' => $item->id]),
            'reviewUrl' => $m['link_url'] ?? route('workflow-queues', ['item' => $item->slug]),
            'reviewKey' => 'agent|'.$item->id,
            'canApprove' => true,
            'agentItemId' => $item->id,
        ];
    }

    /** Card for the classic Workflow Queues view. */
    public function legacyCard(array $legacy): array
    {
        $item = WorkflowQueueItem::query()->find($legacy['agentItemId'] ?? 0);
        $m = $item?->meta ?? [];
        $sla = $this->slaFor($item);
        $context = collect($m['facts'] ?? [])
            ->take(4)
            ->map(fn ($f) => ['label' => (string) ($f['label'] ?? ''), 'value' => (string) ($f['value'] ?? '')])
            ->values()
            ->all();

        return [
            'slug' => $legacy['key'],
            'live' => true,
            'kind' => 'Agent request',
            'category' => ($m['agent_name'] ?? 'Agent').' · needs your OK',
            'title' => $legacy['title'],
            'urgent' => $sla['tone'] === 'now',
            'sla' => $sla,
            'context' => $context ?: [['label' => 'Summary', 'value' => $m['summary'] ?? '—']],
            'reason' => $m['evidence'] ?? ($m['on_approve'] ?? 'Approve to let the agent continue.'),
            'reason_tone' => ($m['severity'] ?? '') === 'urgent' ? 'warn' : 'info',
            'actions' => [
                ['label' => '✓ Approve', 'action' => 'approve', 'variant' => 'success'],
                ['label' => 'Hold', 'action' => 'hold', 'variant' => 'secondary'],
                ['label' => 'Reject', 'action' => 'reject', 'variant' => 'danger'],
            ],
            'review_label' => $m['link_label'] ?? 'Open →',
            'review_url' => $legacy['reviewUrl'] ?? null,
            'approve_type' => 'agent_item',
            'approve_id' => $legacy['approveId'] ?? null,
        ];
    }

    /**
     * Problems: agent-raised exceptions plus built-in checks.
     * Shape matches the classic exception rows (slug, icon, title, description,
     * link_label, link_url) with extra keys for the inbox.
     *
     * @return list<array<string, mixed>>
     */
    public function exceptionItems(?int $orgId): array
    {
        $out = [];

        foreach ($this->pending($orgId, WorkflowQueueItem::TYPE_EXCEPTION) as $item) {
            $m = $item->meta ?? [];
            $out[] = [
                'slug' => $item->slug,
                'icon' => '⚠️',
                'title' => $m['title'] ?? 'Agent problem',
                'description' => $m['summary'] ?? ($m['evidence'] ?? ''),
                'link_label' => $m['link_label'] ?? 'Open',
                'link_url' => $m['link_url'] ?? null,
                'agent_item_id' => $item->id,
                'agent_slug' => $m['agent_slug'] ?? null,
                'severity' => $m['severity'] ?? 'normal',
                'sla' => $this->slaFor($item),
                'facts' => $m['facts'] ?? [],
                'evidence' => $m['evidence'] ?? null,
                'on_approve' => $m['on_approve'] ?? null,
            ];
        }

        // Built-in: a visit clocked in more than 12 hours ago with no clock-out.
        try {
            $visits = DB::table('schedules as s')
                ->leftJoin('clients as c', 'c.id', '=', 's.client_id')
                ->leftJoin('employees as e', 'e.id', '=', 's.employee_id')
                ->when($orgId, fn ($q) => $q->where('s.organization_id', $orgId))
                ->whereNull('s.deleted_at')
                ->whereNotNull('s.actual_clock_in')
                ->whereNull('s.actual_clock_out')
                ->where('s.actual_clock_in', '<=', now()->subHours(12))
                ->orderBy('s.actual_clock_in')
                ->limit(25)
                ->get(['s.id', 's.client_id', 's.actual_clock_in', 'c.first_name as cf', 'c.last_name as cl', 'e.first_name as ef', 'e.last_name as el']);

            foreach ($visits as $v) {
                $in = Carbon::parse($v->actual_clock_in);
                $cg = trim(($v->ef ?? '').' '.($v->el ?? '')) ?: 'Caregiver';
                $cl = trim(($v->cf ?? '').' '.($v->cl ?? '')) ?: 'the client';
                $out[] = [
                    'slug' => 'exc-visit-noclockout-'.$v->id,
                    'icon' => '⏱️',
                    'title' => 'Visit has no clock-out — '.$cg,
                    'description' => 'Clocked in at '.$cl.' on '.$in->format('M j, g:i A').'. The visit can’t be billed or paid until the clock-out is fixed.',
                    'link_label' => 'Fix visit',
                    'link_url' => route('schedule.edit', $v->id),
                    'builtin' => 'visit',
                    'severity' => $in->lt(now()->subDays(2)) ? 'urgent' : 'high',
                    'sla' => ['label' => 'Open '.$in->diffForHumans(null, true), 'tone' => 'now'],
                    'facts' => [
                        ['label' => 'Caregiver', 'value' => $cg],
                        ['label' => 'Client', 'value' => $cl],
                        ['label' => 'Clock-in', 'value' => $in->format('M j, g:i A')],
                        ['label' => 'Clock-out', 'value' => 'Missing'],
                    ],
                ];
            }
        } catch (\Throwable $e) {
            report($e);
        }

        // Built-in: payments (Sigma / remittance) that could not be matched to a claim.
        try {
            $rows = DB::table('payment_match_reviews')
                ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
                ->where('status', 'open')
                ->orderByDesc('created_at')
                ->limit(25)
                ->get();

            foreach ($rows as $r) {
                $amount = '$'.number_format((float) $r->amount, 2);
                $out[] = [
                    'slug' => 'exc-payment-'.$r->id,
                    'icon' => '💵',
                    'title' => 'Payment couldn’t be matched — '.($r->raw_name ?: 'unknown name'),
                    'description' => $amount.($r->raw_period ? ' for '.$r->raw_period : '').'. '.($r->reason ?: 'No claim matched this payment.'),
                    'link_label' => 'Match payment',
                    'link_url' => route('billing-claims-audit.index'),
                    'builtin' => 'payment',
                    'severity' => 'high',
                    'sla' => ['label' => 'Received '.Carbon::parse($r->created_at)->diffForHumans(null, true).' ago', 'tone' => 'soon'],
                    'facts' => array_values(array_filter([
                        ['label' => 'Source', 'value' => strtoupper((string) $r->source)],
                        ['label' => 'Amount', 'value' => $amount],
                        $r->paid_hours ? ['label' => 'Hours paid', 'value' => (string) $r->paid_hours] : null,
                        $r->raw_claim ? ['label' => 'Claim ref', 'value' => (string) $r->raw_claim] : null,
                    ])),
                ];
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $dismissed = WorkflowQueueItem::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('queue_type', WorkflowQueueItem::TYPE_EXCEPTION)
            ->where('slug', 'like', 'exc-%')
            ->where('status', '!=', WorkflowQueueItem::STATUS_PENDING)
            ->pluck('slug')
            ->all();

        return array_values(array_filter($out, fn (array $e) => ! in_array($e['slug'], $dismissed, true)));
    }

    public function heartbeat(AiAgent $agent): void
    {
        Cache::put('agent-heartbeat:'.$agent->id, now()->toIso8601String(), now()->addDays(30));
    }

    /**
     * Connection and workload summary for one agent (Staff & AI Agents).
     *
     * @return array{connected:bool,last_seen:?Carbon,last_seen_label:string,waiting:int,waiting_items:list<array>,open_tasks:int,spark:list<int>}
     */
    public function agentSummary(AiAgent $agent): array
    {
        $beat = Cache::get('agent-heartbeat:'.$agent->id);
        $token = $agent->user_id
            ? DB::table('personal_access_tokens')
                ->where('tokenable_type', (new User)->getMorphClass())
                ->where('tokenable_id', $agent->user_id)
                ->where('name', 'agent-runtime')
                ->orderByDesc('id')
                ->first(['last_used_at', 'created_at'])
            : null;

        $times = array_filter([
            $beat ? Carbon::parse($beat) : null,
            $token?->last_used_at ? Carbon::parse($token->last_used_at) : null,
        ]);
        $lastSeen = $times ? collect($times)->max() : null;

        $waiting = WorkflowQueueItem::query()
            ->where('organization_id', $agent->organization_id)
            ->where('status', WorkflowQueueItem::STATUS_PENDING)
            ->where('queue_type', '!=', self::TYPE_SNOOZE)
            ->where('slug', 'like', 'agent-'.$agent->slug.'-%')
            ->orderBy('sla_due_at')
            ->get();

        $openTasks = Task::query()
            ->where('assignee_type', Task::ASSIGNEE_AGENT)
            ->where('assignee_agent_id', $agent->id)
            ->whereIn('status', [Task::STATUS_TODO, Task::STATUS_IN_PROGRESS, Task::STATUS_REOPEN, Task::STATUS_OVERDUE])
            ->count();

        $since = now()->subDays(6)->startOfDay();
        $byDay = AgentActivity::query()
            ->where('agent_slug', $agent->slug)
            ->where('created_at', '>=', $since)
            ->get(['created_at'])
            ->groupBy(fn ($r) => $r->created_at->toDateString())
            ->map->count();
        $spark = [];
        for ($i = 6; $i >= 0; $i--) {
            $spark[] = (int) ($byDay[now()->subDays($i)->toDateString()] ?? 0);
        }

        return [
            'connected' => $token !== null,
            'token_created' => $token?->created_at ? Carbon::parse($token->created_at) : null,
            'last_seen' => $lastSeen,
            'last_seen_label' => $lastSeen ? 'Last seen '.$lastSeen->diffForHumans() : ($token ? 'Token issued, not used yet' : 'Not connected'),
            'waiting' => $waiting->count(),
            'waiting_items' => $waiting->take(6)->map(fn (WorkflowQueueItem $i) => [
                'slug' => $i->slug,
                'title' => $i->meta['title'] ?? 'Item',
                'type' => $i->queue_type,
                'sla' => $this->slaFor($i),
            ])->values()->all(),
            'open_tasks' => $openTasks,
            'spark' => $spark,
            'week_total' => array_sum($spark),
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    public function decisionsFor(AiAgent $agent, ?Carbon $since = null): Collection
    {
        return WorkflowQueueItem::query()
            ->where('organization_id', $agent->organization_id)
            ->where('slug', 'like', 'agent-'.$agent->slug.'-%')
            ->where('queue_type', '!=', self::TYPE_SNOOZE)
            ->where('status', '!=', WorkflowQueueItem::STATUS_PENDING)
            ->where('resolved_at', '>=', $since ?? now()->subDays(7))
            ->orderBy('resolved_at')
            ->limit(200)
            ->get()
            ->map(fn (WorkflowQueueItem $i) => $this->toApi($i));
    }

    /** @return array<string, mixed> */
    public function toApi(WorkflowQueueItem $i): array
    {
        $m = $i->meta ?? [];

        return [
            'id' => $i->id,
            'type' => $i->queue_type,
            'status' => $i->status,
            'title' => $m['title'] ?? null,
            'external_ref' => $m['external_ref'] ?? null,
            'action' => $m['action'] ?? null,
            'created_at' => $i->created_at?->toIso8601String(),
            'due_at' => $i->sla_due_at?->toIso8601String(),
            'resolved_at' => $i->resolved_at?->toIso8601String(),
            'decision' => $m['decision'] ?? null,
        ];
    }
}