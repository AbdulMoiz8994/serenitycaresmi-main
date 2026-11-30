<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Client-chart Billing tab: make the "Total billed / Collected / Outstanding"
 * summary cards reflect BOTH billing sources (DHS `billings` invoices + the
 * `claimAudits` 837P claims), matching the unified Billing History list below.
 *
 * Preserves the existing billings status logic and uses each claim's own
 * paid_at to split paid vs outstanding. Idempotent: skips a replacement whose
 * result is already present, and warns on any anchor it can't find.
 */
class UnifyBillingCardsSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('resources/views/pages/clients/tabs/billing.blade.php');

        if (! is_file($path)) {
            $this->command->error("UnifyBillingCardsSeeder: file not found: {$path}");
            return;
        }

        // Back up before editing.
        $backup = $path . '.bak-cards';
        if (! is_file($backup)) {
            copy($path, $backup);
            $this->command->info("Backed up to {$backup}");
        }

        $src = file_get_contents($path);

        $reps = [
            // Collected: existing Paid billings + claims that have been paid.
            [
                "\$paid = \$client->billings->where('status', 'Paid')->sum('total_amount');",
                "\$paid = \$client->billings->where('status', 'Paid')->sum('total_amount') + \$client->claimAudits->whereNotNull('paid_at')->sum('paid_amount');",
            ],
            // Outstanding: existing Pending/Sent billings + claims not yet paid.
            [
                "\$outstanding = \$client->billings->whereIn('status', ['Pending', 'Sent'])->sum('total_amount');",
                "\$outstanding = \$client->billings->whereIn('status', ['Pending', 'Sent'])->sum('total_amount') + \$client->claimAudits->whereNull('paid_at')->sum('total_amount');",
            ],
            // Total billed: billings + claims.
            [
                "\$billed = \$client->billings->sum('total_amount');",
                "\$billed = \$client->billings->sum('total_amount') + \$client->claimAudits->sum('total_amount');",
            ],
            // Invoice count sub-label: billings + claims.
            [
                ":sub=\"\$client->billings->count().' invoice(s)'\"",
                ":sub=\"(\$client->billings->count() + \$client->claimAudits->count()).' invoice(s)'\"",
            ],
        ];

        $applied = 0;
        $skipped = 0;
        $missed  = 0;

        foreach ($reps as [$old, $new]) {
            if (strpos($src, $new) !== false) {
                $skipped++;
                $this->command->warn('SKIP (already applied): ' . substr($old, 0, 45));
                continue;
            }
            if (strpos($src, $old) === false) {
                $missed++;
                $this->command->error('MISSED anchor: ' . substr($old, 0, 60));
                continue;
            }
            $src = str_replace($old, $new, $src);
            $applied++;
            $this->command->info('OK: ' . substr($old, 0, 45));
        }

        if ($applied > 0) {
            file_put_contents($path, $src);
        }

        $this->command->info("UnifyBillingCardsSeeder: applied {$applied}, skipped {$skipped}, missed {$missed}.");
        if ($missed > 0) {
            $this->command->error('One or more anchors were not found — file left as-is for those. Review before deploying.');
        }
    }
}
