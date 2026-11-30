<?php

namespace Database\Seeders;

use App\Models\BillingClaimAudit;
use Illuminate\Database\Seeder;

/**
 * Populates the new "Not Submitted" bucket with a realistic handful of drafts.
 *
 * These are brand-new rows for the CURRENT open cycle (Aug 2026): claims that
 * have been generated / are ready to bill but have NOT been submitted yet. They
 * are cloned from real July rows (so every NOT NULL column is valid) and then
 * reset to an unbilled, unpaid, not-submitted state.
 *
 * Purely additive — July (110 claims / $281,979 billed / $160,883 collected) is
 * never touched. Idempotent: skips if Aug drafts already exist.
 */
class SeedAugNotSubmittedSeeder extends Seeder
{
    public function run(): void
    {
        $exists = BillingClaimAudit::withoutGlobalScopes()
            ->whereBetween('period_start', ['2026-08-01', '2026-08-31'])
            ->whereIn('billing_status', ['ready_to_bill', 'draft'])
            ->exists();

        if ($exists) {
            $this->command?->info('SeedAugNotSubmitted — Aug drafts already present, skipping.');

            return;
        }

        $sources = BillingClaimAudit::withoutGlobalScopes()
            ->whereBetween('period_start', ['2026-07-01', '2026-07-31'])
            ->where('organization_id', 1)
            ->orderBy('id')
            ->get()
            ->unique('client_id')
            ->values()
            ->take(6);

        if ($sources->isEmpty()) {
            $this->command?->warn('SeedAugNotSubmitted — no July source rows found.');

            return;
        }

        $made = 0;
        foreach ($sources as $i => $src) {
            $c = $src->replicate();

            $c->billing_period = '2026-08-01 00:00:00';
            $c->period_start = '2026-08-01 00:00:00';
            $c->period_end = '2026-08-31 00:00:00';

            // not-submitted state (mix of ready-to-bill and draft)
            $c->billing_status = $i < 4 ? 'ready_to_bill' : 'draft';
            $c->claim_status = 'not_submitted';
            $c->status_detail = null;
            $c->hold_reason = null;

            // unbilled + unpaid
            $c->payment_status = 'pending';
            $c->paid_amount = 0;
            $c->balance_amount = $src->total_amount;
            $c->denial_amount = 0;
            $c->adjustment_amount = 0;
            $c->submitted_at = null;
            $c->submitted_by = null;
            $c->paid_at = null;
            $c->payment_date = null;
            $c->eob_document_path = null;
            $c->pdf_path = null;

            // clear clearinghouse / payer references
            $c->availity_reference_id = null;
            $c->availity_status = null;
            $c->availity_status_payload = null;
            $c->availity_status_checked_at = null;
            $c->claimmd_reference_id = null;
            $c->claimmd_era_id = null;
            $c->claimmd_status = null;
            $c->claimmd_status_payload = null;
            $c->claimmd_status_checked_at = null;

            // AI extraction not run yet
            $c->ai_extraction_status = 'not_connected';
            $c->ai_extracted_amount = null;
            $c->ai_extracted_confidence = null;
            $c->ai_review_required = false;
            $c->ai_notes = null;

            // no override / rejection
            $c->override_reason = null;
            $c->overridden_by = null;
            $c->overridden_at = null;
            $c->rejection_reason = null;

            // draft placeholder number (not yet an assigned payer claim #)
            $c->claim_number = 'DRAFT-2026-08-'.str_pad((string) ($i + 1), 4, '0', STR_PAD_LEFT);
            $c->invoice_number = null;
            $c->audit_status = 'not_reviewed';
            $c->notes = 'Seeded draft — ready to bill, not yet submitted (demo)';

            $c->save();
            $made++;
        }

        $this->command?->info("SeedAugNotSubmitted — created {$made} not-submitted drafts in Aug 2026.");
    }
}
