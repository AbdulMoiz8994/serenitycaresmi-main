<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Phase-2: surface the true EVV "needs review" backlog on the Visit Reports page.
 *
 * The five KPI tiles were all scoped to the selected date range (default "this
 * week"), so the "Needs review" tile read 0 even though clients like Grace carry
 * historical unresolved exceptions — contradicting the "41 need review" on the
 * client's Visits tab. "Needs review" is a backlog, not a this-week metric, so:
 *   - a new openNeedsReviewBacklog() counts ALL open needs-review across dates,
 *   - the tile shows that true count, and
 *   - clicking the tile applies an "all" date preset so the items actually appear.
 * The resolution actions (approve-location / approve-correction) already exist and
 * work — this just makes the backlog discoverable and the numbers reconcile.
 */
class VisitReportsBacklogSeeder extends Seeder
{
    private int $applied = 0;

    private array $missed = [];

    public function run(): void
    {
        $f = base_path('app/Services/VisitReportService.php');
        $s = file_get_contents($f);

        if (str_contains($s, 'openNeedsReviewBacklog')) {
            $this->command?->info('Backlog counter already present — nothing to do.');

            return;
        }

        // 1. Add an "all" date preset (wide range) to datePresetRange().
        $s = $this->rep(
            $s,
            "'this_week' => [now()->startOfWeek()->toDateString(), now()->endOfWeek()->toDateString()],",
            "'this_week' => [now()->startOfWeek()->toDateString(), now()->endOfWeek()->toDateString()],\n            'all' => ['2000-01-01', '2100-01-01'],"
        );

        // 2. Point the "Needs review" tile at the all-time backlog + reveal-on-click.
        $s = $this->rep(
            $s,
            "['key' => 'needs_review', 'label' => 'Needs review', 'value' => \$counts['needs_review'], 'filter' => self::STATUS_NEEDS_REVIEW],",
            "['key' => 'needs_review', 'label' => 'Needs review', 'value' => \$this->openNeedsReviewBacklog(\$orgId, \$filters), 'filter' => self::STATUS_NEEDS_REVIEW, 'date_preset' => 'all'],"
        );

        // 3. Add the backlog counter method just before buildCounters().
        $method = "private function openNeedsReviewBacklog(?int \$orgId, array \$filters): int\n"
            ."    {\n"
            ."        return \$this->fetchVisits(\$orgId, array_merge(\$filters, [\n"
            ."            'report_status' => null,\n"
            ."            'date_from' => '2000-01-01',\n"
            ."            'date_to' => '2100-01-01',\n"
            ."        ]), forCounters: true)\n"
            ."            ->filter(fn (\$v) => \$this->resolveReportStatus(\$v) === self::STATUS_NEEDS_REVIEW)\n"
            ."            ->count();\n"
            ."    }\n\n    ";
        $s = $this->rep(
            $s,
            'private function buildCounters(?int $orgId, array $filters): array',
            $method.'private function buildCounters(?int $orgId, array $filters): array'
        );

        file_put_contents($f, $s);

        $this->command?->info("Applied {$this->applied} change(s).");
        if ($this->missed) {
            $this->command?->warn('MISSED '.count($this->missed).':');
            foreach ($this->missed as $m) {
                $this->command?->warn('   - '.$m);
            }
        }
    }

    private function rep(string $haystack, string $search, string $replace): string
    {
        if (strpos($haystack, $search) !== false) {
            $this->applied++;

            return str_replace($search, $replace, $haystack);
        }
        $this->missed[] = substr($search, 0, 60);

        return $haystack;
    }
}
