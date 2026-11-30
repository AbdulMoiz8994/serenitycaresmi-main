<?php

namespace App\Console\Commands;

use App\Models\BillingClaimAudit;
use App\Services\Billing\BillingStatusRequestService;
use Illuminate\Console\Command;

/**
 * AI status follow-up on unpaid bills: 14, 30, 45 and 60 days after sending
 * (Ali, Sep 27 2026). DHS -> status email to the ASW (staged draft);
 * MICH -> Claim.MD status check. Never asks the same bill twice in 7 days.
 */
class BillingStatusFollowUpsCommand extends Command
{
    protected $signature = 'billing:status-followups {--dry : List what would be asked without asking}';

    protected $description = 'Request payment status on bills unpaid 14 / 30 / 45 / 60 days after sending';

    public function handle(BillingStatusRequestService $svc): int
    {
        $bills = BillingClaimAudit::withoutGlobalScopes()
            ->whereNotNull('submitted_at')
            ->whereIn('claim_status', [BillingClaimAudit::STATUS_AWAITING_PAYMENT, BillingClaimAudit::STATUS_SUBMITTED])
            ->get();

        $asked = 0;
        foreach ($bills as $bill) {
            $day = $svc->followUpDue($bill);
            if ($day === null) {
                continue;
            }
            if ($this->option('dry')) {
                $this->line("Would ask: bill #{$bill->id} ({$day}-day follow-up)");
            } else {
                $svc->request($bill, null, 'AI · '.$day.'-day follow-up');
            }
            $asked++;
        }

        $this->info(($this->option('dry') ? 'Would request' : 'Requested').' status on '.$asked.' bill'.($asked === 1 ? '' : 's').'.');

        return self::SUCCESS;
    }
}
