<?php

namespace App\Console\Commands;

use App\Models\Conversation;
use App\Services\Inbox\ConversationService;
use App\Services\Inbox\MailboxService;
use Illuminate\Console\Command;

class InboxSyncCommand extends Command
{
    protected $signature = 'inbox:sync';

    protected $description = 'Inbox + Messages: pull Gmail, due email follow-ups, refresh conversations and flag unanswered "Waiting on them"';

    public function handle(MailboxService $mail, ConversationService $conv): int
    {
        $r = $mail->sync(null);
        $this->info('Gmail: '.($r['error'] ?: $r['messages'].' message(s), '.$r['labels'].' label(s)').' · '.$r['imported'].' logged email(s) imported');
        $this->info('Email follow-ups due: '.$mail->dueFollowUps());
        $conv->refresh(null);
        // "Waiting on them" with no answer after N hours → back to "Needs a reply" so someone follows up.
        $hours = (int) config('inbox.followup_hours', 48);
        $n = 0;
        foreach (Conversation::query()->where('status', 'wait')->whereNull('followup_sent_at')->where('status_changed_at', '<', now()->subHours($hours))->get() as $c) {
            $c->forceFill(['status' => 'need', 'status_changed_at' => now(), 'followup_sent_at' => now(), 'expect_note' => 'No answer in '.intdiv($hours, 24).' days — follow up'])->save();
            $n++;
        }
        $this->info('Messages: '.$n.' waiting conversation(s) moved back to Needs a reply');

        return self::SUCCESS;
    }
}
