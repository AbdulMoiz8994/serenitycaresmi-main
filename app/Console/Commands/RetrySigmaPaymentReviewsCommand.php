<?php

namespace App\Console\Commands;

use App\Services\SigmaBulkImportService;
use Illuminate\Console\Command;

/**
 * Re-match open Sigma "Couldn't match" rows after matcher improvements
 * or after ASHA invoice numbers were saved onto bills.
 */
class RetrySigmaPaymentReviewsCommand extends Command
{
    protected $signature = 'billing:retry-sigma-reviews
                            {--org= : Limit to one organization id}
                            {--source=sigma : Remittance source key}';

    protected $description = 'Re-run Sigma payment matching on open Couldn\'t match rows (posts unique hits only)';

    public function handle(SigmaBulkImportService $matcher): int
    {
        $org = $this->option('org');
        $orgId = $org !== null && $org !== '' ? (int) $org : null;
        $source = (string) $this->option('source') ?: 'sigma';

        $result = $matcher->retryOpenReviews($orgId, $source);
        $this->info($result['message']);
        $this->line('Reviewed: '.$result['reviewed'].' · Posted: '.$result['posted'].' · Still open: '.$result['still_open']);

        return self::SUCCESS;
    }
}
