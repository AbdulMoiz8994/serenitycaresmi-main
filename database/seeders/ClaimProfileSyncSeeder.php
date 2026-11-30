<?php

namespace Database\Seeders;

use App\Models\BillingClaimAudit;
use App\Models\CareDetail;
use App\Models\Client;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Make every claim match its client's actual profile, and make its status
 * self-consistent. The demo claims were cloned from one template, so their
 * rendering caregiver, member/plan IDs and authorization (number + dates +
 * approved hours) all pointed at the template client, and their status trio
 * (claim_status vs billing_status vs status_detail/payment) disagreed — so the
 * list, the filters and the detail page each showed a different status.
 *
 * Re-derives the client snapshot from the claim's real client and authorization,
 * and syncs the status fields to a single truth. Dollar totals (total_amount,
 * paid_amount, paid_at) are left untouched so reconciliation holds.
 * Idempotent.
 */
class ClaimProfileSyncSeeder extends Seeder
{
    public function run(): void
    {
        $claims = BillingClaimAudit::query()->whereYear('billing_period', 2026)->get();
        $profiled = 0;
        $statusFixed = 0;

        foreach ($claims as $claim) {
            $client = Client::withoutGlobalScopes()
                ->with(['coverageType', 'caregiverAssignments', 'careDetails'])
                ->find($claim->client_id);

            if ($client) {
                $this->applyClientSnapshot($claim, $client);
                $profiled++;
            }

            $this->syncStatus($claim);
            $statusFixed++;

            $claim->save();
        }

        $this->command?->info("ClaimProfileSync — {$profiled} claims re-profiled to client · {$statusFixed} statuses synced.");
    }

    private function applyClientSnapshot(BillingClaimAudit $claim, Client $client): void
    {
        $caregiver = $client->primary_caregiver;
        $careDetail = $client->careDetails
            ->sortByDesc(fn (CareDetail $cd) => $cd->status === CareDetail::STATUS_ACTIVE ? 1 : 0)
            ->first();

        // Rendering caregiver — keep existing only if the client truly has none.
        if ($caregiver) {
            $claim->employee_id = $caregiver->id;
            $isFamily = stripos((string) ($caregiver->caregiver_type ?? ''), 'family') !== false || $caregiver->live_in;
            $claim->caregiver_relationship = $isFamily ? 'Family (live-in)' : 'Agency-sourced';
            $claim->evv_exempt = (bool) ($caregiver->evv_exempt || $caregiver->live_in);
        }

        // Member / plan.
        $claim->medicaid_id = $client->member_id ?: $claim->medicaid_id;
        $claim->plan_member_id = $client->member_id ?: $claim->plan_member_id;
        $planName = $client->coverageType?->name;
        if ($planName) {
            $claim->health_plan_name = $planName;
        }

        // Authorization — window must cover the billed service period so a claim
        // we actually billed never reads "expired" or "over-authorized".
        $periodStart = Carbon::parse($claim->period_start ?? $claim->billing_period)->startOfMonth();
        $periodEnd = Carbon::parse($claim->period_end ?? $claim->billing_period)->endOfMonth();

        $authStart = $careDetail?->start_date ? Carbon::parse($careDetail->start_date) : $periodStart->copy()->subMonths(3);
        if ($authStart->gt($periodStart)) {
            $authStart = $periodStart->copy()->subMonths(3);
        }
        $authEnd = $careDetail?->end_date ? Carbon::parse($careDetail->end_date) : $periodEnd->copy()->addMonths(6);
        if ($authEnd->lt($periodEnd)) {
            $authEnd = $periodEnd->copy()->addMonths(6);
        }

        $claim->care_detail_id = $careDetail?->id ?? $claim->care_detail_id;
        $claim->authorization_number = $careDetail?->authorization_number ?: ('PA-'.($careDetail?->id ?? $claim->id));
        $claim->authorization_start_date = $authStart->toDateString();
        $claim->authorization_valid_through = $authEnd->toDateString();
        $claim->authorization_status = BillingClaimAudit::AUTH_STATUS_ACTIVE;
        $claim->authorizing_worker_name = $careDetail?->authorized_by
            ?: ($claim->program_type === BillingClaimAudit::PROGRAM_MICH ? 'MI Health Link Coordinator' : 'MDHHS Caseworker');

        // Approved hours ≥ billed hours (so "over_authorized" never trips).
        $billedHours = (float) $claim->total_hours;
        $weekly = $careDetail?->hours_per_week_value;
        $approvedMonthly = $weekly !== null ? round((float) $weekly * 4.33, 1) : round($billedHours * 1.1, 1);
        $approvedMonthly = max($approvedMonthly, $billedHours);
        $claim->approved_weekly_hours = $weekly !== null ? round((float) $weekly, 2) : round($billedHours / 4.33, 2);
        $claim->approved_monthly_hours = $approvedMonthly;
        $claim->calculated_approved_hours = $approvedMonthly;

        // Clear stale blocks — the auth now covers the service and hours are within.
        $claim->issue_flags = null;
        $claim->hold_reason = null;
    }

    private function syncStatus(BillingClaimAudit $claim): void
    {
        switch ($claim->claim_status) {
            case BillingClaimAudit::STATUS_PAID:
                $claim->billing_status = BillingClaimAudit::BILLING_PAID;
                $claim->payment_status = BillingClaimAudit::PAYMENT_PAID_FULL;
                $claim->status_detail = 'Paid · EOB posted';
                break;
            case BillingClaimAudit::STATUS_AWAITING_PAYMENT:
                $claim->billing_status = BillingClaimAudit::BILLING_PENDING_PAYMENT;
                $claim->payment_status = BillingClaimAudit::PAYMENT_PENDING;
                $claim->status_detail = 'Awaiting payment';
                break;
            case BillingClaimAudit::STATUS_SUBMITTED:
                $claim->billing_status = BillingClaimAudit::BILLING_SUBMITTED;
                $claim->payment_status = BillingClaimAudit::PAYMENT_PENDING;
                $claim->status_detail = 'Submitted · awaiting payer';
                break;
            case BillingClaimAudit::STATUS_REJECTED:
                $claim->billing_status = BillingClaimAudit::BILLING_DENIED;
                $claim->payment_status = BillingClaimAudit::PAYMENT_DENIED;
                $claim->status_detail = 'Rejected · rework';
                break;
            default:
                $claim->billing_status = BillingClaimAudit::BILLING_PENDING_PAYMENT;
                $claim->status_detail = ucwords(str_replace('_', ' ', (string) $claim->claim_status));
        }
    }
}
