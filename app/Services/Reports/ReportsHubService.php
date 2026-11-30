<?php

namespace App\Services\Reports;

use App\Models\BillingClaimAudit;
use App\Models\CareDetail;
use App\Models\Client;
use App\Models\Communication;
use App\Models\Document;
use App\Models\Employee;
use App\Models\Intake;
use App\Models\PayRecord;
use App\Models\Schedule;
use App\Services\ApprovalQueueMetricsService;
use App\Services\BillingClaimsAuditService;
use App\Services\GlobalSettingsService;
use App\Services\Inbox\WellnessCampaignService;
use App\Services\PayrollService;
use App\Services\RegistryMetricsService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reports hub (Sep 28 2026). 31 old reports → 11. Every number is read from the
 * same service the source page uses (Billing = ApprovalQueueMetricsService +
 * BillingClaimsAuditService, Payroll = PayrollService, Compliance = RegistryMetrics
 * + the Compliance page's EVV rule), so Reports never disagrees with the tab it
 * summarises. Nothing is estimated: when there is no data the report says so.
 * Read only.
 *
 * Period (?p=): last (last full month, default) · YYYY-MM · 3m (last 3 full months) · all.
 */
class ReportsHubService
{
    public const REPORTS = [
        'overview' => ['name' => 'Agency overview', 'group' => '', 'desc' => 'The month at a glance. Every tile opens the report behind it.'],
        'revenue' => ['name' => 'Revenue & collections', 'group' => 'Money', 'desc' => 'What we billed, what came in, and what is still in flight — by month, program and payer.', 'replaces' => 'Revenue & Collections · Cash Position · Collections Forecast · Payer Mix'],
        'ar' => ['name' => 'AR aging & denials', 'group' => 'Money', 'desc' => 'Every unpaid bill by age, and every rejection with its reason.', 'replaces' => 'AR Aging · Denials & Rejections · Billing Productivity'],
        'payroll' => ['name' => 'Payroll & margin', 'group' => 'Money', 'desc' => 'What we paid caregivers, the margin against what we billed, and anyone paid under Michigan minimum wage.', 'replaces' => 'Payroll Summary · Margin by Program · Wage Compliance'],
        'census' => ['name' => 'Clients & intake', 'group' => 'Clients & care', 'desc' => 'Who we serve, who is coming in, and who changed status — from the real status history.', 'replaces' => 'Census & Utilization · Intake Pipeline'],
        'visits' => ['name' => 'Visits & EVV', 'group' => 'Clients & care', 'desc' => 'Completed and missed visits, EVV (same rule as Compliance), and claim lines matched in HHAeXchange.', 'replaces' => 'Visit Completion · Schedule Adherence · EVV Compliance · HHAeX Match'],
        'auths' => ['name' => 'Authorizations', 'group' => 'Clients & care', 'desc' => 'Authorized vs billed hours, and active clients whose authorization lapsed or is about to.', 'replaces' => 'Authorization Utilization · Service-Stop Risk · Compliance & Authorizations'],
        'checkins' => ['name' => 'Check-ins & wellness calls', 'group' => 'Compliance', 'desc' => 'Monthly check-ins (the billing gate) and client wellness calls, month by month.', 'replaces' => 'Forms Timeliness'],
        'cgcomp' => ['name' => 'Caregiver compliance', 'group' => 'Compliance', 'desc' => 'Background checks by source, documents waiting for review, and onboarding.', 'replaces' => 'Background Monitoring · Document Verification · Onboarding Pipeline'],
        'caregivers' => ['name' => 'Caregivers', 'group' => 'People & contact', 'desc' => 'Roster, family vs agency, live-in, hires and terminations.', 'replaces' => 'Workforce · Turnover Analysis · Live-in Roster'],
        'communications' => ['name' => 'Communications', 'group' => 'People & contact', 'desc' => 'Every call, email, text, app message and fax — who it was with, who handled it, and what happened.'],
        'agents' => ['name' => 'Agent activity', 'group' => 'Agents', 'desc' => 'What the AI agents actually did: drafts, replies, filings, escalations.', 'replaces' => 'AI Agent Performance · Escalation Volume · Approval Turnaround · Hours Saved · Workflow Throughput'],
        'custom' => ['name' => 'Build a report', 'group' => 'Build', 'desc' => 'Opens Data Exploration: ask a question in plain words or build your own.'],
    ];

    /** Old report URLs → the report that replaced them (old links keep working). */
    public const LEGACY = [
        'revenue-collections' => 'revenue', 'cash-position' => 'revenue', 'collections-forecast' => 'revenue', 'payer-mix' => 'revenue',
        'ar-aging' => 'ar', 'denials-rejections' => 'ar', 'billing-productivity' => 'ar',
        'payroll-summary' => 'payroll', 'margin-by-program' => 'payroll', 'wage-compliance' => 'payroll',
        'census-utilization' => 'census', 'intake-pipeline' => 'census',
        'visit-completion' => 'visits', 'schedule-adherence' => 'visits', 'evv-compliance' => 'visits', 'hha-exchange-match' => 'visits',
        'authorization-utilization' => 'auths', 'service-stop-risk' => 'auths', 'compliance-authorizations' => 'auths',
        'forms-timeliness' => 'checkins',
        'background-monitoring' => 'cgcomp', 'document-verification' => 'cgcomp', 'onboarding-pipeline' => 'cgcomp',
        'workforce' => 'caregivers', 'turnover-analysis' => 'caregivers', 'live-in-roster' => 'caregivers',
        'ai-agent-performance' => 'agents', 'escalation-volume' => 'agents', 'approval-turnaround' => 'agents', 'hours-saved' => 'agents', 'workflow-throughput' => 'agents',
        'custom-builder' => 'custom',
    ];

    protected ?int $org = null;

    /** @var array<string, mixed> per-request caches */
    protected array $memo = [];

    public function __construct(
        protected BillingClaimsAuditService $billing,
        protected ApprovalQueueMetricsService $queueMetrics,
        protected PayrollService $payroll,
        protected GlobalSettingsService $settings,
        protected RegistryMetricsService $registry,
    ) {}

    // ================================================================== period

    /** Months that have any data (billing, visits or payroll), oldest first — for the month picker and "All". */
    public function dataMonths(?int $org): array
    {
        $firsts = array_filter([
            BillingClaimAudit::query()->when($org, fn ($q) => $q->where('organization_id', $org))->min('billing_period'),
            Schedule::withoutGlobalScopes()->when($org, fn ($q) => $q->where('organization_id', $org))->where('date', '<=', now())->min('date'),
            PayRecord::query()->when($org, fn ($q) => $q->where('organization_id', $org))->min('period_key'),
        ]);
        $start = $firsts ? Carbon::parse(min(array_map(fn ($d) => strlen((string) $d) === 7 ? $d.'-01' : (string) $d, $firsts)))->startOfMonth() : now()->startOfMonth()->subMonths(5);
        $start = $start->max(now()->startOfMonth()->subMonths(35));
        $out = [];
        for ($m = now()->startOfMonth(); $m->gte($start); $m = $m->copy()->subMonthNoOverflow()) {
            $out[] = $m->format('Y-m');
        }

        return $out; // newest first
    }

    public function range(?string $p, ?int $org): array
    {
        $p = (string) ($p ?: 'last');
        $last = now()->startOfMonth()->subMonthNoOverflow();
        if (preg_match('/^\d{4}-\d{2}$/', $p)) {
            $m = Carbon::createFromFormat('!Y-m', $p)->startOfMonth();
            if ($m->gt(now())) {
                $m = now()->startOfMonth();
            }
            $months = [$m];
            $label = $m->format('F Y');
            $key = $m->format('Y-m');
        } elseif ($p === '3m') {
            $months = [$last->copy()->subMonthsNoOverflow(2), $last->copy()->subMonthNoOverflow(), $last];
            $label = $months[0]->format('M').' – '.$last->format('M Y');
            $key = '3m';
        } elseif ($p === 'all') {
            $list = array_reverse($this->dataMonths($org));
            $months = array_map(fn ($ym) => Carbon::createFromFormat('!Y-m', $ym)->startOfMonth(), $list);
            $label = 'All time ('.$months[0]->format('M Y').' – '.end($months)->format('M Y').')';
            $key = 'all';
        } else {
            $months = [$last];
            $label = $last->format('F Y');
            $key = 'last';
        }
        $from = $months[0]->copy()->startOfMonth();
        $to = end($months)->copy()->endOfMonth();
        $prev = null;
        if ($key !== 'all') {
            $n = count($months);
            $pm = [];
            for ($i = $n; $i >= 1; $i--) {
                $pm[] = $months[0]->copy()->subMonthsNoOverflow($i);
            }
            $prev = ['months' => $pm, 'from' => $pm[0]->copy()->startOfMonth(), 'to' => end($pm)->copy()->endOfMonth(), 'label' => $n === 1 ? $pm[0]->format('F') : $pm[0]->format('M').' – '.end($pm)->format('M')];
        }

        return ['key' => $key, 'label' => $label, 'months' => $months, 'from' => $from, 'to' => $to, 'asof' => $to->copy()->min(now()), 'single' => count($months) === 1, 'prev' => $prev,
            'short' => count($months) === 1 ? $months[0]->format('F') : $label];
    }

    // ================================================================== helpers

    protected function kpi(string $value, string $label, ?string $sub = null, ?string $tone = null, ?string $tie = null, ?string $go = null, ?array $delta = null): array
    {
        return compact('value', 'label', 'sub', 'tone', 'tie', 'go', 'delta');
    }

    /** ['text' => '▲ 9.5% vs June', 'dir' => up|down|flat] — $goodUp says whether up is good. */
    protected function delta(float $cur, ?float $prev, ?array $range, ?bool $goodUp = true, bool $isPct = false): ?array
    {
        if ($prev === null || ! $range || ! $range['prev'] || ! empty($range['_incomplete'])) {
            return null;
        }
        if ($isPct) {
            $d = round($cur - $prev, 1);
            $text = ($d > 0 ? '▲ ' : ($d < 0 ? '▼ ' : '')).abs($d).' pts vs '.$range['prev']['label'];
        } else {
            if ($prev <= 0) {
                return null;
            }
            $d = round(($cur - $prev) / $prev * 100, 1);
            $text = ($d > 0 ? '▲ ' : ($d < 0 ? '▼ ' : '')).abs($d).'% vs '.$range['prev']['label'];
        }

        return ['text' => $text, 'dir' => $d == 0 || $goodUp === null ? 'flat' : (($d > 0) === $goodUp ? 'good' : 'bad')];
    }

    protected function section(string $title, array $headers, array $rows, ?string $foot = null, array $links = [], array $align = []): array
    {
        return compact('title', 'headers', 'rows', 'foot', 'links', 'align');
    }

    public static function money(float $v, bool $short = false): string
    {
        if ($short) {
            $a = abs($v);
            $s = $a >= 1e6 ? number_format($a / 1e6, 2).'M' : ($a >= 1e4 ? number_format($a / 1e3, 0).'K' : ($a >= 1e3 ? number_format($a / 1e3, 1).'K' : number_format($a, 0)));

            return ($v < 0 ? '−$' : '$').$s;
        }

        return ($v < 0 ? '−$' : '$').number_format(abs($v), 0);
    }

    protected function pct(float $n, float $d, int $dp = 1): ?float
    {
        return $d > 0 ? round($n / $d * 100, $dp) : null;
    }

    protected function fmtPct(?float $v): string
    {
        return $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    }

    protected function name($m): string
    {
        return $m ? trim($m->first_name.' '.$m->last_name) : '—';
    }

    // ------------------------------------------------------------------ cached sources

    /** Billing's own dollar definition (the Billing & Claims page uses this exact call). */
    protected function money4(Carbon $m): array
    {
        return $this->memo['money'][$m->format('Y-m')] ??= $this->queueMetrics->periodBillingDollarStats($this->org, $m);
    }

    protected function claims(Carbon $m): Collection
    {
        return $this->memo['claims'][$m->format('Y-m')] ??= $this->billing->applyPeriodScope($this->billing->baseQuery($this->org), $m)->get();
    }

    protected function claimsIn(array $months): Collection
    {
        return collect($months)->flatMap(fn ($m) => $this->claims($m))->values();
    }

    /** Payroll's own records (the Payroll page uses PayrollService::recordsForPeriod). */
    protected function pay(Carbon $m): Collection
    {
        return $this->memo['pay'][$m->format('Y-m')] ??= $this->payroll->recordsForPeriod($this->org, $m);
    }

    protected function payIn(array $months): Collection
    {
        return collect($months)->flatMap(fn ($m) => $this->pay($m))->values();
    }

    protected function billedIn(array $months): float
    {
        return (float) collect($months)->sum(fn ($m) => $this->money4($m)['billed_amount']);
    }

    protected function collectedIn(array $months): float
    {
        return (float) collect($months)->sum(fn ($m) => $this->money4($m)['collected_amount']);
    }

    protected function payrollIn(array $months): float
    {
        return (float) $this->payIn($months)->filter(fn ($r) => $r->gross !== null)->sum('gross');
    }

    /** 'Y-m' of months in the range that aren't fully billed yet (current month, or a month far below the one before). */
    public function incompleteMonths(array $range): array
    {
        $out = [];
        foreach ($range['months'] as $m) {
            if ($m->isSameMonth(now())) {
                $out[] = $m->format('Y-m');
            } elseif ($m->gte(now()->startOfMonth()->subMonthsNoOverflow(2))) {
                $cur = $this->money4($m);
                $prev = $this->money4($m->copy()->subMonthNoOverflow());
                if ($prev['billed_amount'] > 0 && $cur['billed_amount'] < $prev['billed_amount'] * 0.5) {
                    $out[] = $m->format('Y-m');
                }
            }
        }

        return $out;
    }

    /** Fully billed months in the range — margin and cash are only fair on these. */
    protected function completeMonths(array $range): array
    {
        $bad = $this->incompleteMonths($range);

        return array_values(array_filter($range['months'], fn ($m) => ! in_array($m->format('Y-m'), $bad, true)));
    }

    protected function cashKpi(array $range): array
    {
        $C = $this->completeMonths($range);
        if (! $C) {
            return $this->kpi('—', 'Cash after payroll', 'shown once the period is fully billed');
        }
        $c = $this->collectedIn($C);
        $p = $this->payrollIn($C);
        $partial = count($C) !== count($range['months']);

        return $this->kpi(self::money($c - $p, true), 'Cash after payroll', 'collected '.self::money($c, true).' − payroll '.self::money($p, true).($partial ? ' · fully billed months only' : ''), $c - $p < 0 ? 'crit' : null);
    }

    protected function marginKpi(array $range, ?string $go = null): array
    {
        $C = $this->completeMonths($range);
        if (! $C) {
            return $this->kpi('—', 'Gross margin', 'shown once the period is fully billed', null, null, $go);
        }
        $b = $this->billedIn($C);
        $p = $this->payrollIn($C);
        if ($b <= 0 || $p <= 0) {
            return $this->kpi('—', 'Gross margin', $b <= 0 ? 'no billing yet' : 'no payroll yet', null, null, $go);
        }
        $partial = count($C) !== count($range['months']);

        return $this->kpi(round(($b - $p) / $b * 100, 1).'%', 'Gross margin', self::money($b - $p, true).' · billed − payroll'.($partial ? ' · fully billed months only ('.$C[0]->format('M').($C[0] != end($C) ? '–'.end($C)->format('M') : '').')' : ', before overhead'), null, null, $go);
    }

    /** Notes for months that are not (fully) billed yet — so a $0 never looks like a bad month. */
    public function billingNotes(array $range): array
    {
        $notes = [];
        foreach ($range['months'] as $m) {
            if ($m->isSameMonth(now())) {
                $notes[] = $m->format('F').' hasn\'t been billed yet — invoices go out after the month closes.';

                continue;
            }
            if ($m->lt(now()->startOfMonth()->subMonthsNoOverflow(2))) {
                continue;
            }
            $cur = $this->money4($m);
            $prev = $this->money4($m->copy()->subMonthNoOverflow());
            if ($prev['billed_amount'] > 0 && $cur['billed_amount'] < $prev['billed_amount'] * 0.5) {
                $n = $this->claims($m)->count() + (int) $cur['supplemental_invoice_count'];
                $pn = $this->claims($m->copy()->subMonthNoOverflow())->count() + (int) $prev['supplemental_invoice_count'];
                $notes[] = $m->format('F').' is still being billed: '.$n.' '.Str::plural('bill', $n).' ('.self::money($cur['billed_amount'], true).') so far vs '.$pn.' ('.self::money($prev['billed_amount'], true).') in '.$m->copy()->subMonthNoOverflow()->format('F').'.';
            }
        }

        return $notes;
    }

    /** Clients with an approved, unexpired live-in exemption — excluded from EVV (Compliance page rule). */
    protected function evvExemptClientIds(): Collection
    {
        return $this->memo['exempt'] ??= Client::withoutGlobalScopes()->when($this->org, fn ($q) => $q->where('organization_id', $this->org))
            ->where('lives_with_caregiver', true)->whereNotNull('live_in_exemption_approved_at')
            ->where(fn ($q) => $q->whereNull('live_in_exemption_expires_at')->orWhere('live_in_exemption_expires_at', '>=', now()->toDateString()))
            ->pluck('id');
    }

    /** EVV exactly as Compliance › EVV counts it. */
    protected function evv(Carbon $from, Carbon $to): array
    {
        $q = Schedule::withoutGlobalScopes()->when($this->org, fn ($q) => $q->where('organization_id', $this->org))
            ->whereNotIn('client_id', $this->evvExemptClientIds())->whereNotIn('status', ['Cancelled', 'Canceled'])
            ->where('date', '<=', now()->toDateString())->whereBetween('date', [$from->toDateString(), $to->toDateString()]);
        $visits = (clone $q)->count();
        $on = (clone $q)->where('evv_status', 1)->count();

        return ['visits' => $visits, 'on' => $on, 'rate' => $this->pct($on, $visits)];
    }

    // ================================================================== dispatcher

    public function build(string $slug, ?int $org, array $range): array
    {
        $this->org = $org;
        // Money comparisons are meaningless while a month in either period is still being billed.
        $range['_incomplete'] = $this->incompleteMonths($range) || ($range['prev'] && $this->incompleteMonths(['months' => $range['prev']['months']]));

        return match ($slug) {
            'overview' => $this->overview($range),
            'revenue' => $this->revenue($range),
            'ar' => $this->ar($range),
            'payroll' => $this->payrollReport($range),
            'census' => $this->census($range),
            'visits' => $this->visits($range),
            'auths' => $this->auths($range),
            'checkins' => $this->checkins($range),
            'cgcomp' => $this->cgcomp($range),
            'caregivers' => $this->caregivers($range),
            'agents' => $this->agents($range),
            default => ['kpis' => [], 'sections' => []],
        };
    }

    /** Export / scheduled-email shape (ReportExportService::flatten): kpis + sections of plain text. */
    public function flat(string $slug, ?int $org, array $range): array
    {
        if ($slug === 'communications') {
            $svc = app(\App\Services\Inbox\CommunicationsReportService::class);
            $rows = $svc->rows($org, $range['from'], $range['to']);
            $k = $svc->kpis($rows);

            return ['kpis' => [['label' => 'Contacts', 'value' => (string) $k['total'], 'sub' => $range['label']], ['label' => 'Handled by agents', 'value' => $k['agent_pct'].'%', 'sub' => ''],
                ['label' => 'Still need a reply or follow-up', 'value' => (string) $k['open'], 'sub' => ''], ['label' => 'Concerns flagged on calls', 'value' => (string) $k['concerns'], 'sub' => '']],
                'sections' => [['title' => 'Communications log', 'headers' => ['When', 'With', 'Channel', 'Direction', 'Summary', 'Handled by', 'Status'],
                    'rows' => $rows->map(fn ($r) => [Carbon::parse($r['at'])->format('Y-m-d g:i A'), $r['with'], $r['ch'], $r['dir'], $r['summary'], $r['handled'] ?? '', $r['status']])->all()]]];
        }
        $d = $this->build($slug, $org, $range);
        $txt = fn ($c) => is_array($c) ? (string) ($c[2] ?? '') : (string) $c;

        return [
            'kpis' => collect($d['kpis'] ?? [])->map(fn ($k) => ['label' => $k['label'], 'value' => $k['value'], 'sub' => trim(($k['sub'] ?? '').(! empty($k['delta']) ? ' · '.$k['delta']['text'] : ''), ' ·')])->all(),
            'sections' => collect($d['sections'] ?? [])->map(fn ($s) => ['title' => $s['title'], 'headers' => $s['headers'], 'rows' => collect($s['rows'])->map(fn ($r) => array_map($txt, $r))->all()])
                ->prepend(['title' => 'Notes', 'headers' => ['Note'], 'rows' => collect($d['notes'] ?? [])->map(fn ($n) => [$n])->all()])->filter(fn ($s) => ! empty($s['rows']))->values()->all(),
            'note' => $d['empty'] ?? null,
        ];
    }

    /** Active caregivers whose LATEST run of a check is Flagged (same rule as the Caregiver compliance report). */
    protected function flaggedNow(): int
    {
        $active = Employee::query()->when($this->org, fn ($q) => $q->where('organization_id', $this->org))->where('position', 'Caregiver')
            ->where(fn ($q) => $q->where('status', 'Active')->orWhereNull('status'))->pluck('id');

        return DB::table('background_check_runs')->when($this->org, fn ($q) => $q->where('organization_id', $this->org))->whereIn('employee_id', $active)
            ->orderByDesc('run_date')->orderByDesc('id')->get(['employee_id', 'type', 'status'])
            ->groupBy(fn ($r) => $r->employee_id.'|'.$r->type)->map->first()->where('status', 'Flagged')->count();
    }

    /** Small attention counts for the left list (same numbers as the reports). */
    public function badges(?int $org): array
    {
        $this->org = $org;
        $aging = $this->billing->agingData($org, now());
        $auth = $this->authState();
        $last = now()->startOfMonth()->subMonthNoOverflow();
        $ci = $this->checkinMonth($last);
        $bg = $this->flaggedNow();

        return array_filter([
            'ar' => ($aging['buckets']['90_plus']['amount'] ?? 0) > 0 ? ['crit', self::money($aging['buckets']['90_plus']['amount'], true)] : null,
            'auths' => $auth['lapsed']->count() ? ['crit', (string) $auth['lapsed']->count()] : null,
            'checkins' => $ci['total'] - $ci['received'] > 0 ? ['warn', (string) ($ci['total'] - $ci['received'])] : null,
            'cgcomp' => $bg ? ['warn', (string) $bg] : null,
        ]);
    }

    // ================================================================== reports

    protected function monthsChart(array $months, string $title): array
    {
        return ['type' => 'months', 'title' => $title, 'series' => [['Billed', 'brand'], ['Collected', 'mint']],
            'points' => collect($months)->map(fn (Carbon $m) => ['label' => $m->format('M'), 'title' => $m->format('F Y'), 'values' => [(float) $this->money4($m)['billed_amount'], (float) $this->money4($m)['collected_amount']],
                'flag' => $m->isSameMonth(now()) ? 'ip' : null])->all(), 'fmt' => 'money'];
    }

    /** Months shown on charts: the selected months, or the 6 ending with a single selected month (for context). */
    protected function chartMonths(array $range): array
    {
        if (count($range['months']) >= 3) {
            return $range['months'];
        }
        $end = end($range['months']);

        return collect(range(5, 0))->map(fn ($i) => $end->copy()->subMonthsNoOverflow($i))->all();
    }

    protected function overview(array $range): array
    {
        $M = $range['months'];
        $billed = $this->billedIn($M);
        $collected = $this->collectedIn($M);
        $payroll = $this->payrollIn($M);
        $pb = $range['prev'] ? $this->billedIn($range['prev']['months']) : null;
        $pp = $range['prev'] ? $this->payrollIn($range['prev']['months']) : null;
        $aging = $this->billing->agingData($this->org, now()); // AR is a today number: what is unpaid right now
        $active = Client::query()->when($this->org, fn ($q) => $q->where('organization_id', $this->org))->where('status', 'Active')->count();
        $pending = Client::query()->when($this->org, fn ($q) => $q->where('organization_id', $this->org))->where('status', 'Pending')->count();
        $hold = Client::query()->when($this->org, fn ($q) => $q->where('organization_id', $this->org))->whereIn('status', ['Hold', 'On Hold'])->count();
        $evv = $this->evv($range['from'], $range['to']);
        $auth = $this->authState();
        $lastM = end($M);
        $ci = $this->checkinMonth($lastM);
        $flag = $this->flaggedNow();
        $margin = $billed > 0 && $payroll > 0 ? round(($billed - $payroll) / $billed * 100, 1) : null;
        $notes = $this->billingNotes($range);
        if ($notes) {
            $margin = null;
        }

        return [
            'notes' => $notes,
            'kpis' => [
                $this->kpi(self::money($billed, true), 'Billed · '.$range['short'], null, null, 'matches Billing & Claims', 'revenue', $this->delta($billed, $pb, $range)),
                $this->kpi(self::money($collected, true), 'Collected on those bills', $billed > 0 ? $this->fmtPct($this->pct($collected, $billed)).' of billed so far' : null, null, null, 'revenue'),
                $this->kpi(self::money($payroll, true), 'Payroll · '.$range['short'], $this->payIn($M)->pluck('employee_id')->unique()->count().' caregivers', null, 'matches Payroll', 'payroll', $this->delta($payroll, $pp, $range, null)),
                $this->marginKpi($range, 'payroll'),
                $this->kpi(self::money($aging['total_outstanding'], true), 'Outstanding AR', self::money($aging['buckets']['90_plus']['amount'] ?? 0, true).' is 90+ days', ($aging['buckets']['90_plus']['amount'] ?? 0) > 0 ? 'crit' : null, 'matches Billing aging', 'ar'),
                $this->kpi((string) $active, 'Active clients', $pending.' pending · '.$hold.' on hold', null, 'matches Clients', 'census'),
                $this->kpi($this->fmtPct($evv['rate']), 'Visits on EVV', $evv['on'].' of '.$evv['visits'].' · Michigan line is 85%', $evv['rate'] !== null && $evv['rate'] < 85 ? 'crit' : null, 'matches Compliance › EVV', 'visits'),
                $this->kpi((string) $auth['lapsed']->count(), 'Active clients with a lapsed authorization', $auth['expiring']->count().' more end within 30 days', $auth['lapsed']->count() ? 'crit' : null, null, 'auths'),
                $this->kpi(($ci['total'] - $ci['received']).'', $lastM->format('F').' check-ins not verified', $ci['received'].' of '.$ci['total'].' verified', $ci['total'] - $ci['received'] > 0 ? 'warn' : null, 'matches Compliance › Check-ins', 'checkins'),
                $this->kpi((string) $flag, 'Background checks flagged', 'review in Background Checks', $flag ? 'warn' : null, null, 'cgcomp'),
            ],
            'charts' => [
                $this->monthsChart($this->chartMonths($range), 'Billed vs collected by service month'),
                $this->agingChart($aging),
            ],
            'sections' => [],
        ];
    }

    protected function agingChart(array $aging): array
    {
        $b = $aging['buckets'];

        return ['type' => 'bars', 'title' => 'Unpaid bills by age · today', 'fmt' => 'money', 'rows' => [
            ['0–30 days', (float) $b['current']['amount'], $b['current']['count'].' bills', 'brand3'],
            ['31–60 days', (float) $b['31_60']['amount'], $b['31_60']['count'].' bills', 'amber'],
            ['61–90 days', (float) $b['61_90']['amount'], $b['61_90']['count'].' bills', 'warn'],
            ['90+ days', (float) $b['90_plus']['amount'], $b['90_plus']['count'].' bills', 'crit'],
        ]];
    }

    protected function revenue(array $range): array
    {
        $M = $range['months'];
        $billed = $this->billedIn($M);
        $collected = $this->collectedIn($M);
        $inFlight = (float) collect($M)->sum(fn ($m) => $this->money4($m)['outstanding_amount']);
        $payroll = $this->payrollIn($M);
        $claims = $this->claimsIn($M);
        $pb = $range['prev'] ? $this->billedIn($range['prev']['months']) : null;
        $pc = $range['prev'] ? $this->collectedIn($range['prev']['months']) : null;
        // Days to pay: claims PAID inside the selected months (submit → paid).
        $paidIn = BillingClaimAudit::query()->when($this->org, fn ($q) => $q->where('organization_id', $this->org))
            ->whereNotNull('submitted_at')->whereNotNull('paid_at')->whereBetween('paid_at', [$range['from'], $range['to']])->get(['submitted_at', 'paid_at']);
        $dtp = $paidIn->isNotEmpty() ? round($paidIn->avg(fn ($c) => Carbon::parse($c->submitted_at)->diffInDays(Carbon::parse($c->paid_at))), 1) : null;

        $rates = ['MICH' => (float) $this->settings->get('programs.mich_hourly_rate', 30.00), 'DHS' => (float) $this->settings->get('programs.dhs_hourly_rate', 27.00)];
        $byProgram = collect(['DHS', 'MICH'])->map(function ($prog) use ($claims, $rates) {
            $rows = $claims->where('program_type', $prog);
            $paid = $rows->filter(fn ($r) => $r->effectiveClaimStatus() === BillingClaimAudit::STATUS_PAID);

            return [$prog === 'DHS' ? 'DHS · Home Help' : 'MICH', (string) $rows->count(), (string) $rows->pluck('client_id')->unique()->count(), number_format((float) $rows->sum('total_hours'), 1),
                self::money((float) $rows->sum('total_amount')), self::money((float) $paid->sum(fn ($r) => (float) ($r->paid_amount ?? $r->total_amount))), '$'.number_format($rates[$prog], 2).'/hr',
                $prog === 'DHS' ? 'Home Help invoice → Sigma' : '837P → Availity'];
        })->all();

        $payers = $claims->groupBy(fn ($c) => $c->payer_name ?: ($c->health_plan_name ?: 'Unknown payer'))
            ->map(fn ($g, $p) => [Str::limit($p, 40), (float) $g->sum('total_amount'), $g->count().' claims', 'brand'])->sortByDesc(1)->take(6)->values()->all();

        $monthRows = [];
        $monthLinks = [];
        foreach (array_reverse($M) as $m) {
            $d = $this->money4($m);
            $monthRows[] = [$m->format('F Y'), (string) ($this->claims($m)->count() + (int) $d['supplemental_invoice_count']), self::money($d['billed_amount']), self::money($d['collected_amount']), self::money($d['outstanding_amount']), $this->fmtPct($this->pct($d['collected_amount'], $d['billed_amount']))];
            $monthLinks[] = route('billing-claims-audit.index', ['period' => $m->format('Y-m')]);
        }

        return [
            'notes' => $this->billingNotes($range),
            'kpis' => [
                $this->kpi(self::money($billed, true), 'Billed · '.$range['short'], $claims->count().' claims', null, 'matches Billing & Claims', null, $this->delta($billed, $pb, $range)),
                $this->kpi(self::money($collected, true), 'Collected on those bills', $billed > 0 ? $this->fmtPct($this->pct($collected, $billed)).' of billed' : null, null, null, null, $this->delta($collected, $pc, $range)),
                $this->kpi(self::money($inFlight, true), 'Still in flight', 'submitted, not paid yet', $inFlight > 0 ? 'warn' : null),
                $this->kpi($dtp === null ? '—' : $dtp.' days', 'Average submit → paid', $dtp === null ? 'no claims paid in this period' : $paidIn->count().' claims paid in this period'),
                $this->cashKpi($range),
            ],
            'charts' => [
                $this->monthsChart($this->chartMonths($range), 'Billed vs collected by service month'),
                ['type' => 'bars', 'title' => 'By payer · '.$range['short'], 'fmt' => 'money', 'rows' => $payers ?: [['No bills in this period', 0, '', 'brand']]],
            ],
            'sections' => [
                $this->section('By program · '.$range['short'], ['Program', 'Claims', 'Clients', 'Hours', 'Billed', 'Collected', 'Bill rate', 'Bills through'], $byProgram, 'Collected = claims marked paid, the same way Billing & Claims counts it.', [], [1, 2, 3, 4, 5]),
                $this->section('By month', ['Month', 'Bills', 'Billed', 'Collected', 'Still in flight', 'Collected %'], $monthRows, 'Click a month to open it in Billing & Claims.', $monthLinks, [1, 2, 3, 4, 5]),
            ],
        ];
    }

    protected function ar(array $range): array
    {
        $asof = now(); // unpaid right now — the period filter applies to rejections below
        $aging = $this->billing->agingData($this->org, $asof);
        $claims = $this->claimsIn($range['months']);
        $rejected = $claims->filter(fn ($c) => $c->effectiveClaimStatus() === BillingClaimAudit::STATUS_REJECTED);
        $clean = $this->pct($claims->count() - $rejected->count(), $claims->count());
        $records = $this->billing->outstandingRecords($this->org, $asof)->sortByDesc(fn ($r) => $r->ageInDays($asof) ?? 0)->values();
        $rows = [];
        $links = [];
        foreach ($records->take(200) as $r) {
            $age = (int) ($r->ageInDays($asof) ?? 0);
            $rows[] = [$this->name($r->client), $r->program_type ?? '—', $r->billing_period ? Carbon::parse($r->billing_period)->format('M Y') : '—', self::money((float) $r->total_amount), (string) $age,
                ['pill', $age > 90 ? 'crit' : ($age > 60 ? 'warn' : ($age > 30 ? 'amb' : 'good')), $age > 90 ? ($r->program_type === 'MICH' ? 'Call the plan' : 'Call Sigma') : ($age > 30 ? 'Follow up' : 'In flight')]];
            $links[] = $r->client_id ? url('/clients/'.$r->client_id) : null;
        }
        $reasons = $rejected->groupBy(fn ($c) => $c->rejection_reason ?: 'No reason recorded')
            ->map(fn ($g, $reason) => [$reason, (string) $g->count(), self::money((float) $g->sum('total_amount')), $g->pluck('program_type')->unique()->implode(' / ')])->sortByDesc(1)->values()->all();
        $b = $aging['buckets'];

        return [
            'notes' => [],
            'kpis' => [
                $this->kpi(self::money($aging['total_outstanding'], true), 'Outstanding · today', $aging['total_count'].' bills', null, 'matches Billing aging'),
                $this->kpi(self::money($b['90_plus']['amount'], true), '90+ days', $b['90_plus']['count'].' bills', $b['90_plus']['amount'] > 0 ? 'crit' : null),
                $this->kpi(self::money($b['61_90']['amount'] + $b['31_60']['amount'], true), '31–90 days', ($b['61_90']['count'] + $b['31_60']['count']).' bills', 'warn'),
                $this->kpi($this->fmtPct($clean), 'Clean-claim rate · '.$range['short'], $rejected->count().' of '.$claims->count().' rejected'),
                $this->kpi(self::money((float) $rejected->sum('total_amount'), true), 'Rejected dollars', $rejected->count().' '.Str::plural('claim', $rejected->count()).' still rejected', $rejected->count() ? 'warn' : null),
            ],
            'charts' => [
                $this->agingChart($aging),
                ['type' => 'bars', 'title' => 'Rejections by reason · '.$range['short'], 'fmt' => 'num', 'rows' => $reasons ? array_map(fn ($r) => [$r[0], (float) $r[1], $r[2], 'crit'], array_slice($reasons, 0, 6)) : [['No rejections', 0, '', 'brand']]],
            ],
            'sections' => [
                $this->section('Unpaid bills, oldest first', ['Client', 'Program', 'Service month', 'Amount', 'Days out', 'Next step'], $rows, count($records) > 200 ? 'Showing the 200 oldest of '.count($records).' — Export has all.' : count($records).' unpaid bills. Click a row to open the client.', $links, [3, 4]),
                $this->section('Rejection reasons · '.$range['short'], ['Reason', 'Claims', 'Amount', 'Program'], $reasons, null, [], [1, 2]),
            ],
        ];
    }

    /** Michigan minimum wage (SB 8, 2025): $12.48 from Feb 21 2025, $13.29 from Feb 21 2026, $14.16 from Feb 21 2027. Override in Global Settings (payroll.min_wage). */
    public function minWage(Carbon $on): float
    {
        $set = (float) $this->settings->get('payroll.min_wage', 0);
        if ($set > 0) {
            return $set;
        }

        return match (true) {
            $on->gte(Carbon::parse('2027-02-21')) => 14.16,
            $on->gte(Carbon::parse('2026-02-21')) => 13.29,
            $on->gte(Carbon::parse('2025-02-21')) => 12.48,
            default => 10.56,
        };
    }

    protected function payrollReport(array $range): array
    {
        $M = $range['months'];
        $recs = $this->payIn($M);
        $gross = $this->payrollIn($M);
        $hours = (float) $recs->sum('hours');
        $billed = $this->billedIn($M);
        $pp = $range['prev'] ? $this->payrollIn($range['prev']['months']) : null;
        $floorFor = fn ($r) => $this->minWage(Carbon::createFromFormat('!Y-m', (string) ($r->period_key ?: now()->format('Y-m')))->endOfMonth());
        $under = $recs->filter(fn ($r) => $r->rate !== null && (float) $r->rate > 0 && (float) $r->rate < $floorFor($r));
        $floorNow = $this->minWage(end($M)->copy()->endOfMonth());
        $incomplete = count($this->billingNotes($range)) > 0;
        $margin = $billed > 0 && $gross > 0 ? round(($billed - $gross) / $billed * 100, 1) : null;
        $claims = $this->claimsIn($M);
        // Program of each pay line: its program tag, else the program of the client it was for.
        $clientProg = Client::withoutGlobalScopes()->with('coverageType')->whereIn('id', $recs->pluck('client_id')->filter()->unique())->get()->mapWithKeys(fn ($c) => [$c->id => $c->program_label]);
        $progOf = fn ($r) => in_array(strtoupper((string) $r->program_tag), ['DHS', 'MICH'], true) ? strtoupper((string) $r->program_tag) : ($clientProg[$r->client_id] ?? null);
        $byProg = collect(['DHS', 'MICH'])->map(function ($p) use ($claims, $recs, $progOf) {
            $b = (float) $claims->where('program_type', $p)->sum('total_amount');
            $w = (float) $recs->filter(fn ($r) => $progOf($r) === $p)->sum('gross');

            return [$p, $b, $w];
        });
        $untagged = (float) $recs->filter(fn ($r) => ! in_array($progOf($r), ['DHS', 'MICH'], true))->sum('gross');

        $byCg = $recs->groupBy('employee_id')->map(function ($g) {
            $e = $g->first()->employee;
            $st = $g->pluck('status')->unique()->implode(', ');

            return ['id' => $g->first()->employee_id, 'name' => $this->name($e), 'hours' => (float) $g->sum('hours'), 'rate' => (float) ($g->first()->rate ?? 0), 'gross' => (float) $g->sum('gross'), 'status' => $st];
        })->sortByDesc('gross')->values();
        $statusCounts = $recs->groupBy('status')->map->count();

        $underRows = $under->sortBy('rate')->map(fn ($r) => [$this->name($r->employee), (string) $r->period_key, '$'.number_format((float) $r->rate, 2), '$'.number_format($floorFor($r), 2), number_format((float) $r->hours, 1), self::money((float) $r->gross)])->values();

        return [
            'notes' => array_merge($this->billingNotes($range), $under->count() ? [$under->pluck('employee_id')->unique()->count().' caregivers were paid below the Michigan minimum wage ($13.29/hr since Feb 21, 2026). See the list below — pay rates are set on each caregiver\'s profile.'] : []),
            'kpis' => [
                $this->kpi(self::money($gross, true), 'Gross payroll · '.$range['short'], $byCg->count().' caregivers', null, 'matches Payroll', null, $this->delta($gross, $pp, $range, null)),
                $this->kpi(number_format($hours, 0), 'Hours paid', $hours > 0 ? '$'.number_format($gross / $hours, 2).' average per hour' : null),
                $this->marginKpi($range),
                $this->kpi((string) $under->pluck('employee_id')->unique()->count(), 'Paid below Michigan minimum wage', $under->count() ? $under->count().' pay lines under $'.number_format($floorNow, 2).'/hr' : 'every pay line at or above $'.number_format($floorNow, 2).'/hr', $under->count() ? 'crit' : null),
                $this->kpi((string) (($statusCounts[PayRecord::STATUS_IN_GRACE] ?? 0) + ($statusCounts[PayRecord::STATUS_HELD] ?? 0) + ($statusCounts[PayRecord::STATUS_LATE_ROLLED] ?? 0)), 'Held, in grace or rolled', ($statusCounts[PayRecord::STATUS_PAID] ?? 0).' paid'),
            ],
            'charts' => [
                ['type' => 'months', 'title' => 'Billed vs payroll by month', 'series' => [['Billed', 'brand'], ['Payroll', 'amber']], 'fmt' => 'money',
                    'points' => collect($this->chartMonths($range))->map(fn ($m) => ['label' => $m->format('M'), 'title' => $m->format('F Y'), 'values' => [(float) $this->money4($m)['billed_amount'], $this->payrollIn([$m])], 'flag' => $m->isSameMonth(now()) ? 'ip' : null])->all()],
                ['type' => 'bars', 'title' => 'Margin by program · '.$range['short'], 'fmt' => 'pct',
                    'rows' => $byProg->filter(fn ($r) => $r[1] > 0)->map(fn ($r) => [$r[0], $r[2] > 0 ? round(($r[1] - $r[2]) / $r[1] * 100, 1) : 0, $r[2] > 0 ? self::money($r[1], true).' billed · '.self::money($r[2], true).' paid' : 'no payroll tagged '.$r[0], 'brand3'])->values()->all() ?: [['No billing in this period', 0, '', 'brand']],
                    'foot' => $untagged > 0 ? self::money($untagged, true).' of payroll isn\'t linked to a DHS or MICH client, so it isn\'t in the split.' : null],
            ],
            'sections' => [
                $this->section('By caregiver · '.$range['short'], ['Caregiver', 'Hours', 'Rate', 'Gross', 'Status'],
                    $byCg->map(fn ($r) => [$r['name'], number_format($r['hours'], 1), $r['rate'] ? '$'.number_format($r['rate'], 2) : '—', self::money($r['gross']), $r['status'] ?: '—'])->all(),
                    $byCg->count().' caregivers. Click a row to open the caregiver.', $byCg->map(fn ($r) => url('/caregivers/'.$r['id']))->all(), [1, 2, 3]),
                $this->section('Paid below Michigan minimum wage', ['Caregiver', 'Pay month', 'Rate paid', 'Minimum then', 'Hours', 'Gross'], $underRows->all(),
                    'Michigan minimum wage: $12.48 (Feb 21 2025), $13.29 (Feb 21 2026), $14.16 (Feb 21 2027). A different floor can be set in Global Settings (payroll.min_wage).',
                    $under->sortBy('rate')->map(fn ($r) => url('/caregivers/'.$r->employee_id))->values()->all(), [2, 3, 4, 5]),
            ],
        ];
    }

    protected function census(array $range): array
    {
        $c = Client::query()->when($this->org, fn ($q) => $q->where('organization_id', $this->org));
        $byStatus = (clone $c)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
        $active = (clone $c)->where('status', 'Active')->with('coverageType')->get();
        $mich = $active->filter(fn ($x) => $x->program_label === 'MICH')->count();
        $dhs = $active->filter(fn ($x) => $x->program_label === 'DHS')->count();
        $hist = DB::table('client_status_histories as h')->join('clients as c', 'c.id', '=', 'h.client_id')
            ->when($this->org, fn ($q) => $q->where('c.organization_id', $this->org))
            ->whereBetween('h.created_at', [$range['from'], $range['to']])->orderByDesc('h.created_at')
            ->get(['h.client_id', 'h.from_status', 'h.to_status', 'h.effective_date', 'h.reason', 'h.created_at', 'c.first_name', 'c.last_name']);
        $intakes = Intake::query()->when($this->org, fn ($q) => $q->where('organization_id', $this->org))->whereBetween('created_at', [$range['from'], $range['to']])->get();
        $open = Intake::query()->when($this->org, fn ($q) => $q->where('organization_id', $this->org))->whereIn('status', ['New', 'Contacted', 'Pending'])->orderByDesc('created_at')->get();
        $prevIntakes = $range['prev'] ? Intake::query()->when($this->org, fn ($q) => $q->where('organization_id', $this->org))->whereBetween('created_at', [$range['prev']['from'], $range['prev']['to']])->count() : null;
        $becameActive = $hist->where('to_status', 'Active')->count();
        $left = $hist->filter(fn ($h) => in_array($h->to_status, ['Discharged', 'Inactive', 'Deceased'], true))->count();

        return [
            'notes' => [],
            'kpis' => [
                $this->kpi((string) $active->count(), 'Active clients · today', $mich.' MICH · '.$dhs.' DHS', null, 'matches Clients'),
                $this->kpi((string) ($byStatus['Pending'] ?? 0), 'Pending start', 'approved, not serviced yet'),
                $this->kpi((string) (($byStatus['Hold'] ?? 0) + ($byStatus['On Hold'] ?? 0)), 'On hold · today'),
                $this->kpi((string) $intakes->count(), 'New intakes · '.$range['short'], $intakes->whereNotNull('converted_client_id')->count().' became clients', null, null, null, $this->delta((float) $intakes->count(), $prevIntakes === null ? null : (float) $prevIntakes, $range)),
                $this->kpi((string) $becameActive, 'Became active · '.$range['short'], $left.' discharged or inactive'),
            ],
            'charts' => [
                ['type' => 'bars', 'title' => 'Clients by status · today', 'fmt' => 'num', 'rows' => collect($byStatus)->sortDesc()->map(fn ($n, $s) => [$s ?: 'No status', (float) $n, '', $s === 'Active' ? 'brand' : 'mint'])->values()->all()],
                ['type' => 'bars', 'title' => 'Open intakes by stage', 'fmt' => 'num', 'rows' => $open->groupBy('status')->map(fn ($g, $s) => [$s, (float) $g->count(), '', 'brand3'])->values()->all() ?: [['No open intakes', 0, '', 'brand']]],
            ],
            'sections' => [
                $this->section('Status changes · '.$range['short'], ['Client', 'From', 'To', 'Effective', 'Reason'],
                    $hist->map(fn ($h) => [trim($h->first_name.' '.$h->last_name), $h->from_status ?: '—', $h->to_status, $h->effective_date ? Carbon::parse($h->effective_date)->format('M j, Y') : Carbon::parse($h->created_at)->format('M j, Y'), $h->reason ?: '—'])->all(),
                    $hist->isEmpty() ? 'No status changes recorded in this period. (Status history is recorded from July 2026.)' : null, $hist->map(fn ($h) => url('/clients/'.$h->client_id))->all()),
                $this->section('Open intakes', ['Name', 'Stage', 'Source', 'Received'], $open->map(fn ($i) => [$this->name($i), $i->status, $i->source ?: '—', $i->created_at?->format('M j, Y') ?? '—'])->all(), null,
                    $open->map(fn ($i) => route('intakes.show', $i->id))->all()),
            ],
        ];
    }

    protected function visits(array $range): array
    {
        $from = $range['from']->toDateString();
        $to = $range['to']->min(now())->toDateString();
        $v = Schedule::withoutGlobalScopes()->with(['client:id,first_name,last_name'])->when($this->org, fn ($q) => $q->where('organization_id', $this->org))
            ->where('event_type', Schedule::EVENT_CARE_VISIT)->whereBetween('date', [$from, $to])->get(['id', 'client_id', 'employee_id', 'status', 'evv_status', 'date']);
        $done = $v->where('status', Schedule::STATUS_COMPLETED)->count();
        $missed = $v->whereIn('status', [Schedule::STATUS_MISSED, Schedule::STATUS_NO_SHOW])->count();
        $open = $v->whereIn('status', [Schedule::STATUS_CLOCKED_IN, Schedule::STATUS_IN_PROGRESS])->count();
        $never = $v->where('status', Schedule::STATUS_SCHEDULED)->count();
        $evv = $this->evv($range['from'], $range['to']);
        $pe = $range['prev'] ? $this->evv($range['prev']['from'], $range['prev']['to']) : null;
        $claims = $this->claimsIn($range['months']);
        $matched = $claims->filter(fn ($c) => in_array($c->evv_status, [BillingClaimAudit::EVV_VERIFIED, BillingClaimAudit::EVV_VERIFIED_LOCAL], true))->count();
        $exemptLines = $claims->where('evv_status', BillingClaimAudit::EVV_EXEMPT)->count();
        $needMatch = $claims->count() - $exemptLines;
        $exempt = $this->evvExemptClientIds()->flip();

        $perClient = $v->groupBy('client_id')->map(function ($g) use ($exempt) {
            $req = $g->reject(fn ($s) => in_array($s->status, ['Cancelled', 'Canceled'], true));
            $on = $req->where('evv_status', 1)->count();

            return ['id' => $g->first()->client_id, 'name' => $this->name($g->first()->client), 'n' => $g->count(), 'done' => $g->where('status', Schedule::STATUS_COMPLETED)->count(),
                'missed' => $g->whereIn('status', [Schedule::STATUS_MISSED, Schedule::STATUS_NO_SHOW])->count(), 'rate' => $exempt->has($g->first()->client_id) ? null : $this->pct($on, $req->count()), 'exempt' => $exempt->has($g->first()->client_id)];
        })->sortBy(fn ($r) => $r['rate'] ?? 1000)->values();

        $weeks = $v->groupBy(fn ($s) => Carbon::parse($s->date)->startOfWeek()->format('Y-m-d'))->sortKeys();

        return [
            'notes' => [],
            'kpis' => [
                $this->kpi((string) $done, 'Visits completed · '.$range['short'], $missed.' missed / no-show · '.$never.' never clocked'),
                $this->kpi($this->fmtPct($this->pct($done, $done + $missed)), 'Completion rate', 'completed ÷ (completed + missed)'),
                $this->kpi($this->fmtPct($evv['rate']), 'On EVV', $evv['on'].' of '.$evv['visits'].' · line is 85%', $evv['rate'] !== null && $evv['rate'] < 85 ? 'crit' : null, 'matches Compliance › EVV', null, $pe && $evv['rate'] !== null ? $this->delta((float) $evv['rate'], $pe['rate'], array_merge($range, ['_incomplete' => false]), true, true) : null),
                $this->kpi($this->fmtPct($this->pct($matched, $needMatch)), 'Claim lines matched in HHAeX', $matched.' of '.$needMatch.' · '.$exemptLines.' live-in exempt', $needMatch && $matched < $needMatch ? 'warn' : null),
                $this->kpi((string) $open, 'Left clocked in', 'still open — close them in Schedule', $open ? 'warn' : null),
            ],
            'charts' => [
                ['type' => 'months', 'title' => 'Visits by week', 'series' => [['Completed', 'brand'], ['Missed', 'crit']], 'fmt' => 'num',
                    'points' => $weeks->map(fn ($g, $w) => ['label' => Carbon::parse($w)->format('M j'), 'title' => 'Week of '.Carbon::parse($w)->format('M j'), 'values' => [(float) $g->where('status', Schedule::STATUS_COMPLETED)->count(), (float) $g->whereIn('status', [Schedule::STATUS_MISSED, Schedule::STATUS_NO_SHOW])->count()]])->values()->take(-14)->all()],
            ],
            'sections' => [
                $this->section('By client · worst EVV first', ['Client', 'Visits', 'Completed', 'Missed', 'On EVV'],
                    $perClient->map(fn ($r) => [$r['name'], (string) $r['n'], (string) $r['done'], (string) $r['missed'], $r['exempt'] ? 'Live-in exempt' : $this->fmtPct($r['rate'])])->all(),
                    $perClient->isEmpty() ? 'No visits in this period.' : 'EVV counts every non-cancelled visit up to today, the same rule as Compliance › EVV. Click a row to open the client.', $perClient->map(fn ($r) => url('/clients/'.$r['id']))->all(), [1, 2, 3, 4]),
            ],
        ];
    }

    /** Active clients by authorization state, using each client's LATEST authorization (a renewed client is not "lapsed"). */
    protected function authState(): array
    {
        return $this->memo['auth'] ??= (function () {
            $clients = Client::query()->when($this->org, fn ($q) => $q->where('organization_id', $this->org))->where('status', 'Active')->with('coverageType')->get()->keyBy('id');
            $cds = CareDetail::query()->whereIn('client_id', $clients->keys())->get()->groupBy('client_id');
            $rows = $clients->map(function ($cl) use ($cds) {
                $list = $cds->get($cl->id, collect());
                $latest = $list->sortByDesc('end_date')->first();
                $end = $latest?->end_date ? Carbon::parse($latest->end_date) : null;

                return ['client' => $cl, 'auth' => $latest, 'end' => $end, 'all' => $list,
                    'state' => ! $latest ? 'none' : ($end && $end->lt(today()) ? 'lapsed' : ($end && $end->lte(today()->addDays(30)) ? 'expiring' : 'ok'))];
            });

            return ['rows' => $rows, 'lapsed' => $rows->where('state', 'lapsed'), 'expiring' => $rows->where('state', 'expiring'), 'none' => $rows->where('state', 'none'), 'ok' => $rows->where('state', 'ok')];
        })();
    }

    protected function authHours(CareDetail $cd, Carbon $m): float
    {
        $s = $cd->start_date ? Carbon::parse($cd->start_date) : null;
        $e = $cd->end_date ? Carbon::parse($cd->end_date) : null;
        if (($s && $s->gt($m->copy()->endOfMonth())) || ($e && $e->lt($m->copy()->startOfMonth()))) {
            return 0;
        }
        $monthly = (float) $cd->monthly_hours;

        return $monthly > 0 ? $monthly : (float) $cd->hours_per_week * 4.33;
    }

    protected function auths(array $range): array
    {
        $st = $this->authState();
        $claims = $this->claimsIn($range['months']);
        $billedHrs = $claims->groupBy('client_id')->map(fn ($g) => (float) $g->sum('total_hours'));
        // Utilization compares like with like: authorized hours only for the months the client was actually billed.
        $billedMonths = $claims->groupBy('client_id')->map(fn ($g) => $g->map(fn ($c) => Carbon::parse($c->billing_period)->format('Y-m'))->unique()->values());
        $rows = $st['rows']->map(function ($r) use ($range, $billedHrs, $billedMonths) {
            $months = collect($range['months'])->filter(fn ($m) => ($billedMonths[$r['client']->id] ?? collect())->contains($m->format('Y-m')));
            $authH = (float) $r['all']->sum(fn ($cd) => $months->sum(fn ($m) => $this->authHours($cd, $m)));
            $b = (float) ($billedHrs[$r['client']->id] ?? 0);
            $r['authH'] = $authH;
            $r['billH'] = $b;
            $r['util'] = $authH > 0 ? round($b / $authH * 100, 1) : null;

            return $r;
        });
        $withUtil = $rows->filter(fn ($r) => $r['util'] !== null && $r['billH'] > 0);
        $over = $withUtil->filter(fn ($r) => $r['util'] > 100);
        $order = ['lapsed' => 0, 'expiring' => 1, 'none' => 2, 'ok' => 3];
        $sorted = $rows->sortBy(fn ($r) => $order[$r['state']].'|'.str_pad((string) (1000 - (int) ($r['util'] ?? 0)), 5, '0', STR_PAD_LEFT))->values();
        $label = ['lapsed' => ['crit', 'Lapsed — renew'], 'expiring' => ['warn', 'Ends soon'], 'none' => ['soft', 'No authorization on file'], 'ok' => ['good', 'Current']];

        return [
            'notes' => [],
            'kpis' => [
                $this->kpi((string) $st['ok']->count(), 'Active clients with a current authorization'),
                $this->kpi((string) $st['lapsed']->count(), 'Lapsed', 'latest authorization has ended', $st['lapsed']->count() ? 'crit' : null),
                $this->kpi((string) $st['expiring']->count(), 'End within 30 days', 'start the renewal now', $st['expiring']->count() ? 'warn' : null),
                $this->kpi($this->fmtPct($withUtil->isNotEmpty() ? round($withUtil->avg('util'), 1) : null), 'Average utilization · '.$range['short'], 'billed hours ÷ authorized hours'),
                $this->kpi((string) $over->count(), 'Billed over 100%', 'more hours billed than authorized', $over->count() ? 'crit' : null),
            ],
            'charts' => [
                ['type' => 'bars', 'title' => 'Active clients by authorization', 'fmt' => 'num', 'rows' => [
                    ['Current', (float) $st['ok']->count(), '', 'brand3'], ['Ends within 30 days', (float) $st['expiring']->count(), '', 'amber'], ['Lapsed', (float) $st['lapsed']->count(), '', 'crit'], ['None on file', (float) $st['none']->count(), '', 'mint']]],
            ],
            'sections' => [
                $this->section('Active clients · problems first', ['Client', 'Program', 'Authorization', 'Ends', 'Authorized hrs', 'Billed hrs', 'Used', 'Status'],
                    $sorted->map(fn ($r) => [$this->name($r['client']), $r['client']->program_label ?? '—', $r['auth']?->authorization_number ?: '—', $r['end']?->format('M j, Y') ?? '—',
                        $r['authH'] > 0 ? number_format($r['authH'], 1) : '—', $r['billH'] > 0 ? number_format($r['billH'], 1) : '—', $this->fmtPct($r['util']), ['pill', $label[$r['state']][0], $label[$r['state']][1]]])->all(),
                    'Uses each client\'s latest authorization, so a renewed client is not counted as lapsed. Authorized hours = monthly hours on the authorization (or weekly × 4.33), counted only for months that were billed.',
                    $sorted->map(fn ($r) => url('/clients/'.$r['client']->id))->all(), [4, 5, 6]),
            ],
        ];
    }

    /** One month of check-ins, counted exactly like Compliance › Monthly check-ins (form received OR wellness call). */
    protected function checkinMonth(Carbon $m): array
    {
        return $this->memo['ci'][$m->format('Y-m')] ??= (function () use ($m) {
            $s = $this->registry->complianceFormStats($this->org, $m);
            $active = collect($s['active_client_ids'] ?? [])->flip();
            $calls = Communication::withoutGlobalScopes()->when($this->org, fn ($q) => $q->where('organization_id', $this->org))
                ->where('related_type', Client::class)->where('channel', Communication::CHANNEL_CALL)
                ->where(fn ($q) => $q->whereJsonContains('metadata->wellness_call', true)->orWhere('subject', 'like', '%wellness%'))
                ->whereRaw('COALESCE(sent_at, created_at) BETWEEN ? AND ?', [$m->copy()->startOfMonth()->toDateTimeString(), $m->copy()->endOfMonth()->endOfDay()->toDateTimeString()])
                ->pluck('related_id');
            $got = collect($s['received_client_ids'] ?? [])->merge($calls)->unique()->filter(fn ($id) => $active->has($id));

            return ['total' => (int) ($s['total'] ?? $active->count()), 'received' => $got->count(), 'forms' => collect($s['received_client_ids'] ?? [])->filter(fn ($id) => $active->has($id))->unique()->count()];
        })();
    }

    protected function checkins(array $range): array
    {
        $wc = app(WellnessCampaignService::class);
        $rows = [];
        $links = [];
        $totR = 0;
        $totT = 0;
        $counted = 0;
        foreach (array_reverse($range['months']) as $m) {
            $ci = $this->checkinMonth($m);
            $w = $wc->forPeriod($this->org, $m);
            if ($ci['received'] > 0 || $m->gte(now()->startOfMonth()->subMonthNoOverflow())) {
                $totR += $ci['received'];
                $totT += $ci['total'];
                $counted++;
            }
            $rows[] = [$m->format('F Y'), $ci['received'].' / '.$ci['total'], $this->fmtPct($this->pct($ci['received'], $ci['total'], 0)), (string) ($ci['total'] - $ci['received']), $w['reached'].' / '.$w['total'], (string) $w['concerns']];
            $links[] = route('compliance', ['period' => $m->format('Y-m')]);
        }
        $lastM = end($range['months']);
        $last = $this->checkinMonth($lastM);
        $lw = $wc->forPeriod($this->org, $lastM);

        return [
            'notes' => [],
            'kpis' => [
                $this->kpi($last['received'].' / '.$last['total'], $lastM->format('F').' check-ins verified', ($last['total'] - $last['received']).' still open — they hold billing', $last['total'] - $last['received'] > 0 ? 'warn' : null, 'matches Compliance › Check-ins'),
                $this->kpi($this->fmtPct($this->pct($totR, $totT)), 'Verified · '.$range['short'], $totR.' of '.$totT.' client-months'.($counted < count($range['months']) ? ' · months before check-ins started are left out' : '')),
                $this->kpi($lw['reached'].' / '.$lw['total'], $lastM->format('F').' wellness calls reached', $lw['retell'] ? 'AI dialer on' : 'AI dialer not connected yet', null, 'matches Compliance › Wellness calls'),
                $this->kpi((string) $lw['concerns'], 'Wellness concerns', 'follow up in Messages › Calls', $lw['concerns'] ? 'crit' : null),
            ],
            'charts' => count($range['months']) > 1 ? [['type' => 'bars', 'title' => 'Check-ins verified by month', 'fmt' => 'pct', 'rows' => collect($range['months'])->map(fn ($m) => [$m->format('M Y'), (float) ($this->pct($this->checkinMonth($m)['received'], $this->checkinMonth($m)['total']) ?? 0), $this->checkinMonth($m)['received'].' of '.$this->checkinMonth($m)['total'], 'brand3'])->all()]] : [],
            'sections' => [
                $this->section('By month', ['Month', 'Check-ins verified', '%', 'Still open', 'Wellness calls reached', 'Concerns'], $rows, 'Verified = a check-in form or a wellness call for the client that month — the Compliance page rule. Click a month to open it there.', $links, [2, 3, 5]),
            ],
        ];
    }

    protected function cgcomp(array $range): array
    {
        $cg = Employee::query()->when($this->org, fn ($q) => $q->where('organization_id', $this->org))->where('position', 'Caregiver')->get()->keyBy('id');
        $activeIds = $cg->filter(fn ($e) => in_array($e->status, ['Active', null], true))->keys();
        $runs = DB::table('background_check_runs')->when($this->org, fn ($q) => $q->where('organization_id', $this->org))->whereIn('employee_id', $activeIds)
            ->orderByDesc('run_date')->orderByDesc('id')->get(['employee_id', 'type', 'status', 'result', 'run_date', 'next_due']);
        $latest = $runs->groupBy(fn ($r) => $r->employee_id.'|'.$r->type)->map->first();
        $notConnected = fn ($r) => $r->result && (str_contains(strtolower($r->result), 'not connected') || str_contains(strtolower($r->result), 'screening is off') || str_contains(strtolower($r->result), 'tracked'));
        $types = ['CHAMPS', 'ICHAT', 'SAM', 'OIG', 'NSOPW'];
        $typeRows = collect($types)->map(function ($t) use ($latest, $notConnected, $activeIds) {
            $l = $latest->filter(fn ($r) => $r->type === $t);
            $clear = $l->filter(fn ($r) => in_array($r->status, ['Clear', 'Associated', 'On file'], true) && ! $notConnected($r))->count();
            $tracked = $l->filter(fn ($r) => $notConnected($r))->count();
            $flag = $l->where('status', 'Flagged')->count();
            $wait = $l->filter(fn ($r) => in_array($r->status, ['Submitted', 'Enrolling'], true) && ! $notConnected($r))->count();
            $due = $l->filter(fn ($r) => $r->next_due && Carbon::parse($r->next_due)->lte(today()->addDays(30)))->count();

            return [$t === 'SAM' ? 'SAM.gov' : ($t === 'OIG' ? 'OIG LEIE' : $t), (string) $clear, (string) $tracked, (string) $flag, (string) $wait, (string) ($activeIds->count() - $l->count()), (string) $due];
        });
        $flagged = $latest->where('status', 'Flagged');
        $docs = Document::query()->when($this->org, fn ($q) => $q->where('organization_id', $this->org))->whereNull('archived_at')->get();
        $pendingDocs = $docs->filter(fn ($d) => $d->verification_status === 'Pending');
        $expDocs = $docs->filter(fn ($d) => $d->isExpiringSoon());
        $onb = $cg->filter(fn ($e) => $e->status === 'Pending onboarding' || in_array(strtolower((string) $e->onboarding_status), ['pending', 'in_progress', 'in progress'], true));
        $trackedTotal = $latest->filter(fn ($r) => $notConnected($r))->count();

        return [
            'notes' => $trackedTotal ? [$trackedTotal.' checks were never actually screened — SAM.gov, OIG and the sex-offender registry aren\'t connected yet. They count as Not screened (never as clear) until they\'re run.'] : [],
            'kpis' => [
                $this->kpi((string) $flagged->count(), 'Background checks flagged', 'review in Background Checks', $flagged->count() ? 'crit' : null),
                $this->kpi((string) $trackedTotal, 'Not screened yet', 'screening not connected — needs to be run', $trackedTotal ? 'warn' : null),
                $this->kpi((string) $latest->filter(fn ($r) => $r->next_due && Carbon::parse($r->next_due)->lte(today()->addDays(30)))->count(), 'Checks due within 30 days'),
                $this->kpi((string) $pendingDocs->count(), 'Documents waiting for review', $expDocs->count().' expire within 30 days', $pendingDocs->count() ? 'warn' : null, 'matches Compliance › Documents'),
                $this->kpi((string) $onb->count(), 'Caregivers onboarding'),
            ],
            'charts' => [],
            'sections' => [
                $this->section('Background checks by source · active caregivers ('.$activeIds->count().')', ['Check', 'Clear', 'Not screened (not connected)', 'Flagged', 'Waiting on result', 'No run on file', 'Due ≤30 days'], $typeRows->all(), 'Latest run per caregiver per check, from Background Checks.', [], [1, 2, 3, 4, 5, 6]),
                $this->section('Flagged', ['Caregiver', 'Check', 'Result', 'Run'], $flagged->map(fn ($r) => [$this->name($cg[$r->employee_id] ?? null), $r->type, $r->result ?: 'Flagged', $r->run_date ? Carbon::parse($r->run_date)->format('M j, Y') : '—'])->values()->all(), null,
                    $flagged->map(fn ($r) => url('/caregivers/'.$r->employee_id))->values()->all()),
                $this->section('Onboarding', ['Caregiver', 'Status', 'Type', 'Started'], $onb->map(fn ($e) => [$this->name($e), $e->status ?: ($e->onboarding_status ?: '—'), $e->caregiver_type ?: '—', $e->created_at?->format('M j, Y') ?? '—'])->values()->all(), null,
                    $onb->map(fn ($e) => url('/caregivers/'.$e->id))->values()->all()),
            ],
        ];
    }

    protected function caregivers(array $range): array
    {
        $cg = Employee::query()->when($this->org, fn ($q) => $q->where('organization_id', $this->org))->where('position', 'Caregiver')->get();
        $active = $cg->filter(fn ($e) => in_array($e->status, ['Active', null], true));
        $family = $active->filter(fn ($e) => stripos((string) $e->caregiver_type, 'family') !== false)->count();
        $liveIn = $active->filter(fn ($e) => $e->live_in || $e->lives_with_client)->count();
        $hires = $cg->filter(fn ($e) => $e->hire_date && Carbon::parse($e->hire_date)->between($range['from'], $range['to']));
        $termIn = $cg->filter(fn ($e) => $e->status === 'Terminated' && $e->updated_at && $e->updated_at->between($range['from'], $range['to']))->count();
        $term12 = $cg->filter(fn ($e) => $e->status === 'Terminated' && $e->updated_at && $e->updated_at->gte(now()->subYear()))->count();
        $hours = $this->payIn($range['months'])->groupBy('employee_id')->map(fn ($g) => (float) $g->sum('hours'));
        $assign = DB::table('caregiver_assignments as a')->join('clients as c', 'c.id', '=', 'a.client_id')->where('a.status', 'Active')
            ->whereIn('a.employee_id', $active->pluck('id'))->get(['a.employee_id', 'c.first_name', 'c.last_name'])->groupBy('employee_id');
        $rows = $active->sortByDesc(fn ($e) => $hours[$e->id] ?? 0)->values();

        return [
            'notes' => [],
            'kpis' => [
                $this->kpi((string) $active->count(), 'Active caregivers · today', $family.' family · '.($active->count() - $family).' agency'),
                $this->kpi((string) $liveIn, 'Live-in'),
                $this->kpi((string) $cg->where('status', 'On Leave')->count(), 'On leave'),
                $this->kpi((string) $hires->count(), 'Hired · '.$range['short']),
                $this->kpi((string) $termIn, 'Terminated · '.$range['short'], $term12.' in the last 12 months · '.$this->fmtPct($this->pct($term12, max($cg->count(), 1), 0)).' turnover'),
            ],
            'charts' => [
                ['type' => 'bars', 'title' => 'Caregivers by status · today', 'fmt' => 'num', 'rows' => $cg->groupBy(fn ($e) => $e->status ?: 'Active')->map(fn ($g, $s) => [$s, (float) $g->count(), '', $s === 'Active' ? 'brand' : 'mint'])->sortByDesc(1)->values()->all()],
            ],
            'sections' => [
                $this->section('Active caregivers', ['Caregiver', 'Type', 'Live-in', 'Clients', 'Hours paid · '.$range['short'], 'Hired'],
                    $rows->map(fn ($e) => [$this->name($e), $e->caregiver_type ?: '—', ($e->live_in || $e->lives_with_client) ? 'Yes' : '—',
                        ($assign->get($e->id) ?? collect())->map(fn ($c) => trim($c->first_name.' '.$c->last_name))->implode(', ') ?: '—',
                        isset($hours[$e->id]) ? number_format($hours[$e->id], 1) : '—', $e->hire_date ? Carbon::parse($e->hire_date)->format('M j, Y') : '—'])->all(),
                    'Terminations use the date the caregiver was marked Terminated.', $rows->map(fn ($e) => url('/caregivers/'.$e->id))->all(), [4]),
            ],
        ];
    }

    protected function agents(array $range): array
    {
        $b = [$range['from'], $range['to']];
        $drafts = DB::table('agent_drafts')->when($this->org, fn ($q) => $q->where('organization_id', $this->org))->whereBetween('created_at', $b)->get(['agent_key', 'status']);
        $acts = DB::table('agent_activities')->whereBetween('created_at', $b)->count();
        $auto = Communication::query()->when($this->org, fn ($q) => $q->where('organization_id', $this->org))->whereBetween('created_at', $b)->whereNotNull('metadata->agent_key')->get(['metadata']);
        $ai = Communication::query()->when($this->org, fn ($q) => $q->where('organization_id', $this->org))->whereBetween('created_at', $b)
            ->where(fn ($q) => $q->where('metadata->provider', 'Retell')->orWhere('metadata->source', 'retell_webhook'))->count();
        $queue = DB::table('workflow_queue_items')->when($this->org, fn ($q) => $q->where('organization_id', $this->org))->whereBetween('created_at', $b)->selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status');
        $total = $drafts->count() + $auto->count() + $ai + $acts;
        $byAgent = $drafts->groupBy('agent_key')->map(fn ($g, $k) => [\App\Models\AgentDraft::agentName($k), (string) $g->count(), (string) $g->where('status', 'sent')->count(), (string) $g->where('status', 'discarded')->count(), (string) $g->where('status', 'pending')->count()])->values()->all();

        return [
            'notes' => [],
            'empty' => $total === 0 ? 'No agent activity recorded in '.$range['label'].'. This fills in from real agent logs (drafts, automatic replies, AI calls) as soon as the agents go live — nothing here is estimated.' : null,
            'kpis' => $total === 0 ? [] : [
                $this->kpi((string) $drafts->count(), 'Drafts written', $drafts->where('status', 'sent')->count().' approved · '.$drafts->where('status', 'discarded')->count().' discarded'),
                $this->kpi((string) $auto->count(), 'Sent automatically'),
                $this->kpi((string) $ai, 'AI calls'),
                $this->kpi((string) ($queue->sum() ?: 0), 'Workflow items', ($queue['rejected'] ?? 0).' rejected'),
            ],
            'charts' => [],
            'sections' => $byAgent ? [$this->section('Drafts by agent', ['Agent', 'Drafts', 'Approved & sent', 'Discarded', 'Waiting'], $byAgent, null, [], [1, 2, 3, 4])] : [],
        ];
    }
}
