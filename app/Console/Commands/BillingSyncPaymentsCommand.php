<?php

namespace App\Console\Commands;

use App\Models\BankConnection;
use App\Services\Billing\BankFeedService;
use App\Services\Billing\ClaimMdEraSyncService;
use Illuminate\Console\Command;

/**
 * Pulls Claim.MD EOBs (ERA) and Plaid bank transactions. Each source runs only
 * when its credentials are set.
 */
class BillingSyncPaymentsCommand extends Command
{
    protected $signature = 'billing:sync-payments';

    protected $description = 'Sync Claim.MD EOBs and Plaid bank transactions';

    public function handle(ClaimMdEraSyncService $era, BankFeedService $bank): int
    {
        $r = $era->sync();
        $this->line($r['message']);

        if ($bank->plaidConfigured()) {
            foreach (BankConnection::where('status', 'active')->where('provider', 'plaid')->get() as $conn) {
                try {
                    $this->line($bank->syncPlaid($conn)['message']);
                } catch (\Throwable $e) {
                    $this->warn('Plaid ('.$conn->institution.'): '.$e->getMessage());
                }
            }
        } else {
            $this->line('Plaid isn\'t set up yet.');
        }

        return self::SUCCESS;
    }
}
