<?php

namespace App\Http\Controllers\Communication;

use App\Http\Controllers\Controller;
use App\Http\Requests\Communication\StoreManualCommunicationRequest;
use App\Models\Client;
use App\Models\Communication;
use App\Models\CommunicationTemplate;
use App\Models\Employee;
use App\Services\Communication\CommunicationDashboardService;
use App\Services\Communication\CommunicationInboundService;
use App\Services\Communication\CommunicationSendService;
use App\Services\Communication\CommunicationIntegrationStatusService;
use App\Services\Communication\CommunicationWorkflowQueueService;
use App\Support\CommunicationOrganizationResolver;
use App\Support\CommunicationPresenter;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CommunicationController extends Controller
{
    public function __construct(
        protected CommunicationDashboardService $dashboard,
        protected CommunicationIntegrationStatusService $integrationStatus,
        protected CommunicationWorkflowQueueService $workflowQueue,
        protected CommunicationInboundService $inbound,
    ) {}

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Communication::class);

        $periodFilter = $request->string('period')->toString() ?: null;
        $period = $this->dashboard->resolvePeriod(
            in_array($periodFilter, ['today', 'this_week'], true) ? null : ($periodFilter ?: now()->format('Y-m'))
        );

        $query = $this->dashboard->baseQuery($period, $periodFilter)
            ->with(['sender', 'related', 'template']);

        $this->dashboard->applyTabFilter($query, $request->string('tab')->toString() ?: null);
        $this->dashboard->applyPartyFilter($query, $request->string('party')->toString() ?: null);

        if ($search = trim($request->string('search')->toString())) {
            $query->where(function ($q) use ($search) {
                $q->where('subject', 'like', "%{$search}%")
                    ->orWhere('recipient_name', 'like', "%{$search}%")
                    ->orWhere('body', 'like', "%{$search}%");
            });
        }

        $sort = $request->string('sort')->toString() ?: 'newest';
        if ($sort === 'oldest') {
            $query->oldest();
        } else {
            $query->latest();
        }

        $communications = $query->paginate(25)->withQueryString();
        $summary = $this->dashboard->summary($period, $periodFilter);
        $channelCounts = $this->dashboard->channelCounts($period, $periodFilter);
        $integrationStatus = $this->integrationStatus->forCompose();
        $composeTemplates = CommunicationTemplate::query()
            ->where('is_active', true)
            ->whereIn('channel', [CommunicationTemplate::CHANNEL_EMAIL, CommunicationTemplate::CHANNEL_SMS])
            ->orderBy('name')
            ->get(['id', 'name', 'channel', 'subject', 'body']);

        return view('pages.communications.index', [
            'title' => 'Communications',
            'communications' => $communications,
            'presenters' => $communications->getCollection()->map(fn ($c) => CommunicationPresenter::make($c)),
            'summary' => $summary,
            'channelCounts' => $channelCounts,
            'period' => $period,
            'periodFilter' => $periodFilter,
            'periodOptions' => $this->dashboard->periodOptions($period),
            'prevPeriod' => $period->copy()->subMonth(),
            'nextPeriod' => $period->copy()->addMonth(),
            'filters' => $request->only(['tab', 'party', 'search', 'sort', 'period']),
            'integrationStatus' => $integrationStatus,
            'composeTemplates' => $composeTemplates,
        ]);
    }

    public function show(Communication $communication): View
    {
        $this->authorize('view', $communication);

        $communication->load(['sender', 'related', 'template', 'attachments']);
        $presenter = CommunicationPresenter::make($communication);

        // Texts to and from the same number, oldest first, so a reply reads as a conversation.
        $phone = data_get($communication->metadata, 'inbound_from') ?: $communication->recipient_phone;
        $thread = filled($phone) && $communication->channel === Communication::CHANNEL_SMS
            ? Communication::query()
                ->where('organization_id', $communication->organization_id)
                ->where('channel', Communication::CHANNEL_SMS)
                // recipient_phone is stored encrypted, so match on the plain metadata keys.
                ->where(fn ($q) => $q->where('metadata->inbound_from', $phone)->orWhere('metadata->contact_phone', $phone))
                ->orderBy('sent_at')->orderBy('id')
                ->limit(50)
                ->get()
            : collect([$communication]);

        return view('pages.communications.show', [
            'thread' => $thread,
            'title' => $presenter->partyName().' — '.$presenter->channelLabel(),
            'communication' => $communication,
            'presenter' => $presenter,
            'canViewBody' => auth()->user()->can('view', $communication),
            'periodLabel' => ($communication->sent_at ?? $communication->created_at)?->format('M Y'),
        ]);
    }

    /**
     * Needs-reply workflow: mark an inbound item as handled so it leaves the
     * "Needs review" queue (dashboard chips, filters and KPIs update live).
     */
    public function markHandled(Request $request, Communication $communication)
    {
        $this->authorize('update', $communication);

        $this->resolveAsHandled($communication, $request->user()->name);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return back()->with('success', 'Marked as handled — removed from the needs-reply queue.');
    }

    /**
     * Reply by text to an inbound text, missed call or voicemail, straight from
     * the detail screen. A reply that actually went out also clears the item
     * from the needs-reply queue.
     */
    public function reply(Request $request, Communication $communication, CommunicationSendService $sendService)
    {
        $this->authorize('update', $communication);
        $this->authorize('send', Communication::class);

        $data = $request->validate(['body' => ['required', 'string', 'max:1000']]);

        $reply = $sendService->replyToInbound($request->user(), $communication, $data['body']);

        if ($reply->status !== Communication::STATUS_SENT) {
            return back()->withInput()->with('error', 'Reply was saved but not delivered: '.($reply->failure_reason ?: 'RingCentral reported a failure.'));
        }

        $this->resolveAsHandled($communication, $request->user()->name);

        return back()->with('success', 'Reply sent.');
    }

    protected function resolveAsHandled(Communication $communication, string $handledByName): void
    {
        $metadata = $communication->metadata ?? [];
        $metadata['handled_by'] = 'staff';
        $metadata['handled_by_name'] = $handledByName;
        $metadata['handled_at'] = now()->toIso8601String();

        $communication->update([
            'metadata' => $metadata,
            'status' => $communication->status === Communication::STATUS_RECEIVED
                ? Communication::STATUS_READ
                : $communication->status,
        ]);

        $this->workflowQueue->resolveItem($communication);
    }

    public function storeManual(StoreManualCommunicationRequest $request)
    {
        $related = null;
        if ($request->filled('related_type') && $request->filled('related_id')) {
            $related = $request->input('related_type') === 'Employee'
                ? Employee::findOrFail($request->integer('related_id'))
                : Client::findOrFail($request->integer('related_id'));
        }

        $direction = $request->input('direction', Communication::DIRECTION_OUTBOUND);

        $communication = Communication::create([
            'organization_id' => CommunicationOrganizationResolver::resolve(
                $request->user(),
                $related instanceof Client ? $related : null,
                null,
                $related instanceof Employee ? $related : null,
            ),
            'related_type' => $related ? $related::class : null,
            'related_id' => $related?->id,
            'channel' => $request->string('channel'),
            'direction' => $direction,
            'subject' => $request->input('subject'),
            'body' => $request->input('body'),
            'status' => Communication::STATUS_RECEIVED,
            'sender_id' => auth()->id(),
            'metadata' => $request->input('metadata', []),
            'sent_at' => now(),
        ]);

        // Run AI triage and workflow queue for manually logged inbound entries.
        if ($direction === Communication::DIRECTION_INBOUND) {
            $this->inbound->applyInboundTriage($communication);
        }

        return redirect()
            ->route('communications.show', $communication)
            ->with('success', ucfirst($communication->channel).' logged successfully.');
    }

    /**
     * Gmail-style inbox: every email (inbound + outbound) grouped into threads,
     * with a message list and a reading pane. Reads the same unified log the app
     * already syncs to via `communications:sync-inbound --google`.
     */
    public function inbox(Request $request): View
    {
        $this->authorize('viewAny', Communication::class);

        $emails = Communication::query()
            ->where('channel', Communication::CHANNEL_EMAIL)
            ->orderByRaw('COALESCE(sent_at, created_at) desc')
            ->limit(400)
            ->get();

        $threads = $emails
            ->groupBy(function (Communication $c) {
                $subject = strtolower(trim(preg_replace('/^(re|fwd|fw)\s*:\s*/i', '', (string) $c->subject)));
                $party = strtolower(trim((string) ($c->recipient_email ?: $c->recipient_name)));

                return $subject.'|'.$party;
            })
            ->map(function ($msgs) {
                $ordered = $msgs->sortBy(fn (Communication $c) => $c->sent_at ?? $c->created_at)->values();
                $last = $ordered->last();
                $unread = $ordered->contains(fn (Communication $c) => $c->direction === Communication::DIRECTION_INBOUND && $c->read_at === null);

                return [
                    'id' => $last->id,
                    'starred' => (bool) $last->is_starred,
                    'subject' => $last->subject ?: '(no subject)',
                    'party' => $last->recipient_name ?: ($last->recipient_email ?: 'Unknown'),
                    'party_email' => $last->recipient_email,
                    'initials' => Str::of($last->recipient_name ?: ($last->recipient_email ?: '?'))->explode(' ')->map(fn ($p) => Str::substr($p, 0, 1))->take(2)->implode(''),
                    'preview' => Str::limit(strip_tags((string) $last->body), 100),
                    'when' => optional($last->sent_at ?? $last->created_at)->diffForHumans(),
                    'ts' => optional($last->sent_at ?? $last->created_at)->timestamp ?? 0,
                    'unread' => $unread,
                    'count' => $ordered->count(),
                    'last_inbound' => $last->direction === Communication::DIRECTION_INBOUND,
                    'reply_to' => $last->id,
                    'messages' => $ordered->map(function (Communication $c) {
                        $inbound = $c->direction === Communication::DIRECTION_INBOUND;

                        return [
                            'inbound' => $inbound,
                            'from' => $inbound ? ($c->recipient_name ?: $c->recipient_email) : 'Supportive Solutions Home Care',
                            'to' => $inbound ? 'Supportive Solutions Home Care' : ($c->recipient_name ?: $c->recipient_email),
                            'subject' => $c->subject,
                            'body' => (string) $c->body,
                            'when' => optional($c->sent_at ?? $c->created_at)->format('M j, Y · g:i A'),
                            'status' => ucwords((string) $c->status),
                        ];
                    })->values(),
                ];
            })
            ->sortByDesc('ts')
            ->sortByDesc(fn ($t) => $t['unread'] ? 1 : 0)
            ->values();

        return view('pages.communications.inbox', [
            'threads' => $threads,
            'signature' => optional($request->user())->signature,
            'unreadCount' => $threads->where('unread', true)->count(),
            'totalThreads' => $threads->count(),
        ]);
    }

    /**
     * Reply to a thread — logs an outbound email against the same party. Demo-safe:
     * goes through the configured channel driver (fake by default, real Gmail once
     * COMMUNICATION_EMAIL_DRIVER=google is set).
     */
    public function inboxReply(Request $request, Communication $communication): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('send', Communication::class);

        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        $subject = (string) $communication->subject;
        $reply = new Communication;
        $reply->organization_id = $communication->organization_id;
        $reply->related_type = $communication->related_type;
        $reply->related_id = $communication->related_id;
        $reply->channel = Communication::CHANNEL_EMAIL;
        $reply->direction = Communication::DIRECTION_OUTBOUND;
        $reply->subject = Str::startsWith(Str::lower($subject), 're:') ? $subject : 'Re: '.$subject;
        $reply->body = $data['body'];
        $reply->recipient_type = $communication->recipient_type;
        $reply->recipient_id = $communication->recipient_id;
        $reply->recipient_name = $communication->recipient_name;
        $reply->recipient_email = $communication->recipient_email;
        $reply->status = Communication::STATUS_SENT;
        $reply->sender_id = $request->user()->id;
        $reply->sent_at = now();
        $reply->save();

        if ($communication->direction === Communication::DIRECTION_INBOUND && $communication->read_at === null) {
            $communication->read_at = now();
            $communication->saveQuietly();
        }

        return redirect()
            ->route('communications.inbox')
            ->with('success', 'Reply sent to '.($communication->recipient_name ?: $communication->recipient_email ?: 'recipient').'.');
    }

    public function inboxCompose(Request $request): \Illuminate\Http\RedirectResponse
    {
        $this->authorize('send', Communication::class);

        $data = $request->validate([
            'to' => ['required', 'string', 'max:255'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $msg = new Communication;
        $msg->organization_id = ($request->user()->organization_id ?? null)
            ?: \App\Models\Client::query()->whereNotNull('organization_id')->orderBy('id')->value('organization_id');
        $msg->channel = Communication::CHANNEL_EMAIL;
        $msg->direction = Communication::DIRECTION_OUTBOUND;
        $msg->subject = $data['subject'] ?: '(no subject)';
        $msg->body = $data['body'];
        $msg->recipient_name = $data['to'];
        $msg->recipient_email = $data['to'];
        $msg->status = Communication::STATUS_SENT;
        $msg->sender_id = $request->user()->id;
        $msg->sent_at = now();
        $msg->save();

        return redirect()->route('communications.inbox')->with('success', 'Email sent to '.$data['to'].'.');
    }

    public function inboxStar(Request $request, Communication $communication): \Illuminate\Http\JsonResponse
    {
        $this->authorize('send', Communication::class);
        $communication->is_starred = $communication->is_starred ? 0 : 1;
        $communication->save();
        return response()->json(['starred' => (bool) $communication->is_starred]);
    }

}
