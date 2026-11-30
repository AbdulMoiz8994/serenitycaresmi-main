<?php

namespace Database\Seeders;

use App\Models\BillingClaimAudit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Strip the remaining MICH artifacts off DHS Home Help claims.
 *
 * Every demo claim was cloned from one 837P/MICH template, so all DHS claims
 * inherited an "837P-…" invoice number (837P is the MICH EDI professional-claim
 * format — a Home Help invoice, emailed to the ASW, must not carry it), and a
 * couple still held a MICH service_code / unit count. DHS is days-based, so it
 * has neither.
 *
 * Renames DHS invoice numbers 837P-… → HH-… (same sequence, program-correct
 * prefix) and nulls any stray service_code / units on DHS claims. Dollar fields
 * are untouched, so billed / collected stay reconciled. Idempotent.
 */
class DhsInvoiceCleanupSeeder extends Seeder
{
    public function run(): void
    {
        $dhs = BillingClaimAudit::query()
            ->whereYear('billing_period', 2026)
            ->where('program_type', BillingClaimAudit::PROGRAM_DHS)
            ->get();

        $renamed = 0;
        $unitsCleared = 0;

        foreach ($dhs as $claim) {
            if ($claim->service_code !== null || $claim->units !== null) {
                $claim->service_code = null;
                $claim->units = null;
                $unitsCleared++;
            }

            if (is_string($claim->claim_number) && Str::startsWith($claim->claim_number, '837P-')) {
                $claim->claim_number = 'HH-'.Str::after($claim->claim_number, '837P-');
                $renamed++;
            }

            if ($claim->isDirty()) {
                $claim->save();
            }
        }

        $this->command?->info("DhsInvoiceCleanup — invoice # renamed: {$renamed} · units cleared: {$unitsCleared}.");
    }
}
