<?php

namespace App\Services\Inbox;

use App\Models\Client;
use App\Models\Communication;
use App\Models\Contact;
use App\Models\Employee;
use App\Models\InboxSetting;
use App\Models\MailAttachment;
use App\Models\MailLabel;
use App\Models\MailMessage;
use App\Models\MailThread;
use App\Models\User;
use App\Services\Integrations\GoogleWorkspaceClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Shared info@ mailbox (Ali, Sep 28 2026). Gmail is the source of truth; Velora
 * keeps a mirror so the Inbox, agents and charts can work with it.
 *
 * Safe on staging: nothing is transmitted unless inbox.live_send is on, and
 * nothing is changed in Gmail unless inbox.gmail_write is on.
 */
class MailboxService
{
    public function __construct(protected GoogleWorkspaceClient $gmail) {}

    public function mailbox(): string
    {
        return strtolower((string) config('inbox.mailbox', config('google_workspace.delegated_user')));
    }

    public function status(): array
    {
        $connected = $this->gmail->isConnected();

        return [
            'connected' => $connected,
            'configured' => $this->gmail->isConfigured(),
            'error' => $connected ? null : ($this->gmail->lastError() ?: 'Google sign-in has expired or was never completed.'),
            'live_send' => (bool) config('inbox.live_send'),
            'email_live' => (bool) config('inbox.email_live'),
            'gmail_write' => (bool) config('inbox.gmail_write'),
            'last_sync' => InboxSetting::get(null, 'gmail_last_sync'),
            'mailbox' => $this->mailbox(),
        ];
    }

    // ------------------------------------------------------------------ sync

    /** @return array{labels: int, messages: int, imported: int, error: ?string} */
    public function sync(?int $orgId): array
    {
        $out = ['labels' => 0, 'messages' => 0, 'imported' => 0, 'error' => null];
        $out['imported'] = $this->importFromLog($orgId);
        if (! $this->gmail->isConnected()) {
            $out['error'] = 'Gmail not connected';

            return $out;
        }
        try {
            $out['labels'] = $this->syncLabels($orgId);
            $out['messages'] = $this->syncMessages($orgId);
            InboxSetting::put(null, 'gmail_last_sync', now()->toIso8601String());
        } catch (\Throwable $e) {
            Log::warning('Inbox Gmail sync failed: '.$e->getMessage());
            $out['error'] = $e->getMessage();
        }

        return $out;
    }

    public function syncLabels(?int $orgId): int
    {
        $r = $this->gmail->gmail('get', 'labels');
        if (! $r['ok']) {
            throw new \RuntimeException('labels: '.$r['error']);
        }
        $n = 0;
        foreach ($r['json']['labels'] ?? [] as $l) {
            $type = ($l['type'] ?? '') === 'system' ? 'system' : 'user';
            if ($type === 'system') {
                continue;
            }
            $color = $l['color']['backgroundColor'] ?? null;
            MailLabel::query()->updateOrCreate(['organization_id' => $orgId, 'gmail_id' => $l['id']], ['name' => $l['name'], 'color' => $color, 'type' => $type]);
            $n++;
        }

        return $n;
    }

    public function syncMessages(?int $orgId): int
    {
        $max = (int) config('inbox.sync_max_messages', 200);
        $ids = [];
        $historyId = InboxSetting::get(null, 'gmail_history_id');
        if ($historyId) {
            $page = null;
            do {
                $r = $this->gmail->gmail('get', 'history', array_filter(['startHistoryId' => $historyId, 'pageToken' => $page, 'maxResults' => 500]));
                if (! $r['ok']) {
                    $historyId = null; // too old → full list below

                    break;
                }
                foreach ($r['json']['history'] ?? [] as $h) {
                    foreach (['messages', 'messagesAdded', 'labelsAdded', 'labelsRemoved'] as $k) {
                        foreach ($h[$k] ?? [] as $m) {
                            $id = $m['message']['id'] ?? $m['id'] ?? null;
                            if ($id) {
                                $ids[$id] = true;
                            }
                        }
                    }
                }
                $page = $r['json']['nextPageToken'] ?? null;
            } while ($page && count($ids) < $max);
        }
        if (! $historyId) {
            $page = null;
            $days = (int) config('inbox.initial_sync_days', 30);
            do {
                $r = $this->gmail->gmail('get', 'messages', array_filter(['q' => "newer_than:{$days}d", 'maxResults' => 100, 'pageToken' => $page, 'includeSpamTrash' => 'true']));
                if (! $r['ok']) {
                    throw new \RuntimeException('messages: '.$r['error']);
                }
                foreach ($r['json']['messages'] ?? [] as $m) {
                    $ids[$m['id']] = true;
                }
                $page = $r['json']['nextPageToken'] ?? null;
            } while ($page && count($ids) < $max);
        }
        $n = 0;
        $touched = [];
        foreach (array_slice(array_keys($ids), 0, $max) as $id) {
            $r = $this->gmail->gmail('get', 'messages/'.$id, ['format' => 'full']);
            if ($r['status'] === 404) {
                MailMessage::query()->where('gmail_message_id', $id)->delete();

                continue;
            }
            if (! $r['ok']) {
                continue;
            }
            $msg = $this->upsertGmailMessage($orgId, $r['json']);
            $touched[$msg->thread_id] = true;
            $n++;
        }
        foreach (array_keys($touched) as $tid) {
            $this->refreshThread(MailThread::find($tid));
        }
        $p = $this->gmail->gmail('get', 'profile');
        if ($p['ok'] && ! empty($p['json']['historyId'])) {
            InboxSetting::put(null, 'gmail_history_id', (string) $p['json']['historyId']);
        }

        return $n;
    }

    public function upsertGmailMessage(?int $orgId, array $g): MailMessage
    {
        $headers = collect($g['payload']['headers'] ?? [])->mapWithKeys(fn ($h) => [strtolower($h['name']) => $h['value']]);
        [$fromName, $fromEmail] = $this->parseAddress((string) $headers->get('from', ''));
        $direction = strtolower($fromEmail) === $this->mailbox() ? 'out' : 'in';
        $labels = $g['labelIds'] ?? [];
        $thread = MailThread::query()->firstOrCreate(['gmail_thread_id' => $g['threadId']], ['organization_id' => $orgId, 'source' => 'gmail', 'folder' => 'inbox']);
        $parts = ['text' => '', 'html' => '', 'atts' => []];
        $this->walkParts($g['payload'] ?? [], $parts);
        $sentAt = isset($g['internalDate']) ? Carbon::createFromTimestampMs((int) $g['internalDate']) : now();

        $msg = MailMessage::query()->updateOrCreate(['gmail_message_id' => $g['id']], [
            'thread_id' => $thread->id,
            'rfc_message_id' => $headers->get('message-id'),
            'direction' => $direction,
            'from_name' => $fromName,
            'from_email' => $fromEmail,
            'to_emails' => $headers->get('to'),
            'cc_emails' => $headers->get('cc'),
            'subject' => $headers->get('subject'),
            'body_text' => $parts['text'] !== '' ? $parts['text'] : trim(strip_tags(preg_replace('/<(br|\/p|\/div)[^>]*>/i', "\n", $parts['html']))),
            'body_html' => $parts['html'] !== '' ? $parts['html'] : null,
            'sent_at' => $sentAt,
            'status' => in_array('DRAFT', $labels, true) ? 'draft' : ($direction === 'out' ? 'sent' : 'received'),
        ]);
        foreach ($parts['atts'] as $a) {
            MailAttachment::query()->firstOrCreate(['message_id' => $msg->id, 'filename' => $a['filename']], ['gmail_attachment_id' => $a['id'], 'mime_type' => $a['mime'], 'size' => $a['size']]);
        }
        // Per-message Gmail labels are kept on the thread row (union).
        $store = (array) (InboxSetting::get(null, 'gmail_msg_labels_'.$thread->id) ?? []);
        $store[$g['id']] = $labels;
        InboxSetting::put(null, 'gmail_msg_labels_'.$thread->id, $store);

        return $msg;
    }

    protected function walkParts(array $p, array &$out): void
    {
        $mime = $p['mimeType'] ?? '';
        $fn = $p['filename'] ?? '';
        if ($fn !== '' && ! empty($p['body']['attachmentId'])) {
            $out['atts'][] = ['filename' => $fn, 'id' => $p['body']['attachmentId'], 'mime' => $mime, 'size' => (int) ($p['body']['size'] ?? 0)];
        } elseif ($mime === 'text/plain' && isset($p['body']['data']) && $out['text'] === '') {
            $out['text'] = $this->b64($p['body']['data']);
        } elseif ($mime === 'text/html' && isset($p['body']['data']) && $out['html'] === '') {
            $out['html'] = $this->b64($p['body']['data']);
        }
        foreach ($p['parts'] ?? [] as $child) {
            $this->walkParts($child, $out);
        }
    }

    protected function b64(string $d): string
    {
        return (string) base64_decode(strtr($d, '-_', '+/'));
    }

    public function parseAddress(string $h): array
    {
        if (preg_match('/^\s*"?([^"<]*)"?\s*<([^>]+)>/', $h, $m)) {
            return [trim($m[1]) ?: null, strtolower(trim($m[2]))];
        }

        return [null, strtolower(trim($h))];
    }

    /** Recompute folder / unread / star / labels / party / snippet / links for one thread. */
    public function refreshThread(?MailThread $t): void
    {
        if (! $t) {
            return;
        }
        $msgs = $t->messages()->get();
        if ($msgs->isEmpty()) {
            $t->delete();

            return;
        }
        $last = $msgs->last();
        $update = ['last_message_at' => $last->sent_at, 'subject' => $msgs->first()->subject ?: $last->subject, 'snippet' => Str::limit(trim(preg_replace('/\s+/', ' ', (string) $last->body_text)), 180)];
        $inbound = $msgs->where('direction', 'in')->last();
        if ($inbound) {
            $update['party_name'] = $inbound->from_name ?: $inbound->from_email;
            $update['party_email'] = $inbound->from_email;
        } else {
            [$n, $e] = $this->parseAddress((string) explode(',', (string) $last->to_emails)[0]);
            $update['party_name'] = $n ?: $e;
            $update['party_email'] = $e;
        }
        if ($t->source === 'gmail') {
            $all = collect((array) (InboxSetting::get(null, 'gmail_msg_labels_'.$t->id) ?? []))->flatten()->unique()->values()->all();
            $update['is_unread'] = in_array('UNREAD', $all, true);
            $update['is_starred'] = in_array('STARRED', $all, true);
            $update['folder'] = match (true) {
                in_array('TRASH', $all, true) => 'trash',
                in_array('SPAM', $all, true) => 'spam',
                in_array('INBOX', $all, true) => 'inbox',
                $msgs->every(fn ($m) => $m->status === 'draft') => 'drafts',
                in_array('SENT', $all, true) && ! $inbound => 'sent',
                default => 'archive',
            };
            $labelIds = MailLabel::query()->whereIn('gmail_id', $all)->pluck('id')->all();
            $local = collect($t->label_ids ?? [])->filter(fn ($id) => MailLabel::query()->whereKey($id)->where('type', 'local')->exists())->all();
            $update['label_ids'] = array_values(array_unique(array_merge($labelIds, $local)));
        }
        // Link to a client / caregiver / directory contact by email address.
        if (! $t->related_type && ($email = $update['party_email'] ?? null)) {
            if ($p = $this->personByEmail($email)) {
                $update['related_type'] = $p::class;
                $update['related_id'] = $p->id;
            }
        }
        // RingCentral's email copy of a fax → hide from Email, point at the fax.
        $isFax = str_contains(strtolower((string) $last->from_email), 'ringcentral') && preg_match('/fax/i', (string) $update['subject']);
        if ($isFax) {
            $update['is_fax_copy'] = true;
            if (! $t->fax_communication_id) {
                $update['fax_communication_id'] = $this->matchFax((string) $update['subject'], $last->sent_at);
            }
        }
        $t->fill($update)->save();
    }

    public function personByEmail(string $email): Client|Employee|Contact|null
    {
        $email = strtolower(trim($email));
        if ($email === '' || $email === $this->mailbox()) {
            return null;
        }

        return Client::withoutGlobalScopes()->whereRaw('LOWER(email) = ?', [$email])->first()
            ?? Employee::withoutGlobalScopes()->whereRaw('LOWER(email) = ?', [$email])->first()
            ?? Contact::withoutGlobalScopes()->whereRaw('LOWER(email) = ?', [$email])->first();
    }

    protected function matchFax(string $subject, $at): ?int
    {
        $digits = preg_replace('/\D/', '', $subject);
        $last10 = strlen($digits) >= 10 ? substr($digits, -10) : null;
        $q = Communication::query()->where('channel', Communication::CHANNEL_FAX)->where('direction', Communication::DIRECTION_INBOUND);
        if ($at) {
            $q->whereBetween('sent_at', [Carbon::parse($at)->subMinutes(45), Carbon::parse($at)->addMinutes(45)]);
        }
        foreach ($q->limit(20)->get() as $c) {
            $from = preg_replace('/\D/', '', (string) data_get($c->metadata, 'inbound_from'));
            if (! $last10 || str_ends_with($from, $last10)) {
                return $c->id;
            }
        }

        return null;
    }

    /**
     * Email already logged in Communications (sent by billing/auth flows, or
     * synced before this Inbox) → shown as threads. Skips anything already linked.
     */
    public function importFromLog(?int $orgId): int
    {
        $linked = MailMessage::query()->whereNotNull('communication_id')->pluck('communication_id')->all();
        $rows = Communication::query()->where('channel', Communication::CHANNEL_EMAIL)
            ->when($linked, fn ($q) => $q->whereNotIn('id', $linked))
            ->where(fn ($q) => $q->whereNull('metadata->inbox_source')->orWhere('metadata->inbox_source', '!=', 'velora'))
            ->orderBy('id')->limit(500)->get();
        $n = 0;
        foreach ($rows as $c) {
            $in = $c->direction === Communication::DIRECTION_INBOUND;
            $subject = (string) $c->subject;
            $key = strtolower(trim(preg_replace('/^((re|fwd?)\s*:\s*)+/i', '', $subject))).'|'.strtolower((string) ($c->recipient_email ?: $c->recipient_name));
            $thread = MailThread::query()->where('source', 'log')->where('gmail_thread_id', 'log:'.md5($key))->first()
                ?? MailThread::query()->create(['organization_id' => $c->organization_id ?? $orgId, 'source' => 'log', 'gmail_thread_id' => 'log:'.md5($key), 'folder' => $in ? 'inbox' : 'sent',
                    'related_type' => $c->related_type, 'related_id' => $c->related_id, 'is_starred' => (bool) $c->is_starred]);
            $by = $c->sender_id ? User::find($c->sender_id) : null;
            $msg = MailMessage::query()->create([
                'thread_id' => $thread->id,
                'direction' => $in ? 'in' : 'out',
                'from_name' => $in ? ($c->recipient_name ?: null) : ($by ? $by->name.' · '.config('inbox.agency_name') : config('inbox.agency_name')),
                'from_email' => $in ? $c->recipient_email : $this->mailbox(),
                'to_emails' => $in ? $this->mailbox() : $c->recipient_email,
                'subject' => $subject,
                'body_text' => (string) $c->body,
                'sent_at' => $c->sent_at ?? $c->created_at,
                'sender_user_id' => $c->sender_id,
                'status' => $in ? 'received' : ($c->status === Communication::STATUS_FAILED ? 'failed' : 'sent'),
                'failure_reason' => $c->failure_reason,
                'communication_id' => $c->id,
            ]);
            foreach ($c->attachments()->get() as $a) {
                MailAttachment::query()->create(['message_id' => $msg->id, 'filename' => $a->original_name, 'mime_type' => $a->mime_type, 'size' => $a->file_size, 'disk' => $a->disk, 'stored_path' => $a->stored_path]);
            }
            if ($in && $c->read_at === null) {
                $thread->is_unread = true;
                $thread->folder = 'inbox';
                $thread->save();
            }
            $this->refreshThread($thread->fresh());
            $n++;
        }

        return $n;
    }

    // ------------------------------------------------------------------ changes (two-way)

    /** @param array{folder?: string, star?: bool, unread?: bool, add?: array, remove?: array} $change */
    public function change(MailThread $t, array $change): void
    {
        $add = [];
        $remove = [];
        if (isset($change['folder'])) {
            $f = $change['folder'];
            if ($f === 'inbox') {
                $add[] = 'INBOX';
                $remove = array_merge($remove, ['TRASH', 'SPAM']);
            }
            if ($f === 'archive') {
                $remove[] = 'INBOX';
            }
            if ($f === 'spam') {
                $add[] = 'SPAM';
                $remove[] = 'INBOX';
            }
            $t->folder = $f;
        }
        if (array_key_exists('star', $change)) {
            $t->is_starred = (bool) $change['star'];
            $change['star'] ? $add[] = 'STARRED' : $remove[] = 'STARRED';
        }
        if (array_key_exists('unread', $change)) {
            $t->is_unread = (bool) $change['unread'];
            $change['unread'] ? $add[] = 'UNREAD' : $remove[] = 'UNREAD';
        }
        $labels = collect($t->label_ids ?? []);
        foreach ($change['add'] ?? [] as $id) {
            $labels->push((int) $id);
            if ($g = MailLabel::find($id)?->gmail_id) {
                $add[] = $g;
            }
        }
        foreach ($change['remove'] ?? [] as $id) {
            $labels = $labels->reject(fn ($x) => (int) $x === (int) $id);
            if ($g = MailLabel::find($id)?->gmail_id) {
                $remove[] = $g;
            }
        }
        $t->label_ids = $labels->unique()->values()->all();
        $t->save();

        if (config('inbox.gmail_write') && $t->source === 'gmail' && $t->gmail_thread_id) {
            if (($change['folder'] ?? null) === 'trash') {
                $this->gmail->gmail('post', 'threads/'.$t->gmail_thread_id.'/trash');
            } elseif ($add || $remove) {
                $this->gmail->gmail('post', 'threads/'.$t->gmail_thread_id.'/modify', ['addLabelIds' => array_values(array_unique($add)), 'removeLabelIds' => array_values(array_unique($remove))]);
            }
        }
    }

    public function createLabel(?int $orgId, string $name, ?string $color): MailLabel
    {
        if (config('inbox.gmail_write') && $this->gmail->isConnected()) {
            $r = $this->gmail->gmail('post', 'labels', ['name' => $name, 'labelListVisibility' => 'labelShow', 'messageListVisibility' => 'show']);
            if ($r['ok']) {
                return MailLabel::query()->create(['organization_id' => $orgId, 'gmail_id' => $r['json']['id'], 'name' => $name, 'color' => $color, 'type' => 'user']);
            }
        }

        return MailLabel::query()->create(['organization_id' => $orgId, 'gmail_id' => 'local:'.Str::random(10), 'name' => $name, 'color' => $color, 'type' => 'local']);
    }

    // ------------------------------------------------------------------ sending

    public function signatureFor(?User $u): string
    {
        if (! $u) {
            return (string) config('inbox.office_signature');
        }
        $sig = trim((string) $u->signature);

        return $sig !== '' ? $sig : $u->name."\n".config('inbox.office_signature');
    }

    /**
     * Send (or, in test mode, save) an email from the shared mailbox.
     *
     * @param  array<int, array{name: string, mime: string, bytes: string}>  $files
     * @return array{thread: MailThread, message: MailMessage, test: bool, error: ?string}
     */
    public function send(User $user, array $to, array $cc, string $subject, string $body, ?MailThread $thread = null, array $files = [], ?string $signatureOverride = null): array
    {
        $signature = $signatureOverride ?? $this->signatureFor($user);
        $full = rtrim($body)."\n\n".$signature."\n\n".config('inbox.confidentiality');
        $fromName = $user->name.' · '.config('inbox.agency_name');
        $lastRfc = $thread ? $thread->messages()->whereNotNull('rfc_message_id')->orderByDesc('sent_at')->value('rfc_message_id') : null;
        $rfcId = '<'.Str::uuid().'@velora.'.parse_url((string) config('app.url'), PHP_URL_HOST).'>';
        $raw = $this->mime($fromName, $to, $cc, $subject, $full, $files, $lastRfc, $rfcId);

        $live = (bool) config('inbox.email_live');
        $status = 'test';
        $error = null;
        $gmailId = null;
        $gmailThread = $thread && $thread->source === 'gmail' ? $thread->gmail_thread_id : null;
        if ($live) {
            $r = $this->gmail->gmail('post', 'messages/send', array_filter(['raw' => rtrim(strtr(base64_encode($raw), '+/', '-_'), '='), 'threadId' => $gmailThread]));
            if ($r['ok']) {
                $status = 'sent';
                $gmailId = $r['json']['id'] ?? null;
                $gmailThread = $r['json']['threadId'] ?? $gmailThread;
            } else {
                $status = 'failed';
                $error = $r['error'];
            }
        }

        return DB::transaction(function () use ($user, $to, $cc, $subject, $body, $thread, $files, $signature, $status, $error, $gmailId, $gmailThread, $rfcId) {
            if (! $thread) {
                $thread = MailThread::query()->create(['organization_id' => $user->organization_id, 'source' => $gmailThread ? 'gmail' : 'velora', 'gmail_thread_id' => $gmailThread ?: 'velora:'.Str::uuid(), 'folder' => 'sent', 'subject' => $subject]);
                if ($p = $this->personByEmail($to[0] ?? '')) {
                    $thread->related_type = $p::class;
                    $thread->related_id = $p->id;
                }
            } elseif ($gmailThread && $thread->source !== 'gmail') {
                $thread->gmail_thread_id = $gmailThread;
                $thread->source = 'gmail';
            }
            $comm = Communication::query()->create([
                'organization_id' => $thread->organization_id ?? $user->organization_id ?? Client::withoutGlobalScopes()->value('organization_id'),
                'related_type' => $thread->related_type, 'related_id' => $thread->related_id,
                'channel' => Communication::CHANNEL_EMAIL, 'direction' => Communication::DIRECTION_OUTBOUND,
                'subject' => $subject, 'body' => $body, 'status' => $status === 'failed' ? Communication::STATUS_FAILED : Communication::STATUS_SENT,
                'sender_id' => $user->id, 'recipient_name' => $thread->party_name ?: ($to[0] ?? null), 'recipient_email' => $to[0] ?? null,
                'provider_message_id' => $gmailId, 'failure_reason' => $error, 'sent_at' => now(),
                'metadata' => ['handled_by' => 'staff', 'handled_by_name' => $user->name, 'party_name' => $thread->party_name ?: ($to[0] ?? null), 'inbox_source' => 'velora', 'test_mode' => $status === 'test', 'delivery_status' => $status === 'test' ? 'not_sent_test_mode' : $status],
            ]);
            $msg = MailMessage::query()->create([
                'thread_id' => $thread->id, 'gmail_message_id' => $gmailId, 'rfc_message_id' => $rfcId, 'direction' => 'out',
                'from_name' => $user->name.' · '.config('inbox.agency_name'), 'from_email' => $this->mailbox(),
                'to_emails' => implode(', ', $to), 'cc_emails' => $cc ? implode(', ', $cc) : null, 'subject' => $subject,
                'body_text' => $body, 'sent_at' => now(), 'sender_user_id' => $user->id, 'signature_text' => $signature,
                'status' => $status, 'failure_reason' => $error, 'communication_id' => $comm->id,
            ]);
            foreach ($files as $f) {
                $path = 'inbox/out/'.$msg->id.'/'.Str::slug(pathinfo($f['name'], PATHINFO_FILENAME)).'.'.(pathinfo($f['name'], PATHINFO_EXTENSION) ?: 'pdf');
                Storage::disk('local')->put($path, $f['bytes']);
                MailAttachment::query()->create(['message_id' => $msg->id, 'filename' => $f['name'], 'mime_type' => $f['mime'], 'size' => strlen($f['bytes']), 'disk' => 'local', 'stored_path' => $path, 'sha256' => hash('sha256', $f['bytes'])]);
            }
            $thread->fill(['last_message_at' => now(), 'snippet' => Str::limit(trim(preg_replace('/\s+/', ' ', $body)), 180), 'needs_person' => false, 'is_unread' => false]);
            if ($thread->folder === 'drafts') {
                $thread->folder = 'sent';
            }
            if (! $thread->party_email) {
                $thread->party_email = $to[0] ?? null;
                $thread->party_name = $to[0] ?? null;
            }
            $thread->save();

            return ['thread' => $thread, 'message' => $msg, 'test' => $status === 'test', 'error' => $error];
        });
    }

    protected function mime(string $fromName, array $to, array $cc, string $subject, string $text, array $files, ?string $inReplyTo, string $rfcId): string
    {
        $enc = fn ($s) => '=?UTF-8?B?'.base64_encode($s).'?=';
        $boundary = 'velora_'.Str::random(24);
        $h = [
            'From: '.$enc($fromName).' <'.$this->mailbox().'>',
            'Reply-To: '.$this->mailbox(),
            'To: '.implode(', ', $to),
        ];
        if ($cc) {
            $h[] = 'Cc: '.implode(', ', $cc);
        }
        $h[] = 'Subject: '.$enc($subject);
        $h[] = 'Message-ID: '.$rfcId;
        if ($inReplyTo) {
            $h[] = 'In-Reply-To: '.$inReplyTo;
            $h[] = 'References: '.$inReplyTo;
        }
        $h[] = 'MIME-Version: 1.0';
        $h[] = 'Content-Type: multipart/mixed; boundary="'.$boundary.'"';
        $html = '<div style="font-family:Arial,sans-serif;font-size:14px;white-space:pre-wrap">'.e($text).'</div>';
        $alt = 'alt_'.Str::random(20);
        $body = "--{$boundary}\r\nContent-Type: multipart/alternative; boundary=\"{$alt}\"\r\n\r\n"
            ."--{$alt}\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($text))
            ."--{$alt}\r\nContent-Type: text/html; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($html))
            ."--{$alt}--\r\n";
        foreach ($files as $f) {
            $name = str_replace('"', '', $f['name']);
            $body .= "--{$boundary}\r\nContent-Type: ".($f['mime'] ?: 'application/octet-stream')."; name=\"{$name}\"\r\nContent-Disposition: attachment; filename=\"{$name}\"\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($f['bytes']));
        }
        $body .= "--{$boundary}--";

        return implode("\r\n", $h)."\r\n\r\n".$body;
    }

    // ------------------------------------------------------------------ attachments

    public function attachmentBytes(MailAttachment $a): ?string
    {
        if ($a->stored_path && Storage::disk($a->disk ?: 'local')->exists($a->stored_path)) {
            return Storage::disk($a->disk ?: 'local')->get($a->stored_path);
        }
        $msg = $a->message;
        if ($a->gmail_attachment_id && $msg?->gmail_message_id) {
            $r = $this->gmail->gmail('get', 'messages/'.$msg->gmail_message_id.'/attachments/'.$a->gmail_attachment_id);
            if ($r['ok'] && isset($r['json']['data'])) {
                $bytes = $this->b64($r['json']['data']);
                $path = 'inbox/in/'.$a->id.'/'.Str::slug(pathinfo($a->filename, PATHINFO_FILENAME)).'.'.(pathinfo($a->filename, PATHINFO_EXTENSION) ?: 'bin');
                Storage::disk('local')->put($path, $bytes);
                $a->forceFill(['disk' => 'local', 'stored_path' => $path, 'sha256' => hash('sha256', $bytes)])->save();

                return $bytes;
            }
        }

        return null;
    }

    // ------------------------------------------------------------------ follow-ups

    /** "Follow up if no reply in N days" → back to the top of the Inbox, unread. */
    public function dueFollowUps(): int
    {
        $n = 0;
        foreach (MailThread::query()->whereNotNull('follow_up_rule')->get() as $t) {
            $days = (int) rtrim((string) $t->follow_up_rule, 'd');
            $lastOut = $t->messages()->where('direction', 'out')->max('sent_at');
            $lastIn = $t->messages()->where('direction', 'in')->max('sent_at');
            if ($lastIn && $lastOut && $lastIn > $lastOut) {
                $t->forceFill(['follow_up_rule' => null])->save();

                continue;
            }
            if ($lastOut && Carbon::parse($lastOut)->addDays($days)->isPast()) {
                $t->forceFill(['folder' => 'inbox', 'is_unread' => true, 'follow_up_rule' => null, 'follow_up_at' => now(), 'needs_person' => true, 'agent_did' => 'Follow-up due: no reply in '.$days.' day'.($days > 1 ? 's' : '')])->save();
                $n++;
            }
        }

        return $n;
    }
}
