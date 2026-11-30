<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Wire the Document Hub missing-document categories into the compliance page:
 *  - compute $missingDocs from DocumentHubService just before the view render
 *  - expose it to the view via the compact() list
 * Anchored + idempotent; backs the controller up to .bak-dochub.
 */
class CompliancePatch6Seeder extends Seeder
{
    public function run(): void
    {
        $file = base_path('app/Http/Controllers/ComplianceController.php');
        if (! is_file($file)) {
            $this->command?->warn('CompliancePatch6 skipped: controller missing.');

            return;
        }
        $src = file_get_contents($file);
        $bak = $file.'.bak-dochub';
        if (! is_file($bak)) {
            file_put_contents($bak, $src);
        }

        $map = [
            // Compute the missing-docs categories right before the render.
            "        return view('pages.compliance.index', compact(" =>
                "        \$missingDocs = (new \\App\\Services\\DocumentHubService())->missing(\$orgId);\n\n".
                "        return view('pages.compliance.index', compact(",

            // Expose it to the view.
            "'hubDocuments', 'hubDocumentsTotal', 'prevPeriod', 'nextPeriod', 'periodOptions', 'canGoNext'" =>
                "'hubDocuments', 'hubDocumentsTotal', 'prevPeriod', 'nextPeriod', 'periodOptions', 'canGoNext', 'missingDocs'",
        ];

        $applied = 0;
        $missed = [];
        foreach ($map as $search => $replace) {
            if (strpos($src, $search) !== false) {
                $src = str_replace($search, $replace, $src);
                $applied++;
            } else {
                $missed[] = substr($search, 0, 30);
            }
        }
        file_put_contents($file, $src);

        $msg = "CompliancePatch6 — {$applied}/".count($map).' applied';
        if ($missed) {
            $msg .= ' (missed: '.implode(' | ', $missed).')';
        }
        $this->command?->info($msg);
    }
}
