<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\Inbox\CommunicationsReportService;
use App\Services\Reports\ReportExportService;
use App\Services\Reports\ReportsDataService;
use App\Services\Reports\ReportsHubService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Reports hub (Sep 28 2026): one left list, 11 reports, one period filter
 * (last month · a specific month · last 3 months · all). Old report URLs redirect
 * to the report that replaced them. Schedules / custom builder stay in ReportsController.
 */
class ReportsHubController extends Controller
{
    public function __construct(protected ReportsHubService $hub) {}

    protected function orgId(): ?int
    {
        $u = auth()->user();

        return $u->isSuperAdmin() ? null : $u->organization_id;
    }

    /** Old ?period=YYYY-MM links map onto the new filter. */
    protected function p(Request $request): string
    {
        $p = (string) $request->query('p', '');
        if ($p === '' && preg_match('/^\d{4}-\d{2}$/', (string) $request->query('period'))) {
            $p = (string) $request->query('period');
        }

        return in_array($p, ['last', '3m', 'all'], true) || preg_match('/^\d{4}-\d{2}$/', $p) ? $p : 'last';
    }

    public function index(Request $request)
    {
        return $this->show($request, 'overview');
    }

    public function communications(Request $request)
    {
        return $this->show($request, 'communications');
    }

    public function show(Request $request, string $report)
    {
        if (\App\Support\Access::hiddenReport($report)) {
            abort_if(\App\Support\Access::hiddenReport('census'), 403);

            return redirect()->route('reports.show', ['report' => 'census']);
        }
        if (isset(ReportsHubService::LEGACY[$report])) {
            return redirect()->route('reports.show', array_merge($request->query(), ['report' => ReportsHubService::LEGACY[$report]]));
        }
        if ($report === 'communications' && $request->route()?->getName() === 'reports.show') {
            return redirect()->route('reports.communications', $request->query());
        }
        abort_unless(isset(ReportsHubService::REPORTS[$report]), 404);
        $org = $this->orgId();
        $range = $this->hub->range($this->p($request), $org);
        $vars = [
            'title' => ReportsHubService::REPORTS[$report]['name'].' · Reports',
            'slug' => $report,
            'range' => $range,
            'dataMonths' => $this->hub->dataMonths($org),
            'badges' => Cache::remember('reports.hub.badges.'.($org ?? 'all'), 300, fn () => $this->hub->badges($org)),
            'data' => [],
            'filters' => [],
        ];

        if ($report === 'communications') {
            $vars += $this->commsVars($request, $org, $range);
        } elseif ($report === 'custom') {
            // Sep 2026: "Build a report" moved into Data Exploration (one builder in the app). Old builder: ?classic=1
            if (! $request->boolean('classic')) {
                return redirect('/data-exploration'.(($pq = $request->query('prompt')) ? '?q='.urlencode((string) $pq) : ''));
            }
            $filters = [
                'program' => $request->query('program', 'all'), 'prompt' => $request->query('prompt'), 'source' => $request->query('source'),
                'columns' => $request->query('columns'), 'filter_chips' => $request->query('filter_chips'), 'group_by' => $request->query('group_by'), 'schedule' => $request->query('schedule'),
            ];
            $vars['filters'] = $filters;
            $vars['data'] = app(ReportsDataService::class)->report('custom-builder', $org, now()->startOfMonth(), $filters);
        } else {
            $vars['data'] = $this->hub->build($report, $org, $range);
        }

        return view('pages.reports.hub', $vars);
    }

    protected function commsFilters(Request $request): array
    {
        return [
            'ch' => (string) $request->query('ch', ''),
            'party' => (string) $request->query('party', ''),
            'by' => (string) $request->query('by', ''),
            'person' => preg_match('/^(client|employee):\d+$/', (string) $request->query('person')) ? (string) $request->query('person') : '',
            'only' => $request->query('only') === 'open' ? 'open' : '',
            'q' => trim((string) $request->query('q', '')),
        ];
    }

    protected function commsVars(Request $request, ?int $org, array $range): array
    {
        $svc = app(CommunicationsReportService::class);
        $f = $this->commsFilters($request);
        $chartMonths = count($range['months']) >= 3 ? $range['months'] : collect(range(5, 0))->map(fn ($i) => end($range['months'])->copy()->subMonthsNoOverflow($i))->all();
        $all = $svc->rows($org, $chartMonths[0]->copy()->startOfMonth()->min($range['from']), $range['to'], array_merge($f, ['q' => '', 'only' => '']));
        $inRange = $all->filter(fn ($r) => Carbon::parse($r['at'])->between($range['from'], $range['to']))->values();
        $rows = $svc->filter($inRange, ['q' => $f['q'], 'only' => $f['only']]);
        $byMonth = [];
        foreach ($chartMonths as $m) {
            $byMonth[$m->format('Y-m')] = 0;
        }
        foreach ($all as $r) {
            $k = Carbon::parse($r['at'])->format('Y-m');
            if (isset($byMonth[$k])) {
                $byMonth[$k]++;
            }
        }

        return [
            'cf' => $f, 'cRows' => $rows, 'cShown' => $rows->take(300), 'cKpis' => $svc->kpis($inRange), 'cByChannel' => $svc->byChannel($inRange), 'cByMonth' => $byMonth,
            'cPersonLabel' => $svc->personLabel($f['person']), 'cChannels' => CommunicationsReportService::CHANNELS, 'cParties' => CommunicationsReportService::PARTIES, 'cHandlers' => CommunicationsReportService::HANDLERS,
        ];
    }

    public function export(Request $request, string $report)
    {
        abort_if(\App\Support\Access::hiddenReport($report), 403);
        if (isset(ReportsHubService::LEGACY[$report]) && $report !== 'custom-builder') {
            return redirect()->route('reports.export', array_merge($request->query(), ['report' => ReportsHubService::LEGACY[$report]]));
        }
        if ($report === 'custom' || $report === 'custom-builder') {
            return app(ReportsController::class)->export($request, 'custom-builder');
        }
        if ($report === 'communications') {
            return redirect()->route('reports.communications.export', $request->query());
        }
        abort_unless(isset(ReportsHubService::REPORTS[$report]), 404);
        $org = $this->orgId();
        $range = $this->hub->range($this->p($request), $org);
        $format = in_array($request->query('format'), ['csv', 'xlsx', 'pdf'], true) ? $request->query('format') : 'csv';

        return app(ReportExportService::class)->download(
            ['name' => ReportsHubService::REPORTS[$report]['name'], 'slug' => $report],
            $this->hub->flat($report, $org, $range),
            $range['label'],
            $format,
        );
    }
}
