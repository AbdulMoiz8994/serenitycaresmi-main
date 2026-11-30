<?php

namespace App\Jobs;

use App\Models\Client;
use App\Services\Eligibility\EligibilityProvider;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** A small batch of eligibility checks (the Eligibility page's "Check all" splits the list into these). */
class RunEligibilityChecksJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    /** @param  list<int>  $clientIds */
    public function __construct(public array $clientIds, public ?int $userId = null) {}

    public function handle(): void
    {
        $provider = EligibilityProvider::resolve();

        if (! $provider) {
            return;
        }

        foreach ($this->clientIds as $id) {
            $client = Client::withoutGlobalScopes()->find($id);

            if (! $client) {
                continue;
            }

            try {
                $result = $provider->verify($client);

                if (EligibilityProvider::wasChecked($result)) {
                    $provider->applyToClient($client, $result, $this->userId);
                }
            } catch (\Throwable $e) {
                report($e);
            }

            usleep(400_000); // be gentle with the clearinghouse
        }
    }
}
