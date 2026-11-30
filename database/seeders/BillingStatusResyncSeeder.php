<?php

namespace Database\Seeders;

use App\Models\BillingClaimAudit;
use Illuminate\Database\Seeder;

/**
 * After BillingStatusPatchSeeder rewrites the model's status maps, re-derive the
 * stored claim_status column from each row's billing_status so the persisted
 * macro status matches the new buckets (Not Submitted / Awaiting payment / On
 * hold / Paid / Rejected). Payroll-safe: only claim_status is touched, via
 * saveQuietly (no events, no hours/rates/amounts changed).
 *
 * MUST run in a SEPARATE artisan process from the patch seeder so the freshly
 * patched model class is loaded.
 */
class BillingStatusResyncSeeder extends Seeder
{
    public function run(): void
    {
        $counts = [];
        $touched = 0;

        BillingClaimAudit::query()
            ->withoutGlobalScopes()
            ->orderBy('id')
            ->chunkById(200, function ($rows) use (&$counts, &$touched) {
                foreach ($rows as $row) {
                    $before = $row->claim_status;
                    $row->syncClaimStatusFromBillingStatus();
                    if ($row->isDirty('claim_status')) {
                        $row->saveQuietly();
                        $touched++;
                    }
                    $eff = $row->effectiveClaimStatus();
                    $counts[$eff] = ($counts[$eff] ?? 0) + 1;
                }
            });

        $this->command?->info("Resync — updated {$touched} claim_status values");
        foreach ($counts as $status => $n) {
            $this->command?->info("  bucket {$status} = {$n}");
        }
    }
}
