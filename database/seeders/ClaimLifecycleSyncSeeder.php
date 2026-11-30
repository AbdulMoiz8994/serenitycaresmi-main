<?php

namespace Database\Seeders;

use App\Models\BillingClaimAudit;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Rebuild each claim's payment-lifecycle timeline and document list from its own
 * status, dates and amount. They were template snapshots (2024 dates, "$2,862
 * paid in full", the template's PA), which contradicted a claim that's actually
 * Pending / $0. Dollars are not touched.
 * Idempotent.
 */
class ClaimLifecycleSyncSeeder extends Seeder
{
    public function run(): void
    {
        $claims = BillingClaimAudit::query()->whereYear('billing_period', 2026)->get();
        $count = 0;

        foreach ($claims as $claim) {
            $isMich = $claim->program_type === BillingClaimAudit::PROGRAM_MICH;
            $submitted = $claim->submitted_at ? Carbon::parse($claim->submitted_at) : Carbon::parse($claim->billing_period)->setDay(12);
            $paid = $claim->paid_at ? Carbon::parse($claim->paid_at) : null;
            $amount = '$'.number_format((float) $claim->total_amount, 2);
            $monthLabel = Carbon::parse($claim->billing_period)->format('M');

            $events = [
                ['title' => 'Compliance form received + hours verified', 'date' => $submitted->copy()->subDays(4)->format('M j, Y'), 'detail' => 'auto-trigger', 'status' => 'completed'],
                ['title' => 'CP-01 gate — prior month reconciled', 'date' => $submitted->copy()->subDays(1)->format('M j, Y'), 'status' => 'completed'],
                [
                    'title' => $isMich ? '837P submitted to Availity' : 'Home Help invoice sent to Sigma',
                    'date' => $submitted->format('M j, Y'),
                    'detail' => $isMich ? 'accepted [999]' : 'batch accepted',
                    'status' => 'completed',
                ],
            ];

            switch ($claim->claim_status) {
                case BillingClaimAudit::STATUS_PAID:
                    $events[] = ['title' => 'EOB posted — paid in full '.$amount, 'date' => ($paid ?? $submitted->copy()->addDays(16))->format('M j, Y'), 'status' => 'completed'];
                    $events[] = ['title' => 'Reconciled to ledger', 'detail' => 'closed', 'status' => 'completed'];
                    break;
                case BillingClaimAudit::STATUS_REJECTED:
                    $events[] = ['title' => 'Rejected by payer — '.($claim->rejection_reason ?: 'see remittance'), 'date' => $submitted->copy()->addDays(9)->format('M j, Y'), 'status' => 'current'];
                    $events[] = ['title' => 'Queued for rework & re-submission', 'detail' => 'awaiting correction', 'status' => 'pending'];
                    break;
                default: // submitted / awaiting
                    $events[] = ['title' => 'Awaiting payer remittance ('.$amount.')', 'detail' => 'in flight', 'status' => 'current'];
                    $events[] = ['title' => 'EOB / payment posting', 'detail' => 'pending', 'status' => 'pending'];
            }

            $paidDoc = $claim->claim_status === BillingClaimAudit::STATUS_PAID;
            $documents = [
                ['name' => $isMich ? '837P claim PDF' : 'Home Help invoice PDF', 'path' => $claim->pdf_path ?: 'demo'],
                ['name' => 'EOB / remittance'] + ($paidDoc ? ['path' => 'demo'] : ['status' => 'pending']),
                ['name' => 'Compliance form ('.$monthLabel.')', 'path' => 'demo'],
                ['name' => (string) ($claim->authorization_number ?: 'Authorization'), 'path' => 'demo'],
            ];

            $claim->lifecycle_events = $events;
            $claim->documents = $documents;
            $claim->save();
            $count++;
        }

        $this->command?->info("ClaimLifecycleSync — rebuilt lifecycle + documents on {$count} claims.");
    }
}
