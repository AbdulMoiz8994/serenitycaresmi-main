<?php

namespace App\Http\Controllers\Communication;

use App\Http\Controllers\Controller;
use App\Models\AgentDraft;
use App\Models\Client;
use App\Models\Communication;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Employee;
use App\Models\InboxSetting;
use App\Services\Inbox\ChartFilingService;
use App\Services\Inbox\ConversationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Messages tab: Caregiver app + Text messages + Calls (RingCentral / Retell). Sep 30 2026. */
class MessagesController extends Controller
{
    public function __construct(protected ConversationService $conv) {}

    protected function orgId(): ?int
    {
        $u = auth()->user();

        return $u->isSuperAdmin() ? null : $u->organization_id;
    }

    protected function own(Conversation $c): void
    {
        $org = $this->orgId();
        abort_if($org && (int) $c->organization_id !== (int) $org, 404);
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', Communication::class);
        $u = $request->user();

        return view('pages.inbox.messages', [
            'title' => 'Messages',
            'boot' => [
                'me' => ['id' => $u->id, 'name' => $u->name],
                'sms_number' => config('inbox.sms_number'),
                'live' => (bool) config('inbox.live_send'),
                'rc' => app(\App\Services\Integrations\RingCentralClient::class)->isConfigured(),
                'can_send' => $u->can('send', Communication::class),
                'tab' => match ($request->query('tab')) { 'texts', 'sms' => 'sms', 'calls', 'call' => 'call', default => 'app' },
                'can_log' => $u->can('send', Communication::class),
                'log' => $this->logTarget((string) $request->query('log', '')),
                'autoCats' => ConversationService::AUTO_CATEGORIES,
                'rules' => $this->conv->rules($this->orgId()),
                'late' => (int) config('inbox.late_minutes'),
                'followup' => (int) config('inbox.followup_hours'),
            ],
        ]);
    }

    /** ?log=new or ?log=client:ID — opens "Log a call" (from Compliance › Wellness calls). */
    protected function logTarget(string $log): string|array|null
    {
        if ($log === 'new') {
            return 'new';
        }
        if (preg_match('/^(client|employee|contact):(\d+)$/', $log, $m) && ($p = $this->conv->person($m[1], (int) $m[2]))) {
            return ['type' => $m[1], 'id' => $p->id, 'name' => $this->conv->nameOf($p)];
        }

        return null;
    }

    public function data(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);
        if (Cache::add('messages.refresh.lock', 1, 20) || $request->boolean('force')) {
            $this->conv->refresh($this->orgId());
        }

        return response()->json(['rows' => $this->conv->listRows($this->orgId())]);
    }

    public function show(Conversation $conversation): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);
        $this->own($conversation);
        $draft = AgentDraft::query()->where('target', 'conversation')->where('target_id', $conversation->id)->where('status', 'pending')->latest('id')->first();
        $person = $this->conv->person($conversation->person_type, $conversation->person_id);
        $others = $conversation->person_id ? Conversation::query()->where('person_type', $conversation->person_type)->where('person_id', $conversation->person_id)->where('id', '!=', $conversation->id)->get(['id', 'channel'])->map(fn ($o) => ['id' => $o->id, 'ch' => $o->channel])->values()->all() : [];
        $other = $others[0]['id'] ?? null;
        if ($conversation->unread) {
            $conversation->forceFill(['unread' => 0])->saveQuietly();
        }

        return response()->json([
            'id' => $conversation->id, 'messages' => $this->conv->messages($conversation),
            'draft' => $draft ? ['id' => $draft->id, 'agent' => AgentDraft::agentName($draft->agent_key), 'body' => $draft->body, 'reason' => $draft->reason] : null,
            'chart' => $person instanceof Client ? url('/clients/'.$person->id) : ($person instanceof Employee ? url('/caregivers/'.$person->id) : null),
            'other' => $other, 'others' => $others, 'has_app' => $person instanceof Employee && (bool) $person->user_id,
        ]);
    }

    public function send(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('send', Communication::class);
        $this->own($conversation);
        $v = $request->validate(['body' => 'required|string|max:1500', 'then' => 'required|in:wait,done', 'draft_id' => 'nullable|integer']);
        $r = $this->conv->send($conversation, $request->user(), $v['body'], $v['then']);
        if (! empty($v['draft_id']) && ($d = AgentDraft::find($v['draft_id']))) {
            $d->forceFill(['status' => 'sent', 'decided_by' => $request->user()->id, 'decided_at' => now()])->save();
        }
        $how = $conversation->channel === 'app' ? 'Sent in the app' : ($r['test'] ? 'Text saved — test mode, not sent' : 'Texted from '.config('inbox.sms_number'));

        return response()->json(['ok' => true, 'message' => $how.' · '.($v['then'] === 'done' ? 'Addressed' : 'waiting for their answer')]);
    }

    public function status(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);
        $this->own($conversation);
        $v = $request->validate(['status' => 'required|in:need,wait,done', 'expect' => 'nullable|string|max:190']);
        $this->conv->setStatus($conversation, $v['status'], $request->user(), $v['expect'] ?? null);

        return response()->json(['ok' => true, 'message' => 'Moved to '.($conversation->channel === 'call' ? ['need' => 'Needs follow-up', 'wait' => 'Waiting', 'done' => 'Addressed'][$v['status']] : Conversation::LABELS[$v['status']])]);
    }

    public function start(Request $request): JsonResponse
    {
        $this->authorize('send', Communication::class);
        $v = $request->validate(['channel' => 'required|in:app,sms', 'person_type' => 'nullable|in:employee,client,contact', 'person_id' => 'nullable|integer', 'phone' => 'nullable|string|max:30', 'body' => 'required|string|max:1500', 'then' => 'required|in:wait,done']);
        $c = $this->conv->start($request->user(), $v['channel'], $v['person_type'] ?? null, $v['person_id'] ?? null, $v['phone'] ?? null, $v['body'], $v['then']);
        $test = $v['channel'] === 'sms' && ! config('inbox.live_send');

        return response()->json(['ok' => true, 'id' => $c->id, 'ch' => $c->channel, 'status' => $c->status, 'message' => ($v['channel'] === 'app' ? 'Sent in the app' : ($test ? 'Text saved — test mode, not sent' : 'Texted')).' to '.$c->display_name]);
    }

    /** Calls tab: log a call made or taken by phone. */
    public function logCall(Request $request): JsonResponse
    {
        $this->authorize('send', Communication::class);
        $v = $request->validate(['person_type' => 'nullable|in:employee,client,contact', 'person_id' => 'nullable|integer', 'phone' => 'nullable|string|max:30',
            'direction' => 'required|in:inbound,outbound', 'outcome' => 'required|in:reached,voicemail,no_answer', 'wellness' => 'nullable|boolean',
            'notes' => 'nullable|string|max:4000', 'then' => 'nullable|in:need,wait,done']);
        $c = $this->conv->logCall($request->user(), $v);

        return response()->json(['ok' => true, 'id' => $c->id, 'ch' => 'call', 'status' => $c->status, 'message' => 'Call logged for '.$c->display_name.' · on their chart']);
    }

    /** Calls tab: follow-up note (saved to their chart's Activity). */
    public function note(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('send', Communication::class);
        $this->own($conversation);
        $v = $request->validate(['body' => 'required|string|max:4000', 'then' => 'required|in:need,wait,done']);
        $this->conv->addCallNote($conversation, $request->user(), $v['body'], $v['then']);

        return response()->json(['ok' => true, 'message' => 'Note saved to the chart · '.['need' => 'Needs follow-up', 'wait' => 'Waiting', 'done' => 'Addressed'][$v['then']]]);
    }

    public function people(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);

        return response()->json($this->conv->people((string) $request->query('q', ''), $this->orgId()));
    }

    public function link(Request $request, Conversation $conversation): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);
        $this->own($conversation);
        $v = $request->validate(['type' => 'required|in:employee,client,contact', 'id' => 'required|integer']);
        $p = $this->conv->person($v['type'], $v['id']);
        abort_unless($p, 422);
        $conversation->forceFill(['person_type' => $p::class, 'person_id' => $p->id, 'display_name' => $this->conv->nameOf($p)])->save();

        return response()->json(['ok' => true, 'message' => 'Linked to '.$this->conv->nameOf($p)]);
    }

    public function draftDiscard(Request $request, AgentDraft $draft): JsonResponse
    {
        $this->authorize('send', Communication::class);
        $draft->forceFill(['status' => 'discarded', 'decided_by' => $request->user()->id, 'decided_at' => now()])->save();

        return response()->json(['ok' => true, 'message' => 'Draft discarded']);
    }

    public function rules(Request $request): JsonResponse
    {
        $this->authorize('send', Communication::class);
        $v = $request->validate(['auto' => 'required|array', 'auto.*' => 'boolean', 'end_trial' => 'nullable|boolean']);
        $r = $this->conv->rules($this->orgId());
        foreach (array_keys(ConversationService::AUTO_CATEGORIES) as $k) {
            $r['auto'][$k] = (bool) ($v['auto'][$k] ?? false);
        }
        if ($request->boolean('end_trial')) {
            $r['trial_until'] = now()->subDay()->toDateString();
        }
        InboxSetting::put($this->orgId(), 'agent_rules', $r);

        return response()->json(['ok' => true, 'rules' => $r, 'message' => 'Agent rules saved']);
    }
}
