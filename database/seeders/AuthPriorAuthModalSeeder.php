<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Increment 2 of the Authorization-tab feature: give "Request Prior
 * Authorization" an editable email pop-up (mirroring the Time & Task one) whose
 * Send logs the request in-app as a ClientRequest (STATUS_SENT) — nothing is
 * emailed. Adds:
 *   - route  clients.request-prior-auth
 *   - ClientController::requestPriorAuthEmail (clone of requestTimeTaskSheet,
 *     PriorAuthorization template, logged in-app, no hard email guard)
 *   - authorization.blade: paOpen state, $paTpl, button opens modal, and a
 *     Prior Authorization modal cloned verbatim from the Time & Task modal.
 *
 * Idempotent; every replacement is tracked so a missed anchor is reported.
 */
class AuthPriorAuthModalSeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $base = base_path();

        // ---- 1. route -------------------------------------------------------
        $rt = $base.'/routes/web.php';
        $rc = file_get_contents($rt);
        if (strpos($rc, 'clients.request-prior-auth') === false) {
            $anchor = "->name('clients.request-time-task')->whereNumber('id')->middleware('permission:edit_clients');";
            $new = $anchor."\n    Route::post('/clients/{id}/request-prior-auth', [\\App\\Http\\Controllers\\ClientController::class, 'requestPriorAuthEmail'])->name('clients.request-prior-auth')->whereNumber('id')->middleware('permission:edit_clients');";
            $rc = $this->rep($rc, $anchor, $new);
            file_put_contents($rt, $rc);
        } else {
            $this->info('route already present');
        }

        // ---- 2. controller method ------------------------------------------
        $ctl = $base.'/app/Http/Controllers/ClientController.php';
        $cc = file_get_contents($ctl);
        if (strpos($cc, 'function requestPriorAuthEmail') === false) {
            $anchor = '    public function requestTimeTaskSheet($id, Request $request)';
            $method = <<<'PHP'
    public function requestPriorAuthEmail($id, Request $request)
    {
        $client = Client::withoutGlobalScopes()->with(['contacts'])->findOrFail($id);
        $this->authorize('update', $client);

        $program = $client->program_label;
        $worker = $program === 'DHS' ? $client->aswContact() : $client->caseCoordinator();
        $recipientRole = $program === 'DHS' ? 'Adult Services Worker' : 'Case Coordinator';
        $recipientEmail = $request->input('recipient_email') ?: optional($worker)->email;

        $rendered = \App\Support\PriorAuthorizationRequestEmailTemplate::renderFor(
            $client,
            optional($worker)->name,
            $recipientRole,
            $request->input('subject'),
            $request->input('body'),
        );

        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? ''));

        \App\Models\ClientRequest::create([
            'organization_id' => $client->organization_id,
            'client_id' => $client->id,
            'coordinator_id' => $worker?->id,
            'template' => 'PriorAuthRequest',
            'method' => 'Email',
            'delivery_method' => 'email',
            'recipient_type' => $program === 'DHS' ? 'asw' : 'case_coordinator',
            'recipient_email' => $recipientEmail ?: null,
            'subject' => $rendered['subject'],
            'body_snapshot' => $rendered['body'],
            'status' => \App\Models\ClientRequest::STATUS_SENT,
            'sent_at' => now(),
            'sent_by' => $request->user()?->id,
            'notes' => "Prior Authorization request for {$name}.".($recipientEmail ? " To {$recipientRole} <{$recipientEmail}>." : " {$recipientRole} — no email on file.").' Logged in-app — recorded on the client chart; no external email is sent in this demo.',
        ]);

        return back()->with('success', "Prior Authorization request logged for {$name}".($worker && $worker->name ? " · {$recipientRole} {$worker->name}" : '').'. Recorded in the activity log; no email is sent in the demo.');
    }


PHP;
            $cc = $this->rep($cc, $anchor, $method.$anchor);
            file_put_contents($ctl, $cc);
        } else {
            $this->info('controller method already present');
        }

        // ---- 3. blade -------------------------------------------------------
        $ab = $base.'/resources/views/pages/clients/tabs/authorization.blade.php';
        $a = file_get_contents($ab);

        // 3a. Alpine state
        $a = $this->rep($a, 'changeProgramOpen: false }', 'changeProgramOpen: false, paOpen: false }');

        // 3b. $paTpl next to $ttTpl
        $ttTplLine = '$ttTpl    = \App\Support\TimeTaskRequestEmailTemplate::renderFor($client, optional($ttWorker)->name, $ttRole);';
        $a = $this->rep($a, $ttTplLine, $ttTplLine."\n            ".'$paTpl    = \App\Support\PriorAuthorizationRequestEmailTemplate::renderFor($client, optional($ttWorker)->name, $ttRole);');

        // 3c. PA button: open modal instead of posting
        $a = $this->rep($a,
            '<form method="POST" action="{{ route(\'clients.onboarding.request-pa\', $client->id) }}" class="mt-2">',
            '<form method="POST" action="{{ route(\'clients.onboarding.request-pa\', $client->id) }}" class="mt-2" x-on:submit.prevent="paOpen = true">');

        // 3d. clone the Time & Task modal into a Prior Authorization modal
        if (strpos($a, 'x-show="paOpen"') === false) {
            $pos = strpos($a, 'x-show="ttOpen"');
            $tplOpen = $pos !== false ? strrpos(substr($a, 0, $pos), '<template x-teleport="body">') : false;
            $stagePos = $pos !== false ? strpos($a, 'Stage request</button>', $pos) : false;
            $tplClose = $stagePos !== false ? strpos($a, '</template>', $stagePos) : false;
            if ($tplOpen !== false && $tplClose !== false) {
                $tplClose += strlen('</template>');
                $pa = substr($a, $tplOpen, $tplClose - $tplOpen);
                $pa = str_replace('x-show="ttOpen"', 'x-show="paOpen"', $pa);
                $pa = str_replace('@click="ttOpen = false"', '@click="paOpen = false"', $pa);
                $pa = str_replace("route('clients.request-time-task', \$client->id)", "route('clients.request-prior-auth', \$client->id)", $pa);
                $pa = str_replace('Request updated Time &amp; Task sheet</h3>', 'Request Prior Authorization</h3>', $pa);
                $pa = str_replace("{{ \$ttTpl['subject'] }}", "{{ \$paTpl['subject'] }}", $pa);
                $pa = str_replace("{{ \$ttTpl['body'] }}", "{{ \$paTpl['body'] }}", $pa);
                $pa = str_replace('Staged as a draft — nothing sends until email delivery is configured. The template lives in Settings → Time &amp; Task sheet request email.', 'Logged in-app — recorded on the chart and synced to the Prior Authorization tab. No external email is sent in this demo. The template lives in Settings → Prior Authorization request email.', $pa);
                $pa = str_replace('@if(!$ttWorker || !$ttWorker->email) disabled @endif', '', $pa);
                $pa = str_replace("{{ (!\$ttWorker || !\$ttWorker->email) ? 'bg-[#cbd5e1] cursor-not-allowed' : 'bg-[#2563eb] hover:bg-[#1d4ed8]' }}", 'bg-[#2563eb] hover:bg-[#1d4ed8]', $pa);
                $pa = str_replace('Stage request</button>', 'Send &amp; log</button>', $pa);
                $a = str_replace('{{-- Change Program / Coverage', $pa."\n\n                {{-- Change Program / Coverage", $a);
                $this->applied++;
                $this->info('PA modal cloned and inserted');
            } else {
                $this->missed[] = 'PA modal clone (boundaries not found)';
            }
        } else {
            $this->info('PA modal already present');
        }

        file_put_contents($ab, $a);

        $this->report();
    }

    private function rep(string $haystack, string $search, string $replace): string
    {
        if (strpos($haystack, $search) !== false) {
            $this->applied++;

            return str_replace($search, $replace, $haystack);
        }
        $this->missed[] = substr($search, 0, 55);

        return $haystack;
    }

    private function info(string $m): void
    {
        $this->command?->info($m);
    }

    private function report(): void
    {
        $this->command?->info("Applied {$this->applied} change(s).");
        if ($this->missed) {
            $this->command?->warn('MISSED '.count($this->missed).':');
            foreach ($this->missed as $m) {
                $this->command?->warn('   - '.$m);
            }
        }
    }
}
