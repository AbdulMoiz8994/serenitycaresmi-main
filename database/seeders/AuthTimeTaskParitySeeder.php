<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Follow-up: bring the Time & Task sheet request flow to parity with the Prior
 * Authorization one — "Send & log" wording, logged in-app (STATUS_SENT), and no
 * hard email guard so it can be recorded even when there is no worker email.
 * Patches ClientController::requestTimeTaskSheet and the T&T modal in
 * authorization.blade.php. Every anchor is now unique because the Prior Auth
 * clone already carries the new wording.
 */
class AuthTimeTaskParitySeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $base = base_path();

        // ---- controller -----------------------------------------------------
        $ctl = $base.'/app/Http/Controllers/ClientController.php';
        $cc = file_get_contents($ctl);

        // 1. drop the "no email on file" hard guard
        $guard = '        if (! $recipientEmail) {'."\n"
            .'            return back()->with(\'warning\', "No {$recipientRole} email on file — add one on the chart before requesting the Time & Task sheet.");'."\n"
            .'        }'."\n";
        $cc = $this->rep($cc, $guard, '');

        // 2. status -> SENT + logged-in-app note (T&T-unique block)
        $statusBlock = '            \'status\' => \App\Models\ClientRequest::STATUS_DRAFT,'."\n"
            .'            \'sent_by\' => $request->user()?->id,'."\n"
            .'            \'notes\' => "Updated Time & Task sheet request for {$name}. To {$recipientRole} <{$recipientEmail}>."'."\n"
            .'                .\' Staged as a draft — nothing sends until email delivery is configured.\',';
        $statusBlockNew = '            \'status\' => \App\Models\ClientRequest::STATUS_SENT,'."\n"
            .'            \'sent_at\' => now(),'."\n"
            .'            \'sent_by\' => $request->user()?->id,'."\n"
            .'            \'notes\' => "Time & Task sheet request for {$name}.".($recipientEmail ? " To {$recipientRole} <{$recipientEmail}>." : " {$recipientRole} — no email on file.").\' Logged in-app — recorded on the client chart; no external email is sent in this demo.\',';
        $cc = $this->rep($cc, $statusBlock, $statusBlockNew);

        // 3. success message
        $ret = '        return back()->with(\'success\', "Time & Task sheet request staged as a draft to {$recipientRole}".($worker?->name ? " ({$worker->name})" : \'\').\'. Nothing sends until email delivery is set up.\');';
        $retNew = '        return back()->with(\'success\', "Time & Task sheet request logged for {$name}".($worker && $worker->name ? " · {$recipientRole} {$worker->name}" : \'\').\'. Recorded in the activity log; no email is sent in the demo.\');';
        $cc = $this->rep($cc, $ret, $retNew);

        file_put_contents($ctl, $cc);

        // ---- blade (T&T modal) ---------------------------------------------
        $ab = $base.'/resources/views/pages/clients/tabs/authorization.blade.php';
        $a = file_get_contents($ab);

        // helper text
        $a = $this->rep($a,
            'Staged as a draft — nothing sends until email delivery is configured. The template lives in Settings → Time &amp; Task sheet request email.',
            'Logged in-app — recorded on the chart and synced to the activity log. No external email is sent in this demo. The template lives in Settings → Time &amp; Task sheet request email.');

        // remove disabled guard
        $a = $this->rep($a, '@if(!$ttWorker || !$ttWorker->email) disabled @endif', '');

        // solid blue button (drop the greyed-out state)
        $a = $this->rep($a,
            '{{ (!$ttWorker || !$ttWorker->email) ? \'bg-[#cbd5e1] cursor-not-allowed\' : \'bg-[#2563eb] hover:bg-[#1d4ed8]\' }}',
            'bg-[#2563eb] hover:bg-[#1d4ed8]');

        // button label
        $a = $this->rep($a, 'Stage request</button>', 'Send &amp; log</button>');

        file_put_contents($ab, $a);

        $this->command?->info("Applied {$this->applied} change(s).");
        if ($this->missed) {
            $this->command?->warn('MISSED '.count($this->missed).':');
            foreach ($this->missed as $m) {
                $this->command?->warn('   - '.$m);
            }
        }
    }

    private function rep(string $haystack, string $search, string $replace): string
    {
        if (strpos($haystack, $search) !== false) {
            $this->applied++;

            return str_replace($search, $replace, $haystack);
        }
        $this->missed[] = substr($search, 0, 50);

        return $haystack;
    }
}
