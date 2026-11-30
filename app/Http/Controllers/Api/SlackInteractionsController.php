<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WorkflowQueueItem;
use App\Services\AgentInboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * Slack interactivity endpoint: Approve / Reject buttons on agent items.
 * Verifies Slack's signature, maps the Slack user to a Valora user
 * (config agents.slack.approvers) and records the decision as that user.
 */
class SlackInteractionsController extends Controller
{
    public function handle(Request $request, AgentInboxService $inbox): JsonResponse
    {
        $secret = (string) config('agents.slack.signing_secret');
        $ts = (string) $request->header('X-Slack-Request-Timestamp');
        $sig = (string) $request->header('X-Slack-Signature');
        $raw = $request->getContent();

        if ($secret === '' || $ts === '' || abs(time() - (int) $ts) > 300
            || ! hash_equals('v0='.hash_hmac('sha256', 'v0:'.$ts.':'.$raw, $secret), $sig)) {
            return response()->json(['ok' => false], 401);
        }

        $payload = json_decode((string) $request->input('payload'), true) ?: [];
        $action = $payload['actions'][0] ?? [];
        $actionId = (string) ($action['action_id'] ?? '');
        $responseUrl = (string) ($payload['response_url'] ?? '');

        if (! in_array($actionId, ['velora_approve', 'velora_reject'], true)) {
            return response()->json(['ok' => true]);
        }

        $map = collect(explode(',', (string) config('agents.slack.approvers')))
            ->map(fn ($pair) => array_map('trim', explode(':', $pair)))
            ->filter(fn ($p) => count($p) === 2 && $p[0] !== '')
            ->mapWithKeys(fn ($p) => [$p[0] => (int) $p[1]]);
        $userId = $map[$payload['user']['id'] ?? ''] ?? null;

        if (! $userId) {
            $this->reply($responseUrl, 'You are not set up to approve Valora items from Slack.', false);

            return response()->json(['ok' => true]);
        }

        $item = WorkflowQueueItem::query()->find((int) ($action['value'] ?? 0));
        if (! $item || ! $inbox->isAgentItem($item)) {
            $this->reply($responseUrl, 'That item no longer exists in Valora.', false);

            return response()->json(['ok' => true]);
        }

        if ($item->status !== WorkflowQueueItem::STATUS_PENDING) {
            $this->reply($responseUrl, 'Already decided in Valora ('.$item->status.').', false);

            return response()->json(['ok' => true]);
        }

        $decision = $actionId === 'velora_approve'
            ? ($item->queue_type === WorkflowQueueItem::TYPE_EXCEPTION ? 'complete' : 'approve')
            : 'reject';
        $inbox->decide($item, $decision, $decision === 'reject' ? 'Rejected from Slack' : null, $userId);
        \App\Helpers\MenuHelper::forgetBadgeCache($item->organization_id);

        return response()->json(['ok' => true]);
    }

    protected function reply(string $responseUrl, string $text, bool $replace): void
    {
        if ($responseUrl === '') {
            return;
        }
        try {
            Http::timeout(5)->post($responseUrl, ['text' => $text, 'replace_original' => $replace, 'response_type' => 'ephemeral']);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}