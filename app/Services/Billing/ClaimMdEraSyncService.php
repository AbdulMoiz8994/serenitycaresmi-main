<?php

namespace App\Services\Billing;

use App\Services\SigmaBulkImportService;
use Illuminate\Support\Facades\Cache;

/**
 * Claim.MD EOB (ERA / 835) auto-sync for MICH / ICO and DAAA claims.
 *
 * Pulls ERA data from Claim.MD and posts each paid claim line through the same
 * matcher as the Sigma import (claim # first, then member / name + amount).
 * Lines it can't place land in Payments → "Couldn't match".
 * Runs only when the Claim.MD account key is saved; otherwise it does nothing.
 */
class ClaimMdEraSyncService
{
    public function __construct(
        protected ClaimMdClient $claimMd,
        protected SigmaBulkImportService $matcher,
    ) {}

    public function sync(?int $orgId = null): array
    {
        if (! $this->claimMd->isConfigured()) {
            return ['ok' => false, 'posted' => 0, 'review' => 0, 'message' => 'Claim.MD isn\'t connected yet.'];
        }

        $res = $this->claimMd->eraData();
        if (! $res['ok']) {
            return ['ok' => false, 'posted' => 0, 'review' => 0, 'message' => $res['message']];
        }

        $rows = [];
        $this->collect($res['raw'], $rows, null);
        $result = $rows ? $this->matcher->importRows($rows, $orgId, 'Claim.MD ERA', 'claimmd') : ['posted' => 0, 'review' => 0];
        Cache::forever('billing.claimmd_last_sync', now()->format('M j, g:i A'));

        return ['ok' => true, 'posted' => $result['posted'], 'review' => $result['review'] ?? 0, 'message' => 'Claim.MD: '.$result['posted'].' payment(s) posted, '.($result['review'] ?? 0).' to review.'];
    }

    /**
     * Walk the ERA response and pull one row per paid claim line. Field names
     * follow Claim.MD's JSON ERA (pcn / claimmd_id, total_paid, pat_name,
     * from_dos, check_number); unknown shapes are skipped, never guessed.
     */
    protected function collect($node, array &$rows, ?string $check): void
    {
        if (! is_array($node)) {
            return;
        }
        $check = $node['check_number'] ?? $node['eft_number'] ?? $node['paymentnumber'] ?? $check;

        $paid = $node['total_paid'] ?? $node['ins_paid'] ?? $node['paid_amount'] ?? null;
        $id = $node['pcn'] ?? $node['claimmd_id'] ?? $node['claim_id'] ?? $node['clm_id'] ?? null;
        if ($paid !== null && ($id !== null || isset($node['pat_name']))) {
            $name = $node['pat_name'] ?? trim(($node['pat_name_f'] ?? '').' '.($node['pat_name_l'] ?? ''));
            $rows[] = [
                'client' => $name ?: null,
                'amount' => (float) preg_replace('/[^0-9.\-]/', '', (string) $paid),
                'claim' => $id ? (string) $id : null,
                'period' => $node['from_dos'] ?? $node['dos'] ?? null,
                'reference' => $check,
                'hours' => isset($node['units_paid']) ? round((float) $node['units_paid'] / 4, 2) : null,
                'paid_on' => $node['paid_date'] ?? $node['check_date'] ?? null,
                'source' => 'Claim.MD',
            ];

            return;
        }
        foreach ($node as $child) {
            $this->collect($child, $rows, $check);
        }
    }
}
