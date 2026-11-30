<?php

namespace Database\Seeders;

use App\Models\BillingClaimAudit;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Resolve the leftover CP-01 "On Hold" claims to their true status. A CP-01 hold
 * is applied BEFORE a claim is submitted, so a claim that has already been
 * submitted (or already fully paid) can't still be on hold — yet two demo claims
 * carried a stale claim_status = on_hold that contradicted everything else on the
 * page (header "On Hold" vs. "Submitted Jul 12" / "$3,485.70 paid in full").
 *
 * Reconciles each on-hold claim to what its money + submission actually say:
 *   paid ≥ billed (billed > 0)  → Paid (EOB posted)
 *   already submitted           → Awaiting payment
 *   otherwise                   → keep a *coherent* hold (blocked, never submitted)
 *
 * Dollar fields (total_amount, paid_amount) are left untouched, so billed and
 * collected — both pure sums of those columns — stay exactly reconciled.
 * Idempotent.
 */
class ClaimOnHoldReconcileSeeder extends Seeder
{
    public function run(): void
    {
        $held = BillingClaimAudit::query()
            ->whereYear('billing_period', 2026)
            ->where('claim_status', BillingClaimAudit::STATUS_ON_HOLD)
            ->get();

        $paid = 0;
        $awaiting = 0;
        $stillHeld = 0;

        foreach ($held as $claim) {
            $billed = (float) ($claim->total_amount ?? 0);
            $paidAmt = (float) ($claim->paid_amount ?? 0);
            $submittedAt = $claim->submitted_at ? Carbon::parse($claim->submitted_at) : null;

            if ($billed > 0 && $paidAmt >= $billed) {
                // Money says it's paid in full.
                $claim->claim_status = BillingClaimAudit::STATUS_PAID;
                $claim->billing_status = BillingClaimAudit::BILLING_PAID;
                $claim->payment_status = BillingClaimAudit::PAYMENT_PAID_FULL;
                $claim->status_detail = 'Paid · EOB posted';
                if (! $claim->paid_at) {
                    $claim->paid_at = ($submittedAt ? $submittedAt->copy() : Carbon::parse($claim->billing_period)->setDay(12))
                        ->addDays(16)->toDateString();
                }
                $claim->hold_reason = null;
                $paid++;
            } elseif ($submittedAt) {
                // Already sent to the payer — it's awaiting remittance, not held.
                $claim->claim_status = BillingClaimAudit::STATUS_AWAITING_PAYMENT;
                $claim->billing_status = BillingClaimAudit::BILLING_PENDING_PAYMENT;
                $claim->payment_status = BillingClaimAudit::PAYMENT_PENDING;
                $claim->status_detail = 'Awaiting payment';
                $claim->hold_reason = null;
                $awaiting++;
            } else {
                // Genuinely held: make the whole record read "held, not yet billed".
                $claim->billing_status = BillingClaimAudit::BILLING_BLOCKED;
                $claim->payment_status = BillingClaimAudit::PAYMENT_PENDING;
                $claim->status_detail = 'On hold (CP-01)';
                $claim->hold_reason = 'CP-01 prior balance';
                $claim->submitted_at = null;
                $stillHeld++;
            }

            $claim->save();
        }

        $this->command?->info("ClaimOnHoldReconcile — paid: {$paid} · awaiting: {$awaiting} · still held: {$stillHeld}.");
    }
}
