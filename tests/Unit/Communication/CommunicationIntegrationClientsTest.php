<?php

use App\Models\Communication;
use App\Services\Communication\Channels\GoogleEmailChannel;
use App\Services\Communication\Channels\RingCentralFaxChannel;
use App\Services\Communication\Channels\RingCentralSmsChannel;
use App\Services\Communication\CommunicationChannelManager;
use App\Services\Integrations\GoogleWorkspaceClient;
use App\Services\Integrations\RingCentralClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

test('communication channel manager resolves ringcentral and google drivers from config', function () {
    config([
        'communications.channels.sms' => 'ringcentral',
        'communications.channels.fax' => 'ringcentral',
        'communications.channels.email' => 'google',
    ]);

    $manager = app(CommunicationChannelManager::class);

    expect($manager->driver(Communication::CHANNEL_SMS))->toBeInstanceOf(RingCentralSmsChannel::class)
        ->and($manager->driver(Communication::CHANNEL_FAX))->toBeInstanceOf(RingCentralFaxChannel::class)
        ->and($manager->driver(Communication::CHANNEL_EMAIL))->toBeInstanceOf(GoogleEmailChannel::class);
});

test('ringcentral client resolves extension phone number when from_number is not configured', function () {
    Cache::flush();

    config([
        'ringcentral.client_id' => 'rc-client',
        'ringcentral.client_secret' => 'rc-secret',
        'ringcentral.server_url' => 'https://platform.ringcentral.com',
        'ringcentral.from_number' => '',
        'ringcentral.jwt' => '',
    ]);

    Http::fake([
        'https://platform.ringcentral.com/restapi/oauth/token' => Http::response([
            'access_token' => 'token-abc',
            'expires_in' => 3600,
        ]),
        'https://platform.ringcentral.com/restapi/v1.0/account/~/extension/~/phone-number' => Http::response([
            'records' => [
                ['phoneNumber' => '+15551234567', 'features' => ['SmsSender']],
            ],
        ]),
        'https://platform.ringcentral.com/restapi/v1.0/account/~/extension/~/sms' => Http::response([
            'id' => 'sms-456',
        ]),
    ]);

    $client = app(RingCentralClient::class);

    expect($client->resolveFromNumber())->toBe('+15551234567');

    $result = $client->sendSms('+15559876543', 'Hello');

    expect($result['success'])->toBeTrue()
        ->and($result['provider_message_id'])->toBe('sms-456');
});

test('ringcentral client detects missing sms permission from api response', function () {
    Cache::flush();

    config([
        'ringcentral.client_id' => 'rc-client',
        'ringcentral.client_secret' => 'rc-secret',
        'ringcentral.server_url' => 'https://platform.ringcentral.com',
        'ringcentral.jwt' => 'jwt-token',
    ]);

    Http::fake([
        'https://platform.ringcentral.com/restapi/oauth/token' => Http::response([
            'access_token' => 'token-abc',
            'expires_in' => 3600,
            'scope' => 'ReadAccounts',
        ]),
        'https://platform.ringcentral.com/restapi/v1.0/account/~/extension/~/sms' => Http::response([
            'message' => 'In order to call this API endpoint, application needs to have [SMS] permission',
        ], 403),
    ]);

    $result = app(RingCentralClient::class)->testSmsSendPermission();

    expect($result['success'])->toBeFalse()
        ->and($result['message'])->toContain('SMS permission');
});

test('ringcentral client ignores legacy string token cache entries', function () {
    Cache::flush();

    config([
        'ringcentral.client_id' => 'rc-client',
        'ringcentral.client_secret' => 'rc-secret',
        'ringcentral.server_url' => 'https://platform.ringcentral.com',
        'ringcentral.jwt' => '',
    ]);

    Cache::put('ringcentral.access_token.'.md5('rc-client'), 'legacy-token-string', 3000);

    Http::fake([
        'https://platform.ringcentral.com/restapi/oauth/token' => Http::response([
            'access_token' => 'fresh-token',
            'expires_in' => 3600,
            'scope' => 'SMS',
        ]),
        'https://platform.ringcentral.com/restapi/v1.0/account/~/extension/~' => Http::response([
            'extensionNumber' => '101',
        ]),
    ]);

    $result = app(RingCentralClient::class)->testConnection();

    expect($result['success'])->toBeTrue()
        ->and(app(RingCentralClient::class)->accessTokenScope())->toBe('SMS');
});

test('ringcentral client test connection authenticates and verifies extension', function () {
    Cache::flush();

    config([
        'ringcentral.client_id' => 'rc-client',
        'ringcentral.client_secret' => 'rc-secret',
        'ringcentral.server_url' => 'https://platform.ringcentral.com',
        'ringcentral.jwt' => '',
    ]);

    Http::fake([
        'https://platform.ringcentral.com/restapi/oauth/token' => Http::response([
            'access_token' => 'token-abc',
            'expires_in' => 3600,
        ]),
        'https://platform.ringcentral.com/restapi/v1.0/account/~/extension/~' => Http::response([
            'extensionNumber' => '101',
        ]),
    ]);

    $result = app(RingCentralClient::class)->testConnection();

    expect($result['success'])->toBeTrue()
        ->and($result['message'])->toContain('101');
});

test('google workspace client test connection verifies gmail profile', function () {
    Cache::flush();

    config([
        'google_workspace.client_id' => 'google-client',
        'google_workspace.client_secret' => 'google-secret',
        'google_workspace.delegated_user' => 'agency@example.com',
        'google_workspace.refresh_token' => 'refresh-token',
    ]);

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'google-token',
            'expires_in' => 3600,
        ]),
        'https://gmail.googleapis.com/gmail/v1/users/agency%40example.com/profile' => Http::response([
            'emailAddress' => 'agency@example.com',
        ]),
    ]);

    $result = app(GoogleWorkspaceClient::class)->testConnection();

    expect($result['success'])->toBeTrue()
        ->and($result['message'])->toContain('agency@example.com');
});

test('google email channel sends accents in the subject and the stored attachment', function () {
    Cache::flush();
    Storage::fake('local');

    config([
        'google_workspace.client_id' => 'google-client',
        'google_workspace.client_secret' => 'google-secret',
        'google_workspace.delegated_user' => 'agency@example.com',
        'google_workspace.refresh_token' => 'refresh-token',
    ]);

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'google-token', 'expires_in' => 3600]),
        'https://gmail.googleapis.com/gmail/v1/users/agency%40example.com/messages/send' => Http::response(['id' => 'gmail-1']),
    ]);

    Storage::disk('local')->put('communications/auth.pdf', 'PDF-BYTES');
    $communication = new Communication(['recipient_email' => 'to@example.com', 'subject' => 'Autorización — résumé', 'body' => 'Hello']);
    $communication->setRelation('attachments', collect([
        new \App\Models\CommunicationAttachment(['original_name' => 'auth.pdf', 'stored_path' => 'communications/auth.pdf', 'disk' => 'local', 'mime_type' => 'application/pdf']),
    ]));

    $result = app(GoogleEmailChannel::class)->send($communication);

    expect($result->success)->toBeTrue();

    Http::assertSent(function ($request) {
        if (! str_ends_with($request->url(), '/messages/send')) {
            return true;
        }
        $mime = base64_decode(strtr($request['raw'], '-_', '+/'));

        return str_contains($mime, 'To: to@example.com')
            && str_contains($mime, 'filename=auth.pdf')
            && str_contains($mime, '=?utf-8?')            // subject is RFC 2047 encoded, not raw 8-bit
            && ! str_contains($mime, 'Autorización');
    });
});

test('google email channel reports a missing attachment and a bad recipient instead of sending', function () {
    Cache::flush();
    Storage::fake('local');
    Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['access_token' => 't', 'expires_in' => 3600])]);
    config([
        'google_workspace.client_id' => 'c', 'google_workspace.client_secret' => 's',
        'google_workspace.delegated_user' => 'agency@example.com', 'google_workspace.refresh_token' => 'r',
    ]);

    $missing = new Communication(['recipient_email' => 'to@example.com', 'subject' => 'x', 'body' => 'y']);
    $missing->setRelation('attachments', collect([
        new \App\Models\CommunicationAttachment(['original_name' => 'gone.pdf', 'stored_path' => 'nope.pdf', 'disk' => 'local', 'mime_type' => 'application/pdf']),
    ]));
    $bad = new Communication(['recipient_email' => "not an address\r\nBcc: evil@example.com", 'subject' => 'x', 'body' => 'y']);
    $bad->setRelation('attachments', collect());

    expect(app(GoogleEmailChannel::class)->send($missing)->success)->toBeFalse()
        ->and(app(GoogleEmailChannel::class)->send($bad)->success)->toBeFalse();
    Http::assertNotSent(fn ($request) => str_ends_with($request->url(), '/messages/send'));
});

test('google inbound sync reads html-only mail', function () {
    Cache::flush();
    config([
        'google_workspace.client_id' => 'c', 'google_workspace.client_secret' => 's',
        'google_workspace.delegated_user' => 'agency@example.com', 'google_workspace.refresh_token' => 'r',
    ]);
    $html = rtrim(strtr(base64_encode('<p>Hello &amp; <b>welcome</b></p>'), '+/', '-_'), '=');
    $base = 'https://gmail.googleapis.com/gmail/v1/users/agency%40example.com/messages';

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 't', 'expires_in' => 3600]),
        $base.'/m1*' => Http::response(['payload' => ['headers' => [['name' => 'From', 'value' => 'a@b.com'], ['name' => 'Subject', 'value' => 'Hi']], 'parts' => [['mimeType' => 'text/html', 'body' => ['data' => $html]]]]]),
        $base.'*' => Http::response(['messages' => [['id' => 'm1']]]),
    ]);

    expect(app(GoogleWorkspaceClient::class)->listInboundMessages()[0]['body'])->toBe('Hello & welcome');
});

test('google inbound sync logs the google error instead of failing silently', function () {
    Cache::flush();
    config([
        'google_workspace.client_id' => 'c', 'google_workspace.client_secret' => 's',
        'google_workspace.delegated_user' => 'agency@example.com', 'google_workspace.refresh_token' => 'r',
    ]);
    $base = 'https://gmail.googleapis.com/gmail/v1/users/agency%40example.com/messages';

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 't', 'expires_in' => 3600]),
        $base.'*' => Http::response(['error' => ['message' => 'Gmail API has not been used in project 1']], 403),
    ]);
    Log::shouldReceive('warning')->once()->withArgs(fn ($m) => str_contains($m, 'has not been used'));
    expect(app(GoogleWorkspaceClient::class)->listInboundMessages())->toBe([]);
});
