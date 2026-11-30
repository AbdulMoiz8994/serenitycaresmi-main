<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Two QA polish fixes:
 *  (1) Client chart Billing card read from claimAudits (the real claims) instead
 *      of the empty `billings` invoices table, so it reflects the Billing tab.
 *  (2) Bulk-import result uses a dedicated flash key so only the detailed banner
 *      shows, not the app's global success toast too.
 *
 * Anchored + idempotent; backs each file up to .bak-qafix.
 */
class BillingQaFixSeeder extends Seeder
{
    public function run(): void
    {
        // ---------------- (1) chart Billing card ----------------
        $cardSearch = <<<'PHP'
($client->billings->whereIn('status', ['Pending','Sent'])->count() ? '$'.number_format($client->billings->whereIn('status', ['Pending','Sent'])->sum('total_amount'), 2).' outstanding' : ($client->billings->count() ? 'Paid in full' : 'No invoices yet'))
PHP;
        $cardReplace = <<<'PHP'
($client->claimAudits->whereIn('billing_status', ['sent','submitted','pending_payment','underpaid'])->count() ? '$'.number_format($client->claimAudits->whereIn('billing_status', ['sent','submitted','pending_payment','underpaid'])->sum('total_amount'), 2).' awaiting' : ($client->claimAudits->count() ? '$'.number_format($client->claimAudits->sum('total_amount'), 2).' billed' : 'No claims yet'))
PHP;
        $ca = $this->patch(base_path('resources/views/pages/clients/show.blade.php'), [$cardSearch => $cardReplace]);
        $this->command?->info("Chart card — {$ca} applied");

        // ---------------- (2) import flash de-dup ----------------
        $controller = [
            "return back()->with('error', 'Could not read that file: '.\$e->getMessage());"
                => "return back()->with('billing_import_error', 'Could not read that file: '.\$e->getMessage());",
            "return back()->with('success', \$summary['message']);"
                => "return back()->with('billing_import', \$summary['message']);",
        ];
        $co = $this->patch(base_path('app/Http/Controllers/BillingBulkImportController.php'), $controller);
        $this->command?->info("Controller — {$co} applied");

        $banner = [
            "@if(session('success') || session('error'))"
                => "@if(session('billing_import') || session('billing_import_error'))",
            "{{ session('error') ? 'bg-[#dc2626]' : 'bg-[#059669]' }}"
                => "{{ session('billing_import_error') ? 'bg-[#dc2626]' : 'bg-[#059669]' }}",
            "{{ session('success') ?? session('error') }}"
                => "{{ session('billing_import') ?? session('billing_import_error') }}",
        ];
        $bn = $this->patch(base_path('resources/views/pages/billing-claims-audit/index.blade.php'), $banner);
        $this->command?->info("Banner — {$bn} applied");
    }

    /**
     * @param  array<string,string>  $map
     */
    private function patch(string $file, array $map): int
    {
        if (! is_file($file)) {
            $this->command?->warn('MISSING: '.$file);

            return 0;
        }
        $src = file_get_contents($file);
        $bak = $file.'.bak-qafix';
        if (! is_file($bak)) {
            file_put_contents($bak, $src);
        }
        $applied = 0;
        foreach ($map as $search => $replace) {
            if (strpos($src, $search) !== false) {
                $src = str_replace($search, $replace, $src);
                $applied++;
            } else {
                $this->command?->warn('  anchor MISSED: '.substr($search, 0, 45));
            }
        }
        file_put_contents($file, $src);

        return $applied;
    }
}
