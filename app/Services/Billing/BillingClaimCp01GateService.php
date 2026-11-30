<?php

namespace App\Services\Billing;

use App\Models\BillingClaimAudit;
use Carbon\Carbon;

/**
 * Earlier-bill check (formerly the CP-01 hold).
 *
 * Rule (Ali, Sep 27 2026): a bill is ALWAYS sent when the caregiver provided
 * the services that month. An unpaid earlier bill for the same client is a
 * WARNING on the new bill ("prior_balance_unpaid" issue flag), never a hold.
 * Any bill still held under the old CP-01 rule is released here.
 */
class BillingClaimCp01GateService
{
    public const FLAG = 'prior_balance_unpaid';

    /** Returns false always: nothing is held. Adds or clears the warning flag. */
    public function apply(BillingClaimAudit $audit, Carbon $period): bool
    {
        $flags = collect($audit->issue_flags ?? [])->reject(fn ($f) => $f === self::FLAG);

        if ($this->priorPeriodBlocksBilling($audit, $period)) {
            $flags->push(self::FLAG);
        }
        $audit->issue_flags = $flags->unique()->values()->all();

        if (
            $audit->claim_status === BillingClaimAudit::STATUS_ON_HOLD
            && str_contains((string) $audit->hold_reason, 'CP-01')
        ) {
            $audit->hold_reason = null;
            $audit->billing_status = BillingClaimAudit::BILLING_READY;
            $audit->status_detail = 'Ready to submit';
            $audit->syncClaimStatusFromBillingStatus();
        }

        return false;
    }

    /** True when ANY earlier bill for this client is still unpaid (warning only). */
    public function priorPeriodBlocksBilling(BillingClaimAudit $audit, Carbon $period): bool
    {
        return $this->earlierUnpaid($audit, $period) !== null;
    }

    /**
     * The most recent earlier bill for this client that was sent (or rejected)
     * and isn't fully paid.
     */
    public function earlierUnpaid(BillingClaimAudit $audit, ?Carbon $period = null): ?BillingClaimAudit
    {
        $period = $period ?? ($audit->billing_period ? Carbon::parse($audit->billing_period) : now());

        return BillingClaimAudit::withoutGlobalScopes()
            ->where('organization_id', $audit->organization_id)
            ->where('client_id', $audit->client_id)
            ->where('billing_period', '<', $period->copy()->startOfMonth()->toDateString())
            ->whereIn('claim_status', [
                BillingClaimAudit::STATUS_AWAITING_PAYMENT,
                BillingClaimAudit::STATUS_SUBMITTED,
                BillingClaimAudit::STATUS_REJECTED,
            ])
            ->whereRaw('COALESCE(paid_amount, 0) < total_amount - 5')
            ->orderByDesc('billing_period')
            ->first();
    }

    /** Kept for callers; nothing is held any more, so this is always 0. */
    public function countCp01HoldsForPeriod(?int $organizationId, Carbon $period): int
    {
        return BillingClaimAudit::query()
            ->whereYear('billing_period', $period->year)
            ->whereMonth('billing_period', $period->month)
            ->where('claim_status', BillingClaimAudit::STATUS_ON_HOLD)
            ->where('hold_reason', 'like', '%CP-01%')
            ->when($organizationId !== null, fn ($q) => $q->where('organization_id', $organizationId))
            ->count();
    }
}
