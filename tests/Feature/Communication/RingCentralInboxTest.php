<?php

use App\Models\Communication;
use App\Models\IntegrationCredential;
use App\Models\User;
use App\Services\Communication\CommunicationInboundService;
use App\Services\Integrations\RingCentralClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    seedModuleBasics();
    Storage::fake('local');
});

const RC = 'https://platform.ringcentral.com';

function rcCredentials(): void
{
    IntegrationCredential::query()->create([
        'key' => IntegrationCredential::KEY_RINGCENTRAL,
        'api_key' => 'client-id',
        'password' => 'client-secret',
        'metadata' => ['server_url' => RC, 'from_number' => '+15550001111'],
    ]);

    app(\App\Services\IntegrationConfigService::class)->hydrateRuntimeConfig();

    // Texts only really go through RingCentral when this driver is switched on
    // (the default is the no-op "fake" driver) — the replies must exercise it.
    config(['communications.channels.sms' => 'ringcentral']);
}

/** SMS-ready RingCentral fake; extra URL => response pairs are matched first. */
function rcFake(array $extra = [], int $smsStatus = 200): void
{
    Http::fake($extra + [
        RC.'/restapi/oauth/token' => Http::response([
            'access_token' => 'token-abc',
            'expires_in' => 3600,
            'scope' => 'SMS Fax ReadAccounts ReadMessages ReadCallLog WebhookSubscriptions',
        ]),
        RC.'/restapi/v1.0/account/~/extension/~/sms' => $smsStatus === 200
            ? Http::response(['id' => 'sms-out-1'])
            : Http::response(['message' => 'Carrier rejected the message'], $smsStatus),
        RC.'/restapi/v1.0/account/~/extension/~' => Http::response(['extensionNumber' => '101']),
    ]);
}

function inboundSms(object $test, string $from = '+15554443322'): Communication
{
    config(['communications.inbound.webhook_secret' => null]);

    $test->postJson(route('webhooks.ringcentral'), [
        'message' => [
            'id' => 'rc-in-'.uniqid(),
            'type' => 'SMS',
            'direction' => 'Inbound',
            'from' => ['phoneNumber' => $from, 'name' => 'Pat Caller'],
            'to' => ['phoneNumber' => '+15550001111'],
            'text' => 'Can you call me back?',
        ],
    ])->assertNoContent();

    return Communication::withoutGlobalScopes()->latest('id')->firstOrFail();
}

function callLogEntry(array $overrides = []): array
{
    return array_merge([
        'id' => 'cl-'.uniqid(),
        'direction' => 'Inbound',
        'result' => 'Missed',
        'duration' => 0,
        'from' => ['phoneNumber' => '+15554443322', 'name' => 'Pat Caller'],
        'to' => ['phoneNumber' => '+15550001111'],
    ], $overrides);
}

// ── Missed calls ────────────────────────────────────────────────────────────

test('a missed call in the call log is recorded as a missed call', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['phone' => '5554443322']);

    $record = app(CommunicationInboundService::class)->recordRingCentralCall(callLogEntry());

    expect($record)->not->toBeNull()
        ->and($record->channel)->toBe(Communication::CHANNEL_CALL)
        ->and($record->subject)->toBe('Missed call')
        ->and($record->metadata['call_outcome'])->toBe('missed')
        ->and($record->related_id)->toBe($client->id)
        ->and($record->metadata['handled_by'])->toBe('needs_review');
});

test('rejected and unanswered calls count as missed, answered calls do not', function () {
    $service = app(CommunicationInboundService::class);

    expect($service->ringCentralCallOutcome('Missed'))->toBe('missed')
        ->and($service->ringCentralCallOutcome('No Answer'))->toBe('missed')
        ->and($service->ringCentralCallOutcome('Rejected'))->toBe('missed')
        ->and($service->ringCentralCallOutcome('Voicemail'))->toBe('voicemail')
        ->and($service->ringCentralCallOutcome('Accepted'))->toBe('answered');
});

test('a call that went to voicemail is not logged twice from the call log', function () {
    $org = $this->createOrganization();
    $this->createClient($org->id, ['phone' => '5554443322']);

    $record = app(CommunicationInboundService::class)->recordRingCentralCall(callLogEntry(['result' => 'Voicemail']));

    expect($record)->toBeNull()
        ->and(Communication::withoutGlobalScopes()->count())->toBe(0);
});

test('missed calls and voicemail have their own tabs', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);
    $this->createClient($org->id, ['phone' => '5554443322']);
    $service = app(CommunicationInboundService::class);

    $service->recordRingCentralCall(callLogEntry(['result' => 'Missed']));
    $service->recordRingCentralCall(callLogEntry(['result' => 'Accepted', 'duration' => 60]));

    $this->actingAsWithTwoFactor($admin)
        ->get(route('communications.classic', ['tab' => 'missed']))
        ->assertOk()
        ->assertSee('Missed calls')
        ->assertSee('Missed call from')
        ->assertDontSee('Inbound call (60s)');
});

// ── Voicemail and fax content ───────────────────────────────────────────────

test('voicemail is recorded with its transcript and a playable recording', function () {
    rcCredentials();
    $org = $this->createOrganization();
    $this->createClient($org->id, ['phone' => '5554443322']);

    $audioUri = RC.'/restapi/v1.0/account/1/extension/2/message-store/9/content/10';
    $textUri = RC.'/restapi/v1.0/account/1/extension/2/message-store/9/content/11';

    rcFake([
        $audioUri => Http::response('AUDIO-BYTES', 200, ['Content-Type' => 'audio/mpeg']),
        $textUri => Http::response('Please call me back about my schedule.', 200, ['Content-Type' => 'text/plain']),
    ]);

    $record = app(CommunicationInboundService::class)->recordRingCentralMessage([
        'id' => '9',
        'type' => 'VoiceMail',
        'direction' => 'Inbound',
        'from' => ['phoneNumber' => '+15554443322', 'name' => 'Pat Caller'],
        'to' => ['phoneNumber' => '+15550001111'],
        'attachments' => [
            ['type' => 'AudioRecording', 'uri' => $audioUri, 'contentType' => 'audio/mpeg', 'vmDuration' => 12],
            ['type' => 'AudioTranscription', 'uri' => $textUri, 'contentType' => 'text/plain'],
        ],
    ]);

    $audio = $record->attachments->first();

    expect($record->channel)->toBe(Communication::CHANNEL_CALL)
        ->and($record->body)->toBe('Please call me back about my schedule.')
        ->and($record->metadata['call_outcome'])->toBe('voicemail')
        ->and($record->metadata['duration_seconds'])->toBe(12)
        ->and($record->attachments)->toHaveCount(1)
        ->and($audio->mime_type)->toBe('audio/mpeg');

    Storage::disk('local')->assertExists($audio->stored_path);
});

test('voicemail is still recorded when the recording cannot be downloaded', function () {
    rcCredentials();
    $org = $this->createOrganization();
    $this->createClient($org->id, ['phone' => '5554443322']);

    $audioUri = RC.'/restapi/v1.0/account/1/extension/2/message-store/9/content/10';
    rcFake([$audioUri => Http::response('nope', 500)]);

    $record = app(CommunicationInboundService::class)->recordRingCentralMessage([
        'id' => '9',
        'type' => 'VoiceMail',
        'direction' => 'Inbound',
        'from' => ['phoneNumber' => '+15554443322'],
        'attachments' => [['type' => 'AudioRecording', 'uri' => $audioUri]],
    ]);

    expect($record)->not->toBeNull()
        ->and($record->attachments)->toHaveCount(0)
        ->and($record->body)->toContain('Voicemail from +15554443322');
});

test('an inbound fax is saved with its PDF', function () {
    rcCredentials();
    $org = $this->createOrganization();
    $this->createClient($org->id, ['phone' => '5554443322']);

    $pdfUri = RC.'/restapi/v1.0/account/1/extension/2/message-store/21/content/22';
    rcFake([$pdfUri => Http::response('%PDF-1.4 fake', 200, ['Content-Type' => 'application/pdf'])]);

    $record = app(CommunicationInboundService::class)->recordRingCentralMessage([
        'id' => '21',
        'type' => 'Fax',
        'direction' => 'Inbound',
        'from' => ['phoneNumber' => '+15554443322'],
        'to' => ['phoneNumber' => '+15550001111'],
        'subject' => 'Referral packet',
        'attachments' => [['type' => 'RenderedDocument', 'uri' => $pdfUri, 'contentType' => 'application/pdf']],
    ]);

    $pdf = $record->attachments->first();

    expect($record->channel)->toBe(Communication::CHANNEL_FAX)
        ->and($record->subject)->toBe('Inbound eFax')
        ->and($pdf->original_name)->toEndWith('.pdf')
        ->and($pdf->mime_type)->toBe('application/pdf');

    Storage::disk('local')->assertExists($pdf->stored_path);
});

test('content is only downloaded from the RingCentral host', function () {
    rcCredentials();
    rcFake();

    expect(app(RingCentralClient::class)->downloadContent('https://evil.example.com/steal'))->toBeNull()
        ->and(app(RingCentralClient::class)->downloadContent('http://platform.ringcentral.com/plain-http'))->toBeNull();

    Http::assertNothingSent();
});

// ── Reply to a text ─────────────────────────────────────────────────────────

test('staff can reply by text and the item leaves the needs-reply queue', function () {
    rcCredentials();
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);
    $client = $this->createClient($org->id, ['phone' => '5554443322']);
    rcFake();

    $inbound = inboundSms($this);

    $this->actingAsWithTwoFactor($admin)
        ->post(route('communications.reply', $inbound), ['body' => 'Calling you now.'])
        ->assertRedirect()
        ->assertSessionHas('success');

    $reply = Communication::withoutGlobalScopes()->where('direction', Communication::DIRECTION_OUTBOUND)->first();

    expect($reply)->not->toBeNull()
        ->and($reply->channel)->toBe(Communication::CHANNEL_SMS)
        ->and($reply->status)->toBe(Communication::STATUS_SENT)
        ->and($reply->recipient_phone)->toBe('+15554443322')
        ->and($reply->related_id)->toBe($client->id)
        ->and($reply->metadata['in_reply_to'])->toBe($inbound->id);

    expect($inbound->fresh()->metadata['handled_by'])->toBe('staff');

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/extension/~/sms')
        && $r['to'][0]['phoneNumber'] === '+15554443322'
        && $r['text'] === 'Calling you now.');
});

test('a reply works for a missed call too, and the detail page shows the reply box', function () {
    rcCredentials();
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);
    $this->createClient($org->id, ['phone' => '5554443322']);
    rcFake();

    $missed = app(CommunicationInboundService::class)->recordRingCentralCall(callLogEntry());

    $this->actingAsWithTwoFactor($admin)
        ->get(route('communications.show', $missed))
        ->assertOk()
        ->assertSee('Reply by text to +15554443322');

    $this->actingAsWithTwoFactor($admin)
        ->post(route('communications.reply', $missed), ['body' => 'Sorry we missed you.'])
        ->assertSessionHas('success');

    expect(Communication::withoutGlobalScopes()->where('direction', Communication::DIRECTION_OUTBOUND)->count())->toBe(1);
});

test('a reply that fails to send does not clear the item', function () {
    rcCredentials();
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);
    $this->createClient($org->id, ['phone' => '5554443322']);
    rcFake(smsStatus: 400);

    $inbound = inboundSms($this);

    $this->actingAsWithTwoFactor($admin)
        ->post(route('communications.reply', $inbound), ['body' => 'Hello'])
        ->assertSessionHas('error');

    expect($inbound->fresh()->metadata['handled_by'])->toBe('needs_review')
        ->and(Communication::withoutGlobalScopes()->where('direction', Communication::DIRECTION_OUTBOUND)->first()->status)
        ->toBe(Communication::STATUS_FAILED);
});

test('replying needs a phone number and the send permission', function () {
    rcCredentials();
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);
    rcFake();

    $email = Communication::withoutGlobalScopes()->create([
        'organization_id' => $org->id,
        'channel' => Communication::CHANNEL_EMAIL,
        'direction' => Communication::DIRECTION_INBOUND,
        'body' => 'Hi',
        'status' => Communication::STATUS_RECEIVED,
    ]);

    $this->actingAsWithTwoFactor($admin)
        ->post(route('communications.reply', $email), ['body' => 'Hello'])
        ->assertSessionHasErrors('body');

    $employee = $this->createUser(User::ROLE_EMPLOYEE, ['organization_id' => $org->id]);
    \App\Models\Role::where('slug', 'employee')->first()->permissions()->detach(
        \App\Models\Permission::whereIn('slug', ['send_communications'])->pluck('id')
    );

    $this->actingAsWithTwoFactor($employee)
        ->post(route('communications.reply', $email), ['body' => 'Hello'])
        ->assertForbidden();
});

test('the detail page shows the text conversation with that number', function () {
    rcCredentials();
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);
    $this->createClient($org->id, ['phone' => '5554443322']);
    rcFake();

    $inbound = inboundSms($this);

    $this->actingAsWithTwoFactor($admin)
        ->post(route('communications.reply', $inbound), ['body' => 'On my way, two minutes.']);

    $this->actingAsWithTwoFactor($admin)
        ->get(route('communications.show', $inbound))
        ->assertOk()
        ->assertSee('Text conversation with this number')
        ->assertSee('Can you call me back?')
        ->assertSee('On my way, two minutes.');
});

// ── Real-time: webhook + subscription ───────────────────────────────────────

test('the webhook accepts RingCentral\'s verification token and our own header, and rejects the rest', function () {
    config(['communications.inbound.webhook_secret' => 'long-random-secret']);

    $this->postJson(route('webhooks.ringcentral'), [])->assertForbidden();
    $this->postJson(route('webhooks.ringcentral'), [], ['Verification-Token' => 'wrong'])->assertForbidden();
    $this->postJson(route('webhooks.ringcentral'), [], ['Verification-Token' => 'long-random-secret'])->assertNoContent();
    $this->postJson(route('webhooks.ringcentral'), [], ['X-Communications-Webhook-Secret' => 'long-random-secret'])->assertNoContent();
});

test('a phone-state event pulls the call log so a missed call shows up right away', function () {
    rcCredentials();
    $org = $this->createOrganization();
    $this->createClient($org->id, ['phone' => '5554443322']);
    config(['communications.inbound.webhook_secret' => null]);

    rcFake([
        RC.'/restapi/v1.0/account/~/call-log*' => Http::response(['records' => [callLogEntry()]]),
    ]);

    $this->postJson(route('webhooks.ringcentral'), [
        'event' => '/restapi/v1.0/account/1/extension/2/presence?detailedTelephonyState=true',
        'body' => ['telephonyStatus' => 'NoCall'],
    ])->assertNoContent();

    $record = Communication::withoutGlobalScopes()->first();

    expect($record)->not->toBeNull()
        ->and($record->metadata['call_outcome'])->toBe('missed');
});

test('ringcentral:subscribe creates a webhook subscription with the verification token', function () {
    rcCredentials();
    config(['communications.inbound.webhook_secret' => 'long-random-secret']);

    rcFake([
        RC.'/restapi/v1.0/subscription' => fn (Request $r) => $r->method() === 'GET'
            ? Http::response(['records' => []])
            : Http::response(['id' => 'sub-1', 'expirationTime' => '2026-10-15T00:00:00Z']),
    ]);

    $this->artisan('ringcentral:subscribe')
        ->expectsOutputToContain('Created subscription sub-1')
        ->assertSuccessful();

    Http::assertSent(fn (Request $r) => $r->method() === 'POST'
        && str_ends_with($r->url(), '/restapi/v1.0/subscription')
        && $r['deliveryMode']['transportType'] === 'WebHook'
        && $r['deliveryMode']['address'] === route('webhooks.ringcentral')
        && $r['deliveryMode']['verificationToken'] === 'long-random-secret'
        && in_array('/restapi/v1.0/account/~/extension/~/message-store', $r['eventFilters'], true));
});

test('ringcentral:subscribe renews the existing subscription instead of creating another', function () {
    rcCredentials();
    config(['communications.inbound.webhook_secret' => 'long-random-secret']);

    rcFake([
        RC.'/restapi/v1.0/subscription/sub-9/renew' => Http::response(['id' => 'sub-9', 'expirationTime' => '2026-10-20T00:00:00Z']),
        RC.'/restapi/v1.0/subscription' => Http::response(['records' => [[
            'id' => 'sub-9',
            'status' => 'Active',
            'expirationTime' => '2026-10-12T00:00:00Z',
            'deliveryMode' => ['transportType' => 'WebHook', 'address' => route('webhooks.ringcentral')],
        ]]]),
    ]);

    $this->artisan('ringcentral:subscribe')
        ->expectsOutputToContain('Renewed subscription sub-9')
        ->assertSuccessful();

    Http::assertNotSent(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/restapi/v1.0/subscription'));
});

test('ringcentral:subscribe refuses to run without a webhook secret', function () {
    rcCredentials();
    config(['communications.inbound.webhook_secret' => null]);

    rcFake([RC.'/restapi/v1.0/subscription' => Http::response(['records' => []])]);

    $this->artisan('ringcentral:subscribe')
        ->expectsOutputToContain('COMMUNICATIONS_WEBHOOK_SECRET is not set')
        ->assertFailed();
});

test('ringcentral:subscribe explains a missing WebhookSubscriptions permission', function () {
    rcCredentials();
    config(['communications.inbound.webhook_secret' => 'long-random-secret']);

    rcFake([
        RC.'/restapi/v1.0/subscription' => fn (Request $r) => $r->method() === 'GET'
            ? Http::response(['records' => []])
            : Http::response(['message' => 'In order to call this API endpoint, application needs to have [WebhookSubscriptions] permission'], 403),
    ]);

    $this->artisan('ringcentral:subscribe')
        ->expectsOutputToContain('WebhookSubscriptions')
        ->assertFailed();
});

// ── History (older texts, calls, voicemail behind the Messages date filter) ─────────

function historyText(string $id, string $from, string $when, string $text = 'old text'): array
{
    return [
        'id' => $id, 'type' => 'SMS', 'direction' => 'Inbound', 'creationTime' => $when,
        'from' => ['phoneNumber' => $from, 'name' => 'Pat Caller'], 'to' => ['phoneNumber' => '+15550001111'],
        'subject' => $text,
    ];
}

test('an imported text keeps the time RingCentral received it and old history is filed as handled', function () {
    $this->createOrganization();

    $record = app(CommunicationInboundService::class)->recordRingCentralMessage(
        historyText('m-old-1', '+15554443322', '2026-09-01T15:30:00.000Z'),
        ['history' => true, 'cutoff_days' => 7],
    );

    expect($record)->not->toBeNull()
        ->and($record->sent_at->getTimestamp())->toBe(\Illuminate\Support\Carbon::parse('2026-09-01T15:30:00Z')->getTimestamp())
        ->and($record->created_at->getTimestamp())->toBe(\Illuminate\Support\Carbon::parse('2026-09-01T15:30:00Z')->getTimestamp())
        ->and($record->metadata['history_import'])->toBeTrue()
        ->and($record->metadata['handled_by'])->toBe('history')
        ->and($record->metadata)->toHaveKey('handled_at')
        ->and($record->concern_flagged)->toBeFalse();
});

test('a recent text in the history window is still work to do', function () {
    $this->createOrganization();

    $record = app(CommunicationInboundService::class)->recordRingCentralMessage(
        historyText('m-recent-1', '+15554443322', now()->subDays(2)->toIso8601String()),
        ['history' => true, 'cutoff_days' => 7],
    );

    expect($record->metadata)->not->toHaveKey('handled_at')
        ->and($record->metadata['handled_by'])->toBe('needs_review');
});

test('a live text is dated by RingCentral, not by when we saw it', function () {
    $this->createOrganization();

    $record = app(CommunicationInboundService::class)->recordRingCentralMessage(
        historyText('m-live-1', '+15554443322', now()->subMinutes(30)->toIso8601String()),
    );

    expect($record->sent_at->diffInMinutes(now()))->toBeGreaterThanOrEqual(29)
        ->and($record->metadata['source'])->toBe('ringcentral_webhook')
        ->and($record->metadata)->not->toHaveKey('history_import');
});

test('repair-times corrects an item that was stamped with the import time', function () {
    $this->createOrganization();
    $service = app(CommunicationInboundService::class);

    // Imported earlier with no date from RingCentral → stamped "now".
    $message = historyText('m-fix-1', '+15554443322', '2026-09-03T12:00:00.000Z');
    $stamped = $message;
    unset($stamped['creationTime']);
    $service->recordRingCentralMessage($stamped);

    $service->recordRingCentralMessage($message, ['repair' => true]);

    expect(Communication::withoutGlobalScopes()->where('provider_message_id', 'm-fix-1')->first()->sent_at->getTimestamp())
        ->toBe(\Illuminate\Support\Carbon::parse('2026-09-03T12:00:00Z')->getTimestamp())
        ->and(Communication::withoutGlobalScopes()->where('provider_message_id', 'm-fix-1')->count())->toBe(1);
});

test('the backfill command imports pages of history once, and a dry run saves nothing', function () {
    $this->createOrganization();
    rcCredentials();
    rcFake([
        RC.'/restapi/v1.0/account/~/extension/~/message-store*' => Http::response([
            'records' => [
                historyText('bf-1', '+15551110001', '2026-08-02T10:00:00.000Z', 'first'),
                historyText('bf-2', '+15551110002', '2026-08-05T10:00:00.000Z', 'second'),
            ],
            'paging' => ['page' => 1, 'totalPages' => 1],
        ]),
        RC.'/restapi/v1.0/account/~/call-log*' => Http::response([
            'records' => [callLogEntry(['id' => 'bf-call-1', 'startTime' => '2026-08-03T09:00:00.000Z'])],
            'paging' => ['page' => 1, 'totalPages' => 1],
        ]),
    ]);

    $this->artisan('communications:backfill-ringcentral', ['--since' => '2026-08-01', '--pause' => 0, '--dry-run' => true])->assertSuccessful();
    expect(Communication::withoutGlobalScopes()->count())->toBe(0);

    $this->artisan('communications:backfill-ringcentral', ['--since' => '2026-08-01', '--pause' => 0])->assertSuccessful();
    expect(Communication::withoutGlobalScopes()->count())->toBe(3)
        ->and(Communication::withoutGlobalScopes()->where('provider_message_id', 'bf-call-1')->first()->sent_at->toDateString())->toBe('2026-08-03');

    $this->artisan('communications:backfill-ringcentral', ['--since' => '2026-08-01', '--pause' => 0])->assertSuccessful();
    expect(Communication::withoutGlobalScopes()->count())->toBe(3);
});

test('the backfill needs a start date', function () {
    $this->artisan('communications:backfill-ringcentral')->assertFailed();
});

test('old imported conversations land under Addressed, recent ones stay in Needs a reply, and rows carry a date for the filter', function () {
    $org = $this->createOrganization();
    $service = app(CommunicationInboundService::class);
    $service->recordRingCentralMessage(historyText('cv-old', '+15551110001', now()->subDays(40)->toIso8601String(), 'long ago'), ['history' => true, 'cutoff_days' => 7]);
    $service->recordRingCentralMessage(historyText('cv-new', '+15551110002', now()->subHours(3)->toIso8601String(), 'just now'), ['history' => true, 'cutoff_days' => 7]);

    $conversations = app(\App\Services\Inbox\ConversationService::class);
    $conversations->refresh($org->id);
    $rows = collect($conversations->listRows($org->id))->where('ch', 'sms')->keyBy('last.x');

    expect($rows['long ago']['status'])->toBe('done')
        ->and($rows['long ago']['addressed_by'])->toBe('History')
        ->and($rows['long ago']['date'])->toBe(now()->subDays(40)->format('Y-m-d'))
        ->and($rows['long ago']['ts'])->toBeInt()
        ->and($rows['just now']['status'])->toBe('need');
});

test('the backfill keeps going when the call log does not report every page', function () {
    $this->createOrganization();
    rcCredentials();

    $fullPage = collect(range(1, 100))->map(fn ($i) => callLogEntry(['id' => "pg-call-{$i}", 'startTime' => '2026-08-03T09:00:00.000Z']))->all();

    rcFake([
        RC.'/restapi/v1.0/account/~/extension/~/message-store*' => Http::response(['records' => [], 'paging' => ['page' => 1, 'totalPages' => 1]]),
        // Page 1: a full page and a "next page" link, but totalPages says 1 (as the real call log can).
        RC.'/restapi/v1.0/account/~/call-log*' => Http::sequence()
            ->push(['records' => $fullPage, 'paging' => ['page' => 1, 'totalPages' => 1], 'navigation' => ['nextPage' => ['uri' => 'https://platform.ringcentral.com/next']]])
            ->push(['records' => [callLogEntry(['id' => 'pg-call-101', 'startTime' => '2026-08-02T09:00:00.000Z'])], 'paging' => ['page' => 2, 'totalPages' => 1]]),
    ]);

    $this->artisan('communications:backfill-ringcentral', ['--since' => '2026-08-01', '--pause' => 0])->assertSuccessful();

    expect(Communication::withoutGlobalScopes()->where('provider_message_id', 'like', 'pg-call-%')->count())->toBe(101);
});
