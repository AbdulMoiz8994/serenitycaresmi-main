<?php

use App\Services\Inbox\MailboxService;

beforeEach(function () {
    $this->inboxEnv = [];
    foreach (['INBOX_LIVE_SEND', 'INBOX_EMAIL_LIVE'] as $key) {
        $this->inboxEnv[$key] = [getenv($key), $_ENV[$key] ?? null, $_SERVER[$key] ?? null];
    }
});

afterEach(function () {
    foreach ($this->inboxEnv as $key => [$process, $env, $server]) {
        $process === false ? putenv($key) : putenv($key.'='.$process);
        unset($_ENV[$key], $_SERVER[$key]);
        if ($env !== null) {
            $_ENV[$key] = $env;
        }
        if ($server !== null) {
            $_SERVER[$key] = $server;
        }
    }
});

// Email can go live on its own (INBOX_EMAIL_LIVE) while texts/faxes stay in test mode (INBOX_LIVE_SEND).
function inboxCfg(array $env): array
{
    foreach (['INBOX_LIVE_SEND', 'INBOX_EMAIL_LIVE'] as $k) {
        putenv($k);
        unset($_ENV[$k], $_SERVER[$k]);
    }
    foreach ($env as $k => $v) {
        putenv("$k=$v");
        $_ENV[$k] = $_SERVER[$k] = $v;
    }

    return require config_path('inbox.php');
}

it('keeps email in test mode by default', function () {
    $c = inboxCfg([]);
    expect($c['email_live'])->toBeFalse()->and($c['live_send'])->toBeFalse();
});

it('email follows the old INBOX_LIVE_SEND switch when INBOX_EMAIL_LIVE is unset', function () {
    expect(inboxCfg(['INBOX_LIVE_SEND' => 'true'])['email_live'])->toBeTrue();
});

it('INBOX_EMAIL_LIVE turns email on without turning texts and faxes on', function () {
    $c = inboxCfg(['INBOX_EMAIL_LIVE' => 'true']);
    expect($c['email_live'])->toBeTrue()->and($c['live_send'])->toBeFalse();
});

it('does not transmit email while email_live is off', function () {
    config(['inbox.email_live' => false, 'inbox.live_send' => true]);
    $org = $this->createOrganization();
    $user = $this->createUser(\App\Models\User::ROLE_ADMIN, ['organization_id' => $org->id]);
    $this->mock(\App\Services\Integrations\GoogleWorkspaceClient::class)
        ->shouldNotReceive('gmail');
    $r = app(MailboxService::class)->send($user, ['someone@example.com'], [], 'Hi', 'Body');
    expect($r['test'])->toBeTrue()->and($r['message']->status)->toBe('test');
});
