<?php

namespace App\Services\Inbox;

use App\Models\Client;
use App\Models\Communication;
use App\Models\CommunicationAttachment;
use App\Models\Contact;
use App\Models\Document;
use App\Models\Employee;
use App\Models\MailThread;
use App\Models\User;
use App\Services\Communication\CommunicationAttachmentService;
use App\Services\Communication\CommunicationChannelManager;
use App\Services\Communication\CommunicationSendService;
use App\Services\Integrations\RingCentralClient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Inbox → Fax (RingCentral). Reads and writes the same Communications log the
 * RingCentral sync and the existing eFax sender already use.
 */
class FaxService
{
    public function __construct(protected ChartFilingService $filing, protected RingCentralClient $rc) {}

    public function rows(?int $orgId): array
    {
        $comms = Communication::query()->with('attachments')->where('channel', Communication::CHANNEL_FAX)
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('created_at', '>=', now()->subDays(365))
            ->orderByRaw('COALESCE(sent_at, created_at) desc')->limit(300)->get();
        $copies = MailThread::query()->whereIn('fax_communication_id', $comms->pluck('id'))->pluck('id', 'fax_communication_id');

        return $comms->map(fn (Communication $c) => $this->row($c, $copies[$c->id] ?? null))->values()->all();
    }

    public function row(Communication $c, ?int $copyThreadId = null): array
    {
        $m = $c->metadata ?? [];
        $in = $c->direction === Communication::DIRECTION_INBOUND;
        $number = $in ? (string) ($m['inbound_from'] ?? '') : (string) ($c->recipient_fax ?? '');
        $status = $in ? (! empty($m['filed']) ? 'filed' : 'new') : match (true) {
            $c->status === Communication::STATUS_FAILED => 'failed',
            ! empty($m['test_mode']) => 'test',
            $c->status === Communication::STATUS_QUEUED => 'sending',
            default => 'delivered',
        };
        $related = $c->related_type && $c->related_id ? $this->filing->resolvePerson($c->related_type, $c->related_id) : null;
        $sug = $m['agent_suggest'] ?? null;
        if ($in && ! $sug && $related) {
            $sug = ['person_type' => $related instanceof Client ? 'client' : 'caregiver', 'person_id' => $related->id, 'type' => $this->filing->guessType($c->subject.' '.$c->body), 'period' => optional($c->sent_at ?? $c->created_at)->format('Y-m-d')];
        }
        if ($sug && ! empty($sug['person_id']) && ($p = $this->filing->resolvePerson($sug['person_type'] ?? 'client', $sug['person_id']))) {
            $sug['person_name'] = trim($p->first_name.' '.$p->last_name);
            $sug['category'] = $sug['category'] ?? (ChartFilingService::TYPES[$sug['type'] ?? ''][0] ?? 'Communications');
            $sug['file_name'] = $this->filing->fileName($p, (string) ($sug['type'] ?? 'Fax'), $sug['period'] ?? null, 'pdf');
        }
        $when = $c->sent_at ?? $c->created_at;

        return [
            'id' => $c->id, 'dir' => $in ? 'in' : 'out', 'number' => $this->fmt($number), 'name' => (string) ($m['party_name'] ?? $c->recipient_name ?? ($number ?: 'Unknown fax')),
            'pages' => $m['pages'] ?? null, 'time' => $when?->isToday() ? $when->format('g:i A') : $when?->format('M j'), 'date' => $when?->format('D M j, g:i A'),
            'status' => $status, 'unread' => $in && ! $c->read_at && $status === 'new',
            'about' => $related ? trim($related->first_name.' '.$related->last_name) : null, 'about_type' => $related instanceof Employee ? 'caregiver' : ($related ? 'client' : null), 'about_id' => $related?->id,
            'subject' => $c->subject, 'note' => $in ? Str::limit((string) ($m['ai_summary'] ?? $c->body), 300) : $c->body,
            'by' => $m['handled_by_name'] ?? null, 'failure' => $c->failure_reason, 'filed' => $m['filed'] ?? null, 'suggest' => $sug,
            'agent_read' => $m['agent_read'] ?? null, 'files' => $c->attachments->map(fn ($a) => ['id' => $a->id, 'name' => $a->original_name, 'size' => $a->file_size])->values(),
            'email_copy' => $copyThreadId, 'test' => ! empty($m['test_mode']),
        ];
    }

    protected function fmt(string $n): string
    {
        $d = preg_replace('/\D/', '', $n);
        if (strlen($d) === 11 && $d[0] === '1') {
            $d = substr($d, 1);
        }

        return strlen($d) === 10 ? sprintf('(%s) %s-%s', substr($d, 0, 3), substr($d, 3, 3), substr($d, 6)) : $n;
    }

    /** PDF bytes for a fax (local attachment, or downloaded from RingCentral and kept). */
    public function bytes(Communication $c): ?array
    {
        $a = $c->attachments()->first();
        if ($a && Storage::disk($a->disk)->exists($a->stored_path)) {
            return ['bytes' => Storage::disk($a->disk)->get($a->stored_path), 'name' => $a->original_name, 'mime' => $a->mime_type];
        }
        if ($c->provider_message_id && $this->rc->isConfigured()) {
            $entry = $this->rc->getMessageStoreEntry((string) $c->provider_message_id);
            $uri = $entry['attachments'][0]['uri'] ?? null;
            if ($uri && ($download = $this->rc->downloadContent($uri)) && ($bytes = $download['body']) !== '') {
                $name = 'Fax_'.preg_replace('/\D/', '', (string) data_get($c->metadata, 'inbound_from')).'_'.($c->sent_at ?? $c->created_at)->format('Ymd_Hi').'.pdf';
                $path = 'communications/'.$c->organization_id.'/'.$c->id.'/'.Str::uuid().'.pdf';
                Storage::disk(CommunicationAttachmentService::DISK)->put($path, $bytes);
                $c->attachments()->create(['organization_id' => $c->organization_id, 'original_name' => $name, 'stored_path' => $path, 'disk' => CommunicationAttachmentService::DISK, 'mime_type' => 'application/pdf', 'file_size' => strlen($bytes)]);
                $meta = $c->metadata ?? [];
                $meta['pages'] = $meta['pages'] ?? ($entry['faxPageCount'] ?? null);
                $c->forceFill(['metadata' => $meta])->save();

                return ['bytes' => $bytes, 'name' => $name, 'mime' => 'application/pdf'];
            }
        }

        return null;
    }

    public function file(Communication $c, Client|Employee $p, string $type, ?string $period, string $category, User $by): array
    {
        $f = $this->bytes($c);
        if (! $f) {
            throw ValidationException::withMessages(['file' => 'The fax PDF isn\'t available yet. It downloads from RingCentral once RingCentral is connected.']);
        }
        $res = $this->filing->file($p, $f['bytes'], $type, $period, $category, $f['name'], $f['mime'], $by);
        $meta = $c->metadata ?? [];
        $meta['filed'] = ['person' => trim($p->first_name.' '.$p->last_name), 'person_type' => $p instanceof Client ? 'client' : 'caregiver', 'person_id' => $p->id, 'category' => $category, 'name' => $res['name'], 'document_id' => $res['document']->id, 'by' => $by->name, 'at' => now()->toIso8601String(), 'duplicate' => $res['duplicate']];
        $meta['handled_by'] = 'staff';
        $c->forceFill(['metadata' => $meta, 'read_at' => $c->read_at ?? now(), 'related_type' => $c->related_type ?: $p::class, 'related_id' => $c->related_id ?: $p->id])->save();

        return $res;
    }

    public function archive(Communication $c, User $by): void
    {
        $meta = $c->metadata ?? [];
        $meta['filed'] = ['person' => null, 'category' => 'Not ours', 'name' => null, 'by' => $by->name, 'at' => now()->toIso8601String()];
        $meta['handled_by'] = 'staff';
        $c->forceFill(['metadata' => $meta, 'read_at' => now(), 'status' => Communication::STATUS_ARCHIVED])->save();
    }

    /**
     * @param  array{contact_id?: ?int, recipient_fax?: ?string, client_id?: ?int, document_id?: ?int, cover_note?: ?string}  $p
     */
    public function send(User $user, array $p, ?UploadedFile $upload): Communication
    {
        if (config('inbox.live_send')) {
            return app(CommunicationSendService::class)->sendEfax($user, $p, $upload);
        }
        // Test mode: same record, same attachment, nothing transmitted.
        $client = ! empty($p['client_id']) ? Client::withoutGlobalScopes()->find((int) $p['client_id']) : null;
        $contact = ! empty($p['contact_id']) ? Contact::withoutGlobalScopes()->find((int) $p['contact_id']) : null;
        $fax = trim((string) ($p['recipient_fax'] ?? '')) ?: trim((string) $contact?->fax);
        if ($fax === '') {
            throw ValidationException::withMessages(['recipient_fax' => 'A fax number is required. Pick a Directory contact with a fax number or type one.']);
        }
        if (! $upload && empty($p['document_id'])) {
            throw ValidationException::withMessages(['attachment' => 'Attach a PDF or pick a document from the chart.']);
        }
        $c = Communication::query()->create([
            'organization_id' => $client?->organization_id ?? $contact?->organization_id ?? $user->organization_id ?? Client::withoutGlobalScopes()->value('organization_id'),
            'related_type' => $client ? Client::class : null, 'related_id' => $client?->id,
            'channel' => Communication::CHANNEL_FAX, 'direction' => Communication::DIRECTION_OUTBOUND,
            'subject' => trim((string) ($p['cover_note'] ?? '')) ?: 'Outbound eFax', 'body' => $p['cover_note'] ?? null,
            'status' => Communication::STATUS_SENT, 'sender_id' => $user->id,
            'recipient_type' => $contact ? Contact::class : null, 'recipient_id' => $contact?->id, 'recipient_name' => $contact?->name, 'recipient_fax' => $fax,
            'sent_at' => now(),
            'metadata' => ['handled_by' => 'staff', 'handled_by_name' => $user->name, 'party_name' => $contact?->name ?? $fax, 'party_context' => $client ? trim($client->first_name.' '.$client->last_name) : $contact?->clinic_name, 'party_type' => $contact ? 'contact' : 'fax', 'composed_via' => 'inbox_fax', 'delivery_status' => 'not_sent_test_mode', 'test_mode' => true],
        ]);
        if ($upload) {
            app(CommunicationAttachmentService::class)->storeForCommunication($c, $upload);
        } elseif ($client) {
            $doc = Document::withoutGlobalScopes()->where('documentable_type', Client::class)->where('documentable_id', $client->id)->findOrFail((int) $p['document_id']);
            $bytes = Storage::disk($doc->disk ?: 'local')->get($doc->path);
            $path = 'communications/'.$c->organization_id.'/'.$c->id.'/'.Str::uuid().'.'.(pathinfo($doc->original_filename ?: $doc->name, PATHINFO_EXTENSION) ?: 'pdf');
            Storage::disk(CommunicationAttachmentService::DISK)->put($path, $bytes);
            $c->attachments()->create(['organization_id' => $c->organization_id, 'original_name' => $doc->name, 'stored_path' => $path, 'disk' => CommunicationAttachmentService::DISK, 'mime_type' => $doc->mime_type ?: 'application/pdf', 'file_size' => strlen($bytes)]);
        }

        return $c;
    }

    public function retry(Communication $c): Communication
    {
        if (! config('inbox.live_send')) {
            $meta = $c->metadata ?? [];
            $meta['test_mode'] = true;
            $meta['delivery_status'] = 'not_sent_test_mode';
            $c->forceFill(['status' => Communication::STATUS_SENT, 'failure_reason' => null, 'metadata' => $meta])->save();

            return $c;
        }
        $res = app(CommunicationChannelManager::class)->driver(Communication::CHANNEL_FAX)->send($c);
        $meta = $c->metadata ?? [];
        $meta['delivery_status'] = $res->success ? 'delivered' : 'failed';
        $c->forceFill(['status' => $res->success ? Communication::STATUS_SENT : Communication::STATUS_FAILED, 'failure_reason' => $res->failureReason, 'provider_message_id' => $res->providerMessageId ?? $c->provider_message_id, 'metadata' => $meta, 'sent_at' => $res->success ? now() : $c->sent_at])->save();

        return $c;
    }
}
