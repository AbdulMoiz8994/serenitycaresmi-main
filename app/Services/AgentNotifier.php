<?php

namespace App\Services;

use App\Models\WorkflowQueueItem;
use Illuminate\Support\Facades\Http;

/**
 * Tells the outside world about agent queue items:
 *  - decisionMade(): signed webhook to the AWS orchestrator + updates the Slack post
 *  - itemRaised():   posts approvals/problems to Slack with Approve / Reject buttons
 * Both are no-ops until config/agents.php values are set. Failures are logged,
 * never shown to the owner and never block the decision.
 */
class AgentNotifier
{
    public function webhookEnabled(): bool
    {
        return (bool) config('agents.decision_webhook_url') && (bool) config('agents.webhook_secret');
    }

    public function slackEnabled(): bool
    {
        return (bool) config('agents.slack.bot_token') && (bool) config('agents.slack.channel');
    }

    public function decisionMade(WorkflowQueueItem $item): void
    {
        if ($this->webhookEnabled()) {
            $payload = [
                'event' => 'decision',
                'agent_slug' => $item->meta['agent_slug'] ?? null,
                'item' => app(AgentInboxService::class)->toApi($item),
                'sent_at' => now()->toIso8601String(),
            ];
            $this->afterResponse(fn () => $this->postSigned((string) config('agents.decision_webhook_url'), $payload));
        }

        $slack = $item->meta['slack'] ?? null;
        if ($this->slackEnabled() && is_array($slack) && ! empty($slack['ts'])) {
            $decision = $item->meta['decision'] ?? [];
            $word = match ($item->status) {
                WorkflowQueueItem::STATUS_APPROVED => 'Approved',
                WorkflowQueueItem::STATUS_REJECTED => 'Sent back',
                WorkflowQueueItem::STATUS_COMPLETED => 'Marked done',
                default => 'Dismissed',
            };
            $text = $word.' by '.($decision['by'] ?? 'Valora').': '.($item->meta['title'] ?? 'item')
                .(! empty($decision['note']) ? ' — “'.$decision['note'].'”' : '');
            $this->afterResponse(fn () => $this->slack('chat.update', [
                'channel' => $slack['channel'],
                'ts' => $slack['ts'],
                'text' => $text,
                'blocks' => [['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => $this->esc($text)]]],
            ]));
        }
    }

    public function itemRaised(WorkflowQueueItem $item): void
    {
        if (! $this->slackEnabled() || ! in_array($item->queue_type, [WorkflowQueueItem::TYPE_APPROVAL, WorkflowQueueItem::TYPE_EXCEPTION], true)) {
            return;
        }

        $m = $item->meta ?? [];
        $url = route('workflow-queues', ['item' => $item->slug]);
        $facts = collect($m['facts'] ?? [])->take(6)->map(fn ($f) => [
            'type' => 'mrkdwn',
            'text' => '*'.$this->esc((string) ($f['label'] ?? '')).'*'."\n".$this->esc((string) ($f['value'] ?? '')),
        ])->values()->all();

        $blocks = [
            ['type' => 'section', 'text' => ['type' => 'mrkdwn', 'text' => ($item->queue_type === WorkflowQueueItem::TYPE_EXCEPTION ? ':warning: ' : ':inbox_tray: ')
                .'*'.$this->esc((string) ($m['title'] ?? 'Agent request')).'*'."\n".$this->esc((string) (($m['agent_name'] ?? 'Agent').' · '.($m['summary'] ?? '')))]],
        ];
        if ($facts) {
            $blocks[] = ['type' => 'section', 'fields' => $facts];
        }
        if (! empty($m['on_approve'])) {
            $blocks[] = ['type' => 'context', 'elements' => [['type' => 'mrkdwn', 'text' => '*If approved:* '.$this->esc((string) $m['on_approve'])]]];
        }
        $blocks[] = ['type' => 'actions', 'elements' => array_values(array_filter([
            ['type' => 'button', 'style' => 'primary', 'action_id' => 'velora_approve', 'value' => (string) $item->id,
                'text' => ['type' => 'plain_text', 'text' => $item->queue_type === WorkflowQueueItem::TYPE_EXCEPTION ? 'Mark fixed' : 'Approve']],
            $item->queue_type === WorkflowQueueItem::TYPE_APPROVAL
                ? ['type' => 'button', 'style' => 'danger', 'action_id' => 'velora_reject', 'value' => (string) $item->id, 'text' => ['type' => 'plain_text', 'text' => 'Reject']]
                : null,
            ['type' => 'button', 'action_id' => 'velora_open', 'url' => $url, 'text' => ['type' => 'plain_text', 'text' => 'Open in Valora']],
        ]))];

        $itemId = $item->id;
        $this->afterResponse(function () use ($blocks, $m, $itemId) {
            $res = $this->slack('chat.postMessage', [
                'channel' => config('agents.slack.channel'),
                'text' => (string) ($m['title'] ?? 'Agent request'),
                'blocks' => $blocks,
            ]);
            if (($res['ok'] ?? false) && ! empty($res['ts'])) {
                $fresh = WorkflowQueueItem::query()->find($itemId);
                if ($fresh) {
                    $meta = $fresh->meta ?? [];
                    $meta['slack'] = ['channel' => $res['channel'] ?? config('agents.slack.channel'), 'ts' => $res['ts']];
                    $fresh->update(['meta' => $meta]);
                }
            }
        });
    }

    /** Signed POST. Returns true on a 2xx. */
    public function postSigned(string $url, array $payload): bool
    {
        try {
            $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $sig = 'sha256='.hash_hmac('sha256', (string) $body, (string) config('agents.webhook_secret'));
            $res = Http::timeout((int) config('agents.webhook_timeout', 5))
                ->withHeaders([
                    'X-Serenitycaresmi-Signature' => $sig,
                    'X-Serenitycaresmi-Event' => $payload['event'] ?? 'event',
                    // Legacy aliases for existing agent receivers
                    'X-Velora-Signature' => $sig,
                    'X-Velora-Event' => $payload['event'] ?? 'event',
                    'Content-Type' => 'application/json',
                ])
                ->withBody((string) $body, 'application/json')
                ->post($url);

            logger()->log($res->successful() ? 'info' : 'warning', 'Agent decision webhook', ['url' => $url, 'status' => $res->status()]);

            return $res->successful();
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    /** @return array<string, mixed> */
    protected function slack(string $method, array $body): array
    {
        try {
            return Http::timeout(6)
                ->withToken((string) config('agents.slack.bot_token'))
                ->post('https://slack.com/api/'.$method, $body)
                ->json() ?? [];
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    protected function afterResponse(\Closure $fn): void
    {
        // Run after the response is sent (Laravel defer); in console, run now.
        if (! app()->runningInConsole() && function_exists('Illuminate\Support\defer')) {
            \Illuminate\Support\defer($fn);

            return;
        }
        $fn();
    }

    protected function esc(string $s): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $s);
    }
}