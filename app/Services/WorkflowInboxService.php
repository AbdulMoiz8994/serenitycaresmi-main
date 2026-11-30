<?php

namespace App\Services;

use App\Models\AiAgent;
use App\Models\Task;
use App\Models\WorkflowQueueItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Builds the single inbox list behind the Workflow Queues page:
 *   ok   – needs the owner's yes/no (approvals, incl. agent requests)
 *   todo – physical or manual work for a person
 *   wait – sent out, no reply after N days
 *   prob – problems (agent-raised + built-in checks)
 * Every row carries what happens on each button and how to run it.
 */
class WorkflowInboxService
{
    public function __construct(
        protected WorkflowQueueService $queues,
        protected AgentInboxService $agentInbox,
    ) {}

    /** @return array{items: list<array<string,mixed>>, agents: list<array<string,string>>, counts: array<string,int>} */
    public function build(?int $orgId): array
    {
        $today = Carbon::now()->startOfDay();
        $snoozed = array_flip($this->agentInbox->snoozedKeys($orgId));
        $agents = AiAgent::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->orderBy('id')
            ->get();
        $agentsById = $agents->keyBy('id');
        $agentsBySlug = $agents->keyBy('slug');
        $agentRef = function (?AiAgent $a): ?array {
            if (! $a) {
                return null;
            }
            $label = (string) ($a->short_name ?: $a->name);

            return ['slug' => $a->slug, 'name' => $label, 'initials' => $this->initials($label)];
        };

        $items = [];

        // 1) Needs your OK
        foreach ($this->queues->approvalCards($orgId, $today) as $card) {
            $slug = (string) $card['slug'];
            $kind = (string) ($card['kind'] ?? 'Approval');
            $type = $card['approve_type'] ?? null;
            $id = $card['approve_id'] ?? null;
            $agent = null;
            $agentItem = null;

            if ($type === 'agent_item') {
                $agentItem = WorkflowQueueItem::query()->find($id);
                $agent = $agentRef($agentsBySlug->get($agentItem?->meta['agent_slug'] ?? ''));
            } elseif ($type === 'task') {
                $task = Task::query()->find($id);
                $agent = $agentRef($task ? $agentsById->get($task->assignee_agent_id) : null);
            }

            $m = $agentItem?->meta ?? [];
            $canApprove = $type && collect($card['actions'] ?? [])->contains('action', 'approve');
            $title = (string) $card['title'];
            $sub = $agentItem ? ($m['summary'] ?? $kind) : $this->plainCategory($card);
            $evidence = $agentItem ? ($m['evidence'] ?? null) : ($card['reason'] ?? null);
            if ($kind === 'Background flag') {
                $title = preg_replace('/^(.*) flag — (.*) \\(caregiver\\)$/u', 'Possible $1 match — $2', $title) ?: $title;
                $sub = (string) ($card['context'][0]['value'] ?? 'Possible match');
                $evidence = 'The background check came back as a possible match. Compare date of birth and address with the record before you decide. Same decision as the Review button on the Background Checks page.';
                $bgc = $type === 'bg_check' ? \App\Models\BackgroundCheck::query()->find($id) : null;
                if ($bgc) {
                    $reviewBy = ($bgc->last_run ? \Illuminate\Support\Carbon::parse($bgc->last_run) : $today->copy())->startOfDay()->addDays(\App\Services\BackgroundCheckStatus::FLAG_REVIEW_DAYS);
                    $late = $reviewBy->lt($today) ? (int) $reviewBy->diffInDays($today) : 0;
                    $card['sla'] = ['label' => $late ? $late.'d late' : 'by '.$reviewBy->format('M j'), 'tone' => $late ? 'now' : 'soon'];
                    $card['context'] = [['label' => 'Check', 'value' => \App\Support\BackgroundCheckTypes::label($bgc->type)], ['label' => 'Result', 'value' => (string) ($bgc->result ?: 'Possible match')], ['label' => 'Flagged', 'value' => $bgc->last_run ? \Illuminate\Support\Carbon::parse($bgc->last_run)->format('M j, Y') : '—'], ['label' => 'Review by', 'value' => $reviewBy->format('M j, Y')]];
                }
            }

            $items[] = $this->row([
                'key' => $slug,
                'lane' => 'ok',
                'kind' => $kind,
                'title' => $title,
                'sub' => $sub,
                'sev' => $this->sevFrom($m['severity'] ?? null, $card['sla']['tone'] ?? 'ok'),
                'due' => $this->dueLabel($card['sla']['label'] ?? ''),
                'hot' => ($card['sla']['tone'] ?? '') === 'now',
                'agent' => $agent,
                'facts' => $agentItem ? ($m['facts'] ?? []) : $this->factsFromContext($card['context'] ?? []),
                'evidence' => $evidence,
                'if_ok' => $agentItem ? ($m['on_approve'] ?? 'The agent continues with this step.') : $this->ifApprove($kind),
                'if_no' => $agentItem ? ($m['on_reject'] ?? 'The agent gets your note and stops this step.') : $this->ifReject($kind),
                'primary' => $canApprove
                    ? ['label' => $this->approveLabel($kind), 'do' => 'approve', 'url' => route('workflow-queues.action', $slug), 'approve_type' => $type, 'approve_id' => $id]
                    : ['label' => 'Open record', 'do' => 'link', 'url' => $card['review_url'] ?? route('workflow-queues')],
                'reject' => ($canApprove && ($type === 'agent_item' || in_array($kind, ['Client activation', 'Background flag', 'Agent task'], true)))
                    ? ['label' => $kind === 'Background flag' ? 'Same person · hold' : 'Reject', 'url' => route('workflow-queues.action', $slug), 'approve_type' => $type, 'approve_id' => $id, 'note' => $type === 'agent_item']
                    : null,
                'open' => $agentItem
                    ? (! empty($m['link_url']) ? ['label' => $m['link_label'] ?? 'Open', 'url' => $m['link_url']] : null)
                    : ($canApprove && ! empty($card['review_url']) ? ['label' => 'Open record', 'url' => $card['review_url']] : null),
            ]);
        }

        // 2) To do — stored human tasks (incl. agent-raised) + staff tasks due soon
        foreach ($this->queues->humanTasks($orgId) as $t) {
            $slug = (string) ($t['slug'] ?? '');
            $isAgent = ($t['source'] ?? null) === AgentInboxService::SOURCE;
            $items[] = $this->row([
                'key' => $slug,
                'lane' => 'todo',
                'kind' => 'Task',
                'title' => (string) ($t['title'] ?? 'Task'),
                'sub' => (string) ($t['description'] ?? ($t['assignee'] ?? '')),
                'sev' => $this->sevFrom($t['severity'] ?? null, ($t['due_tone'] ?? '') === 'urgent' ? 'now' : 'ok'),
                'due' => $this->dueLabel((string) ($t['due'] ?? '')),
                'hot' => ($t['due_tone'] ?? '') === 'urgent',
                'agent' => $isAgent ? $agentRef($agentsBySlug->get($t['agent_slug'] ?? '')) : null,
                'facts' => $t['facts'] ?? [['label' => 'Who', 'value' => (string) ($t['assignee'] ?? 'Anyone')]],
                'evidence' => $t['evidence'] ?? null,
                'if_ok' => $isAgent ? ($t['on_approve'] ?? 'The agent is told it is done and carries on.') : 'Marks the task done.',
                'if_no' => null,
                'primary' => ['label' => 'Mark done', 'do' => 'complete', 'url' => route('workflow-queues.action', $slug)],
                'reject' => null,
                'open' => ! empty($t['link_url']) ? ['label' => $t['link_label'] ?? 'Open', 'url' => $t['link_url']] : null,
            ]);
        }

        $staffTasks = Task::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('assignee_type', Task::ASSIGNEE_USER)
            ->whereIn('status', [Task::STATUS_TODO, Task::STATUS_IN_PROGRESS, Task::STATUS_REOPEN, Task::STATUS_OVERDUE])
            ->where('awaiting_approval', false)
            ->where(fn ($q) => $q->whereNull('due_date')->orWhereDate('due_date', '<=', $today->copy()->addDays(7)))
            ->with(['client', 'employee'])
            ->orderByRaw('due_date is null, due_date asc')
            ->limit(40)
            ->get();

        foreach ($staffTasks as $task) {
            $due = $task->due_date ? Carbon::parse($task->due_date) : null;
            $days = $due ? (int) $today->diffInDays($due, false) : null;
            $about = $task->client
                ? trim($task->client->first_name.' '.$task->client->last_name)
                : ($task->employee ? trim($task->employee->first_name.' '.$task->employee->last_name) : null);
            $items[] = $this->row([
                'key' => 'task-'.$task->id,
                'mine' => (int) $task->assignee_user_id === (int) auth()->id(),
                'lane' => 'todo',
                'kind' => 'Task',
                'title' => (string) $task->title,
                'sub' => $about ? 'About '.$about : 'Staff task',
                'sev' => $task->priority === Task::PRIORITY_HIGH || ($days !== null && $days < 0) ? 'high' : 'norm',
                'due' => $days === null ? 'no date' : ($days < 0 ? abs($days).'d late' : ($days === 0 ? 'today' : $days.'d')),
                'hot' => $days !== null && $days <= 0,
                'agent' => null,
                'facts' => array_values(array_filter([
                    ['label' => 'Priority', 'value' => ucfirst((string) $task->priority)],
                    $due ? ['label' => 'Due', 'value' => $due->format('M j')] : null,
                    $about ? ['label' => 'About', 'value' => $about] : null,
                ])),
                'evidence' => $task->description,
                'if_ok' => 'Marks the task done on the Tasks board.',
                'if_no' => null,
                'primary' => ['label' => 'Mark done', 'do' => 'approve', 'url' => route('workflow-queues.action', 'task-'.$task->id), 'approve_type' => 'task', 'approve_id' => $task->id],
                'reject' => null,
                'open' => ['label' => 'Open task', 'url' => route('tasks.show', $task->id)],
            ]);
        }

        // Caregivers whose background checks are not complete yet (work to do, not an approval).
        $missing = \App\Models\Employee::query()
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('has_background_check', 0)
            ->whereIn('status', ['Active', 'Pending onboarding', 'On Hold', 'On Leave', 'Onboarding'])
            ->orderBy('first_name')
            ->limit(60)
            ->get(['id', 'first_name', 'last_name', 'status']);

        foreach ($missing as $e) {
            $name = trim($e->first_name.' '.$e->last_name);
            $open = \App\Models\BackgroundCheck::query()->where('employee_id', $e->id)
                ->whereNotIn('status', ['Clear', 'On file', 'Exempted'])->where('is_exempt', false)
                ->pluck('label')->filter()->implode(', ');
            $items[] = $this->row([
                'key' => 'bgmissing-'.$e->id,
                'lane' => 'todo',
                'kind' => 'Background checks',
                'title' => 'Finish background checks — '.$name,
                'sub' => $open !== '' ? 'Still open: '.$open : 'No completed checks on file',
                'sev' => $e->status === 'Active' ? 'high' : 'norm',
                'due' => $e->status === 'Active' ? 'now' : '—',
                'hot' => $e->status === 'Active',
                'agent' => $agentRef($agentsBySlug->get('background')),
                'facts' => array_values(array_filter([
                    ['label' => 'Caregiver', 'value' => $name],
                    ['label' => 'Status', 'value' => (string) $e->status],
                    $open !== '' ? ['label' => 'Open checks', 'value' => $open] : null,
                ])),
                'evidence' => $e->status === 'Active'
                    ? 'This caregiver is active but Valora has no complete background check on file.'
                    : 'Checks must be complete before this caregiver starts or returns.',
                'if_ok' => 'Opens the caregiver\'s Checks tab so you can run or record the missing checks. This clears on its own once they are complete.',
                'if_no' => null,
                'primary' => ['label' => 'Open checks', 'do' => 'link', 'url' => route('caregivers.show', ['id' => $e->id, 'tab' => 'checks'])],
                'reject' => null,
                'open' => null,
            ]);
        }

        // 3) Waiting on others
        foreach ($this->queues->authorizationFollowUps($orgId) as $f) {
            $items[] = $this->row([
                'key' => 'followup-client-'.$f['client_id'],
                'lane' => 'wait',
                'kind' => 'Follow-up',
                'title' => $f['kind'].' request — no reply in '.$f['days'].' days',
                'sub' => $f['name'].' · sent '.$f['since'],
                'sev' => $f['days'] >= 14 ? 'high' : 'norm',
                'due' => $f['days'].'d',
                'hot' => $f['days'] >= 14,
                'agent' => null,
                'facts' => [
                    ['label' => 'Client', 'value' => $f['name']],
                    ['label' => 'Request', 'value' => $f['kind']],
                    ['label' => 'Sent', 'value' => $f['since']],
                ],
                'evidence' => 'Nobody has logged a reply yet. Log the reply on the client\'s Authorization tab to clear this.',
                'if_ok' => 'Opens the Authorization tab so you can log the reply or send a reminder.',
                'if_no' => null,
                'primary' => ['label' => 'Log the reply', 'do' => 'link', 'url' => $f['url']],
                'reject' => null,
                'open' => null,
            ]);
        }

        // 4) Problems
        foreach ($this->queues->exceptions($orgId) as $e) {
            $slug = (string) $e['slug'];
            $isAgent = ! empty($e['agent_item_id']);
            $builtin = $e['builtin'] ?? null;
            $items[] = $this->row([
                'key' => $slug,
                'lane' => 'prob',
                'kind' => 'Problem',
                'title' => (string) $e['title'],
                'sub' => (string) ($e['description'] ?? ''),
                'sev' => $this->sevFrom($e['severity'] ?? null, 'soon'),
                'due' => $this->dueLabel((string) ($e['sla']['label'] ?? '')),
                'hot' => ($e['sla']['tone'] ?? '') === 'now',
                'agent' => $isAgent ? $agentRef($agentsBySlug->get($e['agent_slug'] ?? '')) : null,
                'facts' => $e['facts'] ?? [],
                'evidence' => $e['evidence'] ?? null,
                'if_ok' => $isAgent ? ($e['on_approve'] ?? 'Tells the agent it is fixed.') : ($builtin === 'visit' ? 'Opens the visit so you can add the clock-out time. It clears once the visit has one.' : 'Opens Billing so you can match the payment to the right claim.'),
                'if_no' => $isAgent ? null : 'Dismiss hides it if you already handled it another way.',
                'primary' => $isAgent
                    ? ['label' => 'Mark fixed', 'do' => 'complete', 'url' => route('workflow-queues.action', $slug)]
                    : ['label' => $e['link_label'] ?? 'Open', 'do' => 'link', 'url' => $e['link_url'] ?? route('workflow-queues')],
                'reject' => null,
                'dismiss' => ['url' => route('workflow-queues.action', $slug)],
                'open' => $isAgent && ! empty($e['link_url']) ? ['label' => $e['link_label'] ?? 'Open', 'url' => $e['link_url']] : null,
            ]);
        }

        $items = array_values(array_filter($items, fn (array $i) => ! isset($snoozed[$i['key']])));

        $counts = ['ok' => 0, 'todo' => 0, 'wait' => 0, 'prob' => 0];
        foreach ($items as $i) {
            $counts[$i['lane']]++;
        }

        $agentList = $agents->map(fn (AiAgent $a) => $agentRef($a))->values()->all();

        return ['items' => $items, 'agents' => $agentList, 'counts' => $counts, 'snoozedCount' => count($snoozed)];
    }

    protected function row(array $r): array
    {
        return array_merge([
            'dismiss' => null,
            'facts' => [],
        ], $r, [
            'facts' => collect($r['facts'] ?? [])
                ->filter(fn ($f) => is_array($f) && ($f['label'] ?? '') !== '')
                ->map(fn ($f) => ['label' => (string) $f['label'], 'value' => (string) ($f['value'] ?? '')])
                ->take(6)->values()->all(),
        ]);
    }

    protected function initials(string $name): string
    {
        $words = preg_split('/[\s\/&-]+/', trim($name)) ?: [];
        $letters = collect($words)->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');

        return mb_strlen($letters) >= 2 ? $letters : mb_strtoupper(mb_substr($name, 0, 2));
    }

    protected function sevFrom(?string $severity, string $tone): string
    {
        return match (true) {
            $severity === 'urgent' => 'crit',
            $severity === 'high' => 'high',
            $tone === 'now' => 'high',
            default => 'norm',
        };
    }

    protected function dueLabel(string $label): string
    {
        $label = trim(Str::after($label, 'Due in '));

        return $label === '' ? '—' : $label;
    }

    protected function plainCategory(array $card): string
    {
        $summary = collect($card['context'] ?? [])->firstWhere('label', 'Summary')['value'] ?? null;

        return (string) ($summary ?? $card['category'] ?? $card['kind'] ?? '');
    }

    protected function factsFromContext(array $context): array
    {
        return collect($context)->map(function ($c) {
            $v = (string) ($c['value'] ?? '');
            if (str_starts_with($v, 'badge:')) {
                $v = (string) Str::afterLast($v, ':');
            }

            return ['label' => (string) ($c['label'] ?? ''), 'value' => $v];
        })->all();
    }

    protected function approveLabel(string $kind): string
    {
        return match ($kind) {
            'Client activation' => 'Activate client',
            'Background flag' => 'Not the same person',
            'PA renewal' => 'Approve renewal',
            'Agent task' => 'Approve result',
            default => 'Approve',
        };
    }

    protected function ifApprove(string $kind): string
    {
        return match ($kind) {
            'Billing hold' => 'Sets this invoice to Sent in Valora. It does not submit anything to the payer.',
            'PA renewal' => 'Extends the authorization end date by 6 months and marks it Active.',
            'Client activation' => 'Moves the client to Active so services can start.',
            'Background flag' => 'Records the check as Clear (not the same person) in Check History with your name.',
            'Agent task' => 'Marks the agent\'s task Done.',
            'Held claim' => 'Opens the claim so you can review it on the Billing page.',
            default => 'Approves the item and removes it from your queue.',
        };
    }

    protected function ifReject(string $kind): ?string
    {
        return match ($kind) {
            'Client activation' => 'The client stays on Hold. No services start.',
            'Background flag' => 'Records the match as confirmed and puts the caregiver On Hold.',
            'Agent task' => 'Sends the task back to in progress without completing it.',
            default => null,
        };
    }
}