<?php

namespace App\Services\Communication\Channels;

use App\Models\Communication;
use App\Services\Communication\Contracts\CommunicationChannelDriver;
use App\Services\Communication\Contracts\CommunicationChannelResult;
use App\Services\Integrations\GoogleWorkspaceClient;
use Illuminate\Support\Facades\Storage;

class GoogleEmailChannel implements CommunicationChannelDriver
{
  public function __construct(
    protected GoogleWorkspaceClient $client,
  ) {}

  public function send(Communication $communication): CommunicationChannelResult
  {
    if (empty($communication->recipient_email)) {
      return new CommunicationChannelResult(false, failureReason: 'Recipient email is required.');
    }

    // Attachments are stored with the record; without this they were silently dropped.
    $attachments = [];
    foreach ($communication->attachments as $a) {
      $disk = Storage::disk($a->disk);
      if (! $disk->exists($a->stored_path)) {
        return new CommunicationChannelResult(false, failureReason: "Attachment {$a->original_name} is missing from storage.");
      }
      $attachments[] = ['name' => $a->original_name, 'bytes' => $disk->get($a->stored_path), 'mime' => $a->mime_type ?: 'application/octet-stream'];
    }

    $result = $this->client->sendEmail(
      (string) $communication->recipient_email,
      (string) ($communication->subject ?? 'Message from Serenity Cares'),
      (string) ($communication->body ?? ''),
      null,
      $attachments
    );

    return new CommunicationChannelResult(
      $result['success'],
      $result['provider_message_id'],
      $result['failure_reason']
    );
  }
}
