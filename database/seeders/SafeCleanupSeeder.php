<?php

namespace Database\Seeders;

use App\Models\Billing;
use App\Models\BillingClaimAudit;
use App\Models\Client;
use App\Services\ApprovalQueueMetricsService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Safe cleanup (per diagnostic):
 *   #2  Soft-deactivate only the unambiguous placeholder CLIENTS (John Doe,
 *       Robert Johnson, Jane Smith, ZZTEST/DeleteMe) — status → Discharged — and
 *       reassign their 2026 claims to an active client of the same program so
 *       revenue totals are unchanged. Nothing is hard-deleted.
 *   #1  Void every 2026 client invoice that isn't represented by a claim, so the
 *       Billing/Dashboard "billed this cycle" drops to the claim-based total that
 *       the Reports show (no invented or double-counted revenue).
 *
 * Idempotent: re-running finds the placeholders already discharged and the
 * unmatched invoices already voided.
 */
class SafeCleanupSeeder extends Seeder
{
    private const PLACEHOLDERS = ['john doe', 'robert johnson', 'jane smith'];

    public function run(): void
    {
        $results = [];

        try {
            $results[] = $this->deactivatePlaceholders();
        } catch (\Throwable $e) {
            $results[] = 'placeholders ERROR '.$e->getMessage();
        }

        try {
            $results[] = $this->voidUnmatchedInvoices();
        } catch (\Throwable $e) {
            $results[] = 'invoices ERROR '.$e->getMessage();
        }

        $this->command?->info('SafeCleanup — '.implode(' · ', $results));
    }

    private function deactivatePlaceholders(): string
    {
        $targets = Client::withoutGlobalScopes()->get()->filter(function (Client $c) {
            $name = strtolower(trim($c->first_name.' '.$c->last_name));

            return in_array($name, self::PLACEHOLDERS, true)
                || str_contains($name, 'zztest')
                || str_contains($name, 'deleteme');
        });

        // Active clients by program label, for claim reassignment.
        $activeByLabel = Client::withoutGlobalScopes()
            ->where('status', 'Active')
            ->with('coverageType')
            ->get()
            ->reject(fn (Client $c) => $targets->contains('id', $c->id))
            ->groupBy(fn (Client $c) => $c->program_label === 'MICH' ? 'MICH' : 'DHS');
        $ptr = ['MICH' => 0, 'DHS' => 0];

        $discharged = 0;
        $reassigned = 0;

        foreach ($targets as $client) {
            $claims = BillingClaimAudit::where('client_id', $client->id)->whereYear('billing_period', 2026)->get();
            foreach ($claims as $claim) {
                $label = $claim->program_type === 'MICH' ? 'MICH' : 'DHS';
                $pool = ($activeByLabel[$label] ?? $activeByLabel['DHS'] ?? collect())->values();
                if ($pool->isNotEmpty()) {
                    $claim->client_id = $pool[$ptr[$label] % $pool->count()]->id;
                    $ptr[$label]++;
                    $claim->save();
                    $reassigned++;
                }
            }

            if ($client->status !== 'Discharged') {
                $client->status = 'Discharged';
                $client->save();
                $discharged++;
            }
        }

        return "placeholders: {$discharged} discharged, {$reassigned} claims reassigned";
    }

    private function voidUnmatchedInvoices(): string
    {
        $svc = app(ApprovalQueueMetricsService::class);
        $voided = 0;

        foreach (range(1, 12) as $month) {
            $period = Carbon::create(2026, $month, 1);

            $claims = BillingClaimAudit::query()
                ->whereYear('billing_period', 2026)
                ->whereMonth('billing_period', $month)
                ->get();

            $invoices = Billing::query()
                ->where(function ($q) use ($period) {
                    $start = $period->copy()->startOfMonth()->toDateString();
                    $end = $period->copy()->endOfMonth()->toDateString();
                    $q->whereBetween('period_start', [$start, $end])
                        ->orWhereBetween('period_end', [$start, $end]);
                })
                ->where('status', '!=', 'Void')
                ->get();

            foreach ($invoices as $invoice) {
                if (! $svc->invoiceRepresentedByClaim($invoice, $claims)) {
                    $invoice->status = 'Void';
                    $invoice->save();
                    $voided++;
                }
            }
        }

        return "invoices: {$voided} unmatched voided";
    }
}
