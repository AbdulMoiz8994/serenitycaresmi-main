<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Consistency fix for summaryForRange(): the dollar tiles summed every whole
 * month that TOUCHED the range window (so "Last 30 days" counted both July and
 * August billing), while the claim list/count scoped billing_period to the exact
 * day window (August only). That made "Billed (30d) $298,061 / 6 claims"
 * contradict itself. Gate the month loop on the SAME window the records use, so
 * a month contributes dollars only when its billing_period falls inside it.
 *
 * Anchored + idempotent; backs the service up to .bak-rangemonthfix.
 */
class BillingRangeMonthFixSeeder extends Seeder
{
    public function run(): void
    {
        $file = base_path('app/Services/BillingClaimsAuditService.php');
        if (! is_file($file)) {
            $this->command?->warn('MISSING: '.$file);

            return;
        }
        $src = file_get_contents($file);
        $bak = $file.'.bak-rangemonthfix';
        if (! is_file($bak)) {
            file_put_contents($bak, $src);
        }

        $search = 'while ($cursor->lessThanOrEqualTo($rangeEnd)) {';
        $replace = "while (\$cursor->lessThanOrEqualTo(\$rangeEnd)) {\n            if (\$cursor->lessThan(\$range['start']) || \$cursor->greaterThan(\$range['end'])) {\n                \$cursor->addMonthNoOverflow();\n                continue;\n            }";

        if (strpos($src, $search) === false) {
            $this->command?->warn('anchor MISSED (already patched?)');

            return;
        }

        $src = str_replace($search, $replace, $src);
        file_put_contents($file, $src);
        $this->command?->info('Range month-window gate applied.');
    }
}
