<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AgentActivity;
use App\Models\AiAgent;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Task;
use App\Models\TaskComment;
use App\Models\WorkflowQueueItem;
use App\Services\AgentInboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Runtime API for AI agents (AWS orchestrator → Valora).
 * Base URL: /api/agent/v1   Auth: Authorization: Bearer <agent token>
 */
class AgentApiController extends Controller
{
    public function __construct(protected AgentInboxService $inbox) {}

    protected function agent(Request $request): AiAgent
    {
        return $request->attributes->get('ai_agent');
    }

    protected function isAutonomous(AiAgent $agent): bool
    {
        return str_starts_with((string) $agent->autonomy_mode, 'autonomous');
    }

    /** GET /me — who am I, what may I do. */
    public function me(Request $request): JsonResponse
    {
        $a = $this->agent($request);

        return response()->json([
            'ok' => true,
            'agent' => [
                'id' => $a->id,
                'slug' => $a->slug,
                'name' => $a->name,
                'autonomy_mode' => $a->autonomy_mode,
                'works_alone' => $this->isAutonomous($a),
                'permissions' => $a->permission_slugs ?? [],
                'scope' => [
                    'programs' => $a->scope_programs ?? [],
                    'client_ids' => $a->scope_client_ids ?? [],
                    'location_ids' => $a->scope_location_ids ?? [],
                ],
                'credential_keys' => $a->credential_keys ?? [],
                'guardrails' => $a->guardrails ?? [],
            ],
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /** POST /heartbeat — marks the agent as running. */
    public function heartbeat(Request $request): JsonResponse
    {
        $a = $this->agent($request);
        $this->inbox->heartbeat($a);

        return response()->json([
            'ok' => true,
            'open_tasks' => Task::query()->where('assignee_type', Task::ASSIGNEE_AGENT)->where('assignee_agent_id', $a->id)
                ->whereIn('status', [Task::STATUS_TODO, Task::STATUS_REOPEN])->count(),
            'waiting_on_owner' => $this->inbox->pending($a->organization_id, WorkflowQueueItem::TYPE_APPROVAL)
                ->where('meta.agent_slug', $a->slug)->count(),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /** POST /activity — log one unit of work. */
    public function activity(Request $request): JsonResponse
    {
        $a = $this->agent($request);
        $data = $request->validate([
            'action' => ['required', 'string', 'max:160'],
            'status' => ['nullable', Rule::in(['success', 'miss', 'escalated'])],
            'minutes_saved' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'detail' => ['nullable', 'string', 'max:1000'],
            'client_id' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
            'task_id' => ['nullable', 'integer'],
        ]);

        [$subjectType, $subjectId] = $this->subject($a, $data);

        $row = AgentActivity::create([
            'organization_id' => $a->organization_id,
            'agent_slug' => $a->slug,
            'action' => $data['action'],
            'status' => $data['status'] ?? AgentActivity::STATUS_SUCCESS,
            'minutes_saved' => $data['minutes_saved'] ?? null,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'detail' => $data['detail'] ?? null,
        ]);
        $this->inbox->heartbeat($a);

        $paused = $row->status === AgentActivity::STATUS_MISS ? $this->guardMissRate($a) : false;

        return response()->json(['ok' => true, 'id' => $row->id, 'paused' => $paused], 201);
    }

    /** POST /queue-items — raise an approval, a problem or a human task. */
    public function storeQueueItem(Request $request): JsonResponse
    {
        $a = $this->agent($request);
        $data = $request->validate([
            'type' => ['required', Rule::in(['approval', 'exception', 'human_task'])],
            'title' => ['required', 'string', 'max:160'],
            'summary' => ['nullable', 'string', 'max:300'],
            'severity' => ['nullable', Rule::in(['normal', 'high', 'urgent'])],
            'due_in_hours' => ['nullable', 'integer', 'min:1', 'max:720'],
            'client_id' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
            'facts' => ['nullable', 'array', 'max:8'],
            'facts.*.label' => ['required_with:facts', 'string', 'max:40'],
            'facts.*.value' => ['required_with:facts', 'string', 'max:120'],
            'evidence' => ['nullable', 'string', 'max:2000'],
            'on_approve' => ['nullable', 'string', 'max:300'],
            'on_reject' => ['nullable', 'string', 'max:300'],
            'action' => ['nullable', 'array'],
            'action.key' => ['nullable', 'string', 'max:60'],
            'action.payload' => ['nullable', 'array'],
            'external_ref' => ['nullable', 'string', 'max:120'],
            'link_url' => ['nullable', 'url', 'max:500'],
            'link_label' => ['nullable', 'string', 'max:40'],
            'assignee' => ['nullable', 'string', 'max:60'],
        ]);

        $this->subject($a, $data);

        if (($data['type'] === 'approval') && $this->isAutonomous($a) === false && empty($data['on_approve'])) {
            $data['on_approve'] = 'The agent continues with this step.';
        }

        $item = $this->inbox->createItem($a, $data);
        \App\Helpers\MenuHelper::forgetBadgeCache($a->organization_id);
        $this->inbox->heartbeat($a);

        return response()->json(['ok' => true, 'item' => $this->inbox->toApi($item)], $item->wasRecentlyCreated ? 201 : 200);
    }

    /** GET /queue-items/{id} — status of one item this agent raised. */
    public function showQueueItem(Request $request, int $id): JsonResponse
    {
        $item = $this->ownItem($request, $id);

        return response()->json(['ok' => true, 'item' => $this->inbox->toApi($item)]);
    }

    /** POST /queue-items/{id}/withdraw — the agent no longer needs a decision. */
    public function withdrawQueueItem(Request $request, int $id): JsonResponse
    {
        $item = $this->ownItem($request, $id);
        if ($item->status === WorkflowQueueItem::STATUS_PENDING) {
            $meta = $item->meta ?? [];
            $meta['decision'] = ['status' => 'withdrawn', 'note' => $request->input('reason'), 'by' => 'agent', 'at' => now()->toIso8601String()];
            $item->update(['status' => WorkflowQueueItem::STATUS_DISMISSED, 'resolved_at' => now(), 'meta' => $meta]);
            \App\Helpers\MenuHelper::forgetBadgeCache($item->organization_id);
        }

        return response()->json(['ok' => true, 'item' => $this->inbox->toApi($item->fresh())]);
    }

    /** GET /decisions?since=ISO8601 — what the owner decided on this agent's items. */
    public function decisions(Request $request): JsonResponse
    {
        $a = $this->agent($request);
        $since = $request->filled('since') ? Carbon::parse((string) $request->input('since')) : null;
        $this->inbox->heartbeat($a);

        return response()->json([
            'ok' => true,
            'decisions' => $this->inbox->decisionsFor($a, $since)->values(),
            'server_time' => now()->toIso8601String(),
        ]);
    }

    /** GET /tasks?status=todo,in_progress — tasks assigned to this agent. */
    public function tasks(Request $request): JsonResponse
    {
        $a = $this->agent($request);
        $statuses = array_filter(explode(',', (string) $request->query('status', 'todo,in_progress,reopen,overdue')));

        $tasks = Task::query()
            ->where('organization_id', $a->organization_id)
            ->where('assignee_type', Task::ASSIGNEE_AGENT)
            ->where('assignee_agent_id', $a->id)
            ->whereIn('status', $statuses)
            ->orderByRaw('due_date is null, due_date asc')
            ->limit(100)
            ->get()
            ->map(fn (Task $t) => $this->taskToApi($t));

        return response()->json(['ok' => true, 'tasks' => $tasks]);
    }

    /** POST /tasks/{id}/claim */
    public function claimTask(Request $request, int $id): JsonResponse
    {
        $a = $this->agent($request);
        $task = $this->ownTask($a, $id);

        if (in_array($task->status, [Task::STATUS_TODO, Task::STATUS_REOPEN, Task::STATUS_OVERDUE], true)) {
            $task->update(['status' => Task::STATUS_IN_PROGRESS]);
            AgentActivity::record($a->slug, 'Started: '.$task->title, AgentActivity::STATUS_SUCCESS, ['organization_id' => $a->organization_id, 'subject' => $task]);
        }

        return response()->json(['ok' => true, 'task' => $this->taskToApi($task->fresh())]);
    }

    /**
     * POST /tasks/{id}/complete {note?, needs_review?}
     * Agents that must ask first put the result in the owner's approval queue.
     */
    public function completeTask(Request $request, int $id): JsonResponse
    {
        $a = $this->agent($request);
        $task = $this->ownTask($a, $id);
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:2000'],
            'needs_review' => ['nullable', 'boolean'],
            'minutes_saved' => ['nullable', 'integer', 'min:0', 'max:1440'],
        ]);

        if (! empty($data['note'])) {
            TaskComment::create([
                'organization_id' => $task->organization_id,
                'task_id' => $task->id,
                'user_id' => $a->user_id,
                'body' => $data['note'],
            ]);
        }

        $review = ! $this->isAutonomous($a) || ($data['needs_review'] ?? false);

        if ($review) {
            $task->update(['awaiting_approval' => true, 'status' => Task::STATUS_IN_PROGRESS]);
            \App\Helpers\MenuHelper::forgetBadgeCache($a->organization_id);
        } else {
            $task->markDone();
        }

        AgentActivity::record($a->slug, ($review ? 'Finished, waiting for your OK: ' : 'Finished: ').$task->title, AgentActivity::STATUS_SUCCESS, [
            'organization_id' => $a->organization_id,
            'subject' => $task,
            'minutes_saved' => $data['minutes_saved'] ?? null,
        ]);
        $this->inbox->heartbeat($a);

        return response()->json(['ok' => true, 'awaiting_approval' => $review, 'task' => $this->taskToApi($task->fresh())]);
    }

    /**
     * Auto-pause: once an agent has at least 20 actions in the last 7 days and
     * its miss rate is over the ceiling, pause it and tell the owner.
     */
    protected function guardMissRate(AiAgent $a): bool
    {
        $rows = AgentActivity::query()->where('organization_id', $a->organization_id)->where('agent_slug', $a->slug)
            ->where('created_at', '>=', now()->subDays(7))->pluck('status');
        if ($rows->count() < 20) {
            return false;
        }
        $rate = round($rows->filter(fn ($s) => $s === AgentActivity::STATUS_MISS)->count() / $rows->count() * 100, 1);
        $ceiling = app(\App\Services\StaffAiAgentsService::class)->ceiling();
        if ($rate <= $ceiling) {
            return false;
        }
        $a->update(['is_paused' => true, 'on_watch' => true]);
        app(\App\Services\AiAgentUserService::class)->syncPermissions($a->fresh(['user']));
        $this->inbox->createItem($a, [
            'type' => WorkflowQueueItem::TYPE_EXCEPTION,
            'title' => ($a->short_name ?: $a->name).' paused: miss rate '.$rate.'% (limit '.$ceiling.'%)',
            'summary' => 'Valora paused this agent automatically. Review its recent misses, then turn it back on.',
            'severity' => 'urgent',
            'due_in_hours' => 4,
            'facts' => [['label' => 'Miss rate (7 days)', 'value' => $rate.'%'], ['label' => 'Limit', 'value' => $ceiling.'%'], ['label' => 'Actions', 'value' => (string) $rows->count()]],
            'on_approve' => 'Marks this reviewed. Turn the agent back on from its page when ready.',
            'link_url' => route('staff.agents.show', $a->slug),
            'link_label' => 'Open agent',
            'external_ref' => 'autopause-'.now()->format('YmdH'),
        ]);

        return true;
    }

    protected function ownItem(Request $request, int $id): WorkflowQueueItem
    {
        $a = $this->agent($request);
        $item = WorkflowQueueItem::query()
            ->where('organization_id', $a->organization_id)
            ->where('slug', 'like', 'agent-'.$a->slug.'-%')
            ->find($id);
        abort_unless($item, 404, 'Item not found for this agent.');

        return $item;
    }

    protected function ownTask(AiAgent $a, int $id): Task
    {
        $task = Task::query()
            ->where('organization_id', $a->organization_id)
            ->where('assignee_type', Task::ASSIGNEE_AGENT)
            ->where('assignee_agent_id', $a->id)
            ->find($id);
        abort_unless($task, 404, 'Task not assigned to this agent.');

        return $task;
    }

    /**
     * Validates client/employee ids belong to the agency and fall inside the
     * agent's client scope. Returns [subject_type, subject_id].
     */
    protected function subject(AiAgent $a, array $data): array
    {
        if (! empty($data['client_id'])) {
            $client = Client::query()->where('organization_id', $a->organization_id)->find($data['client_id']);
            abort_unless($client, 422, 'client_id not found.');
            $scope = array_map('intval', (array) ($a->scope_client_ids ?? []));
            abort_if($scope !== [] && ! in_array((int) $client->id, $scope, true), 403, 'Client is outside this agent\'s scope.');

            return [$client->getMorphClass(), $client->id];
        }

        if (! empty($data['employee_id'])) {
            $employee = Employee::query()->where('organization_id', $a->organization_id)->find($data['employee_id']);
            abort_unless($employee, 422, 'employee_id not found.');

            return [$employee->getMorphClass(), $employee->id];
        }

        if (! empty($data['task_id'])) {
            $task = Task::query()->where('organization_id', $a->organization_id)->find($data['task_id']);
            abort_unless($task, 422, 'task_id not found.');

            return [$task->getMorphClass(), $task->id];
        }

        return [null, null];
    }

    protected function taskToApi(Task $t): array
    {
        return [
            'id' => $t->id,
            'title' => $t->title,
            'description' => $t->description,
            'status' => $t->status,
            'priority' => $t->priority,
            'due_date' => $t->due_date ? Carbon::parse($t->due_date)->toDateString() : null,
            'client_id' => $t->client_id,
            'employee_id' => $t->employee_id,
            'related_type' => $t->related_type,
            'related_id' => $t->related_id,
            'awaiting_approval' => (bool) $t->awaiting_approval,
        ];
    }
}