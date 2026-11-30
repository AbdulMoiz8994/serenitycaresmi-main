<?php

namespace Database\Seeders;

use App\Models\BillingClaimAudit as B;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Bring the "Audit" half of the Billing & Claims Audit tab to life, and correct
 * the DHS payer attribution.
 *
 *  1. DHS Home Help is an MDHHS *state* program — not an MCO. Re-attributes every
 *     DHS claim's payer to MDHHS (updates both the claim page's "Payer" and the
 *     Reports → Payer Mix, which both read payer_name).
 *
 *  2. The tab is named "…Audit", yet every claim read "Not Reviewed" with no
 *     findings. Marks the July cycle as reviewed — most Passed, a believable
 *     slice Issue Found (expired / expiring authorization, over-authorized hours,
 *     missing EVV), and two escalated to staff review — with the supporting
 *     fields set so each finding holds up when the claim is opened.
 *
 * Touches NO dollar fields and NO billing/claim status, so billed/collected and
 * the status buckets (paid/awaiting/submitted/rejected) stay exactly reconciled.
 * Idempotent.
 */
class BillingAuditStorySeeder extends Seeder
{
    private const PROTECTED = [1148, 1105]; // showcase claims — keep clean

    public function run(): void
    {
        // 1) DHS payer → MDHHS (all 2026 so every month reads consistently).
        $payerUpdated = B::query()
            ->whereYear('billing_period', 2026)
            ->where('program_type', B::PROGRAM_DHS)
            ->update([
                'payer_name' => 'MDHHS (Michigan Dept. of Health & Human Services)',
                'channel_subtext' => 'MDHHS', // list badge (was 'MCO')
            ]);

        // 2) Audit slice — July cycle only.
        $july = B::query()
            ->whereYear('billing_period', 2026)
            ->whereMonth('billing_period', 7)
            ->orderBy('id')
            ->get();

        // Baseline: reviewed and clean. Also *undo* any supporting-field mutations
        // a prior run left behind (auth status, approved hours, EVV), so re-runs
        // don't leave orphaned "expiring/expired" auth without a matching finding.
        foreach ($july as $c) {
            if (in_array($c->authorization_status, ['expired', 'expiring_soon'], true)) {
                $c->authorization_status = 'active';
                $c->authorization_valid_through = Carbon::parse($c->billing_period)->endOfMonth()->addMonths(6)->toDateString();
            }
            if ($c->calculated_approved_hours !== null && (float) $c->calculated_approved_hours < (float) $c->total_hours) {
                $healthy = round((float) $c->total_hours * 1.1, 1);
                $c->calculated_approved_hours = $healthy;
                $c->approved_monthly_hours = $healthy;
            }
            if ($c->evv_status === 'missing' || $c->visit_verification_status === 'missing') {
                $isDhs = $c->program_type === B::PROGRAM_DHS;
                $c->evv_exempt = $isDhs;
                $c->evv_status = $isDhs ? 'exempt' : 'verified';
                $c->visit_verification_status = 'verified';
            }
            $c->audit_status = B::AUDIT_PASSED;
            $c->issue_flags = null;
            $c->save();
        }

        // Prefer in-flight claims (awaiting / submitted) so findings read as
        // "caught before payment" rather than flagged after a claim already paid.
        $inFlight = [B::STATUS_AWAITING_PAYMENT, B::STATUS_SUBMITTED];
        $dhs = $july->where('program_type', B::PROGRAM_DHS)
            ->whereIn('claim_status', $inFlight)
            ->whereNotIn('id', self::PROTECTED)
            ->values();
        // Missing-EVV is a MICH finding; take an in-flight MICH claim if there is
        // one, otherwise any MICH claim (a post-pay documentation gap still reads true).
        $michPool = $july->where('program_type', B::PROGRAM_MICH)->whereNotIn('id', self::PROTECTED);
        $mich = $michPool->whereIn('claim_status', $inFlight)->values();
        if ($mich->isEmpty()) {
            $mich = $michPool->values();
        }

        $expired = fn (B $c) => tap($c, function (B $c) {
            $c->authorization_status = 'expired';
            $c->authorization_valid_through = Carbon::parse($c->billing_period)->startOfMonth()->subDays(3)->toDateString();
            $c->issue_flags = ['expired_authorization'];
        });
        $expiring = fn (B $c) => tap($c, function (B $c) {
            $c->authorization_status = 'expiring_soon';
            $c->authorization_valid_through = Carbon::parse($c->billing_period)->endOfMonth()->addDays(12)->toDateString();
            $c->issue_flags = ['expiring_authorization'];
        });
        $overAuth = fn (B $c) => tap($c, function (B $c) {
            $approved = round((float) $c->total_hours * 0.9, 1); // approved < billed → over-authorized
            $c->approved_monthly_hours = $approved;
            $c->calculated_approved_hours = $approved;
            $c->issue_flags = ['over_authorized_hours'];
        });
        $missingEvv = fn (B $c) => tap($c, function (B $c) {
            $c->evv_exempt = false;
            $c->evv_status = 'missing';
            $c->visit_verification_status = 'missing';
            $c->issue_flags = ['missing_visit_verification'];
        });

        $issueFound = 0;
        $needsReview = 0;
        $apply = function (?B $c, callable $flag, string $status) use (&$issueFound, &$needsReview) {
            if (! $c) {
                return;
            }
            $flag($c);
            $c->audit_status = $status;
            $c->save();
            $status === B::AUDIT_NEEDS_STAFF_REVIEW ? $needsReview++ : $issueFound++;
        };

        // 7 "Issue found"
        $apply($dhs[0] ?? null, $expired, B::AUDIT_ISSUE_FOUND);
        $apply($dhs[1] ?? null, $expired, B::AUDIT_ISSUE_FOUND);
        $apply($dhs[2] ?? null, $expiring, B::AUDIT_ISSUE_FOUND);
        $apply($dhs[3] ?? null, $expiring, B::AUDIT_ISSUE_FOUND);
        $apply($dhs[4] ?? null, $overAuth, B::AUDIT_ISSUE_FOUND);
        $apply($dhs[5] ?? null, $overAuth, B::AUDIT_ISSUE_FOUND);
        // Missing EVV belongs to MICH (DHS live-in is EVV-exempt); fall back to a
        // DHS over-authorized finding if there's no spare MICH claim.
        $apply($mich[0] ?? ($dhs[8] ?? null), $mich[0] ?? null ? $missingEvv : $overAuth, B::AUDIT_ISSUE_FOUND);

        // 2 "Needs staff review"
        $apply($dhs[6] ?? null, $expired, B::AUDIT_NEEDS_STAFF_REVIEW);
        $apply($dhs[7] ?? null, $overAuth, B::AUDIT_NEEDS_STAFF_REVIEW);

        $passed = $july->count() - $issueFound - $needsReview;

        $this->command?->info(
            "BillingAuditStory — DHS payer→MDHHS: {$payerUpdated} · reviewed {$july->count()} "
            ."(passed {$passed} · issue found {$issueFound} · needs staff review {$needsReview})."
        );
    }
}
