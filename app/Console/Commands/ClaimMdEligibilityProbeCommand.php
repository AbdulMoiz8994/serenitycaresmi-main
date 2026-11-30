<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Services\Eligibility\ClaimMdEligibilityService;
use Illuminate\Console\Command;

/**
 * One real Claim.MD eligibility check for one client, printed so we can confirm the request fields and the shape
 * of Claim.MD's reply. Saves nothing on the chart unless --save is given.
 */
class ClaimMdEligibilityProbeCommand extends Command
{
    protected $signature = 'eligibility:claimmd-probe {client : Client id} {--show : Print the raw reply (contains member data)} {--save : Also save the result on the chart}';

    protected $description = 'Run one Claim.MD eligibility check for a client and show what came back (nothing is saved unless --save).';

    public function handle(ClaimMdEligibilityService $service): int
    {
        $client = Client::withoutGlobalScopes()->find((int) $this->argument('client'));

        if (! $client) {
            $this->error('No such client.');

            return self::FAILURE;
        }

        $this->info('Client #'.$client->id.' · plan: '.($client->mco_name ?: '—').' · payer ID: '.($service->payerId($client) ?: '— none —'));
        $this->line('Request fields sent: '.implode(', ', array_keys($service->requestFor($client))).' (+ AccountKey)');

        $result = $service->verify($client);

        $this->line('Result: '.$result['status'].($result['ok'] ? '' : ' (not ok)').' — '.$result['message']);

        if (is_array($result['payload'])) {
            $this->line('Reply fields: '.implode(', ', array_slice(array_keys($result['payload']), 0, 25)));
        }

        if ($this->option('show')) {
            $this->line(mb_substr(json_encode($result['payload'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '(no reply)', 0, 4000));
        }

        if ($this->option('save') && ! in_array($result['status'], ['not_connected', ClaimMdEligibilityService::STATUS_NO_PAYER], true)) {
            $service->applyToClient($client, $result, null);
            $this->info('Saved on the chart.');
        }

        return self::SUCCESS;
    }
}
