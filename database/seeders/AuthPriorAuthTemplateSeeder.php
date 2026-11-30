<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Increment 1 of the Authorization-tab feature: add an admin-editable
 * "Prior Authorization request email" template, mirroring the existing
 * Time & Task sheet request email. Creates:
 *   - app/Support/PriorAuthorizationRequestEmailTemplate.php  (copy + patch)
 *   - resources/views/pages/settings/prior-auth-request-email.blade.php (copy + patch)
 *   - SettingsController::priorAuthRequestEmail / updatePriorAuthRequestEmail
 *   - routes settings.prior-auth-request-email(.update)
 *   - a nav card on settings/index
 *
 * Idempotent + reports every applied/missed replacement so a silent anchor
 * miss is visible in the seeder output.
 */
class AuthPriorAuthTemplateSeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $base = base_path();

        // 1. Support class -----------------------------------------------------
        $src = $base.'/app/Support/TimeTaskRequestEmailTemplate.php';
        $dst = $base.'/app/Support/PriorAuthorizationRequestEmailTemplate.php';
        if (is_file($src)) {
            $c = file_get_contents($src);
            $c = $this->rep($c, 'class TimeTaskRequestEmailTemplate', 'class PriorAuthorizationRequestEmailTemplate');
            $c = $this->rep($c, "SETTING_KEY = 'authorization.time_task_request_email'", "SETTING_KEY = 'authorization.prior_auth_request_email'");
            $c = $this->rep($c, "return 'Updated Time & Task sheet request — {client_name}';", "return 'Prior Authorization request — {client_name}';");
            $c = $this->rep($c, '."Could you please send us an updated Time & Task sheet for {client_name}? "', '."I am writing to request prior authorization for {client_name}. "');
            $c = $this->rep($c, '."We want to keep our records and services current with the latest authorized tasks and hours.\n\n"', '."Could you please initiate or confirm the prior authorization we need to begin or continue services? Let me know what documentation you require from us.\n\n"');
            $c = $this->rep($c, '."If there have been any changes to the authorized services, please include those as well. "', '."If a renewal or an updated authorization is required, please advise on the authorized units and effective dates. "');
            file_put_contents($dst, $c);
            $this->command?->info('Support class -> '.(is_file($dst) ? 'written' : 'FAIL'));
        } else {
            $this->command?->warn('MISSING source support class');
        }

        // 2. Settings blade ----------------------------------------------------
        $bsrc = $base.'/resources/views/pages/settings/time-task-request-email.blade.php';
        $bdst = $base.'/resources/views/pages/settings/prior-auth-request-email.blade.php';
        if (is_file($bsrc)) {
            $b = file_get_contents($bsrc);
            $b = $this->rep($b, "route('settings.time-task-request-email.update')", "route('settings.prior-auth-request-email.update')");
            $b = $this->rep($b, '>Time & Task sheet request email</span>', '>Prior Authorization request email</span>');
            $b = $this->rep($b, '>Time &amp; Task sheet request email</h1>', '>Prior Authorization request email</h1>');
            $b = $this->rep($b, 'an updated Time &amp; Task sheet (DHS) or updated authorization (MICH) from the worker on file', 'prior authorization from the worker on file (ASW for DHS, Case Coordinator for MICH)');
            file_put_contents($bdst, $b);
            $this->command?->info('Settings blade -> '.(is_file($bdst) ? 'written' : 'FAIL'));
        } else {
            $this->command?->warn('MISSING source settings blade');
        }

        // 3. SettingsController methods ----------------------------------------
        $ctl = $base.'/app/Http/Controllers/SettingsController.php';
        $cc = file_get_contents($ctl);
        if (strpos($cc, 'function priorAuthRequestEmail') === false) {
            $anchor = "    public function liveInExemptionEmail()";
            $methods = "    public function priorAuthRequestEmail()\n"
                ."    {\n"
                ."        return view('pages.settings.prior-auth-request-email', [\n"
                ."            'title' => 'Prior Authorization request email',\n"
                ."            'subject' => \\App\\Support\\PriorAuthorizationRequestEmailTemplate::subjectTemplate(),\n"
                ."            'body' => \\App\\Support\\PriorAuthorizationRequestEmailTemplate::bodyTemplate(),\n"
                ."        ]);\n"
                ."    }\n\n"
                ."    public function updatePriorAuthRequestEmail(\\Illuminate\\Http\\Request \$request)\n"
                ."    {\n"
                ."        \$validated = \$request->validate([\n"
                ."            'subject' => ['required', 'string', 'max:250'],\n"
                ."            'body' => ['required', 'string', 'max:5000'],\n"
                ."        ]);\n\n"
                ."        \\App\\Support\\PriorAuthorizationRequestEmailTemplate::save(\$validated['subject'], \$validated['body']);\n\n"
                ."        return redirect()\n"
                ."            ->route('settings.prior-auth-request-email')\n"
                ."            ->with('success', 'Prior Authorization request email template saved.');\n"
                ."    }\n\n";
            $cc = $this->rep($cc, $anchor, $methods.$anchor);
            file_put_contents($ctl, $cc);
        } else {
            $this->command?->info('SettingsController already patched');
        }

        // 4. routes ------------------------------------------------------------
        $rt = $base.'/routes/web.php';
        $rc = file_get_contents($rt);
        if (strpos($rc, 'settings.prior-auth-request-email') === false) {
            $anchor = "->name('settings.time-task-request-email.update');";
            $newroutes = $anchor."\n"
                ."    Route::get('/settings/prior-auth-request-email', [\\App\\Http\\Controllers\\SettingsController::class, 'priorAuthRequestEmail'])->name('settings.prior-auth-request-email');\n"
                ."    Route::post('/settings/prior-auth-request-email', [\\App\\Http\\Controllers\\SettingsController::class, 'updatePriorAuthRequestEmail'])->name('settings.prior-auth-request-email.update');";
            $rc = $this->rep($rc, $anchor, $newroutes);
            file_put_contents($rt, $rc);
        } else {
            $this->command?->info('routes already patched');
        }

        // 5. settings/index nav card ------------------------------------------
        $idx = $base.'/resources/views/pages/settings/index.blade.php';
        $ic = file_get_contents($idx);
        if (strpos($ic, 'settings.prior-auth-request-email') === false) {
            $anchor = '<a href="{{ route(\'settings.live-in-exemption-email\') }}"';
            $card = '<a href="{{ route(\'settings.prior-auth-request-email\') }}" class="rounded-2xl border border-[#e2e8f0] bg-white p-4 shadow-sm hover:border-[#c7d7ee] hover:shadow-md transition-all">'."\n"
                .'                <p class="text-sm font-black text-[#1e293b]">Prior Authorization request email</p>'."\n"
                .'                <p class="text-xs text-[#64748b] mt-1 font-semibold leading-relaxed">Edit the email that requests prior authorization from the worker on file (ASW for DHS, Case Coordinator for MICH).</p>'."\n"
                .'            </a>'."\n\n"
                .'            ';
            $ic = $this->rep($ic, $anchor, $card.$anchor);
            file_put_contents($idx, $ic);
        } else {
            $this->command?->info('nav card already present');
        }

        // report ---------------------------------------------------------------
        $this->command?->info("Applied {$this->applied} replacement(s).");
        if ($this->missed) {
            $this->command?->warn("MISSED ".count($this->missed).":");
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
        $this->missed[] = substr($search, 0, 60);

        return $haystack;
    }
}
