<?php

namespace App\Http\Controllers\Communication;

use App\Http\Controllers\Controller;
use App\Models\AgentDraft;
use App\Models\Client;
use App\Models\Communication;
use App\Models\Contact;
use App\Models\Document;
use App\Models\Employee;
use App\Models\InboxSetting;
use App\Models\MailAttachment;
use App\Models\MailLabel;
use App\Models\MailThread;
use App\Models\User;
use App\Services\Inbox\ChartFilingService;
use App\Services\Inbox\ConversationService;
use App\Services\Inbox\FaxService;
use App\Services\Inbox\MailboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Inbox: shared info@ mailbox (Email) + RingCentral fax (Fax). Sep 30 2026. */
class InboxController extends Controller
{
    public function __construct(protected MailboxService $mail, protected FaxService $fax, protected ChartFilingService $filing) {}

    protected function orgId(): ?int
    {
        $u = auth()->user();

        return $u->isSuperAdmin() ? null : $u->organization_id;
    }

    protected function scoped($q)
    {
        $org = $this->orgId();

        return $org ? $q->where(fn ($w) => $w->where('organization_id', $org)->orWhereNull('organization_id')) : $q;
    }

    protected function own(MailThread $t): void
    {
        $org = $this->orgId();
        abort_if($org && $t->organization_id && (int) $t->organization_id !== (int) $org, 404);
    }

    protected function ownComm(Communication $c): void
    {
        $org = $this->orgId();
        abort_if($org && (int) $c->organization_id !== (int) $org, 404);
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', Communication::class);
        // Pull new mail at most once a minute on page load (the scheduler does it too).
        if (Cache::add('inbox.sync.lock', 1, 60)) {
            try {
                $this->mail->sync($this->orgId());
            } catch (\Throwable) {
            }
        }
        $u = $request->user();

        return view('pages.inbox.index', [
            'title' => 'Inbox',
            'boot' => [
                'status' => $this->mail->status(),
                'me' => ['id' => $u->id, 'name' => $u->name, 'signature' => $this->mail->signatureFor($u)],
                'users' => User::query()->where('is_active', 1)->when($this->orgId(), fn ($q) => $q->where('organization_id', $this->orgId()))->where('email', 'not like', '%@agents.%')->orderBy('name')->get(['id', 'name'])->map(fn ($x) => ['id' => $x->id, 'name' => $x->name])->values(),
                'types' => array_keys(ChartFilingService::TYPES),
                'typeCats' => collect(ChartFilingService::TYPES)->map(fn ($v) => $v[0]),
                'clientCats' => ChartFilingService::CLIENT_CATEGORIES,
                'cgCats' => ChartFilingService::CAREGIVER_CATEGORIES,
                'office' => config('inbox.office_signature'),
                'confidentiality' => config('inbox.confidentiality'),
                'agency' => config('inbox.agency_name'),
                'fax_number' => config('inbox.fax_number'),
                'can_send' => $u->can('send', Communication::class),
                'tab' => $request->query('tab') === 'fax' ? 'fax' : 'email',
                'thread' => $request->integer('thread') ?: null,
                'compose' => $request->boolean('compose'),
                'fax_contact' => ($fc = $request->integer('fax_contact')) && ($fcc = \App\Models\Contact::query()->find($fc)) ? ['id' => $fcc->id, 'name' => (string) $fcc->name, 'fax' => (string) $fcc->fax] : null,
                'mail_to' => filter_var((string) $request->query('to'), FILTER_VALIDATE_EMAIL) ?: null,
            ],
        ]);
    }

    // ------------------------------------------------------------------ email list

    public function data(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);
        $view = (string) $request->query('view', 'inbox');
        $q = trim((string) $request->query('q', ''));
        $base = $this->scoped(MailThread::query());
        $threads = (clone $base)->when(true, function ($b) use ($view) {
            match (true) {
                $view === 'inbox' => $b->where('folder', 'inbox')->where('is_fax_copy', false),
                $view === 'starred' => $b->where('is_starred', true)->whereNotIn('folder', ['trash', 'spam']),
                $view === 'agent' => $b->whereIn('id', AgentDraft::query()->where('target', 'mail_thread')->where('status', 'pending')->pluck('target_id')),
                $view === 'sent' => $b->whereHas('messages', fn ($m) => $m->where('direction', 'out')->where('status', '!=', 'draft'))->whereNotIn('folder', ['trash', 'spam']),
                $view === 'drafts' => $b->where('folder', 'drafts'),
                $view === 'all' => $b->whereNotIn('folder', ['trash', 'spam']),
                $view === 'spam' => $b->where('folder', 'spam'),
                $view === 'trash' => $b->where('folder', 'trash'),
                str_starts_with($view, 'label:') => $b->whereNotIn('folder', ['trash', 'spam'])->where('label_ids', 'like', '%'.((int) substr($view, 6)).'%'),
                default => $b->where('folder', 'inbox'),
            };
        })->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('subject', 'like', "%$q%")->orWhere('snippet', 'like', "%$q%")->orWhere('party_name', 'like', "%$q%")->orWhere('party_email', 'like', "%$q%")
            ->orWhereHas('messages', fn ($m) => $m->where('body_text', 'like', "%$q%")->orWhere('from_email', 'like', "%$q%")->orWhereHas('attachments', fn ($a) => $a->where('filename', 'like', "%$q%")))))
            ->orderByDesc('last_message_at')->limit(300)->get();
        if (str_starts_with($view, 'label:')) {
            $lid = (int) substr($view, 6);
            $threads = $threads->filter(fn ($t) => in_array($lid, array_map('intval', $t->label_ids ?? []), true))->values();
        }
        $drafts = AgentDraft::query()->where('target', 'mail_thread')->where('status', 'pending')->pluck('agent_key', 'target_id');
        $atts = \App\Models\MailMessage::query()->whereIn('thread_id', $threads->pluck('id'))->whereHas('attachments')->pluck('thread_id')->flip();
        $counts = \App\Models\MailMessage::query()->whereIn('thread_id', $threads->pluck('id'))->selectRaw('thread_id, count(*) n')->groupBy('thread_id')->pluck('n', 'thread_id');
        $users = User::query()->pluck('name', 'id');
        $rows = $threads->map(fn (MailThread $t) => [
            'id' => $t->id, 'party' => $t->party_name ?: $t->party_email ?: '(no sender)', 'email' => $t->party_email, 'subject' => $t->subject ?: '(no subject)', 'snip' => $t->snippet,
            'time' => $t->last_message_at ? ($t->last_message_at->isToday() ? $t->last_message_at->format('g:i A') : ($t->last_message_at->isYesterday() ? 'Yesterday' : $t->last_message_at->format('M j'))) : '',
            'unread' => $t->is_unread, 'star' => $t->is_starred, 'labels' => array_values(array_map('intval', $t->label_ids ?? [])), 'n' => (int) ($counts[$t->id] ?? 1), 'att' => isset($atts[$t->id]),
            'agent' => $t->agent_key ? AgentDraft::agentName($t->agent_key) : null, 'draft' => isset($drafts[$t->id]), 'person' => (bool) $t->needs_person,
            'owner' => $t->owner_user_id ? ($users[$t->owner_user_id] ?? null) : null, 'follow' => $t->follow_up_rule, 'fax_copy' => $t->is_fax_copy, 'folder' => $t->folder,
        ])->values();

        return response()->json(['rows' => $rows, 'counts' => $this->counts(), 'labels' => $this->labels(), 'status' => $this->mail->status()]);
    }

    protected function counts(): array
    {
        $b = $this->scoped(MailThread::query());

        return [
            'inbox_unread' => (clone $b)->where('folder', 'inbox')->where('is_fax_copy', false)->where('is_unread', true)->count(),
            'to_handle' => (clone $b)->where('folder', 'inbox')->where('is_fax_copy', false)->where(fn ($w) => $w->where('is_unread', true)->orWhere('needs_person', true))->count()
                + AgentDraft::query()->where('target', 'mail_thread')->where('status', 'pending')->count(),
            'starred' => (clone $b)->where('is_starred', true)->whereNotIn('folder', ['trash', 'spam'])->count(),
            'agent' => AgentDraft::query()->where('target', 'mail_thread')->where('status', 'pending')->count(),
            'drafts' => (clone $b)->where('folder', 'drafts')->count(),
            'spam' => (clone $b)->where('folder', 'spam')->count(),
            'fax_new' => Communication::query()->when($this->orgId(), fn ($q) => $q->where('organization_id', $this->orgId()))->where('channel', 'fax')->where('direction', 'inbound')->whereNull('metadata->filed')->where('status', '!=', Communication::STATUS_ARCHIVED)->where('created_at', '>=', now()->subDays(365))->count(),
            'fax_failed' => Communication::query()->when($this->orgId(), fn ($q) => $q->where('organization_id', $this->orgId()))->where('channel', 'fax')->where('direction', 'outbound')->where('status', Communication::STATUS_FAILED)->where('created_at', '>=', now()->subDays(60))->count(),
        ];
    }

    protected function labels(): array
    {
        $unread = [];
        foreach ($this->scoped(MailThread::query())->where('folder', 'inbox')->where('is_unread', true)->get(['label_ids']) as $t) {
            foreach ($t->label_ids ?? [] as $l) {
                $unread[(int) $l] = ($unread[(int) $l] ?? 0) + 1;
            }
        }

        return $this->scoped(MailLabel::query())->orderBy('name')->get()->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'color' => $l->color ?: '#54655F', 'local' => $l->type === 'local', 'unread' => $unread[$l->id] ?? 0])->values()->all();
    }

    // ------------------------------------------------------------------ one thread

    public function thread(Request $request, MailThread $thread): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);
        $this->own($thread);
        $u = $request->user();
        if ($thread->is_unread) {
            $this->mail->change($thread, ['unread' => false]);
        }
        $viewing = $thread->viewing_user_id && $thread->viewing_user_id !== $u->id && $thread->viewing_at && $thread->viewing_at->gt(now()->subMinutes(3)) ? User::find($thread->viewing_user_id)?->name : null;
        $thread->forceFill(['viewing_user_id' => $u->id, 'viewing_at' => now()])->saveQuietly();
        $related = $thread->related_type ? $this->personFor($thread->related_type, $thread->related_id) : null;
        $draft = AgentDraft::query()->where('target', 'mail_thread')->where('target_id', $thread->id)->where('status', 'pending')->latest('id')->first();
        $msgs = $thread->messages()->with('attachments')->get()->map(fn ($m) => [
            'id' => $m->id, 'in' => $m->direction === 'in', 'from' => $m->from_name ?: $m->from_email, 'email' => $m->from_email, 'to' => $m->to_emails, 'cc' => $m->cc_emails,
            't' => $m->sent_at?->format('D M j, g:i A'), 'body' => (string) $m->body_text, 'sig' => $m->signature_text, 'status' => $m->status, 'error' => $m->failure_reason,
            'atts' => $m->attachments->map(fn ($a) => ['id' => $a->id, 'name' => $a->filename, 'size' => $a->size, 'filed' => $a->filed_name, 'suggest' => $this->suggestFor($a, $related)])->values(),
        ])->values();

        return response()->json([
            'id' => $thread->id, 'subject' => $thread->subject ?: '(no subject)', 'folder' => $thread->folder, 'star' => $thread->is_starred, 'labels' => array_map('intval', $thread->label_ids ?? []),
            'party' => $thread->party_name, 'email' => $thread->party_email, 'owner' => $thread->owner_user_id, 'follow' => $thread->follow_up_rule, 'viewing' => $viewing,
            'link' => $related ? ['type' => $this->kindOf($related), 'id' => $related->id, 'name' => $this->nameOf($related), 'url' => $this->chartUrl($related)] : null,
            'agent' => $thread->agent_key ? ['name' => AgentDraft::agentName($thread->agent_key), 'did' => $thread->agent_did, 'summary' => $thread->agent_summary ?? []] : ($thread->agent_did ? ['name' => 'Valora', 'did' => $thread->agent_did, 'summary' => []] : null),
            'draft' => $draft ? ['id' => $draft->id, 'agent' => AgentDraft::agentName($draft->agent_key), 'body' => $draft->body, 'reason' => $draft->reason] : null,
            'fax_copy' => $thread->is_fax_copy, 'fax_id' => $thread->fax_communication_id, 'messages' => $msgs,
        ]);
    }

    protected function personFor(?string $type, $id)
    {
        return app(ConversationService::class)->person($type, $id);
    }

    protected function kindOf($p): string
    {
        return $p instanceof Client ? 'client' : ($p instanceof Employee ? 'caregiver' : 'contact');
    }

    protected function nameOf($p): string
    {
        return $p instanceof Contact ? (string) $p->name : trim($p->first_name.' '.$p->last_name);
    }

    protected function chartUrl($p): ?string
    {
        return $p instanceof Client ? url('/clients/'.$p->id) : ($p instanceof Employee ? url('/caregivers/'.$p->id) : null);
    }

    protected function suggestFor(MailAttachment $a, $related): array
    {
        if ($a->suggest) {
            $s = $a->suggest;
        } else {
            $s = ['type' => $this->filing->guessType($a->filename.' '.$a->message?->subject)];
            if ($related instanceof Client || $related instanceof Employee) {
                $s['person_type'] = $related instanceof Client ? 'client' : 'caregiver';
                $s['person_id'] = $related->id;
            }
            $s['period'] = $a->message?->sent_at?->format('Y-m-d');
        }
        if (! empty($s['person_id']) && ($p = $this->filing->resolvePerson($s['person_type'] ?? 'client', $s['person_id']))) {
            $s['person_name'] = $this->nameOf($p);
        }
        $s['category'] = $s['category'] ?? (ChartFilingService::TYPES[$s['type'] ?? ''][0] ?? 'Communications');

        return $s;
    }

    public function change(Request $request, MailThread $thread): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);
        $this->own($thread);
        $v = $request->validate(['folder' => 'nullable|in:inbox,archive,spam,trash', 'star' => 'nullable|boolean', 'unread' => 'nullable|boolean', 'add' => 'nullable|array', 'add.*' => 'integer', 'remove' => 'nullable|array', 'remove.*' => 'integer']);
        $this->mail->change($thread, array_filter($v, fn ($x) => $x !== null));

        return response()->json(['ok' => true, 'message' => $this->changeMsg($v)]);
    }

    protected function changeMsg(array $v): string
    {
        $sync = config('inbox.gmail_write') ? ' · synced to Gmail' : '';

        return match (true) {
            ($v['folder'] ?? null) === 'archive' => 'Archived'.$sync,
            ($v['folder'] ?? null) === 'trash' => 'Moved to Trash'.$sync,
            ($v['folder'] ?? null) === 'spam' => 'Marked as spam'.$sync,
            ($v['folder'] ?? null) === 'inbox' => 'Moved to Inbox'.$sync,
            isset($v['unread']) => ($v['unread'] ? 'Marked unread' : 'Marked read').$sync,
            isset($v['star']) => ($v['star'] ? 'Starred' : 'Star removed').$sync,
            default => 'Labels updated'.$sync,
        };
    }

    public function bulk(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);
        $v = $request->validate(['ids' => 'required|array|max:300', 'ids.*' => 'integer', 'action' => 'required|in:archive,trash,read,unread,spam,inbox,label', 'label' => 'nullable|array', 'label.*' => 'integer']);
        $n = 0;
        foreach (MailThread::query()->whereIn('id', $v['ids'])->get() as $t) {
            $this->own($t);
            $change = match ($v['action']) {
                'archive', 'trash', 'spam', 'inbox' => ['folder' => $v['action']],
                'read' => ['unread' => false],
                'unread' => ['unread' => true],
                'label' => ['add' => $v['label'] ?? []],
            };
            $this->mail->change($t, $change);
            $n++;
        }

        return response()->json(['ok' => true, 'message' => $n.' conversation'.($n === 1 ? '' : 's').' updated'.(config('inbox.gmail_write') ? ' · synced to Gmail' : '')]);
    }

    public function meta(Request $request, MailThread $thread): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);
        $this->own($thread);
        $v = $request->validate(['owner' => 'nullable|integer', 'follow' => 'nullable|in:2d,3d,7d,off', 'link_type' => 'nullable|in:client,caregiver,contact,none', 'link_id' => 'nullable|integer', 'viewing' => 'nullable|boolean']);
        $msg = 'Saved';
        if ($request->has('owner')) {
            $thread->owner_user_id = $v['owner'] ?: null;
            $msg = $thread->owner_user_id ? 'Owner: '.User::find($thread->owner_user_id)?->name : 'Owner cleared';
        }
        if ($request->has('follow')) {
            $thread->follow_up_rule = ($v['follow'] ?? 'off') === 'off' ? null : $v['follow'];
            $msg = $thread->follow_up_rule ? 'Follow-up set: it comes back to the top if there\'s no reply in '.rtrim($thread->follow_up_rule, 'd').' days' : 'Follow-up off';
        }
        if ($request->has('link_type')) {
            if (($v['link_type'] ?? 'none') === 'none') {
                $thread->related_type = null;
                $thread->related_id = null;
                $msg = 'Unlinked';
            } else {
                $p = $this->personFor($v['link_type'] === 'caregiver' ? Employee::class : ($v['link_type'] === 'client' ? Client::class : Contact::class), $v['link_id']);
                abort_unless($p, 422, 'Pick a person on file.');
                $thread->related_type = $p::class;
                $thread->related_id = $p->id;
                $msg = 'Linked to '.$this->nameOf($p);
            }
        }
        if ($request->boolean('viewing')) {
            $thread->viewing_user_id = $request->user()->id;
            $thread->viewing_at = now();
        }
        $thread->save();

        return response()->json(['ok' => true, 'message' => $msg]);
    }

    // ------------------------------------------------------------------ send

    public function send(Request $request): JsonResponse
    {
        $this->authorize('send', Communication::class);
        $v = $request->validate([
            'to' => 'required|string|max:1000', 'cc' => 'nullable|string|max:1000', 'subject' => 'nullable|string|max:300', 'body' => 'required|string|max:20000',
            'thread_id' => 'nullable|integer', 'docs' => 'nullable|array|max:10', 'docs.*' => 'integer', 'files' => 'nullable|array|max:10', 'files.*' => 'file|max:15360',
            'label' => 'nullable|integer', 'draft_id' => 'nullable|integer', 'as_draft' => 'nullable|boolean',
        ]);
        $split = fn ($s) => collect(preg_split('/[,;\s]+/', (string) $s))->map(fn ($x) => trim($x, " <>\t"))->filter()->values()->all();
        $to = $split($v['to']);
        $cc = $split($v['cc'] ?? '');
        foreach (array_merge($to, $cc) as $e) {
            if (! filter_var($e, FILTER_VALIDATE_EMAIL)) {
                return response()->json(['ok' => false, 'message' => '"'.$e.'" isn\'t an email address. Pick someone on file or type a full address.'], 422);
            }
        }
        $thread = ! empty($v['thread_id']) ? MailThread::findOrFail($v['thread_id']) : null;
        if ($thread) {
            $this->own($thread);
        }
        $subject = trim((string) ($v['subject'] ?? ''));
        if ($thread && $subject === '') {
            $s = (string) $thread->subject;
            $subject = preg_match('/^re:/i', $s) ? $s : 'Re: '.$s;
        }
        $files = [];
        foreach ($v['docs'] ?? [] as $docId) {
            $d = Document::withoutGlobalScopes()->find($docId);
            if ($d && $d->path && Storage::disk($d->disk ?: 'local')->exists($d->path)) {
                $files[] = ['name' => $d->name, 'mime' => $d->mime_type ?: 'application/pdf', 'bytes' => Storage::disk($d->disk ?: 'local')->get($d->path)];
            }
        }
        foreach ($request->file('files', []) as $f) {
            $files[] = ['name' => $f->getClientOriginalName(), 'mime' => $f->getMimeType(), 'bytes' => file_get_contents($f->getRealPath())];
        }
        $res = $this->mail->send($request->user(), $to, $cc, $subject ?: '(no subject)', $v['body'], $thread, $files);
        if (! empty($v['label'])) {
            $this->mail->change($res['thread'], ['add' => [(int) $v['label']]]);
        }
        if (! empty($v['draft_id']) && ($d = AgentDraft::find($v['draft_id']))) {
            $d->forceFill(['status' => 'sent', 'decided_by' => $request->user()->id, 'decided_at' => now()])->save();
        }
        if ($res['error']) {
            return response()->json(['ok' => false, 'message' => 'Not sent: '.$res['error'].' It\'s saved in the thread so you can try again.', 'thread' => $res['thread']->id], 422);
        }

        return response()->json(['ok' => true, 'thread' => $res['thread']->id, 'test' => $res['test'],
            'message' => $res['test'] ? 'Saved as '.$request->user()->name.' — test mode, not sent' : 'Sent as '.$request->user()->name]);
    }

    public function draftDiscard(Request $request, AgentDraft $draft): JsonResponse
    {
        $this->authorize('send', Communication::class);
        $draft->forceFill(['status' => 'discarded', 'decided_by' => $request->user()->id, 'decided_at' => now()])->save();

        return response()->json(['ok' => true, 'message' => 'Draft discarded. The agent won\'t send it.']);
    }

    // ------------------------------------------------------------------ attachments + filing

    public function download(MailAttachment $attachment)
    {
        $this->authorize('viewAny', Communication::class);
        $this->own($attachment->message->thread);
        $bytes = $this->mail->attachmentBytes($attachment);
        abort_unless($bytes !== null, 404, 'This file isn\'t available yet. It downloads from Gmail once Gmail is connected.');

        return response($bytes, 200, ['Content-Type' => $attachment->mime_type ?: 'application/octet-stream', 'Content-Disposition' => 'inline; filename="'.str_replace('"', '', $attachment->filename).'"']);
    }

    public function fileAttachment(Request $request, MailAttachment $attachment): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);
        $this->own($attachment->message->thread);
        $v = $this->filingRules($request);
        $p = $this->filing->resolvePerson($v['person_type'], $v['person_id']);
        abort_unless($p, 422);
        $bytes = $this->mail->attachmentBytes($attachment);
        if ($bytes === null) {
            return response()->json(['ok' => false, 'message' => 'This file isn\'t available yet. It downloads from Gmail once Gmail is connected.'], 422);
        }
        $res = $this->filing->file($p, $bytes, $v['type'], $v['period'] ?? null, $v['category'], $attachment->filename, $attachment->mime_type, $request->user(), (bool) ($v['tick'] ?? true));
        $attachment->forceFill(['filed_document_id' => $res['document']->id, 'filed_name' => $res['name'], 'filed_at' => now(), 'filed_by' => $request->user()->id])->save();
        $t = $attachment->message->thread;
        if (! $t->related_type) {
            $t->forceFill(['related_type' => $p::class, 'related_id' => $p->id])->save();
        }

        return response()->json(['ok' => true, 'name' => $res['name'], 'message' => $res['duplicate'] ? 'Already on '.$this->nameOf($p).'\'s chart as “'.$res['name'].'” — not saved twice' : 'Saved to '.$this->nameOf($p).' → '.$v['category'].' as “'.$res['name'].'”'.($res['checklist'] ? ' · checklist updated' : '')]);
    }

    protected function filingRules(Request $request): array
    {
        return $request->validate(['person_type' => 'required|in:client,caregiver', 'person_id' => 'required|integer', 'type' => 'required|string|max:120', 'period' => 'nullable|string|max:120', 'category' => 'required|string|max:60', 'tick' => 'nullable|boolean']);
    }

    /** People on file for "To" (email), filing and linking. */
    public function people(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);
        $q = trim((string) $request->query('q', ''));
        $mode = (string) $request->query('mode', 'email');
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $like = '%'.$q.'%';
        $org = $this->orgId();
        $out = [];
        $nameQ = fn ($b) => $b->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhereRaw("CONCAT(first_name,' ',last_name) like ?", [$like])->orWhere('email', 'like', $like));
        foreach (Client::withoutGlobalScopes()->when($org, fn ($b) => $b->where('organization_id', $org))->where($nameQ)->limit(8)->get() as $c) {
            $out[] = ['type' => 'client', 'id' => $c->id, 'name' => trim($c->first_name.' '.$c->last_name), 'kind' => 'Client', 'email' => $c->email];
        }
        foreach (Employee::withoutGlobalScopes()->when($org, fn ($b) => $b->where('organization_id', $org))->where($nameQ)->limit(8)->get() as $e) {
            $out[] = ['type' => 'caregiver', 'id' => $e->id, 'name' => trim($e->first_name.' '.$e->last_name), 'kind' => 'Caregiver', 'email' => $e->email];
        }
        if ($mode !== 'file') {
            foreach (Contact::withoutGlobalScopes()->when($org, fn ($b) => $b->where('organization_id', $org))->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('clinic_name', 'like', $like)->orWhere('email', 'like', $like))->limit(8)->get() as $c) {
                $out[] = ['type' => 'contact', 'id' => $c->id, 'name' => (string) $c->name, 'kind' => Str::headline((string) ($c->type ?: 'Contact')).($c->clinic_name ? ' · '.$c->clinic_name : ''), 'email' => $c->email, 'fax' => $c->fax];
            }
        }
        if ($mode === 'email') {
            $out = array_values(array_filter($out, fn ($x) => ! empty($x['email'])));
        }
        if ($mode === 'fax') {
            $out = array_values(array_filter($out, fn ($x) => $x['type'] === 'client' || ! empty($x['fax'])));
        }

        return response()->json($out);
    }

    /** Documents on a chart (to attach to an email or fax). */
    public function personDocs(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);
        $p = $this->filing->resolvePerson($request->query('type'), $request->query('id'));
        abort_unless($p, 404);

        return response()->json(Document::withoutGlobalScopes()->where('documentable_type', $p::class)->where('documentable_id', $p->id)->whereNull('archived_at')->orderByDesc('id')->limit(80)->get()
            ->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'category' => $d->category, 'date' => $d->created_at?->format('M j, Y')])->values());
    }

    public function createLabel(Request $request): JsonResponse
    {
        $this->authorize('send', Communication::class);
        $v = $request->validate(['name' => 'required|string|max:120', 'color' => 'nullable|string|max:16']);
        $l = $this->mail->createLabel($this->orgId(), $v['name'], $v['color'] ?? null);

        return response()->json(['ok' => true, 'id' => $l->id, 'message' => 'Label “'.$l->name.'” created'.($l->type === 'local' ? ' (in Valora; it goes to Gmail once two-way sync is on)' : '')]);
    }

    public function sync(): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);
        $r = $this->mail->sync($this->orgId());
        Cache::put('inbox.sync.lock', 1, 60);

        return response()->json(['ok' => ! $r['error'], 'message' => $r['error'] ? 'Gmail isn\'t connected — showing what Valora already has. '.$r['imported'].' logged email(s) added.' : 'Synced with Gmail · '.$r['messages'].' message(s) checked']);
    }

    public function signature(Request $request): JsonResponse
    {
        $v = $request->validate(['signature' => 'required|string|max:2000']);
        $request->user()->forceFill(['signature' => $v['signature']])->save();

        return response()->json(['ok' => true, 'message' => 'Signature saved for '.$request->user()->name]);
    }

    // ------------------------------------------------------------------ fax

    public function faxData(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);

        return response()->json(['rows' => $this->fax->rows($this->orgId()), 'counts' => $this->counts()]);
    }

    public function faxOpen(Request $request, Communication $communication): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);
        $this->ownComm($communication);
        abort_unless($communication->channel === Communication::CHANNEL_FAX, 404);
        if (! $communication->read_at && $communication->direction === Communication::DIRECTION_INBOUND) {
            $communication->forceFill(['read_at' => now()])->saveQuietly();
        }

        return response()->json(['ok' => true]);
    }

    public function faxDownload(Communication $communication)
    {
        $this->authorize('viewAny', Communication::class);
        $this->ownComm($communication);
        $f = $this->fax->bytes($communication);
        abort_unless($f, 404, 'The fax PDF isn\'t available yet. It downloads from RingCentral once RingCentral is connected.');

        return response($f['bytes'], 200, ['Content-Type' => $f['mime'] ?: 'application/pdf', 'Content-Disposition' => 'inline; filename="'.str_replace('"', '', $f['name']).'"']);
    }

    public function faxFile(Request $request, Communication $communication): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);
        $this->ownComm($communication);
        $v = $this->filingRules($request);
        $p = $this->filing->resolvePerson($v['person_type'], $v['person_id']);
        abort_unless($p, 422);
        $res = $this->fax->file($communication, $p, $v['type'], $v['period'] ?? null, $v['category'], $request->user());

        return response()->json(['ok' => true, 'message' => $res['duplicate'] ? 'Already on '.$this->nameOf($p).'\'s chart — not saved twice' : 'Filed to '.$this->nameOf($p).' → '.$v['category'].' as “'.$res['name'].'”'.($res['checklist'] ? ' · checklist updated' : '')]);
    }

    public function faxArchive(Request $request, Communication $communication): JsonResponse
    {
        $this->authorize('viewAny', Communication::class);
        $this->ownComm($communication);
        $this->fax->archive($communication, $request->user());

        return response()->json(['ok' => true, 'message' => 'Archived · not filed to any chart']);
    }

    public function faxSend(Request $request): JsonResponse
    {
        $this->authorize('send', Communication::class);
        $v = $request->validate(['contact_id' => 'nullable|integer', 'recipient_fax' => 'nullable|string|max:40', 'client_id' => 'nullable|integer', 'document_id' => 'nullable|integer', 'cover_note' => 'nullable|string|max:1000', 'file' => 'nullable|file|mimes:pdf,tif,tiff,png,jpg,jpeg|max:15360']);
        $c = $this->fax->send($request->user(), $v, $request->file('file'));
        $test = (bool) data_get($c->metadata, 'test_mode');

        return response()->json(['ok' => $c->status !== Communication::STATUS_FAILED, 'id' => $c->id, 'message' => $test ? 'Fax saved — test mode, not sent' : ($c->status === Communication::STATUS_FAILED ? 'Fax failed: '.$c->failure_reason : 'Fax sent from '.config('inbox.fax_number'))]);
    }

    public function faxRetry(Request $request, Communication $communication): JsonResponse
    {
        $this->authorize('send', Communication::class);
        $this->ownComm($communication);
        $c = $this->fax->retry($communication);

        return response()->json(['ok' => $c->status !== Communication::STATUS_FAILED, 'message' => data_get($c->metadata, 'test_mode') ? 'Test mode — marked as sent, nothing transmitted' : ($c->status === Communication::STATUS_FAILED ? 'Still failing: '.$c->failure_reason : 'Fax sent')]);
    }
}
