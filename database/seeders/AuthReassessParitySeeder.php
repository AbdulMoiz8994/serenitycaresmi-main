<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Parity fix for the "Request updated authorization" (reassessment) flow:
 * drop the "No coordinator email on file" hard guard, log the request in-app
 * (STATUS_SENT) with the same "no external email is sent" wording, and make the
 * coordinator references null-safe so it works even with no worker on file.
 * Controller-only (requestReassessment).
 */
class AuthReassessParitySeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $ctl = base_path('app/Http/Controllers/ClientController.php');
        $cc = file_get_contents($ctl);

        // 1. remove the hard email guard
        $guard = '        if (! $coord || empty($coord->email)) {'."\n"
            .'            return back()->with(\'warning\', \'No coordinator email on file — add a case coordinator (or ASW) with an email on the chart so the request can be addressed.\');'."\n"
            .'        }'."\n";
        $cc = $this->rep($cc, $guard, '');

        // 2. null-safe coordinator id
        $cc = $this->rep($cc,
            '            \'coordinator_id\' => $coord->id,'."\n".'            \'template\' => \'Reassessment\',',
            '            \'coordinator_id\' => optional($coord)->id,'."\n".'            \'template\' => \'Reassessment\',');

        // 3. null-safe recipient email (Reassessment block)
        $cc = $this->rep($cc,
            '            \'recipient_email\' => $coord->email,'."\n".'            \'subject\' => $rendered[\'subject\'],',
            '            \'recipient_email\' => optional($coord)->email,'."\n".'            \'subject\' => $rendered[\'subject\'],');

        // 4. status -> SENT + logged-in-app note
        $statusBlock = '            \'status\' => \App\Models\ClientRequest::STATUS_DRAFT,'."\n"
            .'            \'sent_by\' => $request->user()?->id,'."\n"
            .'            \'notes\' => "Reassessment / updated-authorization request for {$name}. To {$coord->name} <{$coord->email}>.".$ccNote.\' Staged as a draft — nothing sends until email delivery is configured.\',';
        $statusBlockNew = '            \'status\' => \App\Models\ClientRequest::STATUS_SENT,'."\n"
            .'            \'sent_at\' => now(),'."\n"
            .'            \'sent_by\' => $request->user()?->id,'."\n"
            .'            \'notes\' => "Reassessment / updated-authorization request for {$name}.".($coord ? " To {$coord->name} <{$coord->email}>." : \'\').$ccNote.\' Logged in-app — recorded on the client chart; no external email is sent in this demo.\',';
        $cc = $this->rep($cc, $statusBlock, $statusBlockNew);

        // 5. success message
        $ret = '        return back()->with(\'success\', "Reassessment request staged as a draft to {$coord->name}".($ccEmail ? " (CC {$ccEmail})" : \'\').\'. Nothing sends until email delivery is set up.\');';
        $retNew = '        return back()->with(\'success\', "Reassessment request logged for {$name}".($coord ? " · {$coord->name}" : \'\').($ccEmail ? " (CC {$ccEmail})" : \'\').\'. Recorded in the activity log; no email is sent in the demo.\');';
        $cc = $this->rep($cc, $ret, $retNew);

        file_put_contents($ctl, $cc);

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
