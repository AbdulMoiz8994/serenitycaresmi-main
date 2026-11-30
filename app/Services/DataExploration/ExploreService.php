<?php

namespace App\Services\DataExploration;

use App\Models\BillingClaimAudit;
use App\Models\CareDetail;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Schedule;
use App\Models\Task;
use App\Models\User;
use App\Services\Calendar\OfficeCalendarService;
use App\Services\VisitReportService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Data Exploration (Sep 2026 rebuild): one place to ask questions of every data source.
 * Replaces Reports › "Build a report" (CustomReportBuilderService) — old page kept at ?classic=1.
 * Read-only: nothing here writes to the database.
 */
class ExploreService
{
    public const DESKS = ['people' => 'People', 'care' => 'Care', 'money' => 'Money', 'office' => 'Compliance & office'];

    public const DATASETS = [
        'clients' => ['label' => 'Clients', 'desk' => 'people', 'dated' => false, 'unit' => 'clients', 'open' => ['Clients', '/clients'],
            'dims' => ['status' => 'Status', 'county' => 'County', 'program' => 'Program', 'plan' => 'Health plan', 'asw' => 'ASW on file'],
            'measures' => ['count' => 'Clients']],
        'caregivers' => ['label' => 'Caregivers', 'desk' => 'people', 'dated' => false, 'unit' => 'caregivers', 'open' => ['Caregivers', '/caregivers'],
            'dims' => ['status' => 'Status', 'position' => 'Position', 'type' => 'Caregiver type', 'county' => 'County', 'hired' => 'Year hired'],
            'measures' => ['count' => 'Caregivers']],
        'team' => ['label' => 'Case team & ASWs', 'desk' => 'people', 'dated' => false, 'unit' => 'client links', 'open' => ['Directory', '/directory'],
            'dims' => ['ctype' => 'Contact type', 'contact' => 'Contact', 'role' => 'Role on the client', 'fax' => 'Fax on file', 'program' => 'Client program'],
            'measures' => ['count' => 'Client links']],
        'visits' => ['label' => 'Visits (EVV log)', 'desk' => 'care', 'dated' => true, 'unit' => 'visits', 'open' => ['Visit log', '/compliance?section=evv&evv=log'],
            'dims' => ['month' => 'Month', 'status' => 'Visit status', 'evv' => 'EVV', 'caregiver' => 'Caregiver', 'client' => 'Client', 'program' => 'Program'],
            'measures' => ['count' => 'Visits', 'hours' => 'Hours']],
        'auths' => ['label' => 'Authorizations', 'desk' => 'care', 'dated' => false, 'unit' => 'authorizations', 'open' => ['Authorizations', '/authorizations'],
            'dims' => ['status' => 'Status', 'ends' => 'Ends in', 'program' => 'Program', 'code' => 'Billing code', 'client' => 'Client'],
            'measures' => ['count' => 'Authorizations', 'mhours' => 'Monthly hours']],
        'calendar' => ['label' => 'Calendar items', 'desk' => 'care', 'dated' => true, 'unit' => 'items', 'open' => ['Calendar', '/calendar'],
            'dims' => ['type' => 'Type', 'month' => 'Month', 'state' => 'Status'],
            'measures' => ['count' => 'Items']],
        'billing' => ['label' => 'Billing claims', 'desk' => 'money', 'dated' => true, 'unit' => 'claims', 'open' => ['Billing', '/billing-claims-audit'],
            'dims' => ['month' => 'Month', 'status' => 'Claim status', 'program' => 'Program', 'payer' => 'Payer', 'client' => 'Client'],
            'measures' => ['count' => 'Claims', 'billed' => 'Billed $', 'paid' => 'Paid $', 'open' => 'Billed − paid $', 'hours' => 'Hours']],
        'payroll' => ['label' => 'Payroll pay records', 'desk' => 'money', 'dated' => true, 'unit' => 'pay records', 'open' => ['Payroll', '/payroll'],
            'dims' => ['month' => 'Service month', 'status' => 'Status', 'caregiver' => 'Caregiver', 'program' => 'Program'],
            'measures' => ['count' => 'Pay records', 'gross' => 'Gross $', 'hours' => 'Hours']],
        'bgc' => ['label' => 'Background checks', 'desk' => 'office', 'dated' => false, 'unit' => 'checks', 'open' => ['Caregivers', '/caregivers'],
            'dims' => ['screen' => 'Screening result', 'type' => 'Check', 'status' => 'Status', 'source' => 'How it runs'],
            'measures' => ['count' => 'Checks']],
        'docs' => ['label' => 'Documents', 'desk' => 'office', 'dated' => false, 'unit' => 'documents', 'open' => ['Compliance', '/compliance'],
            'dims' => ['status' => 'Verification', 'category' => 'Category', 'owner' => 'Belongs to', 'expiry' => 'Expires'],
            'measures' => ['count' => 'Documents']],
        'tasks' => ['label' => 'Tasks & queues', 'desk' => 'office', 'dated' => false, 'unit' => 'open tasks', 'open' => ['Workflow Queues', '/workflow-queues?lane=todo'],
            'dims' => ['assignee' => 'Assigned to', 'due' => 'Due', 'priority' => 'Priority', 'status' => 'Status', 'kind' => 'Agent or staff'],
            'measures' => ['count' => 'Open tasks']],
        'comms' => ['label' => 'Communications', 'desk' => 'office', 'dated' => true, 'unit' => 'messages', 'open' => ['Communications report', '/reports/communications'],
            'dims' => ['channel' => 'Channel', 'direction' => 'Direction', 'recipient' => 'Who', 'month' => 'Month', 'concern' => 'Concern flagged'],
            'measures' => ['count' => 'Messages']],
    ];

    /** One-click questions. p = default period; compare = second series from another dataset (by month). */
    public const STARTERS = [
        'billedPaid' => ['q' => 'Billed vs paid by month', 'ds' => 'billing', 'group' => 'month', 'measures' => ['billed', 'paid'], 'p' => '6m', 'kw' => 'billed paid collect revenue money'],
        'claimStatus' => ['q' => 'Claims by status', 'ds' => 'billing', 'group' => 'status', 'measures' => ['count'], 'p' => 'all', 'kw' => 'claim claims reject rejected denied status'],
        'openByPayer' => ['q' => 'Unpaid dollars by payer', 'ds' => 'billing', 'group' => 'payer', 'measures' => ['open'], 'p' => 'all', 'kw' => 'unpaid owed payer outstanding ar balance'],
        'hoursRecon' => ['q' => 'Hours billed vs hours paid to caregivers', 'ds' => 'billing', 'group' => 'month', 'measures' => ['hours'], 'compare' => ['ds' => 'payroll', 'measure' => 'hours', 'label' => 'Paid hours'], 'p' => '6m', 'kw' => 'hours reconcile reconciliation match billed paid hours'],
        'payrollGross' => ['q' => 'Payroll gross by month', 'ds' => 'payroll', 'group' => 'month', 'measures' => ['gross'], 'p' => '6m', 'kw' => 'payroll gross pay wages'],
        'payStatus' => ['q' => 'Pay records by status', 'ds' => 'payroll', 'group' => 'status', 'measures' => ['count'], 'p' => 'all', 'kw' => 'pay record unpaid held ready awaiting form'],
        'payByCaregiver' => ['q' => 'Top caregivers by hours paid', 'ds' => 'payroll', 'group' => 'caregiver', 'measures' => ['hours'], 'p' => '3m', 'kw' => 'top caregivers most hours'],
        'clientsCounty' => ['q' => 'Clients by county', 'ds' => 'clients', 'group' => 'county', 'measures' => ['count'], 'p' => 'all', 'kw' => 'county counties where'],
        'clientsStatus' => ['q' => 'Clients by status', 'ds' => 'clients', 'group' => 'status', 'measures' => ['count'], 'p' => 'all', 'kw' => 'clients status active pending hold discharged'],
        'clientsProgram' => ['q' => 'Clients by program', 'ds' => 'clients', 'group' => 'program', 'measures' => ['count'], 'p' => 'all', 'kw' => 'program dhs mich home help'],
        'aswCoverage' => ['q' => 'Active DHS clients with an ASW on file', 'ds' => 'clients', 'group' => 'asw', 'measures' => ['count'], 'p' => 'all', 'fix' => ['program' => 'dhs', 'status' => 'Active'], 'kw' => 'asw adult services worker coverage'],
        'cgStatus' => ['q' => 'Caregivers by status', 'ds' => 'caregivers', 'group' => 'status', 'measures' => ['count'], 'p' => 'all', 'kw' => 'caregivers staff employees status'],
        'cgType' => ['q' => 'Caregivers by type', 'ds' => 'caregivers', 'group' => 'type', 'measures' => ['count'], 'p' => 'all', 'kw' => 'caregiver type live in family'],
        'teamType' => ['q' => 'Case team links by contact type', 'ds' => 'team', 'group' => 'ctype', 'measures' => ['count'], 'p' => 'all', 'kw' => 'case team contacts directory'],
        'teamBusiest' => ['q' => 'Which ASWs and contacts handle the most clients', 'ds' => 'team', 'group' => 'contact', 'measures' => ['count'], 'p' => 'all', 'kw' => 'busiest asw most clients coordinator'],
        'teamNoFax' => ['q' => 'Case team contacts missing a fax', 'ds' => 'team', 'group' => 'fax', 'measures' => ['count'], 'p' => 'all', 'kw' => 'fax missing'],
        'visitsMonth' => ['q' => 'Visits by month', 'ds' => 'visits', 'group' => 'month', 'measures' => ['count'], 'p' => '6m', 'kw' => 'visits evv clock month'],
        'visitsStatus' => ['q' => 'Visits by status', 'ds' => 'visits', 'group' => 'status', 'measures' => ['count'], 'p' => '6m', 'kw' => 'missed visits status review'],
        'visitHours' => ['q' => 'Visit hours by caregiver', 'ds' => 'visits', 'group' => 'caregiver', 'measures' => ['hours'], 'p' => '6m', 'kw' => 'visit hours caregiver'],
        'authStatus' => ['q' => 'Authorizations by status', 'ds' => 'auths', 'group' => 'status', 'measures' => ['count'], 'p' => 'all', 'kw' => 'authorization authorizations auth status expired'],
        'authEnding' => ['q' => 'When active authorizations end', 'ds' => 'auths', 'group' => 'ends', 'measures' => ['count'], 'p' => 'all', 'fix' => ['status' => 'Active'], 'kw' => 'auth ending end soon expire expiring renew'],
        'calType' => ['q' => 'Calendar items by type', 'ds' => 'calendar', 'group' => 'type', 'measures' => ['count'], 'p' => 'all', 'kw' => 'calendar assessment reassessment wellness deadline'],
        'bgScreen' => ['q' => 'Background checks: actually screened?', 'ds' => 'bgc', 'group' => 'screen', 'measures' => ['count'], 'p' => 'all', 'kw' => 'background check checks screened screening'],
        'bgType' => ['q' => 'Background checks by check', 'ds' => 'bgc', 'group' => 'type', 'measures' => ['count'], 'p' => 'all', 'kw' => 'sam oig nsopw champs ichat'],
        'docStatus' => ['q' => 'Documents waiting on verification', 'ds' => 'docs', 'group' => 'status', 'measures' => ['count'], 'p' => 'all', 'kw' => 'document documents verify verification pending'],
        'docExpiry' => ['q' => 'Documents by expiry', 'ds' => 'docs', 'group' => 'expiry', 'measures' => ['count'], 'p' => 'all', 'kw' => 'expire expiring expired documents'],
        'tasksAssignee' => ['q' => 'Open tasks by who owns them', 'ds' => 'tasks', 'group' => 'assignee', 'measures' => ['count'], 'p' => 'all', 'kw' => 'task tasks queue owner assigned todo'],
        'tasksDue' => ['q' => 'Open tasks by due date', 'ds' => 'tasks', 'group' => 'due', 'measures' => ['count'], 'p' => 'all', 'kw' => 'overdue due tasks'],
        'commsChannel' => ['q' => 'Messages by channel', 'ds' => 'comms', 'group' => 'channel', 'measures' => ['count'], 'p' => 'all', 'kw' => 'fax email call sms text message communications channel'],
        'commsWho' => ['q' => 'Messages by who we talked to', 'ds' => 'comms', 'group' => 'recipient', 'measures' => ['count'], 'p' => 'all', 'kw' => 'who talked contacts recipients'],
    ];

    public const PERIODS = ['last' => 'Last month', '3m' => 'Last 3 months', '6m' => 'Last 6 months', 'all' => 'All time'];

    protected array $clientCache = [];

    public function __construct(protected VisitReportService $visitReports) {}

    // ─────────────────────────────────────────────────────────────── catalog
    public function catalog(?int $orgId): array
    {
        $org = fn ($q) => $orgId ? $q->where('organization_id', $orgId) : $q;
        $count = function (string $table, ?callable $extra = null) use ($org) {
            try {
                $q = $org(DB::table($table));
                if ($extra) { $extra($q); }

                return (int) $q->count();
            } catch (\Throwable $e) {
                return null;
            }
        };
        $counts = [
            'clients' => $count('clients'),
            'caregivers' => $count('employees'),
            'team' => (int) DB::table('client_contact')->join('clients', 'clients.id', '=', 'client_contact.client_id')->when($orgId, fn ($q) => $q->where('clients.organization_id', $orgId))->count(),
            'visits' => $count('schedules', fn ($q) => $q->where('event_type', Schedule::EVENT_CARE_VISIT)->whereNull('deleted_at')),
            'auths' => $count('care_details'),
            'calendar' => $count('schedules', fn ($q) => $q->where('event_type', '!=', Schedule::EVENT_CARE_VISIT)->whereNull('deleted_at')),
            'billing' => $count('billing_claim_audits'),
            'payroll' => $count('pay_records'),
            'bgc' => $count('background_checks'),
            'docs' => $count('documents', fn ($q) => $q->whereNull('archived_at')),
            'tasks' => $count('tasks', fn ($q) => $q->whereNotIn('status', ['done', 'completed', 'cancelled', 'canceled'])),
            'comms' => $count('communications', fn ($q) => $q->whereNull('deleted_at')),
        ];

        $datasets = [];
        foreach (self::DATASETS as $k => $d) {
            if (! $this->allowed($k)) {
                continue;
            }
            $datasets[$k] = [
                'key' => $k, 'label' => $d['label'], 'desk' => $d['desk'], 'dated' => $d['dated'], 'count' => $counts[$k] ?? null,
                'dims' => $d['dims'], 'measures' => $d['measures'], 'open' => ['label' => $d['open'][0], 'url' => url($d['open'][1])],
            ];
        }

        $starters = [];
        foreach (self::STARTERS as $k => $s) {
            if (! $this->allowed($s['ds']) || (! empty($s['compare']) && ! $this->allowed($s['compare']['ds']))) {
                continue;
            }
            $starters[$k] = ['key' => $k, 'q' => $s['q'], 'ds' => $s['ds']];
        }

        return [
            'desks' => self::DESKS,
            'datasets' => $datasets,
            'starters' => $starters,
            'periods' => self::PERIODS,
            'months' => $this->monthOptions(),
            'counties' => DB::table('clients')->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->whereNotNull('county')->where('county', '!=', '')->distinct()->orderBy('county')->pluck('county')->values()->all(),
        ];
    }

    protected function monthOptions(): array
    {
        $out = [];
        $m = today()->startOfMonth();
        for ($i = 0; $i < 18; $i++) {
            $out[$m->format('Y-m')] = $m->format('M Y');
            $m->subMonth();
        }

        return $out;
    }

    // ─────────────────────────────────────────────────────────────── question box
    /** Plain-words question → a starter + filters. Returns null when nothing matches. */
    public function parse(string $text): ?array
    {
        $t = ' '.strtolower(preg_replace('/[^a-z0-9 ]+/i', ' ', $text)).' ';
        if (trim($t) === '') {
            return null;
        }

        $best = null;
        $bestScore = 0;
        foreach (self::STARTERS as $k => $s) {
            $score = 0;
            foreach (explode(' ', $s['kw'].' '.strtolower($s['q'])) as $w) {
                if (strlen($w) > 2 && str_contains($t, ' '.$w)) {
                    $score += strlen($w) > 5 ? 2 : 1;
                }
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $k;
            }
        }
        if (! $best) {
            return null;
        }

        $cfg = ['starter' => $best];
        if (str_contains($t, ' dhs') || str_contains($t, 'home help')) {
            $cfg['program'] = 'dhs';
        } elseif (str_contains($t, ' mich')) {
            $cfg['program'] = 'mich';
        }
        if (preg_match('/last (3|three) months/', $t)) {
            $cfg['p'] = '3m';
        } elseif (preg_match('/last (6|six) months|half year/', $t)) {
            $cfg['p'] = '6m';
        } elseif (str_contains($t, 'last month')) {
            $cfg['p'] = 'last';
        } elseif (str_contains($t, 'all time') || str_contains($t, ' ever ')) {
            $cfg['p'] = 'all';
        }
        foreach (['january', 'february', 'march', 'april', 'may', 'june', 'july', 'august', 'september', 'october', 'november', 'december'] as $i => $mn) {
            if (preg_match('/ ('.$mn.'|'.substr($mn, 0, 3).') /', $t)) {
                $y = (int) today()->year;
                $cand = Carbon::create($y, $i + 1, 1);
                if ($cand->gt(today())) {
                    $cand->subYear();
                }
                $cfg['p'] = $cand->format('Y-m');
            }
        }
        foreach (DB::table('clients')->whereNotNull('county')->distinct()->pluck('county') as $c) {
            if ($c && str_contains($t, ' '.strtolower($c))) {
                $cfg['county'] = $c;
            }
        }

        return $cfg;
    }

    // ─────────────────────────────────────────────────────────────── run
    public function normalize(array $in): array
    {
        $starter = self::STARTERS[$in['starter'] ?? ''] ?? null;
        $ds = $in['ds'] ?? ($starter['ds'] ?? 'billing');
        if (! isset(self::DATASETS[$ds])) {
            $ds = 'billing';
        }
        $def = self::DATASETS[$ds];
        // A starter only applies when the dataset still matches it.
        if ($starter && $starter['ds'] !== $ds) {
            $starter = null;
            $in['starter'] = null;
        }
        $group = $in['group'] ?? ($starter['group'] ?? array_key_first($def['dims']));
        if (! isset($def['dims'][$group])) {
            $group = array_key_first($def['dims']);
        }
        $measures = $in['measures'] ?? ($starter['measures'] ?? ['count']);
        $measures = array_values(array_filter((array) $measures, fn ($m) => isset($def['measures'][$m])));
        if (! $measures) {
            $measures = ['count'];
        }
        $p = (string) ($in['p'] ?? ($starter['p'] ?? 'last'));
        if (! isset(self::PERIODS[$p]) && ! preg_match('/^\d{4}-\d{2}$/', $p)) {
            $p = 'last';
        }

        $fix = $starter['fix'] ?? [];

        return [
            'starter' => $starter ? $in['starter'] : null,
            'ds' => $ds,
            'group' => $group,
            'measures' => array_slice($measures, 0, 2),
            'compare' => $starter['compare'] ?? null,
            'p' => $p,
            'program' => in_array($in['program'] ?? null, ['dhs', 'mich'], true) ? $in['program'] : ($fix['program'] ?? null),
            'county' => ($in['county'] ?? '') !== '' ? (string) $in['county'] : null,
            'status' => ($in['status'] ?? '') !== '' ? (string) $in['status'] : ($fix['status'] ?? null),
            'pick' => ($in['pick'] ?? '') !== '' ? (string) $in['pick'] : null,
        ];
    }

    public function range(string $p): ?array
    {
        $som = today()->startOfMonth();

        return match (true) {
            $p === 'last' => [$som->copy()->subMonth(), $som->copy()->subDay()],
            $p === '3m' => [$som->copy()->subMonths(3), $som->copy()->subDay()],
            $p === '6m' => [$som->copy()->subMonths(6), $som->copy()->subDay()],
            (bool) preg_match('/^\d{4}-\d{2}$/', $p) => [Carbon::parse($p.'-01'), Carbon::parse($p.'-01')->endOfMonth()],
            default => null,
        };
    }

    public function periodLabel(string $p): string
    {
        if (isset(self::PERIODS[$p])) {
            $r = $this->range($p);

            return self::PERIODS[$p].($r ? ' ('.($r[0]->format('M') === $r[1]->format('M') ? $r[0]->format('M Y') : $r[0]->format('M').'–'.$r[1]->format('M Y')).')' : '');
        }

        return Carbon::parse($p.'-01')->format('F Y');
    }

    /** Money sources (billing, payroll) need "Money reports"; the rest need the matching area. */
    public function allowed(string $ds): bool
    {
        $need = [
            'clients' => 'view_clients', 'caregivers' => 'view_caregivers', 'team' => 'view_directory', 'visits' => 'view_compliance',
            'auths' => 'view_authorizations', 'calendar' => 'view_calendar', 'billing' => 'view_money_reports', 'payroll' => 'view_money_reports',
            'bgc' => 'view_background_checks', 'docs' => 'view_compliance', 'tasks' => 'view_workflow_queue', 'comms' => 'view_communications',
        ][$ds] ?? null;

        return $need === null || \App\Support\Access::can($need);
    }

    public function run(?int $orgId, array $input, ?User $user = null): array
    {
        $cfg = $this->normalize($input);
        abort_unless($this->allowed($cfg['ds']) && (! $cfg['compare'] || $this->allowed($cfg['compare']['ds'])), 403, 'That data isn’t part of your permissions.');
        $def = self::DATASETS[$cfg['ds']];
        $all = $this->rows($cfg['ds'], $orgId, $cfg);
        $rows = $this->filter($all, $cfg, $def['dated']);

        $groups = $this->group($rows, $cfg['group'], $cfg['measures']);
        $series = [];
        foreach ($cfg['measures'] as $m) {
            $series[] = ['key' => $m, 'label' => $def['measures'][$m], 'money' => str_ends_with($def['measures'][$m], '$')];
        }

        if ($cfg['compare'] && $cfg['group'] === 'month') {
            $crows = $this->filter($this->rows($cfg['compare']['ds'], $orgId, $cfg), $cfg, true);
            $cg = $this->group($crows, 'month', [$cfg['compare']['measure']]);
            $series[0]['label'] = 'Billed hours';
            $series[] = ['key' => 'cmp', 'label' => $cfg['compare']['label'], 'money' => false];
            $byKey = collect($cg)->keyBy('key');
            $keys = collect($groups)->pluck('key')->merge($byKey->keys())->unique()->sort()->values();
            $mine = collect($groups)->keyBy('key');
            $groups = $keys->map(fn ($k) => [
                'key' => $k, 'label' => $this->monthLabel($k),
                'v' => [$mine[$k]['v'][0] ?? 0, $byKey[$k]['v'][0] ?? 0],
                'n' => ($mine[$k]['n'] ?? 0),
            ])->values()->all();
        }

        $detailRows = $cfg['pick'] !== null ? $rows->filter(fn ($r) => (string) ($r['g'][$cfg['group']] ?? '') === $cfg['pick']) : $rows;
        $cap = ! empty($input['full']) ? 5000 : 300;
        $detail = $detailRows->take($cap)->map(fn ($r) => $r['c'])->values()->all();

        $empty = $rows->isEmpty();
        $hint = null;
        if ($empty && $def['dated'] && $all->isNotEmpty()) {
            $latest = $all->max('d');
            $hint = $latest ? 'Nothing in '.$this->periodLabel($cfg['p']).'. The latest '.$def['unit'].' are from '.Carbon::parse($latest)->format('F Y').'.' : null;
        }

        return [
            'ok' => true,
            'cfg' => $cfg,
            'title' => $cfg['starter'] ? self::STARTERS[$cfg['starter']]['q'] : $def['label'].' by '.strtolower($def['dims'][$cfg['group']]),
            'dataset' => ['key' => $cfg['ds'], 'label' => $def['label'], 'unit' => $def['unit'], 'open' => ['label' => $def['open'][0], 'url' => url($def['open'][1])]],
            'groupLabel' => $def['dims'][$cfg['group']],
            'chart' => $cfg['group'] === 'month' ? 'columns' : 'bars',
            'series' => $series,
            'groups' => $groups,
            'total' => $rows->count(),
            'answer' => $empty ? ($hint ?? 'No '.$def['unit'].' match these filters.') : $this->answer($cfg, $def, $groups, $series, $rows),
            'tags' => $this->tags($cfg, $def),
            'warn' => $this->warning($cfg),
            'detailCols' => $detailRows->isNotEmpty() ? array_keys($detailRows->first()['c']) : [],
            'detail' => $detail,
            'detailTotal' => $detailRows->count(),
            'links' => $detailRows->take($cap)->map(fn ($r) => $r['u'] ?? null)->values()->all(),
        ];
    }

    protected function filter(Collection $rows, array $cfg, bool $dated): Collection
    {
        $r = $dated ? $this->range($cfg['p']) : null;
        if (($cfg['ds'] ?? null) === 'calendar' && $cfg['p'] === 'all') {
            $r = [today()->subMonths(3)->startOfMonth(), today()->addMonths(3)->endOfMonth()];
        }

        return $rows->filter(function ($row) use ($r, $cfg) {
            if ($r && (! $row['d'] || $row['d'] < $r[0]->toDateString() || $row['d'] > $r[1]->toDateString())) {
                return false;
            }
            if ($cfg['program'] && array_key_exists('prog', $row) && $row['prog'] !== $cfg['program']) {
                return false;
            }
            if ($cfg['county'] && array_key_exists('county', $row) && strcasecmp((string) $row['county'], $cfg['county']) !== 0) {
                return false;
            }
            if ($cfg['status'] && isset($row['g']['status']) && strcasecmp((string) $row['g']['status'], $cfg['status']) !== 0) {
                return false;
            }

            return true;
        })->values();
    }

    protected function group(Collection $rows, string $dim, array $measures): array
    {
        $groups = $rows->groupBy(fn ($r) => (string) ($r['g'][$dim] ?? 'Not set'))->map(function ($g, $k) use ($measures, $dim) {
            return [
                'key' => $k,
                'label' => $dim === 'month' ? $this->monthLabel($k) : $k,
                'v' => array_map(fn ($m) => $m === 'count' ? $g->count() : round($g->sum(fn ($r) => (float) ($r['m'][$m] ?? 0)), 2), $measures),
                'n' => $g->count(),
            ];
        });

        if ($dim === 'month' || $dim === 'ends' || $dim === 'due' || $dim === 'expiry' || $dim === 'hired') {
            $order = ['ends' => ['Already ended', 'Within 30 days', '31–60 days', '61–90 days', 'Over 90 days', 'No end date'],
                'due' => ['Overdue', 'Due this week', 'Due later', 'No due date'],
                'expiry' => ['Expired', 'Within 30 days', '31–90 days', 'Later', 'No expiry']][$dim] ?? null;

            return $order
                ? $groups->sortBy(fn ($g) => ($i = array_search($g['key'], $order, true)) === false ? 99 : $i)->values()->all()
                : $groups->sortKeys()->values()->all();
        }

        $sorted = $groups->sortByDesc(fn ($g) => $g['v'][0])->values();
        if ($sorted->count() > 15) {
            $top = $sorted->take(14);
            $rest = $sorted->slice(14);
            $top->push(['key' => '__other', 'label' => 'Other ('.$rest->count().')',
                'v' => array_map(fn ($i) => round($rest->sum(fn ($g) => $g['v'][$i]), 2), array_keys($measures)), 'n' => $rest->sum('n')]);

            return $top->values()->all();
        }

        return $sorted->all();
    }

    protected function monthLabel(string $k): string
    {
        return preg_match('/^\d{4}-\d{2}$/', $k) ? Carbon::parse($k.'-01')->format('M Y') : $k;
    }

    protected function tags(array $cfg, array $def): array
    {
        $t = [$def['label']];
        $t[] = $def['dated'] ? $this->periodLabel($cfg['p']) : 'As of today';
        if ($cfg['program']) {
            $t[] = $cfg['program'] === 'dhs' ? 'DHS Home Help' : 'MICH';
        }
        if ($cfg['county']) {
            $t[] = $cfg['county'].' County';
        }
        if ($cfg['status']) {
            $t[] = 'Status: '.$cfg['status'];
        }

        return $t;
    }

    protected function warning(array $cfg): ?string
    {
        return match ($cfg['ds']) {
            'billing' => in_array('open', $cfg['measures'], true) ? 'Unpaid = billed − paid. The claim balance field is mostly blank, so it is not used.' : null,
            'visits' => 'Most visits are unscheduled clock-ins, so they are counted by visit date.',
            'bgc' => 'Uses the latest run per caregiver per check. “Not connected” or “queued” results count as not screened.',
            'calendar' => $cfg['p'] === 'all' ? 'All time here means 3 months back to 3 months ahead. Care visits are left out, same as the Calendar.' : 'Care visits are left out, same as the Calendar.',
            default => null,
        };
    }

    protected function fmt(float $v, bool $money): string
    {
        return $money ? '$'.number_format($v, 0) : number_format($v, fmod($v, 1.0) == 0.0 ? 0 : 1);
    }

    protected function answer(array $cfg, array $def, array $groups, array $series, Collection $rows): string
    {
        $g = collect($groups);
        $money0 = $series[0]['money'];
        $unit = $cfg['measures'][0] === 'count' ? $def['unit'] : strtolower(preg_replace('/ \$$/', '', $series[0]['label']));
        $total = $g->sum(fn ($x) => $x['v'][0]);

        // Two series by month (billed vs paid, billed vs paid hours)
        if (count($series) === 2 && $cfg['group'] === 'month' && $g->count()) {
            $avgN = $g->avg('n') ?: 0;
            $partial = $g->filter(fn ($x) => $x['n'] < $avgN * 0.4)->pluck('label');
            $full = $g->filter(fn ($x) => $x['v'][0] > 0 && $x['n'] >= $avgN * 0.4);
            $last = $full->last() ?? $g->last();
            $pnote = $partial->count() ? ' '.$partial->implode(', ').($partial->count() > 1 ? ' look' : ' looks').' only partly billed, so '.($partial->count() > 1 ? 'they are' : 'it is').' left out of this summary.' : '';
            $a = $last['v'][0];
            $b = $last['v'][1];
            if ($cfg['compare']) {
                $off = $full->filter(fn ($x) => abs($x['v'][0] - $x['v'][1]) > 2)->values();
                $txt = 'Billed and paid hours match within 2 hours in '.($full->count() - $off->count()).' of '.$full->count().' fully billed months.';
                foreach ($off->take(3) as $o) {
                    $d = $o['v'][1] - $o['v'][0];
                    $txt .= ' <b>'.$o['label'].'</b>: caregivers were paid <b>'.$this->fmt(abs($d), false).' '.($d > 0 ? 'more' : 'fewer').' hours</b> than were billed.';
                }

                return $txt.$pnote;
            }
            $pct = $a > 0 ? round($b / $a * 100) : 0;
            $rates = $full->map(fn ($x) => $x['v'][0] > 0 ? round($x['v'][1] / $x['v'][0] * 100) : 0);

            $l0 = strtolower(rtrim($series[0]['label'], ' $'));
            $l1 = strtolower(rtrim($series[1]['label'], ' $'));

            return '<b>'.$last['label'].'</b>: '.$l0.' <b>'.$this->fmt($a, $money0).'</b>, '.$l1.' <b>'.$this->fmt($b, $series[1]['money']).'</b> ('.$pct.'%).'
                .($rates->count() > 1 ? ' Across these months '.$l1.' runs '.$rates->min().'%–'.$rates->max().'% of '.$l0.'.' : '')
                .$pnote;
        }

        if ($cfg['group'] === 'month') {
            $avgN = $g->avg('n') ?: 0;
            $partial = $cfg['ds'] === 'billing' || $cfg['ds'] === 'payroll' ? $g->filter(fn ($x) => $x['n'] < $avgN * 0.4) : collect();
            $peak = $g->sortByDesc(fn ($x) => $x['v'][0])->first();
            $okm = $g->reject(fn ($x) => $partial->contains('key', $x['key']))->values();
            $first = $okm->first() ?? $g->first();
            $last = $okm->last() ?? $g->last();

            return 'Total <b>'.$this->fmt($total, $money0).'</b> '.$unit.' over '.$g->count().' months. Highest: <b>'.$peak['label'].'</b> ('.$this->fmt($peak['v'][0], $money0).').'
                .($g->count() > 1 && $first['v'][0] > 0 ? ' From '.$first['label'].' to '.$last['label'].' it went from '.$this->fmt($first['v'][0], $money0).' to '.$this->fmt($last['v'][0], $money0).'.' : '')
                .($partial->count() ? ' '.$partial->pluck('label')->implode(', ').' is still coming in (only '.$partial->sum('n').' '.$def['unit'].' so far).' : '');
        }

        // Starter-specific insight
        if ($cfg['starter'] === 'aswCoverage') {
            $yes = $g->firstWhere('key', 'Yes')['v'][0] ?? 0;
            $no = $g->firstWhere('key', 'No')['v'][0] ?? 0;

            return '<b>'.$yes.' of '.($yes + $no).'</b> active DHS clients have an ASW on file.'.($no ? ' Click “No” to see the '.$no.' without one.' : '');
        }
        if ($cfg['starter'] === 'bgScreen') {
            $ns = $g->firstWhere('key', 'Not screened yet')['v'][0] ?? 0;

            return '<b>'.$ns.' of '.$total.'</b> checks have not actually been screened yet (the source is not connected or the run is queued).'
                .(($fl = $g->firstWhere('key', 'Possible match')['v'][0] ?? 0) ? ' <b>'.$fl.'</b> possible '.($fl === 1 ? 'match needs' : 'matches need').' a decision.' : '');
        }
        if ($cfg['starter'] === 'authEnding') {
            $soon = $g->firstWhere('key', 'Within 30 days')['v'][0] ?? 0;

            return '<b>'.$soon.'</b> active authorizations end in the next 30 days.'.(($past = $g->firstWhere('key', 'Already ended')['v'][0] ?? 0) ? ' <b>'.$past.'</b> are marked Active but their end date has passed.' : '');
        }
        if ($cfg['starter'] === 'claimStatus') {
            $rej = $rows->filter(fn ($r) => ($r['g']['status'] ?? '') === 'Rejected');

            return 'Of <b>'.$total.'</b> claims, <b>'.$rej->count().' rejected</b> ($'.number_format($rej->sum(fn ($r) => $r['m']['billed']), 0).') and <b>'.($g->firstWhere('key', 'Not submitted')['v'][0] ?? 0).'</b> not submitted.';
        }

        $top = $g->sortByDesc(fn ($x) => $x['v'][0])->first();
        $share = $total > 0 ? round($top['v'][0] / $total * 100) : 0;

        return '<b>'.$this->fmt($total, $money0).'</b> '.$unit.' in '.$g->count().' '.($g->count() === 1 ? 'group' : 'groups').'. <b>'.e($top['label']).'</b> is the largest with '.$this->fmt($top['v'][0], $money0).' ('.$share.'%).';
    }

    // ─────────────────────────────────────────────────────────────── rows
    /**
     * Every row: g = group values, m = measures, c = display columns, d = date (Y-m-d) for dated sets,
     * prog = dhs|mich|other (program filter), county (county filter), u = link.
     */
    public function rows(string $ds, ?int $orgId, array $cfg = []): Collection
    {
        return match ($ds) {
            'clients' => $this->clientRows($orgId),
            'caregivers' => $this->caregiverRows($orgId),
            'team' => $this->teamRows($orgId),
            'visits' => $this->visitRows($orgId, $cfg),
            'auths' => $this->authRows($orgId),
            'calendar' => $this->calendarRows($cfg),
            'billing' => $this->billingRows($orgId),
            'payroll' => $this->payrollRows($orgId),
            'bgc' => $this->bgcRows($orgId),
            'docs' => $this->docRows($orgId),
            'tasks' => $this->taskRows($orgId),
            'comms' => $this->commRows($orgId),
            default => collect(),
        };
    }

    /** id => [name, prog, program label, county] for every client. */
    protected function clients(?int $orgId): array
    {
        $key = $orgId ?? 0;
        if (isset($this->clientCache[$key])) {
            return $this->clientCache[$key];
        }

        $rows = DB::table('clients')->leftJoin('coverage_types', 'coverage_types.id', '=', 'clients.coverage_type_id')
            ->when($orgId, fn ($q) => $q->where('clients.organization_id', $orgId))
            ->get(['clients.id', 'clients.first_name', 'clients.last_name', 'clients.county', 'clients.status', 'clients.mco_name', 'coverage_types.name as cov']);

        $out = [];
        foreach ($rows as $c) {
            $cov = strtolower((string) $c->cov);
            $prog = str_contains($cov, 'dhs') || str_contains($cov, 'home help') ? 'dhs' : (str_contains($cov, 'mich') ? 'mich' : 'other');
            $out[$c->id] = [
                'name' => trim($c->first_name.' '.$c->last_name),
                'prog' => $prog,
                'program' => ['dhs' => 'DHS Home Help', 'mich' => 'MICH', 'other' => $c->cov ?: 'No program'][$prog],
                'county' => $c->county ?: null,
                'status' => $this->clientStatus($c->status),
                'plan' => $c->mco_name ?: 'None on file',
            ];
        }

        return $this->clientCache[$key] = $out;
    }

    protected function clientStatus(?string $s): string
    {
        $s = trim((string) $s);

        return match (strtolower($s)) {
            'hold', 'on hold' => 'On hold',
            '' => 'No status',
            default => ucfirst($s),
        };
    }

    protected function progOf(?int $clientId, ?int $orgId): array
    {
        $c = $clientId ? ($this->clients($orgId)[$clientId] ?? null) : null;

        return [$c['prog'] ?? 'other', $c['program'] ?? 'No client', $c['county'] ?? null, $c['name'] ?? '—'];
    }

    protected function clientRows(?int $orgId): Collection
    {
        $asw = DB::table('client_contact')->join('contacts', 'contacts.id', '=', 'client_contact.contact_id')
            ->where(fn ($q) => $q->where('client_contact.role', 'like', '%asw%')->orWhere('client_contact.role', 'like', '%adult services%')->orWhere('contacts.type', 'like', '%asw%'))
            ->pluck('contacts.name', 'client_contact.client_id');

        return collect($this->clients($orgId))->map(fn ($c, $id) => [
            'g' => ['status' => $c['status'], 'county' => $c['county'] ?? 'No county', 'program' => $c['program'], 'plan' => $c['plan'], 'asw' => isset($asw[$id]) ? 'Yes' : 'No'],
            'm' => [], 'd' => null, 'prog' => $c['prog'], 'county' => $c['county'],
            'c' => ['Client' => $c['name'], 'Status' => $c['status'], 'Program' => $c['program'], 'County' => $c['county'] ?? '—', 'Health plan' => $c['plan'], 'ASW' => $asw[$id] ?? '—'],
            'u' => url('/clients/'.$id),
        ])->values();
    }

    protected function caregiverRows(?int $orgId): Collection
    {
        return Employee::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->get(['id', 'first_name', 'last_name', 'status', 'position', 'caregiver_type', 'county', 'hire_date'])
            ->map(fn ($e) => [
                'g' => ['status' => $e->status ?: 'No status', 'position' => $e->position ?: 'Not set', 'type' => $e->caregiver_type ? ucwords(str_replace('_', ' ', $e->caregiver_type)) : 'Not set',
                    'county' => $e->county ?: 'No county', 'hired' => $e->hire_date ? Carbon::parse($e->hire_date)->format('Y') : 'Not set'],
                'm' => [], 'd' => null, 'county' => $e->county,
                'c' => ['Caregiver' => trim($e->first_name.' '.$e->last_name), 'Status' => $e->status ?: '—', 'Type' => $e->caregiver_type ? ucwords(str_replace('_', ' ', $e->caregiver_type)) : '—', 'County' => $e->county ?: '—', 'Hired' => $e->hire_date ? Carbon::parse($e->hire_date)->format('Y-m-d') : '—'],
                'u' => url('/caregivers/'.$e->id),
            ])->values();
    }

    protected function teamRows(?int $orgId): Collection
    {
        $links = DB::table('client_contact')->join('contacts', 'contacts.id', '=', 'client_contact.contact_id')
            ->join('clients', 'clients.id', '=', 'client_contact.client_id')
            ->when($orgId, fn ($q) => $q->where('clients.organization_id', $orgId))
            ->get(['client_contact.client_id', 'client_contact.role', 'contacts.id as cid', 'contacts.name', 'contacts.type', 'contacts.fax', 'contacts.clinic_name']);

        return $links->map(function ($l) use ($orgId) {
            [$prog, $program, $county, $client] = $this->progOf($l->client_id, $orgId);
            $type = $l->type === 'Agency Staff Contact' ? 'ASW (Adult Services Worker)' : ($l->type ?: 'Not set');

            return [
                'g' => ['ctype' => $type, 'contact' => $l->name ?: 'Unnamed', 'role' => $l->role ?: 'Not set', 'fax' => trim((string) $l->fax) !== '' ? 'Has fax' : 'No fax', 'program' => $program],
                'm' => [], 'd' => null, 'prog' => $prog, 'county' => $county,
                'c' => ['Contact' => $l->name ?: '—', 'Type' => $type, 'Client' => $client, 'Role' => $l->role ?: '—', 'Fax' => $l->fax ?: '—'],
                'u' => url('/directory'),
            ];
        })->values();
    }

    protected function visitRows(?int $orgId, array $cfg): Collection
    {
        return Schedule::query()->with(['employee:id,first_name,last_name', 'client:id,first_name,last_name'])
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->where('event_type', Schedule::EVENT_CARE_VISIT)
            ->get()
            ->map(function (Schedule $s) use ($orgId) {
                [$prog, $program, $county, $client] = $this->progOf($s->client_id, $orgId);
                $status = $this->visitReports->resolveReportStatus($s);
                $status = ucfirst(str_replace('_', ' ', (string) $status));
                $cg = $s->employee ? trim($s->employee->first_name.' '.$s->employee->last_name) : 'No caregiver';
                $d = $s->date ? Carbon::parse($s->date)->toDateString() : null;

                return [
                    'g' => ['month' => $d ? substr($d, 0, 7) : 'No date', 'status' => $status, 'evv' => $s->evv_status ? 'EVV met' : 'EVV not met', 'caregiver' => $cg, 'client' => $client, 'program' => $program],
                    'm' => ['hours' => (float) ($s->total_hours ?? 0)], 'd' => $d, 'prog' => $prog, 'county' => $county,
                    'c' => ['Date' => $d ?? '—', 'Caregiver' => $cg, 'Client' => $client, 'Status' => $status, 'Hours' => round((float) $s->total_hours, 2), 'EVV' => $s->evv_status ? 'Met' : 'Not met'],
                    'u' => url('/compliance?section=evv&evv=log&open='.$s->id),
                ];
            })->values();
    }

    protected function authRows(?int $orgId): Collection
    {
        $today = today();

        return CareDetail::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->get(['id', 'client_id', 'program', 'billing_code', 'status', 'end_date', 'monthly_hours'])
            ->map(function ($a) use ($orgId, $today) {
                [$prog, $program, $county, $client] = $this->progOf($a->client_id, $orgId);
                $end = $a->end_date ? Carbon::parse($a->end_date) : null;
                $days = $end ? $today->diffInDays($end, false) : null;
                $ends = $end === null ? 'No end date' : ($days < 0 ? 'Already ended' : ($days <= 30 ? 'Within 30 days' : ($days <= 60 ? '31–60 days' : ($days <= 90 ? '61–90 days' : 'Over 90 days'))));
                $p = strtolower((string) $a->program);
                $prog = str_contains($p, 'mich') ? 'mich' : (str_contains($p, 'dhs') ? 'dhs' : $prog);

                return [
                    'g' => ['status' => $a->status ?: 'No status', 'ends' => $ends, 'program' => $a->program ?: $program, 'code' => $a->billing_code ?: 'No code', 'client' => $client],
                    'm' => ['mhours' => (float) ($a->monthly_hours ?? 0)], 'd' => null, 'prog' => $prog, 'county' => $county,
                    'c' => ['Client' => $client, 'Program' => $a->program ?: '—', 'Code' => $a->billing_code ?: '—', 'Status' => $a->status ?: '—', 'Ends' => $end ? $end->toDateString() : '—', 'Monthly hours' => (float) $a->monthly_hours],
                    'u' => url('/clients/'.$a->client_id),
                ];
            })->values();
    }

    protected function calendarRows(array $cfg): Collection
    {
        $r = $this->range($cfg['p'] ?? 'all') ?? [today()->subMonths(3)->startOfMonth(), today()->addMonths(3)->endOfMonth()];
        $labels = ['assess' => 'Assessments', 'appt' => 'Appointments', 'calls' => 'Wellness calls', 'deadline' => 'Deadlines (auths, tasks, ICHAT)'];

        try {
            $events = app(OfficeCalendarService::class)->events($r[0], $r[1]);
        } catch (\Throwable $e) {
            return collect();
        }

        return $events->filter(fn ($e) => isset($labels[$e['layer'] ?? '']))->map(fn ($e) => [
            'g' => ['type' => $labels[$e['layer']], 'month' => substr((string) $e['date'], 0, 7), 'state' => ! empty($e['need']) ? 'Needs action' : 'OK'],
            'm' => [], 'd' => (string) $e['date'],
            'c' => ['Date' => (string) $e['date'], 'Item' => (string) ($e['title'] ?? ''), 'Type' => $labels[$e['layer']], 'Needs action' => ! empty($e['need']) ? 'Yes' : ''],
            'u' => ! empty($e['url']) ? $e['url'] : url('/calendar'),
        ])->values();
    }

    protected function billingRows(?int $orgId): Collection
    {
        $labels = ['paid' => 'Paid', 'awaiting_payment' => 'Awaiting payment', 'rejected' => 'Rejected', 'not_submitted' => 'Not submitted'];

        return BillingClaimAudit::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->get(['id', 'client_id', 'claim_number', 'program_type', 'payer_name', 'billing_period', 'period_start', 'claim_status', 'total_amount', 'paid_amount', 'total_hours'])
            ->map(function ($b) use ($orgId, $labels) {
                [, , $county, $client] = $this->progOf($b->client_id, $orgId);
                $pt = strtolower((string) $b->program_type);
                $prog = str_contains($pt, 'mich') ? 'mich' : (str_contains($pt, 'dhs') ? 'dhs' : 'other');
                $d = $b->billing_period ?: $b->period_start;
                $d = $d ? Carbon::parse($d)->toDateString() : null;
                $billed = (float) $b->total_amount;
                $paid = (float) $b->paid_amount;
                $status = $labels[$b->claim_status] ?? ucfirst(str_replace('_', ' ', (string) $b->claim_status));
                $payer = $b->payer_name ?: 'No payer';
                $payer = str_starts_with($payer, 'MDHHS') ? 'MDHHS (DHS Home Help)' : $payer;

                return [
                    'g' => ['month' => $d ? substr($d, 0, 7) : 'No date', 'status' => $status, 'program' => $prog === 'dhs' ? 'DHS Home Help' : ($prog === 'mich' ? 'MICH' : 'Other'), 'payer' => $payer, 'client' => $client],
                    'm' => ['billed' => $billed, 'paid' => $paid, 'open' => max(0, $billed - $paid), 'hours' => (float) $b->total_hours], 'd' => $d, 'prog' => $prog, 'county' => $county,
                    'c' => ['Month' => $d ? substr($d, 0, 7) : '—', 'Client' => $client, 'Claim' => $b->claim_number ?: '—', 'Status' => $status, 'Billed' => round($billed, 2), 'Paid' => round($paid, 2), 'Hours' => round((float) $b->total_hours, 2)],
                    'u' => url('/clients/'.$b->client_id),
                ];
            })->values();
    }

    protected function payrollRows(?int $orgId): Collection
    {
        $emps = Employee::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($e) => [$e->id => trim($e->first_name.' '.$e->last_name)]);

        return DB::table('pay_records')->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->get(['id', 'employee_id', 'client_id', 'period_key', 'hours', 'gross', 'status', 'program_tag'])
            ->map(function ($p) use ($orgId, $emps) {
                [$prog, $program, $county, $client] = $this->progOf($p->client_id, $orgId);
                if ($prog === 'other' && $p->program_tag) {
                    $prog = strtolower($p->program_tag) === 'mich' ? 'mich' : 'dhs';
                    $program = $prog === 'mich' ? 'MICH' : 'DHS Home Help';
                }
                $pk = preg_match('/^\d{4}-\d{2}/', (string) $p->period_key) ? substr($p->period_key, 0, 7) : null;
                $cg = $emps[$p->employee_id] ?? 'Unknown caregiver';

                return [
                    'g' => ['month' => $pk ?? 'No period', 'status' => $p->status ?: 'No status', 'caregiver' => $cg, 'program' => $program],
                    'm' => ['gross' => (float) $p->gross, 'hours' => (float) $p->hours], 'd' => $pk ? $pk.'-01' : null, 'prog' => $prog, 'county' => $county,
                    'c' => ['Month' => $pk ?? '—', 'Caregiver' => $cg, 'Client' => $client, 'Status' => $p->status ?: '—', 'Hours' => round((float) $p->hours, 2), 'Gross' => round((float) $p->gross, 2)],
                    'u' => url('/payroll/desk/caregivers/'.$p->employee_id),
                ];
            })->values();
    }

    protected function bgcRows(?int $orgId): Collection
    {
        $emps = Employee::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->get(['id', 'first_name', 'last_name'])->mapWithKeys(fn ($e) => [$e->id => trim($e->first_name.' '.$e->last_name)]);

        return DB::table('background_checks')->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->orderByDesc('id')->get(['id', 'employee_id', 'type', 'status', 'result', 'source', 'last_run', 'is_exempt'])
            ->unique(fn ($b) => $b->employee_id.'|'.$b->type)
            ->map(function ($b) use ($emps) {
                $res = strtolower((string) $b->result);
                $st = strtolower((string) $b->status);
                $screen = match (true) {
                    (bool) $b->is_exempt => 'Exempt',
                    str_contains($res, 'possible match') || $st === 'flagged' => 'Possible match',
                    str_contains($res, 'not connected') || str_contains($res, 'is off') || str_contains($res, 'queued') || str_contains($res, 'tracked') => 'Not screened yet',
                    $st === 'clear' || in_array($res, ['negative', 'no record', 'no records found'], true) => 'Clear',
                    str_contains($res, 'enrolled') || $st === 'enrolling' => 'Enrolled / enrolling',
                    $st === 'on file' => 'On file',
                    default => 'No result yet',
                };
                $source = match (true) {
                    $b->source === 'monthly_batch' => 'Monthly batch',
                    str_contains((string) $b->source, 'RPA') => 'Portal robot (RPA)',
                    str_contains((string) $b->source, 'upload') => 'Uploaded',
                    default => 'Not set',
                };

                return [
                    'g' => ['screen' => $screen, 'type' => $b->type ?: 'Other', 'status' => $b->status ?: 'No status', 'source' => $source],
                    'm' => [], 'd' => null,
                    'c' => ['Caregiver' => $emps[$b->employee_id] ?? '—', 'Check' => $b->type ?: '—', 'Screening' => $screen, 'Status' => $b->status ?: '—', 'Result' => $b->result ?: '—', 'Last run' => $b->last_run ? substr((string) $b->last_run, 0, 10) : '—'],
                    'u' => url('/caregivers/'.$b->employee_id),
                ];
            })->values();
    }

    protected function docRows(?int $orgId): Collection
    {
        $today = today();

        return DB::table('documents')->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->whereNull('archived_at')
            ->get(['id', 'documentable_type', 'documentable_id', 'name', 'category', 'verification_status', 'expires_at', 'created_at'])
            ->map(function ($d) use ($orgId, $today) {
                $isClient = str_ends_with((string) $d->documentable_type, 'Client');
                $prog = null;
                $county = null;
                if ($isClient) {
                    [$prog, , $county] = $this->progOf((int) $d->documentable_id, $orgId);
                }
                $exp = $d->expires_at ? Carbon::parse($d->expires_at) : null;
                $days = $exp ? $today->diffInDays($exp, false) : null;
                $expiry = $exp === null ? 'No expiry' : ($days < 0 ? 'Expired' : ($days <= 30 ? 'Within 30 days' : ($days <= 90 ? '31–90 days' : 'Later')));
                $row = [
                    'g' => ['status' => ucfirst(strtolower((string) ($d->verification_status ?: 'No status'))), 'category' => $d->category ?: 'Other', 'owner' => $isClient ? 'Clients' : 'Caregivers', 'expiry' => $expiry],
                    'm' => [], 'd' => null,
                    'c' => ['Document' => $d->name ?: '—', 'Category' => $d->category ?: '—', 'Belongs to' => $isClient ? 'Client' : 'Caregiver', 'Status' => $d->verification_status ?: '—', 'Expires' => $exp ? $exp->toDateString() : '—', 'Uploaded' => substr((string) $d->created_at, 0, 10)],
                    'u' => url(($isClient ? '/clients/' : '/caregivers/').$d->documentable_id),
                ];
                if ($isClient) {
                    $row['prog'] = $prog;
                    $row['county'] = $county;
                }

                return $row;
            })->values();
    }

    protected function taskRows(?int $orgId): Collection
    {
        $today = today();

        return Task::query()->with(['assigneeUser', 'assigneeAgent'])
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->whereNotIn('status', ['done', 'completed', 'cancelled', 'canceled'])
            ->get()
            ->map(function (Task $t) use ($today, $orgId) {
                try {
                    $who = $t->assigneeLabel();
                } catch (\Throwable $e) {
                    $who = null;
                }
                $who = $who ?: ($t->assignee_type === 'agent' ? 'AI agent' : 'Unassigned');
                $due = $t->due_date ? Carbon::parse($t->due_date) : null;
                $dueG = $due === null ? 'No due date' : ($due->lt($today) ? 'Overdue' : ($due->lte($today->copy()->addDays(7)) ? 'Due this week' : 'Due later'));
                [$prog, , $county, $client] = $this->progOf($t->client_id, $orgId);
                $row = [
                    'g' => ['assignee' => $who, 'due' => $dueG, 'priority' => ucfirst((string) ($t->priority ?: 'none')), 'status' => ucfirst((string) $t->status), 'kind' => $t->assignee_type === 'agent' ? 'AI agent' : 'Staff'],
                    'm' => [], 'd' => null,
                    'c' => ['Task' => $t->title, 'Assigned to' => $who, 'Due' => $due ? $due->toDateString() : '—', 'Priority' => $t->priority ?: '—', 'Client' => $t->client_id ? $client : '—'],
                    'u' => url('/workflow-queues?lane=todo'),
                ];
                if ($t->client_id) {
                    $row['prog'] = $prog;
                    $row['county'] = $county;
                }

                return $row;
            })->values();
    }

    protected function commRows(?int $orgId): Collection
    {
        $who = ['Contact' => 'ASWs, doctors & other contacts', 'Client' => 'Clients & families', 'Employee' => 'Caregivers'];

        return DB::table('communications')->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->whereNull('deleted_at')
            ->get(['id', 'channel', 'direction', 'recipient_type', 'recipient_id', 'recipient_name', 'subject', 'concern_flagged', 'created_at'])
            ->map(function ($c) use ($who, $orgId) {
                $short = class_basename((string) $c->recipient_type);
                $d = substr((string) $c->created_at, 0, 10);
                $ch = ['sms' => 'Text (SMS)', 'internal_message' => 'Internal message'][$c->channel] ?? ucfirst((string) $c->channel);
                $row = [
                    'g' => ['channel' => $ch, 'direction' => ucfirst((string) ($c->direction ?: 'unknown')), 'recipient' => $who[$short] ?? 'Not linked', 'month' => substr($d, 0, 7), 'concern' => $c->concern_flagged ? 'Yes' : 'No'],
                    'm' => [], 'd' => $d,
                    'c' => ['Date' => $d, 'Channel' => $ch, 'Direction' => $c->direction ?: '—', 'With' => $c->recipient_name ?: '—', 'Subject' => mb_strimwidth((string) $c->subject, 0, 60, '…')],
                    'u' => url('/reports/communications'),
                ];
                if ($short === 'Client' && $c->recipient_id) {
                    [$prog, , $county] = $this->progOf((int) $c->recipient_id, $orgId);
                    $row['prog'] = $prog;
                    $row['county'] = $county;
                }

                return $row;
            })->values();
    }

    /** Flat table for export: grouped summary (default) or the rows behind it (detail=1). */
    public function table(?int $orgId, array $input, bool $detail = false): array
    {
        $res = $this->run($orgId, $input + ['full' => $detail]);
        if ($detail) {
            return [$res['title'], $res['detailCols'], array_map(fn ($r) => array_values($r), $res['detail']), $res];
        }
        $head = array_merge([$res['groupLabel']], array_column($res['series'], 'label'));
        $rows = array_map(fn ($g) => array_merge([$g['label']], $g['v']), $res['groups']);

        return [$res['title'], $head, $rows, $res];
    }
}
