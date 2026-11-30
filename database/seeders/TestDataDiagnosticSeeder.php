<?php

namespace Database\Seeders;

use App\Models\Billing;
use App\Models\BillingClaimAudit;
use App\Models\Client;
use App\Models\Employee;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * READ-ONLY diagnostic. Reports test-pattern records and the July supplemental
 * invoices so the purge (#2) and the invoice-fold (#1) can be precise. Writes
 * nothing.
 */
class TestDataDiagnosticSeeder extends Seeder
{
    /** Obvious placeholder full names (case-insensitive). */
    private const PLACEHOLDER_NAMES = [
        'john doe', 'jane smith', 'robert johnson', 'mary williams',
        'barbara brown', 'patricia miller', 'linda wilson', 'james davis',
        'michael rodriguez', 'david martinez', 'sarah connor', 'lisa anderson',
        'angela thompson', 'kevin jackson',
    ];

    public function run(): void
    {
        $out = [];

        // ── Active clients ────────────────────────────────────────────────
        $clients = Client::withoutGlobalScopes()->get();
        $active = $clients->where('status', 'Active');
        $out[] = 'CLIENTS: '.$clients->count().' total · '.$active->count().' active';

        $placeholderClients = $active->filter(function (Client $c) {
            $name = strtolower(trim($c->first_name.' '.$c->last_name));

            return in_array($name, self::PLACEHOLDER_NAMES, true)
                || str_contains($name, 'zztest')
                || str_contains($name, 'deleteme')
                || str_contains($name, 'test');
        });
        $out[] = 'Placeholder-named ACTIVE clients: '.$placeholderClients->count();
        foreach ($placeholderClients as $c) {
            $claimCount = BillingClaimAudit::where('client_id', $c->id)->whereYear('billing_period', 2026)->count();
            $out[] = "  [{$c->id}] ".trim($c->first_name.' '.$c->last_name)." · ssn=".($c->ssn_last4 ?: 'none')." · 2026 claims={$claimCount}";
        }

        // Clients with no SSN on file (weaker signal, count only).
        $noSsn = $active->filter(fn (Client $c) => empty($c->ssn_last4));
        $out[] = 'Active clients with NO ssn_last4: '.$noSsn->count();

        // ── Caregivers ────────────────────────────────────────────────────
        $cgs = Employee::withoutGlobalScopes()->where('position', 'Caregiver')->get();
        $placeholderCgs = $cgs->filter(function (Employee $e) {
            $name = strtolower(trim($e->first_name.' '.$e->last_name));

            return in_array($name, self::PLACEHOLDER_NAMES, true)
                || str_contains($name, 'zztest') || str_contains($name, 'deleteme') || str_contains($name, 'test')
                || in_array((string) $e->ssn_last4, ['3300', '3301', '3302', '3303', '3304', '3305', '3306', '3307', '3308', '3309', '3333'], true);
        });
        $out[] = 'Placeholder/test caregivers: '.$placeholderCgs->count();
        foreach ($placeholderCgs as $e) {
            $out[] = "  [{$e->id}] ".trim($e->first_name.' '.$e->last_name)." · ssn=".($e->ssn_last4 ?: 'none')." · status=".($e->status ?: 'null');
        }

        // ── July supplemental invoices (the #1 driver) ────────────────────
        $start = Carbon::create(2026, 7, 1)->toDateString();
        $end = Carbon::create(2026, 7, 31)->toDateString();
        $invoices = Billing::query()
            ->where(function ($q) use ($start, $end) {
                $q->whereBetween('period_start', [$start, $end])
                    ->orWhereBetween('period_end', [$start, $end]);
            })->get();
        $out[] = 'JULY Billing invoices: '.$invoices->count().' · total $'.number_format((float) $invoices->sum('total_amount'), 2);
        foreach ($invoices as $inv) {
            $client = Client::withoutGlobalScopes()->find($inv->client_id);
            $cname = $client ? trim($client->first_name.' '.$client->last_name) : 'client#'.$inv->client_id;
            $out[] = "  {$inv->invoice_number} · {$cname} · \$".number_format((float) $inv->total_amount, 2)." · {$inv->status}";
        }

        $this->command?->info("\n".implode("\n", $out));
    }
}
