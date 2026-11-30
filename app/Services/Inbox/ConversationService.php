<?php

namespace App\Services\Inbox;

use App\Models\AgentDraft;
use App\Models\Client;
use App\Models\Communication;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Employee;
use App\Models\InboxSetting;
use App\Models\SecureMessage;
use App\Models\SecureMessageParticipant;
use App\Models\SecureMessageThread;
use App\Models\User;
use App\Services\Communication\CommunicationChannelManager;
use App\Services\Communication\SecureMessageService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Messages tab (Ali, Sep 28 2026): Caregiver app + Text messages (RingCentral).
 * One conversation per person per channel with a status:
 *   need = they wrote last · wait = we asked and are waiting · done = Addressed.
 * A new message from them always moves it back to "need".
 */
class ConversationService
{
    public function __construct(protected SecureMessageService $secure) {}

    protected function last10(?string $p): ?string
    {
        $d = preg_replace('/\D/', '', (string) $p);

        return strlen($d) >= 10 ? substr($d, -10) : null;
    }

    public function fmtPhone(?string $p): ?string
    {
        $d = $this->last10($p);

        return $d ? sprintf('(%s) %s-%s', substr($d, 0, 3), substr($d, 3, 3), substr($d, 6)) : $p;
    }

    public function isUrgent(string $text): bool
    {
        $t = ' '.mb_strtolower($text).' ';
        foreach ((array) config('inbox.urgent_words', []) as $w) {
            if (str_contains($t, mb_strtolower($w))) {
                return true;
            }
        }

        return false;
    }

    /** caregiver user_id => Employee */
    protected function caregiverUsers(): Collection
    {
        return Employee::withoutGlobalScopes()->whereNotNull('user_id')->get()->keyBy('user_id');
    }

    // ------------------------------------------------------------------ refresh from sources

    public function refresh(?int $orgId): void
    {
        $cgUsers = $this->caregiverUsers();
        $seen = [];

        // Caregiver app: secure threads that include a caregiver.
        $threads = SecureMessageThread::query()->with(['participants', 'messages'])->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('last_message_at', '>=', now()->subDays(180))->get();
        $byCg = [];
        foreach ($threads as $th) {
            $cgUserId = $th->participants->pluck('user_id')->first(fn ($id) => $cgUsers->has($id));
            if ($cgUserId) {
                $byCg[$cgUserId][] = $th;
            }
        }
        // One conversation per caregiver: all of their app chats together; replies go to the latest chat.
        foreach ($byCg as $cgUserId => $list) {
            $emp = $cgUsers[$cgUserId];
            $list = collect($list)->sortBy('last_message_at');
            $msgs = $list->flatMap(fn ($th) => $th->messages)->sortBy('id')->values();
            $latest = $list->last();
            $in = $msgs->where('sender_id', $cgUserId);
            $out = $msgs->where('sender_id', '!=', $cgUserId);
            $this->upsert($orgId ?? $latest->organization_id, 'app', 'emp:'.$emp->id, [
                'person_type' => Employee::class, 'person_id' => $emp->id, 'display_name' => trim($emp->first_name.' '.$emp->last_name), 'phone' => $this->fmtPhone($emp->phone), 'secure_thread_id' => $latest->id,
            ], $in->max('created_at'), $out->max('created_at'), $in->map(fn ($m) => [$m->created_at, (string) $m->body])->values(), $latest->organization_id,
                $this->lastOf($msgs->last(), $cgUserId));
        }

        // Texts (RingCentral) from the Communications log. Voicemail lives in the Calls tab.
        $rows = Communication::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('channel', Communication::CHANNEL_SMS)
            ->where('created_at', '>=', now()->subDays(180))->orderBy('id')->get();
        $groups = [];
        foreach ($rows as $c) {
            $in = $c->direction === Communication::DIRECTION_INBOUND;
            $phone = $in ? data_get($c->metadata, 'inbound_from') : $c->recipient_phone;
            $key = $this->last10($phone);
            if (! $key) {
                continue;
            }
            $groups[$key][] = $c;
        }
        foreach ($groups as $key => $list) {
            $list = collect($list);
            $rel = $list->first(fn ($c) => $c->related_type && $c->related_id);
            $person = $rel ? $this->person($rel->related_type, $rel->related_id) : $this->personByPhone($key);
            $name = $person ? $this->nameOf($person) : (data_get($list->last(), 'metadata.party_name') ?: $this->fmtPhone($key));
            $ins = $list->where('direction', Communication::DIRECTION_INBOUND);
            $outs = $list->where('direction', Communication::DIRECTION_OUTBOUND);
            $this->upsert($orgId ?? $list->first()->organization_id, 'sms', 'phone:'.$key, [
                'person_type' => $person ? $person::class : null, 'person_id' => $person?->id, 'display_name' => $name, 'phone' => $this->fmtPhone($key),
            ], $ins->max('sent_at') ?? $ins->max('created_at'), $outs->max('sent_at') ?? $outs->max('created_at'),
                $ins->map(fn ($c) => [$c->sent_at ?? $c->created_at, (string) $c->body.' '.($c->concern_flagged ? ' emergency ' : '')])->values(), $list->first()->organization_id,
                [Str::limit((string) $list->last()->body, 280), $list->last()->direction === Communication::DIRECTION_INBOUND ? 'them' : (data_get($list->last()->metadata, 'agent_key') ? 'agent' : 'you')]);
        }

        $this->refreshCalls($orgId);
    }

    // ------------------------------------------------------------------ calls (Sep 28 2026)

    /** Does this call need someone to follow up? (missed, voicemail, concern, AI asked for review) */
    public function callNeedsFollowUp(Communication $c): bool
    {
        $m = (array) ($c->metadata ?? []);
        if (! empty($m['handled_at'])) {
            return false;
        }
        if ($c->concern_flagged || ! empty($m['concern_flagged']) || ! empty($m['concern'])) {
            return true;
        }
        if (in_array($m['handled_by'] ?? null, ['concern', 'needs_review'], true) || $this->callConcern($c)) {
            return true;
        }
        $subj = mb_strtolower((string) $c->subject);

        return $c->direction === Communication::DIRECTION_INBOUND
            && (in_array($m['call_outcome'] ?? null, ['voicemail', 'no_answer', 'missed'], true) || str_contains($subj, 'voicemail') || str_contains($subj, 'missed') || str_contains($subj, 'no answer') || str_contains($subj, 'abandon'));
    }

    public function callConcern(Communication $c): bool
    {
        $m = (array) ($c->metadata ?? []);
        if (! empty($m['handled_at']) || ($m['handled_by'] ?? null) === 'staff') {
            return false;
        }
        if ($c->concern_flagged || ! empty($m['concern_flagged']) || ! empty($m['concern']) || ($m['handled_by'] ?? null) === 'concern') {
            return true;
        }
        // AI call summaries that ask for follow-up or mention a fall, injury, ER… (older records have no concern flag).
        $sum = (string) ($m['ai_summary'] ?? '');

        return $sum !== '' && (preg_match('/flagged for follow|follow-up needed|needs follow-up|red flag(?!s? *:? *none)/i', $sum) === 1 && ! preg_match('/no red flags/i', $sum) || $this->isUrgent($sum));
    }

    /** Conversation key for a call row: the person on the chart, else the phone number. */
    protected function callKey(Communication $c): ?string
    {
        if ($c->related_type === Client::class && $c->related_id) {
            return 'cl:'.$c->related_id;
        }
        if ($c->related_type === Employee::class && $c->related_id) {
            return 'emp:'.$c->related_id;
        }
        $in = $c->direction === Communication::DIRECTION_INBOUND;
        $d = $this->last10($in ? (data_get($c->metadata, 'inbound_from') ?: $c->recipient_phone) : $c->recipient_phone);

        return $d ? 'phone:'.$d : null;
    }

    public function callFrom(Communication $c): string
    {
        $m = (array) ($c->metadata ?? []);
        if (($m['provider'] ?? null) === 'Retell' || str_starts_with((string) ($m['source'] ?? ''), 'retell') || ($m['source'] ?? null) === 'wellness_scheduler' || str_starts_with((string) $c->body, 'AI Secretary')) {
            return 'agent';
        }

        return $c->direction === Communication::DIRECTION_INBOUND ? 'them' : 'you';
    }

    public function callTitle(Communication $c): string
    {
        $m = (array) ($c->metadata ?? []);
        $subj = mb_strtolower((string) $c->subject);
        $in = $c->direction === Communication::DIRECTION_INBOUND;
        $outcome = $m['call_outcome'] ?? null;
        $kind = match (true) {
            $in && $outcome === 'voicemail', str_contains($subj, 'voicemail') => 'Voicemail',
            $in && $outcome === 'no_answer' => 'Missed call',
            $in && (str_contains($subj, 'missed') || str_contains($subj, 'no answer')) => 'Missed call',
            ! empty($m['wellness_call']) || str_contains($subj, 'wellness') => 'Wellness call',
            default => $in ? 'Incoming call' : 'Outgoing call',
        };

        return $kind.(! $in && $outcome === 'no_answer' ? ' · no answer' : (! $in && $outcome === 'voicemail' ? ' · left a voicemail' : ''));
    }

    protected function callText(Communication $c): string
    {
        $m = (array) ($c->metadata ?? []);

        return trim((string) ($m['ai_summary'] ?? '')) ?: trim((string) $c->body) ?: $this->callTitle($c);
    }

    public function refreshCalls(?int $orgId): void
    {
        $rows = Communication::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereIn('channel', [Communication::CHANNEL_CALL, Communication::CHANNEL_NOTE])
            ->where('created_at', '>=', now()->subDays(365))->orderBy('id')->get();
        $groups = [];
        foreach ($rows as $c) {
            // Notes only belong to a calls conversation when they were written there.
            if ($c->channel === Communication::CHANNEL_NOTE && data_get($c->metadata, 'composed_via') !== 'calls_tab') {
                continue;
            }
            $key = $c->channel === Communication::CHANNEL_NOTE ? data_get($c->metadata, 'call_key') : $this->callKey($c);
            if ($key) {
                $groups[$key][] = $c;
            }
        }
        foreach ($groups as $key => $list) {
            $list = collect($list);
            $calls = $list->where('channel', Communication::CHANNEL_CALL);
            if ($calls->isEmpty()) {
                continue;
            }
            $rel = $calls->first(fn ($c) => $c->related_type && $c->related_id);
            $phoneRow = $calls->first(fn ($c) => $this->last10($c->direction === Communication::DIRECTION_INBOUND ? data_get($c->metadata, 'inbound_from') : $c->recipient_phone));
            $phone = $phoneRow ? ($phoneRow->direction === Communication::DIRECTION_INBOUND ? data_get($phoneRow->metadata, 'inbound_from') : $phoneRow->recipient_phone) : null;
            $person = $rel ? $this->person($rel->related_type, $rel->related_id) : $this->personByPhone($phone);
            $phone = $person && ! ($person instanceof Contact) && $this->last10($person->phone) ? $person->phone : ($person instanceof Contact ? $person->phone : $phone);
            $name = $person ? $this->nameOf($person) : (data_get($calls->last()->metadata, 'party_name') ?: $this->fmtPhone($phone) ?: 'Unknown caller');
            $at = fn ($c) => $c->sent_at ?? $c->created_at;
            $act = $calls->filter(fn ($c) => $this->callNeedsFollowUp($c));
            // "Called back" = a call we made ourselves (not the automatic wellness dialer), or a follow-up note.
            $back = $list->filter(fn ($c) => ($c->channel === Communication::CHANNEL_NOTE || ($c->direction === Communication::DIRECTION_OUTBOUND && data_get($c->metadata, 'source') !== 'wellness_scheduler')) && ! $this->callNeedsFollowUp($c));
            $last = $calls->sortBy(fn ($c) => $at($c)?->timestamp ?? 0)->last();
            $this->upsert($orgId ?? $last->organization_id, 'call', $key, [
                'person_type' => $person ? $person::class : null, 'person_id' => $person?->id, 'display_name' => $name, 'phone' => $this->fmtPhone($phone),
            ], $act->map($at)->max(), $back->map($at)->max(),
                $act->map(fn ($c) => [$at($c), $this->callText($c).($this->callConcern($c) ? ' emergency ' : '')])->values(), $last->organization_id,
                [Str::limit($this->callTitle($last).' — '.$this->callText($last), 280), $this->callFrom($last)]);
        }
    }

    /** Timeline for a calls conversation: calls, voicemail and follow-up notes. */
    protected function callMessages(Conversation $c): array
    {
        $key = $c->conv_key;
        $rows = Communication::query()->with('sender')->where('organization_id', $c->organization_id)
            ->whereIn('channel', [Communication::CHANNEL_CALL, Communication::CHANNEL_NOTE])
            ->where('created_at', '>=', now()->subDays(365))->orderByDesc('id')->limit(1500)->get()
            ->filter(fn ($r) => $r->channel === Communication::CHANNEL_NOTE ? data_get($r->metadata, 'call_key') === $key : $this->callKey($r) === $key)
            ->take(200)->sortBy(fn ($r) => sprintf('%012d-%09d', ($r->sent_at ?? $r->created_at)?->timestamp ?? 0, $r->id));

        return $rows->map(function (Communication $r) {
            $m = (array) ($r->metadata ?? []);
            $when = ($r->sent_at ?? $r->created_at)?->format('D M j, g:i A');
            if ($r->channel === Communication::CHANNEL_NOTE) {
                return ['id' => 'n'.$r->id, 'in' => false, 'ch' => 'note', 'x' => (string) $r->body, 't' => $when, 'by' => $r->sender?->name ?? ($m['handled_by_name'] ?? null), 'agent' => null];
            }
            $dur = (int) ($m['duration_seconds'] ?? 0);
            $rec = ! empty($m['recording_url']) ? (string) $m['recording_url'] : (! empty($m['recording_doc_id']) ? url('/documents/'.(int) $m['recording_doc_id'].'/download') : null);
            $tr = $m['transcript'] ?? null;
            if (is_array($tr)) {
                $tr = collect($tr)->map(fn ($l) => is_array($l) ? trim(($l['role'] ?? $l['speaker'] ?? '').': '.($l['content'] ?? $l['text'] ?? '')) : (string) $l)->implode("\n");
            }
            $summary = trim((string) ($m['ai_summary'] ?? ''));
            $body = trim((string) $r->body);

            return ['id' => 'c'.$r->id, 'cid' => $r->id, 'in' => $r->direction === Communication::DIRECTION_INBOUND, 'ch' => 'call', 'x' => $summary ?: $body, 't' => $when,
                'by' => $this->callFrom($r) === 'you' ? ($r->sender?->name ?? ($m['logged_by'] ?? $m['handled_by_name'] ?? null)) : null,
                'agent' => $this->callFrom($r) === 'agent' ? 'retell' : null, 'agent_name' => $this->callFrom($r) === 'agent' ? 'AI Secretary' : null,
                'call' => ['title' => $this->callTitle($r), 'dur' => $dur > 0 ? ($dur >= 60 ? intdiv($dur, 60).'m '.str_pad((string) ($dur % 60), 2, '0', STR_PAD_LEFT).'s' : $dur.'s') : null,
                    'summary' => $summary ? true : false, 'notes' => $summary && $body && $body !== $summary ? Str::limit($body, 600) : null,
                    'transcript' => $tr ? Str::limit((string) $tr, 8000) : null, 'rec' => $rec, 'concern' => $this->callConcern($r) ? (is_string($m['concern'] ?? null) ? $m['concern'] : 'Concern flagged') : null,
                    'follow' => $this->callNeedsFollowUp($r), 'wellness' => ! empty($m['wellness_call']), 'log' => url('/communications/'.$r->id)],
                'test' => false];
        })->values()->all();
    }

    /** Log a call from the Calls tab (a call you made or took by phone). */
    public function logCall(User $by, array $v): Conversation
    {
        $person = $this->person($v['person_type'] ?? null, $v['person_id'] ?? null);
        $phone = $person && ! empty($person->phone) ? $person->phone : ($v['phone'] ?? null);
        if (! $person && ! $this->last10($phone)) {
            throw ValidationException::withMessages(['to' => 'Pick someone on file or type a 10-digit phone number.']);
        }
        $in = ($v['direction'] ?? 'outbound') === 'inbound';
        $outcome = $v['outcome'] ?? 'reached';
        $name = $person ? $this->nameOf($person) : $this->fmtPhone($phone);
        $wellness = ! empty($v['wellness']) && $person instanceof Client;
        $rel = $person && ! ($person instanceof Contact) ? $person : null;
        $comm = Communication::query()->create([
            'organization_id' => $person?->organization_id ?? $by->organization_id ?? Client::withoutGlobalScopes()->value('organization_id'),
            'related_type' => $rel ? $rel::class : null, 'related_id' => $rel?->id,
            'channel' => Communication::CHANNEL_CALL, 'direction' => $in ? Communication::DIRECTION_INBOUND : Communication::DIRECTION_OUTBOUND,
            'subject' => $wellness ? 'Monthly wellness call' : ($in ? 'Incoming call' : 'Outgoing call'),
            'body' => trim((string) ($v['notes'] ?? '')) ?: ($outcome === 'reached' ? 'Spoke with '.$name.'.' : ($outcome === 'voicemail' ? ($in ? $name.' left a voicemail.' : 'Left a voicemail for '.$name.'.') : ($in ? 'Missed a call from '.$name.'.' : 'No answer from '.$name.'.'))),
            'status' => $outcome === 'reached' ? ($in ? Communication::STATUS_READ : Communication::STATUS_SENT) : Communication::STATUS_FAILED,
            'failure_reason' => $outcome === 'reached' ? null : ($outcome === 'voicemail' ? 'Left a voicemail' : 'No answer'),
            'sender_id' => $by->id, 'recipient_type' => $person ? $person::class : null, 'recipient_id' => $person?->id, 'recipient_name' => $name,
            'recipient_phone' => $in ? null : $phone, 'sent_at' => now(),
            'metadata' => array_filter(['handled_by' => 'staff', 'handled_by_name' => $by->name, 'logged_by' => $by->name, 'party_name' => $name,
                'party_type' => $person instanceof Client ? 'client' : ($person instanceof Employee ? 'caregiver' : ($person instanceof Contact ? 'case_coordinator' : 'all')),
                'wellness_call' => $wellness ?: null, 'period' => $wellness ? now()->format('Y-m') : null, 'source' => 'manual_log', 'composed_via' => 'calls_tab',
                'call_outcome' => $outcome, 'inbound_from' => $in ? $phone : null,
                // Shown as the line on the chart's Activity timeline.
                'summary' => Str::limit((trim((string) ($v['notes'] ?? '')) ?: ($outcome === 'reached' ? 'Spoke with '.$name.'.' : ($outcome === 'voicemail' ? ($in ? $name.' left a voicemail.' : 'Left a voicemail for '.$name.'.') : ($in ? 'Missed a call from '.$name.'.' : 'No answer from '.$name.'.')))), 240)], fn ($x) => $x !== null),
        ]);
        // A wellness call logged from the Calls tab verifies the month exactly like
        // one logged on the chart — recompute so payroll/billing see it.
        if ($wellness && $outcome === 'reached') {
            try {
                app(\App\Services\ComplianceVerificationService::class)->recompute($person, now()->format('Y-m'));
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $key = $this->callKey($comm);
        $this->refreshCalls(null);
        $conv = Conversation::query()->where('channel', 'call')->where('conv_key', $key)->firstOrFail();
        $then = $v['then'] ?? ($outcome === 'reached' ? 'done' : ($in ? 'need' : 'wait'));
        $this->setStatus($conv, $then, $by, $then === 'wait' ? 'Their call back' : null);

        return $conv;
    }

    /** Follow-up note on a calls conversation — also lands on their chart's Activity timeline. */
    public function addCallNote(Conversation $c, User $by, string $body, string $then): void
    {
        $person = $this->person($c->person_type, $c->person_id);
        $rel = $person && ! ($person instanceof Contact) ? $person : null;
        Communication::query()->create([
            'organization_id' => $c->organization_id ?? $by->organization_id,
            'related_type' => $rel ? $rel::class : null, 'related_id' => $rel?->id,
            'channel' => Communication::CHANNEL_NOTE, 'direction' => Communication::DIRECTION_INTERNAL,
            'subject' => 'Call follow-up', 'body' => $body, 'status' => Communication::STATUS_SENT, 'sender_id' => $by->id, 'sent_at' => now(),
            'metadata' => ['handled_by' => 'staff', 'handled_by_name' => $by->name, 'party_name' => $c->display_name, 'composed_via' => 'calls_tab', 'call_key' => $c->conv_key, 'summary' => Str::limit('Call follow-up: '.$body, 240)],
        ]);
        $c->last_text = Str::limit('Note — '.$body, 280);
        $c->last_from = 'you';
        $c->last_outbound_at = now();
        $c->last_message_at = now();
        $this->setStatus($c, $then, $by, $then === 'wait' ? 'Their call back' : null);
    }

    protected function lastOf($m, $cgUserId): array
    {
        if (! $m) {
            return ['', 'them'];
        }
        $meta = is_array($m->metadata) ? $m->metadata : (json_decode((string) $m->metadata, true) ?: []);

        return [Str::limit((string) $m->body, 280), (int) $m->sender_id === (int) $cgUserId ? 'them' : (! empty($meta['agent']) ? 'agent' : 'you')];
    }

    protected function upsert(?int $orgId, string $channel, string $key, array $attrs, $lastIn, $lastOut, Collection $inbound, ?int $fallbackOrg, array $lastLine = ['', 'them']): void
    {
        $orgId = $orgId ?? $fallbackOrg;
        $lastIn = $lastIn ? Carbon::parse($lastIn) : null;
        $lastOut = $lastOut ? Carbon::parse($lastOut) : null;
        $conv = Conversation::query()->firstOrNew(['organization_id' => $orgId, 'channel' => $channel, 'conv_key' => $key]);
        $conv->fill($attrs);
        $conv->last_inbound_at = $lastIn;
        $conv->last_outbound_at = $lastOut;
        $conv->last_message_at = max($lastIn?->timestamp ?? 0, $lastOut?->timestamp ?? 0) ? Carbon::createFromTimestamp(max($lastIn?->timestamp ?? 0, $lastOut?->timestamp ?? 0), config('app.timezone')) : null;
        if (! $conv->exists) {
            $theyWroteLast = $lastIn && (! $lastOut || $lastIn->gt($lastOut));
            // Texts/calls first seen long after they arrived (an imported history) are filed, not queued as work.
            if ($theyWroteLast && in_array($channel, ['sms', 'call'], true) && $lastIn->lt(now()->subDays((int) config('inbox.history_days', 7)))) {
                $theyWroteLast = false;
            }
            $conv->status = $theyWroteLast ? 'need' : 'done';
            $conv->status_changed_at = $theyWroteLast ? $lastIn->copy()->subSecond() : ($lastOut ?? $lastIn ?? now());
            $conv->addressed_by = $theyWroteLast ? null : 'History';
        } elseif ($lastIn && (! $conv->status_changed_at || $lastIn->gt($conv->status_changed_at)) && $conv->status !== 'need') {
            $conv->status = 'need';
            $conv->addressed_by = null;
        } elseif ($conv->status === 'need' && $lastOut && $lastIn && $lastOut->gt($lastIn) && (! $conv->status_changed_at || $lastOut->gt($conv->status_changed_at))) {
            // Answered somewhere else (the chart, an agent, the phone app) → Addressed.
            $conv->status = 'done';
            $conv->status_changed_at = $lastOut;
            $conv->addressed_by = $channel === 'call' ? 'Called back' : ($lastLine[1] === 'agent' ? 'Agent' : 'Replied');
        }
        $conv->last_text = $lastLine[0];
        $conv->last_from = $lastLine[1];
        $since = $conv->status_changed_at;
        $newIn = $inbound->filter(fn ($x) => ! $since || Carbon::parse($x[0])->gt($since));
        $conv->unread = $conv->status === 'need' ? $newIn->count() : 0;
        // Stays urgent once flagged (by keywords or an agent's escalation) until someone moves it out of Needs a reply.
        $conv->urgent = $conv->status === 'need' && ($conv->urgent || $newIn->contains(fn ($x) => $this->isUrgent((string) $x[1])));
        $conv->save();
    }

    public function person(?string $type, $id): Client|Employee|Contact|null
    {
        if (! $type || ! $id) {
            return null;
        }

        return match ($type) {
            Client::class, 'client' => Client::withoutGlobalScopes()->find($id),
            Employee::class, 'employee', 'caregiver' => Employee::withoutGlobalScopes()->find($id),
            Contact::class, 'contact' => Contact::withoutGlobalScopes()->find($id),
            default => null,
        };
    }

    public function nameOf($p): string
    {
        return $p instanceof Contact ? (string) $p->name : trim($p->first_name.' '.$p->last_name);
    }

    public function personByPhone(?string $phone): Client|Employee|Contact|null
    {
        $d = $this->last10($phone);
        if (! $d) {
            return null;
        }
        $match = fn ($rows) => $rows->first(fn ($r) => $this->last10($r->phone) === $d);

        return $match(Employee::withoutGlobalScopes()->whereNotNull('phone')->get(['id', 'first_name', 'last_name', 'phone', 'organization_id', 'user_id']))
            ?? $match(Client::withoutGlobalScopes()->whereNotNull('phone')->get(['id', 'first_name', 'last_name', 'phone', 'organization_id']))
            ?? $match(Contact::withoutGlobalScopes()->whereNotNull('phone')->get(['id', 'name', 'phone', 'organization_id', 'type']));
    }

    // ------------------------------------------------------------------ read

    public function kind(Conversation $c): string
    {
        return match ($c->person_type) {
            Employee::class => 'cg',
            Client::class => 'client',
            Contact::class => 'contact',
            default => 'unknown',
        };
    }

    public function listRows(?int $orgId): array
    {
        $drafts = AgentDraft::query()->where('target', 'conversation')->where('status', 'pending')->pluck('id', 'target_id');
        $late = (int) config('inbox.late_minutes', 240);

        return Conversation::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->orderByDesc('last_message_at')->limit(3000)->get()
            ->map(function (Conversation $c) use ($drafts, $late) {
                $ref = $c->status === 'need' ? $c->last_inbound_at : ($c->status === 'wait' ? $c->last_outbound_at : null);
                $mins = $ref ? (int) $ref->diffInMinutes(now()) : null;

                return [
                    'id' => $c->id, 'ch' => $c->channel, 'who' => $c->display_name ?: $c->phone, 'kind' => $this->kind($c), 'phone' => $c->phone,
                    'client' => $this->clientFor($c), 'status' => $c->status, 'urgent' => (bool) $c->urgent, 'unread' => (int) $c->unread,
                    'age' => $mins !== null ? $this->age($mins) : null, 'late' => $mins !== null && ($c->status === 'need' ? $mins > $late : $mins > (int) config('inbox.followup_hours', 48) * 60),
                    'time' => $c->last_message_at ? ($c->last_message_at->isToday() ? $c->last_message_at->format('g:i A') : ($c->last_message_at->isYesterday() ? 'Yesterday' : $c->last_message_at->format($c->last_message_at->isCurrentYear() ? 'M j' : 'M j, Y'))) : '',
                    'ts' => $c->last_message_at?->timestamp, 'date' => $c->last_message_at?->format('Y-m-d'),
                    'last' => ['x' => (string) $c->last_text, 'who' => $c->last_from ?: 'them'], 'draft' => isset($drafts[$c->id]), 'addressed_by' => $c->addressed_by, 'expect' => $c->expect_note,
                    'person_id' => $c->person_id,
                ];
            })->values()->all();
    }

    protected function age(int $mins): string
    {
        return match (true) {
            $mins < 1 => 'just now',
            $mins < 60 => $mins.' min',
            $mins < 1440 => intdiv($mins, 60).' hr'.(intdiv($mins, 60) > 1 ? 's' : ''),
            default => intdiv($mins, 1440).' day'.(intdiv($mins, 1440) > 1 ? 's' : ''),
        };
    }

    protected function clientFor(Conversation $c): ?string
    {
        if ($c->person_type === Client::class) {
            return null;
        }
        if ($c->person_type === Employee::class && \Illuminate\Support\Facades\Schema::hasTable('caregiver_assignments')) {
            $cid = \Illuminate\Support\Facades\DB::table('caregiver_assignments')->where('employee_id', $c->person_id)->where('status', 'Active')->value('client_id');
            if ($cid && ($cl = Client::withoutGlobalScopes()->find($cid))) {
                return trim($cl->first_name.' '.$cl->last_name);
            }
        }

        return null;
    }

    protected function lastLine(Conversation $c): array
    {
        $m = collect($this->messages($c, 1))->last();

        return $m ? ['x' => Str::limit((string) $m['x'], 140), 'who' => $m['in'] ? 'them' : ($m['agent'] ? 'agent' : 'you')] : ['x' => '', 'who' => 'them'];
    }

    /** Messages in time order. */
    public function messages(Conversation $c, ?int $limit = null): array
    {
        if ($c->channel === 'app') {
            $cgUserId = $c->person_type === Employee::class ? Employee::withoutGlobalScopes()->whereKey($c->person_id)->value('user_id') : null;
            $threadIds = $cgUserId ? SecureMessageParticipant::query()->where('user_id', $cgUserId)->pluck('thread_id')->all() : array_filter([$c->secure_thread_id]);
            if (! $threadIds) {
                return [];
            }
            $q = SecureMessage::query()->with('sender')->whereIn('thread_id', $threadIds)->orderByDesc('id');
            $rows = $limit ? $q->limit($limit)->get() : $q->limit(300)->get();

            return $rows->reverse()->map(function (SecureMessage $m) use ($cgUserId) {
                $meta = is_array($m->metadata) ? $m->metadata : (json_decode((string) $m->metadata, true) ?: []);
                $agent = $meta['agent'] ?? null;

                return ['id' => 'a'.$m->id, 'in' => (int) $m->sender_id === (int) $cgUserId, 'ch' => 'app', 'x' => (string) $m->body, 't' => $m->created_at?->format('D M j, g:i A'),
                    'by' => $agent ? null : $m->sender?->name, 'agent' => $agent, 'agent_name' => $agent ? AgentDraft::agentName($agent) : null, 'why' => $meta['reason'] ?? null, 'test' => false, 'file' => $meta['file'] ?? null];
            })->values()->all();
        }
        if ($c->channel === 'call') {
            return $this->callMessages($c);
        }
        $key = substr($c->conv_key, 6);
        $q = Communication::query()->with('sender')->where('channel', Communication::CHANNEL_SMS)
            ->where('organization_id', $c->organization_id)->where('created_at', '>=', now()->subDays(365))->orderByDesc('id')->limit(2000)->get()
            ->filter(fn ($r) => $this->last10($r->direction === Communication::DIRECTION_INBOUND ? data_get($r->metadata, 'inbound_from') : $r->recipient_phone) === $key);
        if ($limit) {
            $q = $q->take($limit);
        }

        return $q->reverse()->map(function (Communication $r) {
            $in = $r->direction === Communication::DIRECTION_INBOUND;
            $agent = data_get($r->metadata, 'agent_key');

            return ['id' => 'c'.$r->id, 'in' => $in, 'ch' => $r->channel === Communication::CHANNEL_CALL ? 'vm' : 'sms', 'x' => (string) $r->body, 't' => ($r->sent_at ?? $r->created_at)?->format('D M j, g:i A'),
                'by' => $in || $agent ? null : ($r->sender?->name ?? data_get($r->metadata, 'handled_by_name')), 'agent' => $agent, 'agent_name' => $agent ? AgentDraft::agentName($agent) : null,
                'why' => data_get($r->metadata, 'agent_reason'), 'test' => (bool) data_get($r->metadata, 'test_mode'), 'failed' => $r->status === Communication::STATUS_FAILED ? ($r->failure_reason ?: 'Not delivered') : null];
        })->values()->all();
    }

    // ------------------------------------------------------------------ write

    public function setStatus(Conversation $c, string $status, ?User $by, ?string $expect = null): void
    {
        $c->status = $status;
        $c->status_changed_at = now();
        $c->unread = 0;
        if ($status !== 'need') {
            $c->urgent = false;
        }
        $c->addressed_by = $status === 'done' ? ($by?->name ?? 'Staff') : null;
        $c->expect_note = $status === 'wait' ? ($expect ?: $c->expect_note ?: 'Their answer') : null;
        $c->save();
    }

    /** Send in the conversation (App or Text). $then: wait | done */
    public function send(Conversation $c, User $by, string $body, string $then = 'wait', ?string $agentKey = null, ?string $reason = null): array
    {
        $test = false;
        if ($c->channel === 'call') {
            throw ValidationException::withMessages(['body' => 'Calls are followed up by phone. Add a follow-up note, or text them from Text messages.']);
        }
        if ($c->channel === 'app') {
            $th = SecureMessageThread::query()->findOrFail($c->secure_thread_id);
            SecureMessageParticipant::query()->firstOrCreate(['thread_id' => $th->id, 'user_id' => $by->id], ['last_read_at' => now()]);
            $msg = $this->secure->reply($th, $by, $body);
            if ($agentKey) {
                $msg->forceFill(['metadata' => ['agent' => $agentKey, 'reason' => $reason]])->save();
            }
        } else {
            $test = $this->sendSms($c, $by, $body, $agentKey, $reason);
        }
        $c->last_outbound_at = now();
        $c->last_message_at = now();
        $c->last_text = Str::limit($body, 280);
        $c->last_from = $agentKey ? 'agent' : 'you';
        $this->setStatus($c, $then === 'done' ? 'done' : 'wait', $by);

        return ['test' => $test];
    }

    protected function sendSms(Conversation $c, User $by, string $body, ?string $agentKey, ?string $reason): bool
    {
        $phone = $c->phone;
        if (! $this->last10($phone)) {
            throw ValidationException::withMessages(['phone' => 'This conversation has no phone number to text.']);
        }
        $live = (bool) config('inbox.live_send');
        $person = $this->person($c->person_type, $c->person_id);
        $comm = Communication::query()->create([
            'organization_id' => $c->organization_id ?? $by->organization_id,
            'related_type' => $person && ! ($person instanceof Contact) ? $person::class : null, 'related_id' => $person && ! ($person instanceof Contact) ? $person->id : null,
            'channel' => Communication::CHANNEL_SMS, 'direction' => Communication::DIRECTION_OUTBOUND, 'body' => $body,
            'status' => $live ? Communication::STATUS_QUEUED : Communication::STATUS_SENT, 'sender_id' => $by->id,
            'recipient_type' => $person ? $person::class : null, 'recipient_id' => $person?->id, 'recipient_name' => $c->display_name, 'recipient_phone' => $phone, 'sent_at' => now(),
            'metadata' => array_filter(['handled_by' => $agentKey ? 'ai_va' : 'staff', 'handled_by_name' => $by->name, 'party_name' => $c->display_name, 'composed_via' => 'messages_tab',
                'agent_key' => $agentKey, 'agent_reason' => $reason, 'test_mode' => ! $live ?: null, 'delivery_status' => $live ? null : 'not_sent_test_mode'], fn ($v) => $v !== null),
        ]);
        if ($live) {
            $res = app(CommunicationChannelManager::class)->driver(Communication::CHANNEL_SMS)->send($comm);
            $comm->update(['status' => $res->success ? Communication::STATUS_SENT : Communication::STATUS_FAILED, 'provider_message_id' => $res->providerMessageId, 'failure_reason' => $res->failureReason]);
            if (! $res->success) {
                throw ValidationException::withMessages(['send' => 'Text not delivered: '.($res->failureReason ?: 'RingCentral error')]);
            }
        }

        return ! $live;
    }

    /** New conversation: to a person on file (phone from their chart) or a typed number. */
    public function start(User $by, string $channel, ?string $personType, ?int $personId, ?string $phone, string $body, string $then): Conversation
    {
        $person = $this->person($personType, $personId);
        if ($channel === 'app') {
            if (! $person instanceof Employee || ! $person->user_id) {
                throw ValidationException::withMessages(['to' => 'Only caregivers who use the app can get app messages. Send a text instead.']);
            }
            $conv = Conversation::query()->where('channel', 'app')->where('person_type', Employee::class)->where('person_id', $person->id)->first();
            if (! $conv) {
                $th = $this->secure->createThread($by, 'Message from the office', $body, [$person->user_id], null, $person);
                $this->refresh(null);
                $conv = Conversation::query()->where('channel', 'app')->where('conv_key', 'emp:'.$person->id)->firstOrFail();
                $this->setStatus($conv, $then === 'done' ? 'done' : 'wait', $by);

                return $conv;
            }
            $this->send($conv, $by, $body, $then);

            return $conv;
        }
        $phone = $person && ! empty($person->phone) ? $person->phone : $phone;
        $d = $this->last10($phone);
        if (! $d) {
            throw ValidationException::withMessages(['to' => $person ? 'There is no phone number on file for '.$this->nameOf($person).'. Add one to their chart or type a number.' : 'Type a 10-digit phone number or pick someone on file.']);
        }
        $conv = Conversation::query()->firstOrNew(['organization_id' => $person?->organization_id ?? $by->organization_id ?? Client::withoutGlobalScopes()->value('organization_id'), 'channel' => 'sms', 'conv_key' => 'phone:'.$d]);
        if (! $conv->exists) {
            $conv->fill(['person_type' => $person ? $person::class : null, 'person_id' => $person?->id, 'display_name' => $person ? $this->nameOf($person) : $this->fmtPhone($d), 'phone' => $this->fmtPhone($d), 'status' => 'wait', 'status_changed_at' => now()])->save();
        }
        $this->send($conv, $by, $body, $then);

        return $conv;
    }

    /** Autocomplete for "To": caregivers, clients and directory contacts on file, with the phone on their chart. */
    public function people(string $q, ?int $orgId): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $like = '%'.$q.'%';
        $out = [];
        $nameQ = fn ($b) => $b->where(fn ($w) => $w->where('first_name', 'like', $like)->orWhere('last_name', 'like', $like)->orWhereRaw("CONCAT(first_name,' ',last_name) like ?", [$like]));
        foreach (Employee::withoutGlobalScopes()->when($orgId, fn ($b) => $b->where('organization_id', $orgId))->where($nameQ)->limit(8)->get() as $e) {
            $out[] = ['type' => 'employee', 'id' => $e->id, 'name' => trim($e->first_name.' '.$e->last_name), 'kind' => 'Caregiver', 'phone' => $this->fmtPhone($e->phone), 'app' => (bool) $e->user_id];
        }
        foreach (Client::withoutGlobalScopes()->when($orgId, fn ($b) => $b->where('organization_id', $orgId))->where($nameQ)->limit(8)->get() as $c) {
            $out[] = ['type' => 'client', 'id' => $c->id, 'name' => trim($c->first_name.' '.$c->last_name), 'kind' => 'Client', 'phone' => $this->fmtPhone($c->phone), 'app' => false];
        }
        foreach (Contact::withoutGlobalScopes()->when($orgId, fn ($b) => $b->where('organization_id', $orgId))->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('clinic_name', 'like', $like))->whereNotNull('phone')->limit(6)->get() as $c) {
            $out[] = ['type' => 'contact', 'id' => $c->id, 'name' => (string) $c->name, 'kind' => Str::headline((string) ($c->type ?: 'Contact')), 'phone' => $this->fmtPhone($c->phone), 'app' => false];
        }

        return $out;
    }

    // ------------------------------------------------------------------ agents

    public const AUTO_CATEGORIES = [
        'pay_dates' => 'Pay dates and when a stub will show',
        'visit_info' => 'Next visit time and address (read only)',
        'app_help' => 'App and clock-in how-to',
        'doc_received' => 'Document received (and file it)',
        'hiring' => 'Hiring questions from unknown numbers',
        'evv_reminder' => 'Missed clock-in reminders (EVV)',
    ];

    public function rules(?int $orgId): array
    {
        $r = InboxSetting::get($orgId, 'agent_rules');
        if (! $r) {
            $r = ['auto' => array_fill_keys(array_keys(self::AUTO_CATEGORIES), true), 'trial_until' => now()->addDays(14)->toDateString()];
            InboxSetting::put($orgId, 'agent_rules', $r);
        }

        return $r;
    }

    /** May an agent answer this category on its own right now? */
    public function autoAllowed(?int $orgId, ?string $category): bool
    {
        $r = $this->rules($orgId);
        if (! $category || empty($r['auto'][$category])) {
            return false;
        }

        return empty($r['trial_until']) || Carbon::parse($r['trial_until'])->endOfDay()->isPast();
    }
}
