<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Billing status-bucket rework (user request):
 *   Replace the "Submitted" macro bucket with "Not Submitted" (drafts / ready /
 *   not-ready — i.e. not yet sent) and MERGE sent + submitted + pending-payment
 *   into a single "Awaiting payment" bucket. On hold, Paid, Rejected unchanged.
 *
 * Patches (server-side, anchored, idempotent; backs each file up to .bak-billing):
 *   - app/Models/BillingClaimAudit.php  (constant, claimStatuses, both maps,
 *     defaults, badge)
 *   - app/Services/ApprovalQueueMetricsService.php  (tab-count key)
 *   - resources/views/pages/billing-claims-audit/index.blade.php (header + tab)
 */
class BillingStatusPatchSeeder extends Seeder
{
    public function run(): void
    {
        // ---------- MODEL ------------------------------------------------
        $model = [
            // add STATUS_NOT_SUBMITTED constant
            "public const STATUS_REJECTED = 'rejected';"
                => "public const STATUS_REJECTED = 'rejected';\n    public const STATUS_NOT_SUBMITTED = 'not_submitted';",

            // claimStatuses(): swap Submitted -> Not Submitted
            "self::STATUS_SUBMITTED,\n            self::STATUS_ON_HOLD,"
                => "self::STATUS_NOT_SUBMITTED,\n            self::STATUS_ON_HOLD,",

            // forward map: Submitted arm becomes Not-Submitted bucket
            "self::STATUS_SUBMITTED => [self::BILLING_SUBMITTED, self::BILLING_SENT],"
                => "self::STATUS_NOT_SUBMITTED => [self::BILLING_NOT_READY, self::BILLING_READY, self::BILLING_DRAFT],",

            // forward map: awaiting now also owns sent + submitted
            "self::STATUS_AWAITING_PAYMENT => [self::BILLING_PENDING_PAYMENT, self::BILLING_UNDERPAID],"
                => "self::STATUS_AWAITING_PAYMENT => [self::BILLING_PENDING_PAYMENT, self::BILLING_UNDERPAID, self::BILLING_SUBMITTED, self::BILLING_SENT],",

            // reverse map: sent/submitted -> awaiting
            "self::BILLING_SUBMITTED, self::BILLING_SENT => self::STATUS_SUBMITTED,"
                => "self::BILLING_SUBMITTED, self::BILLING_SENT => self::STATUS_AWAITING_PAYMENT,",

            // reverse map: drop not_ready from on-hold, add a not-submitted arm
            "self::BILLING_BLOCKED, self::BILLING_NOT_READY, self::BILLING_NEEDS_REVIEW, self::BILLING_VOIDED => self::STATUS_ON_HOLD,"
                => "self::BILLING_BLOCKED, self::BILLING_NEEDS_REVIEW, self::BILLING_VOIDED => self::STATUS_ON_HOLD,\n            self::BILLING_READY, self::BILLING_DRAFT, self::BILLING_NOT_READY => self::STATUS_NOT_SUBMITTED,",

            // default fallbacks (sync + effective) -> not submitted
            "?? self::STATUS_SUBMITTED;"
                => "?? self::STATUS_NOT_SUBMITTED;",

            // badge colour for the new macro status
            "self::BILLING_BLOCKED, self::BILLING_NOT_READY, self::STATUS_ON_HOLD => 'amber',"
                => "self::BILLING_BLOCKED, self::BILLING_NOT_READY, self::STATUS_ON_HOLD, self::STATUS_NOT_SUBMITTED => 'amber',",
        ];

        [$ma, $mm] = $this->patch(base_path('app/Models/BillingClaimAudit.php'), $model);

        // forward-map on-hold: remove the standalone BILLING_NOT_READY line.
        // (Runs AFTER the reverse-map arm above is rewritten, so the only
        //  BLOCKED->NOT_READY->NEEDS_REVIEW adjacency left is the forward map.)
        $mf = base_path('app/Models/BillingClaimAudit.php');
        $src = file_get_contents($mf);
        $src = preg_replace(
            '/(self::BILLING_BLOCKED,\s+)self::BILLING_NOT_READY,\s+(self::BILLING_NEEDS_REVIEW,)/',
            '$1$2',
            $src,
            1,
            $pc
        );
        file_put_contents($mf, $src);
        $this->command?->info("Model — {$ma} applied, ".count($mm).' missed'.($mm ? ' ['.implode(' | ', $mm).']' : '').", preg on-hold removed: ".(int) $pc);

        // ---------- SERVICE ----------------------------------------------
        $service = [
            "'submitted' => \$countStatus(BillingClaimAudit::STATUS_SUBMITTED),"
                => "'not_submitted' => \$countStatus(BillingClaimAudit::STATUS_NOT_SUBMITTED),",
        ];
        [$sa, $sm] = $this->patch(base_path('app/Services/ApprovalQueueMetricsService.php'), $service);
        $this->command?->info("Service — {$sa} applied, ".count($sm).' missed'.($sm ? ' ['.implode(' | ', $sm).']' : ''));

        // ---------- VIEW -------------------------------------------------
        $view = [
            "{{ \$tabCounts['submitted'] ?? \$summary['submitted_count'] }} submitted"
                => "{{ \$tabCounts['not_submitted'] ?? 0 }} not submitted",

            "['key' => 'submitted', 'label' => 'Submitted', 'count' => \$tabCounts['submitted']]"
                => "['key' => 'not_submitted', 'label' => 'Not Submitted', 'count' => \$tabCounts['not_submitted']]",

            "'sub' => 'submitted, in flight',"
                => "'sub' => 'sent, awaiting payment',",
        ];
        [$va, $vm] = $this->patch(base_path('resources/views/pages/billing-claims-audit/index.blade.php'), $view);
        $this->command?->info("View — {$va} applied, ".count($vm).' missed'.($vm ? ' ['.implode(' | ', $vm).']' : ''));
    }

    /**
     * @param  array<string,string>  $map
     * @return array{0:int,1:array<int,string>}
     */
    private function patch(string $file, array $map): array
    {
        if (! is_file($file)) {
            $this->command?->warn('MISSING FILE: '.$file);

            return [0, ['FILE MISSING']];
        }
        $src = file_get_contents($file);
        $bak = $file.'.bak-billing';
        if (! is_file($bak)) {
            file_put_contents($bak, $src);
        }
        $applied = 0;
        $missed = [];
        foreach ($map as $search => $replace) {
            if (strpos($src, $search) !== false) {
                $src = str_replace($search, $replace, $src);
                $applied++;
            } else {
                $missed[] = substr($search, 0, 34);
            }
        }
        file_put_contents($file, $src);

        return [$applied, $missed];
    }
}
