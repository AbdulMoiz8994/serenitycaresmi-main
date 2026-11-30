<?php

namespace App\Services\Communication;

use App\Models\Client;
use App\Models\Communication;
use App\Models\Employee;
use App\Models\SecureMessageThread;
use App\Models\User;
use App\Support\CommunicationPresenter;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class CommunicationInboxService
{
    public function __construct(
        protected CommunicationDashboardService $dashboard,
    ) {}

    /**
     * @return array{groups: array<int, array<string, mixed>>, directs: array<int, array<string, mixed>>}
     */
    public function conversations(User $user, Carbon $period, ?string $periodFilter): array
    {
        $summary = $this->dashboard->summary($period, $periodFilter);
        $channelCounts = $this->dashboard->channelCounts($period, $periodFilter);
        $logs = $this->periodLogs($period, $periodFilter);

        $groups = array_values(array_filter([
            $this->queueConversation('need_reply', 'Needs reply', 'Review queue', '#E569B6', (int) $summary['need_reply'], $logs),
            $this->queueConversation('fax', 'eFax inbox', 'Case Coordinator · MCO', '#f97316', (int) ($channelCounts['fax'] ?? 0), $logs),
            $this->queueConversation('wellness', 'Wellness calls', 'Monthly campaign', '#10b981', (int) ($channelCounts['wellness'] ?? 0), $logs),
        ]));

        $secure = $this->secureThreads($user);
        foreach ($secure as $thread) {
            $item = $this->secureConversation($thread, $user);
            if (($item['participant_count'] ?? 0) >= 3) {
                $groups[] = $item;
            }
        }

        $directs = [];
        foreach ($secure as $thread) {
            $item = $this->secureConversation($thread, $user);
            if (($item['participant_count'] ?? 0) < 3) {
                $directs[] = $item;
            }
        }

        foreach ($this->partyConversations($logs) as $party) {
            $directs[] = $party;
        }

        usort($directs, fn ($a, $b) => ($b['sort'] ?? 0) <=> ($a['sort'] ?? 0));

        return [
            'groups' => $groups,
            'directs' => array_values($directs),
        ];
    }

    /**
     * @param  array{groups: array<int, array<string, mixed>>, directs: array<int, array<string, mixed>>}  $inbox
     * @return array<string, mixed>|null
     */
    public function selected(User $user, ?string $key, array $inbox, Carbon $period, ?string $periodFilter): ?array
    {
        $items = array_merge($inbox['groups'], $inbox['directs']);

        $conversation = null;
        if ($key) {
            foreach ($items as $item) {
                if ($item['key'] === $key) {
                    $conversation = $item;
                    break;
                }
            }
        }

        if (! $conversation && $items !== []) {
            $conversation = $items[0];
        }

        if (! $conversation) {
            return null;
        }

        return $this->hydrate($user, $conversation, $period, $periodFilter);
    }

    /**
     * @param  array<string, mixed>  $conversation
     * @return array<string, mixed>
     */
    protected function hydrate(User $user, array $conversation, Carbon $period, ?string $periodFilter): array
    {
        $key = (string) $conversation['key'];

        if (str_starts_with($key, 'secure:')) {
            $threadId = (int) substr($key, 7);
            $thread = SecureMessageThread::query()
                ->with(['messages.sender', 'participants.user'])
                ->find($threadId);

            if ($thread) {
                $conversation['messages'] = $this->secureMessages($thread, $user);
                $conversation['reply'] = [
                    'mode' => 'secure',
                    'thread_id' => $thread->id,
                ];
                $conversation['can_reply'] = true;
            }

            return $conversation;
        }

        $logs = $this->periodLogs($period, $periodFilter);
        $messages = $this->logMessages($this->logsForConversation($key, $logs, $period, $periodFilter), $user);
        $conversation['messages'] = $messages;
        $conversation['can_reply'] = (bool) ($conversation['can_reply'] ?? false);

        return $conversation;
    }

    /**
     * @return Collection<int, Communication>
     */
    protected function periodLogs(Carbon $period, ?string $periodFilter): Collection
    {
        return $this->dashboard->baseQuery($period, $periodFilter)
            ->with([
                'related' => fn ($q) => $q->withoutGlobalScopes(),
                'sender',
                'attachments',
            ])
            ->latest()
            ->limit(250)
            ->get();
    }

    /**
     * @return Collection<int, SecureMessageThread>
     */
    protected function secureThreads(User $user): Collection
    {
        $query = SecureMessageThread::query()
            ->with(['participants.user', 'latestMessage.sender'])
            ->latest('last_message_at');

        if (! $user->hasPermission('manage_secure_messages') && ! $user->isSuperAdmin()) {
            $query->whereHas('participants', fn ($q) => $q->where('user_id', $user->id));
        }

        return $query->limit(80)->get();
    }

    /**
     * @param  Collection<int, Communication>  $logs
     * @return array<string, mixed>|null
     */
    protected function queueConversation(string $tab, string $name, string $role, string $color, int $count, Collection $logs): ?array
    {
        $filtered = $this->filterLogsByTab($logs, $tab);
        $latest = $filtered->sortByDesc(fn (Communication $c) => $c->sent_at ?? $c->created_at)->first();

        if ($count === 0 && ! $latest) {
            return [
                'key' => 'queue:'.$tab,
                'kind' => 'group',
                'name' => $name,
                'role' => $role,
                'preview' => 'No items this period',
                'time' => '',
                'unread' => 0,
                'initials' => $this->initials($name),
                'icon_color' => $color,
                'can_reply' => false,
                'reply' => ['mode' => 'none'],
                'sort' => 0,
            ];
        }

        $presenter = $latest ? CommunicationPresenter::make($latest) : null;

        return [
            'key' => 'queue:'.$tab,
            'kind' => 'group',
            'name' => $name,
            'role' => $role,
            'preview' => $presenter?->summary() ?: 'No items this period',
            'time' => $latest ? $this->listTime($latest->sent_at ?? $latest->created_at) : '',
            'unread' => $tab === 'need_reply' ? $count : 0,
            'initials' => $this->initials($name),
            'icon_color' => $color,
            'can_reply' => false,
            'reply' => ['mode' => 'none'],
            'sort' => optional($latest?->sent_at ?? $latest?->created_at)->timestamp ?? 0,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function secureConversation(SecureMessageThread $thread, User $user): array
    {
        $participants = $thread->participants->map(fn ($p) => $p->user)->filter();
        $others = $participants->reject(fn (User $u) => (int) $u->id === (int) $user->id)->values();
        $count = $participants->count();
        $isGroup = $count >= 3;
        $name = $isGroup
            ? ($thread->subject ?: 'Team thread')
            : ($others->first()?->name ?: $thread->subject ?: 'Direct message');
        $role = $isGroup
            ? $others->take(3)->pluck('name')->filter()->join(', ')
            : ($others->first()?->role ?: 'Secure message');
        $latest = $thread->latestMessage;
        $selfUnread = $thread->participants->firstWhere('user_id', $user->id);
        $unread = $selfUnread && $selfUnread->last_read_at === null ? 1 : 0;

        return [
            'key' => 'secure:'.$thread->id,
            'kind' => $isGroup ? 'group' : 'dm',
            'name' => $name,
            'role' => $role,
            'preview' => $latest?->body ? Str::limit(strip_tags((string) $latest->body), 72) : 'Secure thread',
            'time' => $thread->last_message_at ? $this->listTime($thread->last_message_at) : '',
            'unread' => $unread,
            'initials' => $this->initials($name),
            'icon_color' => $isGroup ? '#22c55e' : '#E569B6',
            'can_reply' => true,
            'reply' => ['mode' => 'secure', 'thread_id' => $thread->id],
            'participant_count' => $count,
            'sort' => optional($thread->last_message_at)->timestamp ?? $thread->id,
        ];
    }

    /**
     * @param  Collection<int, Communication>  $logs
     * @return array<int, array<string, mixed>>
     */
    protected function partyConversations(Collection $logs): array
    {
        $buckets = [];

        foreach ($logs as $communication) {
            if ($communication->channel === Communication::CHANNEL_INTERNAL_MESSAGE
                && data_get($communication->metadata, 'secure_message_thread_id')) {
                continue;
            }

            $key = $this->partyKey($communication);
            $buckets[$key][] = $communication;
        }

        $items = [];
        foreach ($buckets as $key => $group) {
            $latest = $group[0];
            $presenter = CommunicationPresenter::make($latest);
            $related = $latest->related;
            $name = $presenter->partyName();
            $role = $presenter->partyContext()
                ?: ($related instanceof Client ? 'Client' : ($related instanceof Employee ? ($related->position ?: 'Caregiver') : $presenter->channelLabel()));

            $recipientType = null;
            $recipientId = null;
            if ($related instanceof Client) {
                $recipientType = 'client';
                $recipientId = $related->id;
            } elseif ($related instanceof Employee) {
                $recipientType = 'employee';
                $recipientId = $related->id;
            }

            $canReply = $recipientType && $recipientId && ($related->phone || $related->email);
            $channel = $related && $related->phone ? 'sms' : 'email';

            $items[] = [
                'key' => $key,
                'kind' => 'dm',
                'name' => $name,
                'role' => $role,
                'preview' => $presenter->summary(),
                'time' => $this->listTime($latest->sent_at ?? $latest->created_at),
                'unread' => collect($group)->filter(fn (Communication $c) => in_array($c->status, [
                    Communication::STATUS_RECEIVED,
                    Communication::STATUS_QUEUED,
                    Communication::STATUS_FAILED,
                ], true) || data_get($c->metadata, 'handled_by') === 'needs_review')->count(),
                'initials' => $presenter->partyInitials(),
                'icon_color' => '#E569B6',
                'can_reply' => (bool) $canReply,
                'reply' => $canReply ? [
                    'mode' => 'compose',
                    'recipient_type' => $recipientType,
                    'recipient_id' => $recipientId,
                    'channel' => $channel,
                    'has_phone' => (bool) ($related->phone ?? false),
                    'has_email' => (bool) ($related->email ?? false),
                ] : ['mode' => 'none'],
                'sort' => optional($latest->sent_at ?? $latest->created_at)->timestamp ?? 0,
            ];
        }

        return $items;
    }

    /**
     * @param  Collection<int, Communication>  $logs
     * @return Collection<int, Communication>
     */
    protected function logsForConversation(string $key, Collection $logs, Carbon $period, ?string $periodFilter): Collection
    {
        if (str_starts_with($key, 'queue:')) {
            $tab = substr($key, 6);

            return $this->dashboard->applyTabFilter(
                $this->dashboard->baseQuery($period, $periodFilter),
                $tab
            )->with([
                'related' => fn ($q) => $q->withoutGlobalScopes(),
                'sender',
                'attachments',
            ])->latest()->limit(80)->get();
        }

        return $logs
            ->filter(fn (Communication $c) => $this->partyKey($c) === $key)
            ->sortBy(fn (Communication $c) => ($c->sent_at ?? $c->created_at)?->timestamp ?? 0)
            ->values();
    }

    /**
     * @param  Collection<int, Communication>  $logs
     * @return Collection<int, Communication>
     */
    protected function filterLogsByTab(Collection $logs, string $tab): Collection
    {
        return $logs->filter(function (Communication $communication) use ($tab) {
            return match ($tab) {
                'need_reply' => in_array($communication->status, [
                    Communication::STATUS_RECEIVED,
                    Communication::STATUS_QUEUED,
                    Communication::STATUS_FAILED,
                ], true) || data_get($communication->metadata, 'handled_by') === 'needs_review',
                'fax' => $communication->channel === Communication::CHANNEL_FAX,
                'wellness' => $communication->channel === Communication::CHANNEL_CALL
                    && (
                        str_contains(strtolower((string) $communication->subject), 'wellness')
                        || (bool) data_get($communication->metadata, 'wellness_call')
                    ),
                default => $communication->channel === $tab,
            };
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function secureMessages(SecureMessageThread $thread, User $user): array
    {
        return $thread->messages
            ->sortBy('created_at')
            ->map(function ($message) use ($user) {
                $isSelf = (int) $message->sender_id === (int) $user->id;
                $at = $message->created_at;

                return [
                    'id' => 'sm-'.$message->id,
                    'author' => $isSelf ? 'You' : ($message->sender?->name ?: 'Staff'),
                    'is_self' => $isSelf,
                    'initials' => $this->initials($isSelf ? $user->name : ($message->sender?->name ?: 'S')),
                    'time' => $at?->format('g:i A'),
                    'date' => $at?->format('l, F j'),
                    'body' => (string) $message->body,
                    'chip' => null,
                    'channel' => 'Message',
                    'mark_handled_id' => null,
                    'open_url' => null,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Communication>  $logs
     * @return array<int, array<string, mixed>>
     */
    protected function logMessages(Collection $logs, User $user): array
    {
        return $logs
            ->sortBy(fn (Communication $c) => ($c->sent_at ?? $c->created_at)?->timestamp ?? 0)
            ->map(function (Communication $communication) use ($user) {
                $presenter = CommunicationPresenter::make($communication);
                $at = $communication->sent_at ?? $communication->created_at;
                $isSelf = $communication->direction === Communication::DIRECTION_OUTBOUND
                    || (int) $communication->sender_id === (int) $user->id;
                $body = $communication->body ?: $presenter->summary();

                $needsReply = in_array($communication->status, [
                    Communication::STATUS_RECEIVED,
                    Communication::STATUS_QUEUED,
                    Communication::STATUS_FAILED,
                ], true) || data_get($communication->metadata, 'handled_by') === 'needs_review';

                return [
                    'id' => 'log-'.$communication->id,
                    'author' => $isSelf ? 'You' : $presenter->partyName(),
                    'is_self' => $isSelf,
                    'initials' => $isSelf ? $this->initials($user->name) : $presenter->partyInitials(),
                    'time' => $at?->format('g:i A'),
                    'date' => $at?->format('l, F j'),
                    'body' => $body,
                    'chip' => $presenter->hasBillingLink() ? [
                        'label' => 'Billing / remittance',
                        'url' => $presenter->billingClaimUrl() ?? route('billing-claims-audit.index'),
                    ] : null,
                    'channel' => $presenter->channelLabel(),
                    'mark_handled_id' => $needsReply ? $communication->id : null,
                    'open_url' => route('communications.show', $communication),
                ];
            })
            ->values()
            ->all();
    }

    protected function partyKey(Communication $communication): string
    {
        if ($communication->related_type && $communication->related_id) {
            $type = $communication->related_type === Client::class ? 'client' : 'employee';

            return 'party:'.$type.':'.$communication->related_id;
        }

        $name = Str::slug((string) ($communication->recipient_name ?: 'unknown'));

        return 'party:name:'.($name !== '' ? $name : 'unknown');
    }

    protected function listTime(mixed $at): string
    {
        if (! $at) {
            return '';
        }

        $carbon = Carbon::parse($at);

        return $carbon->isToday() ? $carbon->format('g:i') : $carbon->format('M j');
    }

    protected function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        return strtoupper(collect($parts)->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode(''));
    }
}
