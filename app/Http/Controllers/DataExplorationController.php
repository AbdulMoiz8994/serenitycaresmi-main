<?php

namespace App\Http\Controllers;

use App\Services\DataExplorationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DataExplorationController extends Controller
{
    public function __construct(
        protected DataExplorationService $exploration,
    ) {}

    public function index(Request $request)
    {
        if (! $request->boolean('classic')) {
            return $this->explore($request);
        }

        return view('pages.data-exploration.index', $this->exploration->pageData(
            $this->organizationId(),
            $request,
            $request->user(),
        ));
    }

    public function query(Request $request): JsonResponse
    {
        $dataset = $request->input('dataset', 'visits');
        $config = [
            'date_preset' => $request->input('date_preset'),
            'date_from' => $request->input('date_from'),
            'date_to' => $request->input('date_to'),
            'status' => $request->input('status'),
            'county' => $request->input('county'),
            'program' => $request->input('program'),
            'employee_id' => $request->integer('employee_id') ?: null,
            'client_id' => $request->integer('client_id') ?: null,
            'group_by' => $request->input('group_by'),
            'aggregate' => $request->input('aggregate', 'count'),
            'chart_type' => $request->input('chart_type', 'bar'),
        ];

        $result = $this->exploration->query(
            $this->organizationId(),
            $dataset,
            $config,
            $request->user(),
        );

        return response()->json(['ok' => true, ...$result]);
    }

    public function saveView(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'dataset' => 'required|string',
            'config' => 'required|array',
            'schedule_frequency' => 'nullable|in:daily,weekly',
        ]);

        $view = $this->exploration->saveView(
            $this->organizationId(),
            $request->user(),
            $validated['name'],
            $validated['dataset'],
            $validated['config'],
            $validated['schedule_frequency'] ?? null,
        );

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => 'View saved.', 'view_id' => $view->id]);
        }

        return back()->with('success', 'View saved.');
    }

    public function deleteView(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $deleted = $this->exploration->deleteView(
            $this->organizationId(),
            $request->user(),
            $id,
        );

        if (! $deleted) {
            abort(404);
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'message' => 'View deleted.']);
        }

        return back()->with('success', 'View deleted.');
    }

    public function export(Request $request): Response|StreamedResponse
    {
        $dataset = $request->input('dataset', 'visits');
        $format = strtolower((string) $request->input('format', 'csv'));
        $config = $request->only([
            'date_preset', 'date_from', 'date_to', 'status', 'county', 'program',
            'employee_id', 'client_id', 'group_by', 'aggregate', 'chart_type',
        ]);
        $orgId = $this->organizationId();
        $user = $request->user();

        [$headers, $rows] = $this->exploration->exportCsv($orgId, $dataset, $config, $user);
        $this->exploration->logExport($orgId, $user, $dataset, $format, count($rows), $config);

        if ($format === 'xlsx') {
            return $this->exploration->exportXlsx($orgId, $dataset, $config, $user);
        }

        if ($format === 'pdf') {
            return $this->exploration->exportPdf($orgId, $dataset, $config, $user);
        }

        $filename = 'data-exploration-'.$dataset.'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);

            foreach ($rows as $row) {
                fputcsv($out, $row);
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    // ── Sep 2026 rebuild: one explorer for every data source (old page at ?classic=1) ──
    protected function explore(Request $request)
    {
        $svc = app(\App\Services\DataExploration\ExploreService::class);
        $org = $this->organizationId();
        $user = $request->user();

        $views = \App\Models\DataExplorationView::query()
            ->where('user_id', $user->id)
            ->latest('id')->get(['id', 'name', 'dataset', 'config'])
            ->filter(fn ($v) => isset(\App\Services\DataExploration\ExploreService::DATASETS[$v->dataset]) && is_array($v->config))
            ->map(fn ($v) => ['id' => $v->id, 'name' => $v->name, 'config' => $v->config])->values();

        $init = ['q' => $request->query('q', $request->query('prompt'))];
        if ($id = $request->integer('view')) {
            $init['cfg'] = optional($views->firstWhere('id', $id))['config'];
        }
        if (empty($init['cfg'])) {
            $cfg = array_filter($request->only(['starter', 'ds', 'group', 'measures', 'p', 'program', 'county', 'status', 'pick']), fn ($v) => $v !== null && $v !== '');
            $init['cfg'] = $cfg ?: null;
        }

        return view('pages.data-exploration.explore', [
            'title' => 'Data Exploration',
            'catalog' => $svc->catalog($org),
            'views' => $views,
            'init' => $init,
        ]);
    }

    public function run(Request $request): JsonResponse
    {
        $svc = app(\App\Services\DataExploration\ExploreService::class);
        $in = $request->all();
        if (trim((string) ($in['q'] ?? '')) !== '') {
            $parsed = $svc->parse((string) $in['q']);
            if (! $parsed) {
                return response()->json(['ok' => false, 'nomatch' => true]);
            }
            $in = $parsed;
        }

        return response()->json($svc->run($this->organizationId(), $in, $request->user()));
    }

    public function x(Request $request): Response|StreamedResponse
    {
        $svc = app(\App\Services\DataExploration\ExploreService::class);
        $org = $this->organizationId();
        $format = strtolower((string) $request->query('format', 'csv'));
        $detail = $request->boolean('detail');
        [$title, $head, $rows, $res] = $svc->table($org, $request->except(['format', 'detail']), $detail);
        try {
            $this->exploration->logExport($org, $request->user(), $res['cfg']['ds'], $format, count($rows), $res['cfg']);
        } catch (\Throwable $e) {
        }
        $name = 'data-exploration-'.\Illuminate\Support\Str::slug($title).($detail ? '-rows' : '').'-'.now()->format('Y-m-d');

        if ($format === 'xlsx') {
            $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sh = $book->getActiveSheet();
            $sh->setTitle('Data');
            $sh->fromArray(array_merge([$head], $rows), null, 'A1');
            $sh->getStyle('1:1')->getFont()->setBold(true);
            foreach (range(1, count($head)) as $i) {
                $sh->getColumnDimensionByColumn($i)->setAutoSize(true);
            }

            return response()->streamDownload(function () use ($book) {
                (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');
            }, $name.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
        }

        if ($format === 'pdf') {
            $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES);
            $html = '<html><head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#12302c}h1{font-size:15px;margin:0 0 4px}p{margin:0 0 10px;color:#46615c}table{border-collapse:collapse;width:100%}th{background:#e6f4f1;text-align:left;padding:5px;font-size:9px;text-transform:uppercase}td{padding:4px 5px;border-bottom:1px solid #dfe7e5}</style></head><body>'
                .'<h1>'.$e($title).'</h1><p>'.strip_tags($res['answer']).'</p><p>'.$e(implode(' · ', $res['tags'])).' · generated '.now()->format('M j, Y g:i A').'</p>'
                .'<table><thead><tr>'.collect($head)->map(fn ($h) => '<th>'.$e($h).'</th>')->implode('').'</tr></thead><tbody>'
                .collect($rows)->map(fn ($r) => '<tr>'.collect($r)->map(fn ($v) => '<td>'.$e(is_float($v) ? number_format($v, 2) : $v).'</td>')->implode('').'</tr>')->implode('')
                .'</tbody></table></body></html>';

            return \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('letter', count($head) > 5 ? 'landscape' : 'portrait')->download($name.'.pdf');
        }

        return response()->streamDownload(function () use ($head, $rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, $head);
            foreach ($rows as $r) {
                fputcsv($out, $r);
            }
            fclose($out);
        }, $name.'.csv', ['Content-Type' => 'text/csv']);
    }

    private function organizationId(): ?int
    {
        $user = auth()->user();

        return $user?->isSuperAdmin() ? null : $user?->organization_id;
    }
}
