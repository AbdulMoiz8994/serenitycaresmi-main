<?php

namespace App\Mail;

use App\Services\Integrations\GoogleWorkspaceClient;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * MAIL_MAILER=gmail: Laravel's own mail (2FA codes, welcome, e-sign, payroll, reports) goes out through the
 * same Google connection the Inbox uses, as the connected mailbox. Needs the gmail.send scope.
 * Gmail sends from the connected mailbox whatever From says, so set MAIL_FROM_ADDRESS to that mailbox.
 * Bcc is not supported (Gmail reads recipients from the headers; Symfony strips Bcc from them).
 */
class GmailApiTransport extends AbstractTransport
{
    public function __construct(protected GoogleWorkspaceClient $gmail)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $raw = rtrim(strtr(base64_encode($message->toString()), '+/', '-_'), '=');
        $r = $this->gmail->gmail('post', 'messages/send', ['raw' => $raw]);
        if (! $r['ok']) {
            throw new TransportException('Gmail send failed: '.$r['error']);
        }
    }

    public function __toString(): string
    {
        return 'gmail';
    }
}
