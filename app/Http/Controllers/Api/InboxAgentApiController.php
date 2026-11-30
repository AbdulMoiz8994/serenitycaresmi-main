<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AgentDraft;
use App\Models\Communication;
use App\Models\Conversation;
use App\Models\MailAttachment;
use App\Models\MailLabel;
use App\Models\MailThread;
use App\Services\Inbox\ChartFilingService;
use App\Services\Inbox\ConversationService;
use App\Services\Inbox\MailboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Agent runtime API for the Inbox and Messages (Sep 30 2026).
 * Rules (Ali): agents label, link, summarize and file; they draft replies that a
 * person approves; in Messages they answer on their own only for the allowed
 * categories once the 2-week trial is over; emergencies are escalated, never answered.
 */
class InboxAgentApiController extends Controller
{
    public function __construct(protected MailboxService $mail, protected ConversationService $conv, protected ChartFilingService $filing) {}

    protected function agentKey(Request $r): string
    {
        $email = (string) $r->user()->email;

        return preg_match('/^agent\.([a-z_-]+)\./', $email, $m) ? $m[1] : 'agent';
    }

    // ---------------- email

    public function threads(Request $request): JsonResponse
    {
        $q = MailThread::query()->where('is_fax_copy', false)->orderByDesc('last_message_at')->limit(min(100, (int) $request->query('limit', 50)));
        if ($request->query('status', 'unhandled') === 'unhandled') {
            $q->where('folder', 'inbox')->whereNull('agent_key');
        }
        if ($since = $request->query('since')) {
            $q->where('last_message_at', '>=', $since);
        }

        return response()->json($q->with('messages.attachments')->get()->map(fn ($t) => [
            'id' => $t->id, 'subject' => $t->subject, 'folder' => $t->folder, 'party' => $t->party_name, 'email' => $t->party_email,
            'labels' => MailLabel::query()->whereIn('id', $t->label_ids ?? [])->pluck('name'), 'linked' => $t->related_type ? ['type' => class_basename($t->related_type), 'id' => $t->related_id] : null,
            'messages' => $t->messages->map(fn ($m) => ['id' => $m->id, 'in' => $m->direction === 'in', 'from' => $m->from_email, 'at' => $m->sent_at?->toIso8601String(), 'text' => mb_substr((string) $m->body_text, 0, 8000),
                'attachments' => $m->attachments->map(fn ($a) => ['id' => $a->id, 'name' => $a->filename, 'mime' => $a->mime_type, 'filed' => (bool) $a->filed_document_id])]),
        ]));
    }

    /** Label / link / summarize / flag / archive / file attachments on one thread. */
    public function act(Request $request, MailThread $thread): JsonResponse
    {
        $v = $request->validate([
            'labels' => 'nullable|array', 'labels.*' => 'string|max:120', 'link' => 'nullable|array', 'link.type' => 'required_with:link|in:client,caregiver,contact', 'link.id' => 'required_with:link|integer',
            'summary' => 'nullable|array|max:6', 'summary.*' => 'string|max:300', 'did' => 'nullable|string|max:500', 'needs_person' => 'nullable|boolean', 'archive' => 'nullable|boolean',
            'files' => 'nullable|array', 'files.*.attachment_id' => 'required|integer', 'files.*.person_type' => 'required|in:client,caregiver', 'files.*.person_id' => 'required|integer',
            'files.*.type' => 'required|string|max:120', 'files.*.period' => 'nullable|string|max:120', 'files.*.category' => 'nullable|string|max:60', 'files.*.file_now' => 'nullable|boolean',
        ]);
        $key = $this->agentKey($request);
        $done = [];
        if (! empty($v['labels'])) {
            $ids = [];
            foreach ($v['labels'] as $name) {
                $l = MailLabel::query()->where('name', $name)->first() ?? $this->mail->createLabel($thread->organization_id, $name, null);
                $ids[] = $l->id;
            }
            $this->mail->change($thread, ['add' => $ids]);
            $done[] = 'labeled';
        }
        if (! empty($v['link'])) {
            $p = $this->conv->person($v['link']['type'] === 'caregiver' ? 'employee' : $v['link']['type'], $v['link']['id']);
            if ($p) {
                $thread->related_type = $p::class;
                $thread->related_id = $p->id;
                $done[] = 'linked';
            }
        }
        foreach ($v['files'] ?? [] as $f) {
            $a = MailAttachment::query()->whereKey($f['attachment_id'])->whereHas('message', fn ($m) => $m->where('thread_id', $thread->id))->first();
            if (! $a) {
                continue;
            }
            $cat = $f['category'] ?? (ChartFilingService::TYPES[$f['type']][0] ?? 'Communications');
            $a->suggest = ['person_type' => $f['person_type'], 'person_id' => $f['person_id'], 'type' => $f['type'], 'period' => $f['period'] ?? null, 'category' => $cat];
            $a->save();
            if (! empty($f['file_now']) && ($p = $this->filing->resolvePerson($f['person_type'], $f['person_id'])) && ($bytes = $this->mail->attachmentBytes($a))) {
                $res = $this->filing->file($p, $bytes, $f['type'], $f['period'] ?? null, $cat, $a->filename, $a->mime_type, $request->user());
                $a->forceFill(['filed_document_id' => $res['document']->id, 'filed_name' => $res['name'], 'filed_at' => now(), 'filed_by' => $request->user()->id])->save();
                $done[] = 'filed '.$res['name'];
            }
        }
        $thread->agent_key = $key;
        if (array_key_exists('summary', $v)) {
            $thread->agent_summary = $v['summary'];
        }
        if (! empty($v['did'])) {
            $thread->agent_did = $v['did'];
        }
        if (array_key_exists('needs_person', $v)) {
            $thread->needs_person = (bool) $v['needs_person'];
        }
        $thread->save();
        if (! empty($v['archive']) && empty($v['needs_person'])) {
            $this->mail->change($thread, ['folder' => 'archive']);
            $done[] = 'archived';
        }

        return response()->json(['ok' => true, 'done' => $done]);
    }

    public function emailDraft(Request $request, MailThread $thread): JsonResponse
    {
        $v = $request->validate(['body' => 'required|string|max:20000', 'reason' => 'nullable|string|max:255', 'category' => 'nullable|string|max:60']);
        AgentDraft::query()->where('target', 'mail_thread')->where('target_id', $thread->id)->where('status', 'pending')->update(['status' => 'discarded', 'decided_at' => now()]);
        $d = AgentDraft::query()->create(['organization_id' => $thread->organization_id, 'target' => 'mail_thread', 'target_id' => $thread->id, 'agent_key' => $this->agentKey($request), 'category' => $v['category'] ?? null, 'body' => $v['body'], 'reason' => $v['reason'] ?? null]);
        $thread->forceFill(['folder' => $thread->folder === 'archive' ? 'inbox' : $thread->folder])->save();

        return response()->json(['ok' => true, 'draft_id' => $d->id, 'note' => 'Waits for a person to approve. Nothing was sent.']);
    }

    // ---------------- messages

    public function conversations(Request $request): JsonResponse
    {
        $this->conv->refresh(null);
        $status = $request->query('status', 'need');

        return response()->json(collect($this->conv->listRows(null))->when($status !== 'all', fn ($c) => $c->where('status', $status))->values());
    }

    public function conversation(Conversation $conversation): JsonResponse
    {
        return response()->json(['id' => $conversation->id, 'channel' => $conversation->channel, 'status' => $conversation->status, 'urgent' => $conversation->urgent,
            'person' => $conversation->person_type ? ['type' => class_basename($conversation->person_type), 'id' => $conversation->person_id, 'name' => $conversation->display_name] : null,
            'phone' => $conversation->phone, 'messages' => $this->conv->messages($conversation)]);
    }

    /** Answer on its own if allowed, otherwise the reply becomes a draft for a person. */
    public function reply(Request $request, Conversation $conversation): JsonResponse
    {
        $v = $request->validate(['body' => 'required|string|max:1500', 'category' => 'nullable|string|max:60', 'reason' => 'nullable|string|max:255', 'then' => 'nullable|in:wait,done']);
        if ($conversation->urgent) {
            return response()->json(['ok' => false, 'mode' => 'blocked', 'message' => 'Urgent conversations are never answered by an agent.'], 409);
        }
        if ($this->conv->autoAllowed($conversation->organization_id, $v['category'] ?? null)) {
            $this->conv->send($conversation, $request->user(), $v['body'], $v['then'] ?? 'done', $this->agentKey($request), $v['reason'] ?? (ConversationService::AUTO_CATEGORIES[$v['category']] ?? null).' · answered automatically');

            return response()->json(['ok' => true, 'mode' => 'sent']);
        }
        $d = $this->draft($request, $conversation, $v);

        return response()->json(['ok' => true, 'mode' => 'draft', 'draft_id' => $d->id, 'note' => 'Not in the auto-answer list (or still in the 2-week trial). Waits for a person.']);
    }

    public function messageDraft(Request $request, Conversation $conversation): JsonResponse
    {
        $v = $request->validate(['body' => 'required|string|max:1500', 'reason' => 'nullable|string|max:255', 'category' => 'nullable|string|max:60']);

        return response()->json(['ok' => true, 'draft_id' => $this->draft($request, $conversation, $v)->id]);
    }

    protected function draft(Request $request, Conversation $c, array $v): AgentDraft
    {
        AgentDraft::query()->where('target', 'conversation')->where('target_id', $c->id)->where('status', 'pending')->update(['status' => 'discarded', 'decided_at' => now()]);

        return AgentDraft::query()->create(['organization_id' => $c->organization_id, 'target' => 'conversation', 'target_id' => $c->id, 'agent_key' => $this->agentKey($request), 'category' => $v['category'] ?? null, 'body' => $v['body'], 'reason' => $v['reason'] ?? null]);
    }

    public function escalate(Request $request, Conversation $conversation): JsonResponse
    {
        $v = $request->validate(['reason' => 'nullable|string|max:300']);
        $conversation->forceFill(['urgent' => true, 'status' => 'need', 'addressed_by' => null, 'expect_note' => $v['reason'] ?? null])->save();

        return response()->json(['ok' => true]);
    }

    // ---------------- fax

    public function faxSuggest(Request $request, Communication $communication): JsonResponse
    {
        abort_unless($communication->channel === Communication::CHANNEL_FAX, 404);
        $v = $request->validate(['person_type' => 'nullable|in:client,caregiver', 'person_id' => 'nullable|integer', 'type' => 'nullable|string|max:120', 'period' => 'nullable|string|max:120', 'category' => 'nullable|string|max:60', 'read' => 'nullable|string|max:1000']);
        $meta = $communication->metadata ?? [];
        $meta['agent_suggest'] = array_filter(['person_type' => $v['person_type'] ?? null, 'person_id' => $v['person_id'] ?? null, 'type' => $v['type'] ?? null, 'period' => $v['period'] ?? null, 'category' => $v['category'] ?? null]) ?: null;
        $meta['agent_read'] = $v['read'] ?? null;
        $communication->forceFill(['metadata' => $meta])->save();

        return response()->json(['ok' => true]);
    }
}
