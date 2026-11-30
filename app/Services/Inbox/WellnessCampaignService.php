<?php

namespace App\Services\Inbox;

use App\Models\Client;
use App\Models\Communication;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Compliance › Wellness calls (Sep 28 2026). The monthly wellness / compliance
 * call campaign that used to sit on the Communications tab: every active client
 * gets one call a month (the AI dials on the 2nd — `wellness:place-monthly-calls`),
 * and staff can log calls they make themselves. Counts DISTINCT clients, the same
 * way CommunicationDashboardService::summary does. Read only.
 */
class WellnessCampaignService
{
    public function __construct(protected ConversationService $conv) {}

    public function forPeriod(?int $orgId, Carbon $period): array
    {
        $from = $period->copy()->startOfMonth();
        $to = $period->copy()->endOfMonth()->endOfDay();
        $clients = Client::withoutGlobalScopes()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('status', 'Active')->orderBy('last_name')->orderBy('first_name')->get(['id', 'first_name', 'last_name', 'phone', 'organization_id']);

        $calls = Communication::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('related_type', Client::class)->where('channel', Communication::CHANNEL_CALL)
            ->where(fn ($q) => $q->whereJsonContains('metadata->wellness_call', true)->orWhere('subject', 'like', '%wellness%'))
            ->where(fn ($q) => $q->whereRaw('COALESCE(sent_at, created_at) BETWEEN ? AND ?', [$from->toDateTimeString(), $to->toDateTimeString()])
                ->orWhereJsonContains('metadata->period', $period->format('Y-m')))
            ->orderBy('id')->get()->groupBy('related_id');

        $reachedStatuses = [Communication::STATUS_SENT, Communication::STATUS_READ, Communication::STATUS_RECEIVED];
        $rows = $clients->map(function (Client $c) use ($calls, $reachedStatuses) {
            $list = $calls->get($c->id, collect());
            $reached = $list->filter(fn ($x) => in_array($x->status, $reachedStatuses, true) && data_get($x->metadata, 'call_outcome', 'reached') === 'reached');
            $concern = $list->first(fn ($x) => $this->conv->callConcern($x));
            $last = $list->last();
            $tries = $list->count();
            [$result, $tone, $group] = match (true) {
                (bool) $concern => [Str::limit('Concern: '.(is_string(data_get($concern->metadata, 'concern')) ? data_get($concern->metadata, 'concern') : (data_get($concern->metadata, 'ai_summary') ?: 'flagged')), 90), 'crit', 'concern'],
                $reached->isNotEmpty() => ['Reached', 'good', 'reached'],
                $tries > 0 && $last->status === Communication::STATUS_QUEUED => ['Call placed · waiting for the result', 'soft', 'pending'],
                $tries > 0 => [($last->failure_reason ?: 'Not reached').' · '.$tries.' '.Str::plural('try', $tries), 'warn', 'pending'],
                blank($c->phone) => ['No phone on the chart', 'warn', 'nophone'],
                default => ['Not called yet', 'soft', 'pending'],
            };
            $at = $last ? ($last->sent_at ?? $last->created_at) : null;

            return [
                'id' => $c->id, 'name' => trim($c->first_name.' '.$c->last_name), 'phone' => $this->conv->fmtPhone($c->phone),
                'when' => $at ? $at->format('M j') : '—',
                'by' => $last ? (data_get($last->metadata, 'provider') === 'Retell' || data_get($last->metadata, 'source') === 'wellness_scheduler' ? 'AI Secretary' : (data_get($last->metadata, 'logged_by') ?: data_get($last->metadata, 'handled_by_name') ?: 'Staff')) : null,
                'result' => $result, 'tone' => $tone, 'group' => $group, 'log' => $last ? url('/communications/'.$last->id) : null,
                'chart' => url('/clients/'.$c->id),
            ];
        });

        $total = $rows->count();
        $reachedN = $rows->whereIn('group', ['reached', 'concern'])->count();

        return [
            'month' => $period->format('F Y'),
            'total' => $total,
            'reached' => $reachedN,
            'pending' => $rows->whereIn('group', ['pending', 'nophone'])->count(),
            'concerns' => $rows->where('group', 'concern')->count(),
            'no_phone' => $rows->where('group', 'nophone')->count(),
            'pct' => $total ? (int) round($reachedN / $total * 100) : 0,
            'rows' => $rows->sortBy(fn ($r) => ['concern' => 0, 'pending' => 1, 'nophone' => 2, 'reached' => 3][$r['group']])->values()->all(),
            'retell' => app(\App\Services\Integrations\RetellClient::class)->isConfigured(),
            'can_call' => (bool) config('inbox.live_send'),
        ];
    }
}
