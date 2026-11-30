<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Bring the Payroll period selector to parity with Billing & Claims:
 *   - Month dropdown + Year dropdown (replace the fixed 3-month pills / YTD badge)
 *   - Relative-range dropdown (Last 30 days / 6 months / 12 months) that
 *     recomputes the whole page — KPIs, tabs, and the caregiver list.
 *
 * Payroll rows key off period_key ('Y-m'), so a range resolves to the set of
 * month keys whose first-of-month falls inside the window (same gating Billing
 * uses), and filtering is a simple whereIn('period_key', ...).
 *
 * Anchored + idempotent; single-line anchors (indentation-agnostic). Backs each
 * file up to .bak-payrollrange.
 */
class PayrollRangeSelectorSeeder extends Seeder
{
    public function run(): void
    {
        $this->patchService();
        $this->patchController();
        $this->patchView();
    }

    private function patchService(): void
    {
        $file = base_path('app/Services/PayrollService.php');

        $methods = <<<'PHP'
public function parseRange(?string $range): ?array
    {
        $now = now();
        $spec = match ($range) {
            'last_30' => ['label' => 'Last 30 days', 'short' => '30d', 'start' => $now->copy()->subDays(29)->startOfDay()],
            'last_6m' => ['label' => 'Last 6 months', 'short' => '6mo', 'start' => $now->copy()->subMonthsNoOverflow(6)->startOfDay()],
            'last_year' => ['label' => 'Last 12 months', 'short' => '12mo', 'start' => $now->copy()->subMonthsNoOverflow(12)->startOfDay()],
            default => null,
        };

        if (! $spec) {
            return null;
        }

        $start = $spec['start'];
        $end = $now->copy()->endOfDay();
        $months = [];
        $cursor = $start->copy()->startOfMonth();
        $limit = $end->copy()->endOfMonth();
        while ($cursor->lessThanOrEqualTo($limit)) {
            if ($cursor->greaterThanOrEqualTo($start) && $cursor->lessThanOrEqualTo($end)) {
                $months[] = $cursor->format('Y-m');
            }
            $cursor->addMonthNoOverflow();
        }

        return [
            'key' => $range,
            'label' => $spec['label'],
            'short' => $spec['short'],
            'start' => $start,
            'end' => $end,
            'months' => $months,
        ];
    }

    public function recordsForRange(?int $organizationId, array $range): Collection
    {
        return $this->baseQuery($organizationId)
            ->whereIn('period_key', $range['months'] ?: ['__none__'])
            ->get()
            ->map(fn (PayRecord $record) => $this->recordWorkflow->refreshRecord($record));
    }

    public function summaryForRange(?int $organizationId, array $range): array
    {
        $records = $this->recordsForRange($organizationId, $range);
        $lastMonth = ! empty($range['months'])
            ? Carbon::createFromFormat('!Y-m', end($range['months']))
            : $range['end']->copy()->startOfMonth();
        $dates = $this->batchService->batchDatesForPeriod($lastMonth);

        return [
            'gross_amount' => $records->filter(fn (PayRecord $r) => $r->gross !== null)->sum('gross'),
            'caregiver_count' => $records->count(),
            'ready_count' => $records->where('status', PayRecord::STATUS_READY)->count(),
            'in_grace_count' => $records->where('status', PayRecord::STATUS_IN_GRACE)->count(),
            'late_rolled_count' => $records->where('status', PayRecord::STATUS_LATE_ROLLED)->count(),
            'held_count' => $records->where('status', PayRecord::STATUS_HELD)->count(),
            'paid_count' => $records->where('status', PayRecord::STATUS_PAID)->count(),
            'build_date' => $dates['build_date'],
            'pay_date' => $dates['pay_date'],
            'build_date_label' => $dates['build_date']->format('D M j'),
            'pay_date_label' => $dates['pay_date']->format('D M j'),
        ];
    }

    public function tabCountsForRange(?int $organizationId, array $range): array
    {
        $records = $this->recordsForRange($organizationId, $range);

        return [
            'all' => $records->count(),
            'ready' => $records->where('status', PayRecord::STATUS_READY)->count(),
            'in_grace' => $records->where('status', PayRecord::STATUS_IN_GRACE)->count(),
            'late_rolled' => $records->where('status', PayRecord::STATUS_LATE_ROLLED)->count(),
            'held' => $records->where('status', PayRecord::STATUS_HELD)->count(),
            'paid' => $records->where('status', PayRecord::STATUS_PAID)->count(),
        ];
    }

    public function buildRangeSubtitle(?int $organizationId, array $range): string
    {
        $summary = $this->summaryForRange($organizationId, $range);

        return sprintf(
            '%s · %d caregivers · %d ready · %d in grace · %d held · %d paid',
            $range['label'],
            $summary['caregiver_count'],
            $summary['ready_count'],
            $summary['in_grace_count'],
            $summary['held_count'],
            $summary['paid_count']
        );
    }

    public function getIndexData(?int $organizationId, array $filters): array
PHP;

        $map = [
            // normalizeFilters carries the range key through
            '\'held\' => ! empty($filters[\'held\']) ? true : null,'
                => '\'held\' => ! empty($filters[\'held\']) ? true : null,'."\n            ".'\'range\' => $filters[\'range\'] ?? null,',
            // insert range methods before getIndexData()
            'public function getIndexData(?int $organizationId, array $filters): array'
                => $methods,
            // getIndexData computes the active range once
            '$period = $this->parsePeriod($filters[\'period\'] ?? null);'
                => '$period = $this->parsePeriod($filters[\'period\'] ?? null);'."\n        ".'$range = $this->parseRange($filters[\'range\'] ?? null);',
            // range-aware summary / tabs / subtitle
            '\'summary\' => $this->summaryForPeriod($organizationId, $period),'
                => '\'range\' => $range,'."\n            ".'\'summary\' => $range ? $this->summaryForRange($organizationId, $range) : $this->summaryForPeriod($organizationId, $period),',
            '\'tabCounts\' => $this->tabCounts($organizationId, $period),'
                => '\'tabCounts\' => $range ? $this->tabCountsForRange($organizationId, $range) : $this->tabCounts($organizationId, $period),',
            '\'subtitle\' => $this->buildSubtitle($organizationId, $period),'
                => '\'subtitle\' => $range ? $this->buildRangeSubtitle($organizationId, $range) : $this->buildSubtitle($organizationId, $period),',
            // range-aware record query
            '$query = $this->baseQuery($organizationId)->forPeriod($periodKey);'
                => '$__range = $this->parseRange($filters[\'range\'] ?? null);'."\n        ".'$query = $this->baseQuery($organizationId);'."\n        ".'if ($__range) { $query->whereIn(\'period_key\', $__range[\'months\'] ?: [\'__none__\']); } else { $query->forPeriod($periodKey); }',
        ];

        $this->patch($file, $map, 'service');
    }

    private function patchController(): void
    {
        $file = base_path('app/Http/Controllers/PayrollController.php');

        $map = [
            // filterPayload carries the range query param
            '\'held\' => $request->boolean(\'held\'),'
                => '\'held\' => $request->boolean(\'held\'),'."\n            ".'\'range\' => $request->query(\'range\'),',
            // build the period from month + year when the dropdowns are used
            '$period = $this->payrollService->parsePeriod($filters[\'period\']);'
                => 'if ($request->filled(\'year\') && $request->filled(\'month\')) {'."\n            ".'$filters[\'period\'] = sprintf(\'%04d-%02d\', (int) $request->query(\'year\'), (int) $request->query(\'month\'));'."\n        }\n\n        ".'$period = $this->payrollService->parsePeriod($filters[\'period\']);',
        ];

        $this->patch($file, $map, 'controller');
    }

    private function patchView(): void
    {
        $file = base_path('resources/views/pages/payroll/index.blade.php');

        $dropdowns = <<<'HTML'
<form method="GET" action="{{ route('payroll') }}" class="flex flex-wrap items-center gap-2">
                    @foreach(['status','search','caregiver_type','live_in','in_grace'] as $__k)
                        @if(!empty($filters[$__k] ?? null))<input type="hidden" name="{{ $__k }}" value="{{ $filters[$__k] }}">@endif
                    @endforeach
                    <select name="month" onchange="this.form.range.value=''; this.form.submit()" class="px-3 py-2 text-[12px] border border-[#e2e8f0] rounded-xl bg-white">
                        @foreach(range(1, 12) as $__m)
                            <option value="{{ sprintf('%02d', $__m) }}" {{ (int) $period->month === $__m ? 'selected' : '' }}>{{ \Illuminate\Support\Carbon::create(2000, $__m, 1)->format('F') }}</option>
                        @endforeach
                    </select>
                    <select name="year" onchange="this.form.range.value=''; this.form.submit()" class="px-3 py-2 text-[12px] border border-[#e2e8f0] rounded-xl bg-white">
                        @foreach(range((int) date('Y'), (int) date('Y') - 3) as $__y)
                            <option value="{{ $__y }}" {{ (int) $period->year === $__y ? 'selected' : '' }}>{{ $__y }}</option>
                        @endforeach
                    </select>
                    <select name="range" onchange="this.form.submit()" class="px-3 py-2 text-[12px] border rounded-xl bg-white {{ ($range ?? null) ? 'text-[#2563eb] font-semibold border-[#2563eb]' : 'text-[#475569] border-[#e2e8f0]' }}">
                        <option value="">Specific month</option>
                        <option value="last_30" {{ ($filters['range'] ?? '') === 'last_30' ? 'selected' : '' }}>Last 30 days</option>
                        <option value="last_6m" {{ ($filters['range'] ?? '') === 'last_6m' ? 'selected' : '' }}>Last 6 months</option>
                        <option value="last_year" {{ ($filters['range'] ?? '') === 'last_year' ? 'selected' : '' }}>Last 12 months</option>
                    </select>
                </form>
HTML;

        $map = [
            // 1. queryParams: don't let month/year leak into rebuilt links
            'request()->except(\'page\'),'
                => 'request()->except([\'page\', \'month\', \'year\']),',
            // 2. YTD badge -> Month / Year / Range dropdowns
            '<span class="px-3.5 py-1.5 text-[12px] font-semibold rounded-full bg-white text-[#475569] border border-[#e2e8f0]">{{ $period->format(\'Y\') }} YTD</span>'
                => $dropdowns,
            // 3-4. arrows force month mode (clear range)
            '$queryParams([\'period\' => $prevPeriod->format(\'Y-m\')])'
                => '$queryParams([\'period\' => $prevPeriod->format(\'Y-m\'), \'range\' => \'\'])',
            '$queryParams([\'period\' => $nextPeriod->format(\'Y-m\')])'
                => '$queryParams([\'period\' => $nextPeriod->format(\'Y-m\'), \'range\' => \'\'])',
            // 5. recent-month pills force month mode
            '$queryParams([\'period\' => $opt[\'value\']])'
                => '$queryParams([\'period\' => $opt[\'value\'], \'range\' => \'\'])',
            // 6. filter/search form keeps the active range
            '<form method="GET" action="{{ route(\'payroll\') }}" class="p-4 flex flex-wrap items-center gap-3 border-b border-[#e6eef9]">'
                => '<form method="GET" action="{{ route(\'payroll\') }}" class="p-4 flex flex-wrap items-center gap-3 border-b border-[#e6eef9]"><input type="hidden" name="range" value="{{ $filters[\'range\'] ?? \'\' }}">',
            // 7. gross card label range-aware
            '\'label\' => \'Gross this cycle (\'.$period->format(\'M\').\')\','
                => '\'label\' => ($range ?? null) ? \'Gross (\'.$range[\'short\'].\')\' : \'Gross this cycle (\'.$period->format(\'M\').\')\',',
        ];

        $this->patch($file, $map, 'view');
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
        $bak = $file.'.bak-payrollrange';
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
                $missed[] = substr($s, 0, 55);
            }
        }
        file_put_contents($file, $src);
        $msg = ucfirst($label)." — {$applied}/".count($map).' applied';
        if ($missed) {
            $msg .= "\n  MISSED:\n   - ".implode("\n   - ", $missed);
        }
        $this->command?->info($msg);
    }
}
