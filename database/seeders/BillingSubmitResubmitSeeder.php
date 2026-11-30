<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Submit / Resubmit workflow for Billing & Claims:
 *  - Controller: a rejected (or expired-authorization) claim still carries a
 *    submitted_at + denial, which made submitSingle() refuse it ("already
 *    submitted"). Reset it to a clean "ready" state first so the resubmit
 *    actually goes back out.
 *  - View: contextual per-row actions in the claims list —
 *      * Resubmit  — rejected or expired-auth claims (red)
 *      * Submit    — "not submitted" claims that are ready_to_bill / qualify (blue)
 *      * Pending verification — not-submitted claims not yet ready (muted label)
 *    This makes the difference inside "Not Submitted" visible and actionable.
 *
 * Anchored + idempotent; single-line anchors. Backs each file up to
 * .bak-submitresubmit.
 */
class BillingSubmitResubmitSeeder extends Seeder
{
    public function run(): void
    {
        // ---------------- controller: reset before (re)submitting ----------------
        $ctl = base_path('app/Http/Controllers/BillingClaimsAuditController.php');
        $ctlSearch = '$result = $this->generateSubmitService->submitSingle($billing_claims_audit, auth()->user());';
        $ctlReplace = <<<'PHP'
if (
            $billing_claims_audit->effectiveClaimStatus() === BillingClaimAudit::STATUS_REJECTED
            || $billing_claims_audit->authorization_status === BillingClaimAudit::AUTH_STATUS_EXPIRED
        ) {
            // A rejected / expired claim keeps its submitted_at + denial, which
            // would otherwise block re-submission. Reset it to a clean, ready
            // state so the resubmit genuinely sends it back out.
            $billing_claims_audit->forceFill([
                'billing_status' => BillingClaimAudit::BILLING_READY,
                'claim_status' => BillingClaimAudit::STATUS_NOT_SUBMITTED,
                'submitted_at' => null,
                'rejection_reason' => null,
                'denial_amount' => 0,
                'status_detail' => null,
                'payment_status' => BillingClaimAudit::PAYMENT_PENDING,
            ])->save();
        }

        $result = $this->generateSubmitService->submitSingle($billing_claims_audit, auth()->user());
PHP;

        $this->patch($ctl, [$ctlSearch => $ctlReplace], 'controller');

        // ---------------- view: per-row Submit / Resubmit / Pending ----------------
        $view = base_path('resources/views/pages/billing-claims-audit/index.blade.php');
        $viewSearch = 'hover:underline mr-3">Email status</button>';
        $viewReplace = <<<'HTML'
hover:underline mr-3">Email status</button>
                                    @php $ecs = $claim->effectiveClaimStatus(); @endphp
                                    @can('update', $claim)
                                        @if($ecs === \App\Models\BillingClaimAudit::STATUS_REJECTED || $claim->authorization_status === \App\Models\BillingClaimAudit::AUTH_STATUS_EXPIRED)
                                            <form action="{{ route('billing-claims-audit.submit', $claim) }}" method="POST" class="inline">@csrf
                                                <button type="submit" class="text-[12px] font-semibold text-[#dc2626] hover:underline mr-3">Resubmit</button>
                                            </form>
                                        @elseif($ecs === \App\Models\BillingClaimAudit::STATUS_NOT_SUBMITTED && ! $claim->submitted_at && $claim->billing_status === \App\Models\BillingClaimAudit::BILLING_READY)
                                            <form action="{{ route('billing-claims-audit.submit', $claim) }}" method="POST" class="inline">@csrf
                                                <button type="submit" class="text-[12px] font-semibold text-[#2563eb] hover:underline mr-3">Submit</button>
                                            </form>
                                        @elseif($ecs === \App\Models\BillingClaimAudit::STATUS_NOT_SUBMITTED)
                                            <span class="text-[12px] font-medium text-[#94a3b8] mr-3" title="Awaiting verification before it can be submitted">Pending verification</span>
                                        @endif
                                    @endcan
HTML;

        $this->patch($view, [$viewSearch => $viewReplace], 'view');
    }

    /**
     * @param  array<string,string>  $map
     */
    private function patch(string $file, array $map, string $label): void
    {
        if (! is_file($file)) {
            $this->command?->warn("MISSING [{$label}]: {$file}");

            return;
        }
        $src = file_get_contents($file);
        $bak = $file.'.bak-submitresubmit';
        if (! is_file($bak)) {
            file_put_contents($bak, $src);
        }
        $applied = 0;
        $missed = [];
        foreach ($map as $s => $r) {
            if (strpos($src, $s) !== false) {
                $src = str_replace($s, $r, $src);
                $applied++;
            } else {
                $missed[] = substr($s, 0, 50);
            }
        }
        file_put_contents($file, $src);
        $msg = ucfirst($label)." — {$applied}/".count($map).' applied';
        if ($missed) {
            $msg .= ' MISSED: '.implode(' | ', $missed);
        }
        $this->command?->info($msg);
    }
}
