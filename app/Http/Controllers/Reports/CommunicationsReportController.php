<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Communication;
use App\Services\Inbox\CommunicationsReportService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports › Communications (Sep 28 2026) — replaces the old Communications tab.
 * Working queues live in Inbox and Messages; this is the log + statistics.
 */
class CommunicationsReportController extends Controller
{
    public function __construct(protected CommunicationsReportService $report) {}

    protected function orgId(): ?int
    {
        $u = auth()->user();

        return $u->isSuperAdmin() ? null : $u->organization_id;
    }

    protected function filters(Request $request): array
    {
        return [
            'range' => array_key_exists((string) $request->query('range'), CommunicationsReportService::RANGES) ? (string) $request->query('range') : '1',
            'ch' => (string) $request->query('ch', ''),
            'party' => (string) $request->query('party', ''),
            'by' => (string) $request->query('by', ''),
            'person' => preg_match('/^(client|employee):\d+$/', (string) $request->query('person')) ? (string) $request->query('person') : '',
            'only' => $request->query('only') === 'open' ? 'open' : '',
            'q' => trim((string) $request->query('q', '')),
        ];
    }

    /** Kept for reference — the page now renders inside the Reports hub (ReportsHubController). */
    public function index(Request $request)
    {
        $this->authorize('viewAny', Communication::class);
        $f = $this->filters($request);
        [$from, $to] = $this->report->window($f['range']);
        $months = max((int) $f['range'], 6);
        // One read covers the chart window; the table and KPIs use the selected range.
        $all = $this->report->rows($this->orgId(), now()->startOfMonth()->subMonthsNoOverflow($months - 1), $to, array_merge($f, ['q' => '', 'only' => '']));
        $inRange = $all->filter(fn ($r) => Carbon::parse($r['at'])->gte($from))->values();
        $rows = $this->report->filter($inRange, ['q' => $f['q'], 'only' => $f['only']]);

        return view('pages.reports.communications', [
            'title' => 'Communications report',
            'f' => $f,
            'from' => $from,
            'to' => $to,
            'rows' => $rows,
            'shown' => $rows->take(300),
            'kpis' => $this->report->kpis($inRange),
            'byChannel' => $this->report->byChannel($inRange),
            'byMonth' => $this->report->byMonth($all, $months),
            'personLabel' => $this->report->personLabel($f['person']),
            'ranges' => CommunicationsReportService::RANGES,
            'channels' => CommunicationsReportService::CHANNELS,
            'parties' => CommunicationsReportService::PARTIES,
            'handlers' => CommunicationsReportService::HANDLERS,
        ]);
    }

    /**
     * Old Communications tab URL (/communications) — kept so every existing link
     * still lands in the right place: eFax → Inbox › Fax, wellness → Compliance,
     * everything else → this report with the same filters.
     */
    public function legacy(Request $request)
    {
        $this->authorize('viewAny', Communication::class);
        $compose = (string) $request->query('compose');
        if ($compose === 'efax' || $compose === 'fax') {
            return redirect()->route('communications.inbox', ['tab' => 'fax', 'compose' => 1]);
        }
        if ($compose === 'message' || $compose === 'sms') {
            return redirect()->route('msgs.index', ['tab' => $compose === 'sms' ? 'texts' : 'app']);
        }
        $tab = (string) $request->query('tab');
        if ($tab === 'wellness') {
            return redirect()->route('compliance', ['section' => 'wellness']);
        }
        $p = array_filter([
            'ch' => ['call' => 'Call', 'sms' => 'Text', 'fax' => 'Fax', 'email' => 'Email'][$tab] ?? null,
            'only' => $tab === 'need_reply' ? 'open' : null,
            'party' => ['client' => 'client', 'caregiver' => 'caregiver', 'case_coordinator' => 'contact', 'mco_portal' => 'contact'][(string) $request->query('party')] ?? null,
            'q' => trim((string) $request->query('search')) ?: null,
            'p' => preg_match('/^\d{4}-\d{2}$/', (string) $request->query('period')) ? (string) $request->query('period') : null,
        ]);

        return redirect()->route('reports.communications', $p);
    }

    public function export(Request $request): StreamedResponse
    {
        $this->authorize('viewAny', Communication::class);
        $f = $this->filters($request);
        // Same period filter as the Reports hub (?p=last|YYYY-MM|3m|all).
        $p = (string) $request->query('p', 'last');
        $hub = app(\App\Services\Reports\ReportsHubService::class);
        $range = $hub->range(in_array($p, ['last', '3m', 'all'], true) || preg_match('/^\d{4}-\d{2}$/', $p) ? $p : 'last', $this->orgId());
        $rows = $this->report->rows($this->orgId(), $range['from'], $range['to'], $f);
        $name = 'communications-'.$range['from']->format('Y-m').'-to-'.$range['to']->format('Y-m').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $h = fopen('php://output', 'w');
            fputcsv($h, ['When', 'With', 'Party', 'Channel', 'Direction', 'Summary', 'Handled by', 'Status', 'Link']);
            foreach ($rows as $r) {
                fputcsv($h, [Carbon::parse($r['at'])->format('Y-m-d g:i A'), $r['with'], CommunicationsReportService::PARTIES[$r['party']] ?? $r['party'], $r['ch'],
                    $r['dir'] === 'in' ? 'Incoming' : 'Outgoing', $r['summary'], $r['handled'] ?? '', $r['status'], $r['link']]);
            }
            fclose($h);
        }, $name, ['Content-Type' => 'text/csv']);
    }
}
