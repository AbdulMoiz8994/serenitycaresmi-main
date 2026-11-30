<?php

namespace App\Services\Billing;

use App\Models\BankConnection;
use App\Models\BankTransaction;
use App\Models\BillingClaimAudit;
use App\Models\CaregiverDeduction;
use App\Models\Client;
use App\Models\PaymentMatchReview;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Billing & Claims board (VELORA, Sep 2026).
 *
 * ONE place computes every number on the page — program cards, tabs, header
 * outstanding, Payments tiles and Deposits totals — from the same bill set,
 * so no two figures on the page can disagree.
 *
 * Rules (Ali, Sep 27 2026):
 *  - Programs: DHS · MICH / ICO · DAAA.
 *  - MICH / DAAA units = hours x 4 (decimals allowed). DHS has no units.
 *  - No holds: an unpaid earlier bill is a warning. Missing EVV never blocks.
 *  - Same client + month + caregiver twice = duplicate (blocked unless overridden).
 *  - Paid within $5 = paid in full. Short by more = underpaid (review).
 *  - Payments are confirmed against the bank by hand (Deposits).
 */
class BillingBoardService
{
    public const PROGRAMS = ['DHS', 'MICH', 'DAAA'];

    public const TABS = ['rej', 'nb', 'ready', 'wait', 'paid', 'all'];

    public const ORDER = ['rej', 'nb', 'ready', 'wait', 'paid', 'closed'];

    /** Ways a rejected bill that can't be fixed is closed out. */
    public const REJECTION_CLOSERS = ['caregiver_deduct', 'caregiver_repay', 'write_off'];

    public const TOLERANCE = 5.00;

    public function __construct(
        protected BillingClaimCp01GateService $gate,
        protected ClaimMdClient $claimMd,
        protected BillingEligibilityScanService $eligibility,
    ) {}

    public static function programLabel(string $key): string
    {
        return match ($key) {
            'MICH' => 'MICH / ICO',
            default => $key,
        };
    }

    // ------------------------------------------------------------------
    // Bill set + classification
    // ------------------------------------------------------------------

    /** Every live (non-voided) bill for the organization. */
    public function bills(?int $orgId): Collection
    {
        return BillingClaimAudit::query()
            ->when($orgId !== null, fn ($q) => $q->where('organization_id', $orgId))
            ->where(fn ($q) => $q->whereNull('billing_status')->orWhere('billing_status', '!=', BillingClaimAudit::BILLING_VOIDED))
            ->with(['client', 'employee'])
            ->orderByDesc('billing_period')
            ->get();
    }

    public function statusKey(BillingClaimAudit $a): string
    {
        $status = $a->effectiveClaimStatus();
        if ($status === BillingClaimAudit::STATUS_REJECTED && in_array($a->variance_resolution, self::REJECTION_CLOSERS, true)) {
            return 'closed'; // rejected, couldn't be fixed, settled (caregiver owes it / written off)
        }

        return match ($status) {
            BillingClaimAudit::STATUS_REJECTED => 'rej',
            BillingClaimAudit::STATUS_PAID => 'paid',
            BillingClaimAudit::STATUS_AWAITING_PAYMENT, BillingClaimAudit::STATUS_SUBMITTED => 'wait',
            default => 'ready', // not submitted, or blocked for an authorization problem
        };
    }

    public function balance(BillingClaimAudit $a): float
    {
        if ($a->balance_amount !== null && (float) $a->balance_amount > 0) {
            return (float) $a->balance_amount;
        }

        return max(round((float) $a->total_amount - (float) ($a->paid_amount ?? 0), 2), 0);
    }

    public function variance(BillingClaimAudit $a): ?float
    {
        if ((float) ($a->paid_amount ?? 0) <= 0) {
            return null;
        }

        return round((float) $a->paid_amount - (float) $a->total_amount, 2);
    }

    public function varianceKey(BillingClaimAudit $a): ?string
    {
        $v = $this->variance($a);
        if ($v === null) {
            return null;
        }
        if ($v < -self::TOLERANCE) {
            return 'under';
        }
        if ($v > self::TOLERANCE) {
            return 'over';
        }

        return 'full';
    }

    public function units(BillingClaimAudit $a): ?float
    {
        if ($a->billingProgram() === 'DHS' || $a->total_hours === null) {
            return null;
        }

        // The billed units (whole 15-minute units on the claim) when stored;
// otherwise hours × 4.
if ((float) $a->units > 0) {
return (float) $a->units;
}

return round((float) $a->total_hours * 4, 2);
}

    public function unitRate(BillingClaimAudit $a): ?float
    {
        if ($a->billingProgram() === 'DHS') {
            return null;
        }
        $units = $this->units($a);
        if ($units && (float) $a->total_amount > 0) {
            return round((float) $a->total_amount / $units, 2);
        }

        return round((float) $a->hourly_rate / 4, 2);
    }

    /** Same client + month + caregiver more than once, and not overridden. */
    public function duplicateIds(Collection $bills): array
    {
        $ids = [];
        $bills->groupBy(fn ($a) => $a->client_id.'|'.optional($a->billing_period)->format('Y-m').'|'.($a->employee_id ?? '0'))
            ->filter(fn ($g) => $g->count() > 1)
            ->each(function ($g) use (&$ids) {
                foreach ($g->sortBy('id')->slice(1) as $a) {
                    if (! $a->duplicate_override_reason) {
                        $ids[] = $a->id;
                    }
                }
                // Mark the first one too so both show the chip, unless all extras are overridden.
                if ($g->sortBy('id')->slice(1)->contains(fn ($a) => ! $a->duplicate_override_reason)) {
                    $ids[] = $g->sortBy('id')->first()->id;
                }
            });

        return array_values(array_unique($ids));
    }

    public function latestMonth(Collection $bills): ?Carbon
    {
        $p = $bills->max(fn ($a) => optional($a->billing_period)->format('Y-m-01'));

        return $p ? Carbon::parse($p)->startOfMonth() : null;
    }

    /**
     * Clients with no bill for $target, and why. Two groups:
     *  - billed the month before with no bill this month, and
     *  - a verified check-in this month but no bill yet (new clients, restarts).
     * Each row carries the reason the bill hasn't been built (Ali, Sep 28 2026).
     *
     * @return Collection<int, array>
     */
    public function notBilled(Collection $bills, ?Carbon $target, ?int $orgId = null): Collection
    {
        if (! $target) {
            return collect();
        }
                $prev = $target->copy()->subMonth()->format('Y-m');
        $cur = $target->format('Y-m');
        // Months before the Valora start month were billed outside Valora.
        $start = app(\App\Services\GlobalSettingsService::class)->valoraStartMonth();
        if ($start && $cur < $start) {
            return collect();
        }


        $billedNow = $bills->filter(fn ($a) => optional($a->billing_period)->format('Y-m') === $cur)->pluck('client_id')->unique()->flip();
        $prevGroups = $bills->filter(fn ($a) => optional($a->billing_period)->format('Y-m') === $prev)
            ->groupBy('client_id')
            ->reject(fn ($g, $clientId) => isset($billedNow[$clientId]));

        $rows = collect();
        foreach ($prevGroups as $clientId => $g) {
            $a = $g->first();
            $rows->push($this->notBilledRow($a->client, (int) $clientId, $a->billingProgram(), (float) $g->sum('total_amount'), (float) $g->sum('total_hours'), $target));
        }

        $newIds = \App\Models\ComplianceForm::query()
            ->when($orgId !== null, fn ($q) => $q->where('organization_id', $orgId))
            ->whereIn('period', [$cur, $cur.'-01'])
            ->where('status', \App\Models\ComplianceForm::STATUS_VERIFIED)
            ->whereNull('reversed_at')
            ->pluck('client_id')->filter()->map(fn ($id) => (int) $id)->unique()
            ->reject(fn ($id) => isset($billedNow[$id]) || $prevGroups->has($id))
            ->values();
        if ($newIds->isNotEmpty()) {
            Client::query()->with(['coverageType', 'careDetails'])->whereIn('id', $newIds->all())->get()
                ->each(function (Client $c) use ($rows, $target) {
                    $rows->push($this->notBilledRow($c, (int) $c->id, $this->programForClient($c), 0.0, 0.0, $target));
                });
        }

        return $rows->filter()->sortBy('name')->values();
    }

    /** Board program for a client with no bill yet: DHS, MICH (MICH / ICO) or DAAA. */
    protected function programForClient(Client $c): string
    {
        if ($c->program_display === 'DAAA') {
            return 'DAAA';
        }

        return $c->program_label === 'DHS' ? 'DHS' : 'MICH';
    }

    protected function notBilledRow(?Client $client, int $clientId, string $program, float $lastAmount, float $lastHours, Carbon $target): ?array
    {
        $status = strtolower((string) optional($client)->status);
        if ($client && in_array($status, ['discharged', 'inactive', 'deceased', 'closed'], true)) {
            return null;
        }

        $month = $target->format('M Y');
        $reason = $client
            ? ($this->eligibility->reasonNotBillable($client, $target) ?? 'Ready to bill')
            : BillingEligibilityScanService::REASON_WAITING;

        [$tone, $help] = match ($reason) {
            'Ready to bill' => ['ok', 'Compliance call verified. Builds on the next Generate & submit.'],
BillingEligibilityScanService::REASON_WAITING => ['a', 'No verified '.$month.' compliance call yet — log it on the client\'s Visits & Compliance tab.'],
            BillingEligibilityScanService::REASON_UNVERIFIED => ['a', 'Form submitted. Needs the compliance call to verify it.'],
            BillingEligibilityScanService::REASON_NO_AUTH => ['r', 'No authorization covers '.$month.'. Add or renew it.'],
            BillingEligibilityScanService::REASON_REVERSED => ['m', 'The month was reversed. Reopen it to bill.'],
            default => ['m', 'The compliance call shows no service this month.'],
        };

        return [
            'client_id' => $clientId,
            'name' => $client ? trim($client->first_name.' '.$client->last_name) : 'Client #'.$clientId,
            'program' => $program,
            'last_amount' => $lastAmount,
            'last_hours' => $lastHours,
            'month' => $month,
            'prev_month' => $target->copy()->subMonth()->format('M Y'),
            'url' => $client ? route('clients.show', $client->id) : null,
            'reason' => $reason,
            'reason_tone' => $tone,
            'reason_help' => $help,
        ];
    }

    
// ------------------------------------------------------------------
    // The board
    // ------------------------------------------------------------------

    /**
     * @param  array{view?: string, month?: string, program?: string, tab?: string, q?: string, page?: int, pk?: string, pm?: string, pp?: string, dt?: string}  $f
     */
    public function build(?int $orgId, array $f): array
    {
        $all = $this->bills($orgId);
        $month = ($f['month'] ?? 'all') !== 'all' && preg_match('/^\d{4}-\d{2}$/', $f['month'] ?? '') ? $f['month'] : 'all';
        $program = in_array($f['program'] ?? 'all', self::PROGRAMS, true) ? $f['program'] : 'all';
        $tab = in_array($f['tab'] ?? 'rej', array_merge(self::TABS, ['dup']), true) ? $f['tab'] : 'rej';

        $inMonth = $month === 'all' ? $all : $all->filter(fn ($a) => optional($a->billing_period)->format('Y-m') === $month);
        // "Not billed" looks at the month that just closed (in October → September):
        // that's the month being billed now. It used to look at the latest month that
        // already had bills, so a month with no bills yet never showed up.
        $lastClosed = Carbon::now()->subMonthNoOverflow()->startOfMonth();
        $latest = $this->latestMonth($all);
        // A month is billed after it closes, so "Not billed" always looks at the
// last closed month (a bill made early for the current month must not hide
// it). Pick a month in the filter to see any other month.
$target = $month === 'all'
? $lastClosed
: Carbon::createFromFormat('!Y-m', $month);
        $nb = $this->notBilled($all, $target, $orgId);
        $dups = $this->duplicateIds($all);

        // Program cards (month scope, every program).
        $cards = [];
        foreach (self::PROGRAMS as $p) {
            $set = $inMonth->filter(fn ($a) => $a->billingProgram() === $p);
            $by = $set->groupBy(fn ($a) => $this->statusKey($a));
            $cards[$p] = [
                'key' => $p,
                'label' => self::programLabel($p),
                'rate' => match ($p) { 'DHS' => '$27 / hr', 'MICH' => '$7.50 / unit', 'DAAA' => '$7.46 / unit' },
                'via' => match ($p) { 'DHS' => 'Invoice → ASW · payment posts in Sigma', 'MICH' => '837P → Claim.MD · EOB from the plan', 'DAAA' => 'Compass · monthly batch' },
                'billed' => (float) $set->sum('total_amount'),
                'billed_n' => $set->count(),
                'paid' => (float) $set->sum(fn ($a) => (float) ($a->paid_amount ?? 0)),
                'paid_n' => ($by['paid'] ?? collect())->count(),
                'outstanding' => (float) ($by['wait'] ?? collect())->sum(fn ($a) => $this->balance($a)),
                'outstanding_n' => ($by['wait'] ?? collect())->count(),
                'rejected' => (float) ($by['rej'] ?? collect())->sum('total_amount'),
                'rejected_n' => ($by['rej'] ?? collect())->count(),
                'ready_n' => ($by['ready'] ?? collect())->count(),
                'nb_n' => $nb->where('program', $p)->count(),
            ];
        }

        // Tab counts (month + program scope).
        $scoped = $program === 'all' ? $inMonth : $inMonth->filter(fn ($a) => $a->billingProgram() === $program);
        $nbScoped = $program === 'all' ? $nb : $nb->where('program', $program)->values();
        $counts = ['nb' => $nbScoped->count()];
        foreach (['rej', 'ready', 'wait', 'paid'] as $k) {
            $counts[$k] = $scoped->filter(fn ($a) => $this->statusKey($a) === $k)->count();
        }
        $counts['all'] = $scoped->count() + $counts['nb'];
        $counts['dup'] = $scoped->whereIn('id', $dups)->count();
        // Four clickable numbers (month + program scope).
        $tiles = [
            'rej' => (float) $scoped->filter(fn ($a) => $this->statusKey($a) === 'rej')->sum('total_amount'),
            'wait' => (float) $scoped->filter(fn ($a) => $this->statusKey($a) === 'wait')->sum(fn ($a) => $this->balance($a)),
            'over90' => $scoped->filter(fn ($a) => $this->statusKey($a) === 'wait' && $a->submitted_at && $a->submitted_at->lt(now()->subDays(90)))->count(),
        ];


        // Header: outstanding across ALL months and programs (same formula as the cards).
        $waitAll = $all->filter(fn ($a) => $this->statusKey($a) === 'wait');
        $header = [
            'outstanding' => (float) $waitAll->sum(fn ($a) => $this->balance($a)),
            'over90' => $waitAll->filter(fn ($a) => $a->submitted_at && $a->submitted_at->lt(now()->subDays(90)))->count(),
        ];

        $reviewsOpen = PaymentMatchReview::query()
            ->when($orgId !== null, fn ($q) => $q->where('organization_id', $orgId))
            ->where('status', PaymentMatchReview::STATUS_OPEN)->count();

        $attention = [];
        if ($reviewsOpen) {
            $attention[] = ['key' => 'payrev', 'n' => $reviewsOpen, 'text' => 'payment'.($reviewsOpen === 1 ? '' : 's').' couldn\'t be matched to a bill'];
        }
        if ($counts['dup']) {
            $dupClients = $scoped->whereIn('id', $dups)->pluck('client_id')->unique()->count();
            $attention[] = ['key' => 'dup', 'n' => $dupClients, 'text' => 'client'.($dupClients === 1 ? '' : 's').' billed twice by the same caregiver'];
        }

        // Rows for the current tab.
        $q = mb_strtolower(trim((string) ($f['q'] ?? '')));
        $rows = collect();
        $nbRows = collect();
        if ($tab === 'nb' || $tab === 'all') {
            $nbRows = $nbScoped->filter(fn ($r) => $q === '' || str_contains(mb_strtolower($r['name']), $q))->values();
        }
        if ($tab !== 'nb') {
            $rows = $scoped
                ->filter(fn ($a) => $tab === 'all' || ($tab === 'dup' ? in_array($a->id, $dups, true) : $this->statusKey($a) === $tab))
                ->filter(fn ($a) => $q === '' || str_contains(mb_strtolower(optional($a->client)->first_name.' '.optional($a->client)->last_name.' '.$a->claim_number.' '.$a->invoice_number), $q))
                ->sortBy(fn ($a) => sprintf('%d|%s|%s', array_search($this->statusKey($a), self::ORDER, true), optional($a->client)->last_name, optional($a->billing_period)->format('Ymd')))
                ->values();
        }

        $perPage = 30;
        $page = max(1, (int) ($f['page'] ?? 1));
        $paged = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->map(fn ($a) => $this->row($a, $dups))->values(),
            $rows->count(), $perPage, $page,
            ['path' => route('billing-claims-audit.index'), 'query' => array_filter(['month' => $month !== 'all' ? $month : null, 'program' => $program !== 'all' ? $program : null, 'tab' => $tab, 'q' => $f['q'] ?? null])]
        );

        $months = $all->map(fn ($a) => optional($a->billing_period)->format('Y-m'))->filter()->unique()->sortDesc()->values();

        return [
            'filters' => ['view' => $f['view'] ?? 'bills', 'month' => $month, 'program' => $program, 'tab' => $tab, 'q' => $f['q'] ?? ''],
            'months' => $months->map(fn ($m) => ['value' => $m, 'label' => Carbon::createFromFormat('!Y-m', $m)->format('M Y')])->all(),
            'target_label' => $target?->format('M Y'),
            'cards' => $cards,
            'counts' => $counts,
            'header' => $header,
            'tiles' => $tiles,
            'attention' => $attention,
            'rows' => $paged,
            'nb_rows' => $nbRows,
            'reviews_open' => $reviewsOpen,
            'payments' => $this->payments($orgId, $all, $f),
            'deposits' => $this->deposits($orgId, $all, $f),
        ];
    }

    /**
     * EVV chip for a bill (Sep 28 2026): only when that caregiver + client's
     * month is under 85% recorded with no fix. Never blocks the bill. Approved
     * live-in pairs and months with no clock-ins get no chip.
     */
    protected function evvChip(BillingClaimAudit $a): ?array
    {
        if (! $a->employee_id || ! $a->client_id || ! $a->billing_period) {
            return null;
        }
        try {
            $m = app(\App\Services\Evv\EvvTrackerService::class)->monthFor((int) $a->employee_id, (int) $a->client_id, \Carbon\Carbon::parse($a->billing_period));
        } catch (\Throwable $e) {
            return null;
        }
        if ($m['exempt'] || $m['rate'] === null || $m['rate'] >= 85) {
            return null;
        }

        return [
            'tone' => 'warn',
            'text' => 'EVV '.$m['rate'].'% · '.$a->billing_period->format('M'),
            'tip' => $m['visits'].' visit'.($m['visits'] === 1 ? '' : 's').' this month, '.$m['rate'].'% recorded with no fix. EVV never blocks a bill; the compliance call sets the hours.',
            'url' => route('compliance', array_filter(['section' => 'evv', 'pair' => $m['pair']])),
        ];
    }

    /** One bill -> the row/drawer DTO the page renders. */
    public function row(BillingClaimAudit $a, array $dups = []): array
    {
        $key = $this->statusKey($a);
        $program = $a->billingProgram();
        $flags = collect($a->issue_flags ?? []);
        $chips = [];

        $earlier = null;
        if (in_array($key, ['ready', 'wait'], true) && $flags->contains(BillingClaimCp01GateService::FLAG) || $key === 'ready') {
            $e = $this->gate->earlierUnpaid($a);
            if ($e) {
                $earlier = [
                    'id' => $e->id,
                    'label' => optional($e->billing_period)->format('M Y').' bill $'.number_format((float) $e->total_amount, 2).' still unpaid',
                    'url' => route('billing-claims-audit.show', $e->id),
                ];
                $chips[] = ['tone' => 'warn', 'text' => 'Earlier bill unpaid · still send', 'tip' => $earlier['label'].'. Send this bill anyway; chase the old one.'];
            }
        }
        if (in_array($a->id, $dups, true)) {
            $chips[] = ['tone' => 'warn', 'text' => 'Billed twice · same caregiver', 'tip' => 'Blocked as a duplicate unless you override it with a reason.'];
        }
        if ($flags->contains('over_authorized_hours')) {
            $chips[] = ['tone' => 'warn', 'text' => 'Over authorization', 'tip' => 'Billed hours are above the authorized hours.'];
        }
        if ($flags->contains('expired_authorization') || $flags->contains('missing_authorization')) {
            $chips[] = ['tone' => 'crit', 'text' => $flags->contains('expired_authorization') ? 'Authorization expired' : 'No authorization', 'tip' => 'Fix the authorization before sending.'];
        }
                if ($a->billing_status === BillingClaimAudit::BILLING_BLOCKED && $a->status_detail) {
            $chips[] = ['tone' => 'crit', 'text' => 'On hold · see why', 'tip' => (string) $a->status_detail];
        }
        $evvChip = $this->evvChip($a);
        if ($evvChip) {
            $chips[] = $evvChip;
        } elseif ($flags->contains('missing_visit_verification') || $a->evv_status === BillingClaimAudit::EVV_MISSING) {
            $chips[] = ['tone' => 'mute', 'text' => 'EVV missing · doesn\'t block', 'tip' => 'EVV never blocks a bill. It counts toward the 85% agency EVV rate.'];
        }

        $sub = match ($key) {
            'rej' => $a->rejection_reason ?: 'No reason recorded',
            'ready' => $a->billing_status === BillingClaimAudit::BILLING_BLOCKED ? 'Needs a fix before sending' : ($program === 'DHS' ? 'Invoice drafted' : 'Claim built'),
            'wait' => $a->status_requested_at ? 'Status requested '.$a->status_requested_at->format('M j') : ($a->billing_status === BillingClaimAudit::BILLING_UNDERPAID ? 'Underpaid · under review' : 'Sent'.($a->submitted_at ? ' '.$a->submitted_at->format('M j') : '')),
            'paid' => $a->deposit_confirmed_at ? 'Deposit confirmed' : 'Deposit not confirmed',
            'closed' => match ($a->variance_resolution) {
                'caregiver_deduct' => 'Rejected · caregiver owes the hours (payroll)',
                'caregiver_repay' => 'Rejected · repayment requested from caregiver',
                default => 'Rejected · written off as a loss',
            },
            default => '',
        };

        $deduction = CaregiverDeduction::where('billing_claim_audit_id', $a->id)->where('status', '!=', CaregiverDeduction::STATUS_CANCELLED)->latest('id')->with('applications')->first();
        $caregiverActive = $a->employee && ! in_array(strtolower((string) $a->employee->status), ['terminated', 'inactive'], true);
        $owedSource = $key === 'rej' || $key === 'closed' ? 'rejected' : 'underpaid';
        $owedHours = $owedSource === 'rejected'
            ? (float) ($a->total_hours ?? 0)
            : ($a->paid_hours !== null ? max(0, (float) $a->total_hours - (float) $a->paid_hours)
                : ((float) $a->total_hours > 0 && (float) $a->total_amount > 0 ? max(0, ((float) $a->total_amount - (float) ($a->paid_amount ?? 0)) / ((float) $a->total_amount / (float) $a->total_hours)) : 0));

        $units = $this->units($a);
        $client = $a->client;

        return [
            'id' => $a->id,
            'key' => $key,
            'name' => $client ? trim($client->first_name.' '.$client->last_name) : 'Client #'.$a->client_id,
            'client_url' => $client ? route('clients.show', $client->id) : null,
            'program' => $program,
            'program_label' => self::programLabel($program),
            'payer' => $program === 'MICH' ? str_replace([' Health Plan', ' of Michigan', ' Community Plan'], '', (string) $a->payer_name) : null,
            'month' => optional($a->billing_period)->format('M Y'),
            'caregiver' => $a->employee ? trim($a->employee->first_name.' '.$a->employee->last_name) : null,
            'hours' => $a->total_hours !== null ? (float) $a->total_hours : null,
            'paid_hours' => $a->paid_hours !== null ? (float) $a->paid_hours : null,
            'days' => $a->total_days ? $a->total_days.' days'.($a->days_met_status ? ' · '.strtolower($a->days_met_status) : '') : null,
            'units' => $units,
            'unit_rate' => $this->unitRate($a),
            'rate' => (float) $a->hourly_rate,
            'amount' => (float) $a->total_amount,
            'paid' => (float) ($a->paid_amount ?? 0),
            'balance' => $this->balance($a),
            'variance' => $this->variance($a),
            'variance_key' => $this->varianceKey($a),
            'variance_resolution' => $a->variance_resolution,
            'claim' => $a->claim_number ?: $a->invoice_number,
            'sub' => $sub,
            'chips' => $chips,
            'earlier' => $earlier,
            'duplicate' => in_array($a->id, $dups, true),
            'duplicate_override' => $a->duplicate_override_reason,
            'blocked' => $a->billing_status === BillingClaimAudit::BILLING_BLOCKED,
            'auth' => trim(($a->authorization_number ? $a->authorization_number.' · ' : '').($a->authorization_valid_through ? 'valid through '.$a->authorization_valid_through->format('M j, Y') : ($a->authorization_status ?: ''))),
            'channel' => $program === 'DHS' ? 'Invoice to ASW' : ($program === 'DAAA' ? 'Compass' : 'Claim.MD'),
            'submitted' => optional($a->submitted_at)->format('M j, Y'),
            'paid_on' => optional($a->payment_date)->format('M j, Y'),
            'requested' => optional($a->status_requested_at)->format('M j, Y'),
            'request_count' => (int) ($a->status_request_count ?? 0),
            'rejection' => $a->rejection_reason,
            'deposit' => optional($a->deposit_confirmed_at)->format('M j, Y'),
            'status_label' => $a->statusLabel(),
            'caregiver_active' => $caregiverActive,
            'owed_hours' => round($owedHours, 2),
            'deduction' => $deduction ? [
                'id' => $deduction->id,
                'method' => $deduction->method,
                'status' => $deduction->status,
                'label' => $deduction->statusLabel(),
                'hours' => (float) $deduction->hours_owed,
                'applied' => $deduction->appliedHours(),
                'remaining' => $deduction->remainingHours(),
                'active' => $deduction->isActive(),
                'urls' => [
                    'repaid' => route('caregiver-deductions.repaid', $deduction->id),
                    'payroll' => route('caregiver-deductions.to-payroll', $deduction->id),
                    'write_off' => route('caregiver-deductions.write-off', $deduction->id),
                ],
            ] : null,
            'has_pdf' => $a->hasDownloadablePdf(),
            'urls' => [
                'show' => route('billing-claims-audit.show', $a->id),
                'pdf' => route('billing-claims-audit.pdf.download', $a->id),
                'submit' => route('billing-claims-audit.submit', $a->id),
                'request' => route('billing-board.request-status', $a->id),
                'set' => route('billing-board.set-status', $a->id),
                'override' => route('billing-board.override-duplicate', $a->id),
                'settle' => route('billing-board.settle-variance', $a->id),
            ],
        ];
    }

    // ------------------------------------------------------------------
    // Payments
    // ------------------------------------------------------------------

    public function payments(?int $orgId, Collection $all, array $f): array
    {
        $pm = ($f['pm'] ?? 'all') !== 'all' && preg_match('/^\d{4}-\d{2}$/', $f['pm'] ?? '') ? $f['pm'] : 'all';
        $pp = in_array($f['pp'] ?? 'all', self::PROGRAMS, true) ? $f['pp'] : 'all';
        $pk = in_array($f['pk'] ?? 'review', ['review', 'under', 'over', 'full'], true) ? ($f['pk'] ?? 'review') : 'review';

        $set = $all
            ->filter(fn ($a) => $pm === 'all' || optional($a->billing_period)->format('Y-m') === $pm)
            ->filter(fn ($a) => $pp === 'all' || $a->billingProgram() === $pp);

        $under = $set->filter(fn ($a) => $this->varianceKey($a) === 'under' && in_array($a->variance_resolution, [null, 'ask_asw'], true));
        $over = $set->filter(fn ($a) => $this->varianceKey($a) === 'over' && in_array($a->variance_resolution, [null, 'ask_asw'], true));
        $full = $set->filter(fn ($a) => $this->varianceKey($a) === 'full');
        $wait = $set->filter(fn ($a) => $this->statusKey($a) === 'wait');

        $reviews = PaymentMatchReview::query()
            ->when($orgId !== null, fn ($q) => $q->where('organization_id', $orgId))
            ->where('status', PaymentMatchReview::STATUS_OPEN)
            ->latest()->limit(200)->get()
            ->filter(function ($r) use ($pm, $pp) {
                if ($pp !== 'all') {
                    $prog = $r->source === 'claimmd' ? 'MICH' : 'DHS';
                    if ($prog !== $pp) {
                        return false;
                    }
                }
                if ($pm !== 'all' && $r->raw_period) {
                    try {
                        return Carbon::parse($r->raw_period)->format('Y-m') === $pm;
                    } catch (\Throwable) {
                        return true;
                    }
                }

                return true;
            })->values();

        $candidateIds = $reviews->pluck('candidate_ids')->flatten()->filter()->unique()->all();
        $candidates = $candidateIds ? $all->whereIn('id', $candidateIds)->keyBy('id') : collect();

        $list = match ($pk) {
            'under' => $under->sortByDesc(fn ($a) => abs((float) $this->variance($a)))->take(200)->map(fn ($a) => $this->row($a))->values(),
            'over' => $over->sortByDesc(fn ($a) => (float) $this->variance($a))->take(200)->map(fn ($a) => $this->row($a))->values(),
            'full' => $full->sortByDesc(fn ($a) => optional($a->payment_date)->timestamp)->take(100)->map(fn ($a) => $this->row($a))->values(),
            default => collect(),
        };

        return [
            'pm' => $pm, 'pp' => $pp, 'pk' => $pk,
            'tiles' => [
                'billed' => (float) $set->sum('total_amount'), 'billed_n' => $set->count(),
                'received' => (float) $set->sum(fn ($a) => (float) ($a->paid_amount ?? 0)), 'full_n' => $full->count(),
                'open' => (float) $wait->sum(fn ($a) => $this->balance($a)), 'open_n' => $wait->count(),
                'under' => (float) $under->sum(fn ($a) => (float) $this->variance($a)), 'under_n' => $under->count(),
                'over' => (float) $over->sum(fn ($a) => (float) $this->variance($a)), 'over_n' => $over->count(),
            ],
            'counts' => ['review' => $reviews->count(), 'under' => $under->count(), 'over' => $over->count(), 'full' => $full->count()],
            'list' => $list,
            'reviews' => $reviews->map(fn ($r) => [
                'id' => $r->id,
                'source' => $r->sourceLabel(),
                'reference' => $r->reference,
                'came' => $r->raw_name ? 'Name on the line: "'.$r->raw_name.'"' : ($r->raw_claim ? 'Claim # '.$r->raw_claim : 'Line without a name'),
                'period' => $r->raw_period,
                'amount' => (float) $r->amount,
                'reason' => $r->reason,
                'created' => $r->created_at->format('M j'),
                'link_url' => route('billing-board.review-link', $r->id),
                'dismiss_url' => route('billing-board.review-dismiss', $r->id),
                'candidates' => collect($r->candidate_ids ?? [])->map(fn ($id) => $candidates->get($id))->filter()->map(fn ($a) => [
                    'id' => $a->id,
                    'label' => trim(optional($a->client)->first_name.' '.optional($a->client)->last_name).' · '.self::programLabel($a->billingProgram()),
                    'detail' => optional($a->billing_period)->format('M Y').' bill · $'.number_format((float) $a->total_amount, 2).' · '.$a->statusLabel(),
                ])->values()->all(),
            ])->all(),
            'sources' => [
                'claimmd_connected' => $this->claimMd->isConfigured(),
                'claimmd_last' => Cache::get('billing.claimmd_last_sync'),
                'sigma_last' => Cache::get('billing.sigma_last_import'),
            ],
        ];
    }

    // ------------------------------------------------------------------
    // Deposits
    // ------------------------------------------------------------------

    public function trackingStart(): Carbon
    {
        return Carbon::parse(config('services.billing.deposit_tracking_start', '2026-08-01'))->startOfDay();
    }

    public function depositGroupKey(BillingClaimAudit $a): string
    {
        return $a->payer_reference
            ? 'ref:'.strtoupper(trim($a->payer_reference))
            : 'date:'.optional($a->payment_date)->format('Y-m-d').'|'.$a->billingProgram();
    }

    public function deposits(?int $orgId, Collection $all, array $f): array
    {
        $start = $this->trackingStart();
        $paid = $all->filter(fn ($a) => (float) ($a->paid_amount ?? 0) > 0 && $a->payment_date && $a->payment_date->gte($start));

        $awaiting = $paid->whereNull('deposit_confirmed_at');
        $confirmed = $paid->whereNotNull('deposit_confirmed_at');

        $bankOpen = BankTransaction::query()
            ->when($orgId !== null, fn ($q) => $q->where('organization_id', $orgId))
            ->where('status', 'unmatched')->where('amount', '>', 0)->get();

        $groups = $awaiting->groupBy(fn ($a) => $this->depositGroupKey($a))->map(function ($g, $key) use ($bankOpen) {
            $first = $g->first();
            $total = round((float) $g->sum('paid_amount'), 2);
            $paidOn = $g->min('payment_date');
            $age = $paidOn ? (int) Carbon::parse($paidOn)->diffInDays(now()) : null;
            $match = $bankOpen->first(fn ($t) => abs((float) $t->amount - $total) < 0.01
                && $paidOn && $t->posted_on->betweenIncluded(Carbon::parse($paidOn)->subDays(3), Carbon::parse($paidOn)->addDays(21)));

            return [
                'key' => $key,
                'label' => $first->payer_reference ? 'chk / EFT '.$first->payer_reference : 'No check / EFT # recorded',
                'program' => self::programLabel($first->billingProgram()),
                'paid_on' => $paidOn ? Carbon::parse($paidOn)->format('M j, Y') : null,
                'age' => $age,
                'late' => $age === null || $age >= 14,
                'total' => $total,
                'count' => $g->count(),
                'match' => $match ? ['id' => $match->id, 'text' => 'Bank deposit '.$match->posted_on->format('M j').' · $'.number_format((float) $match->amount, 2).' · '.\Illuminate\Support\Str::limit((string) $match->description, 40)] : null,
                'lines' => $g->sortBy(fn ($a) => optional($a->client)->last_name)->map(fn ($a) => [
                    'name' => trim(optional($a->client)->first_name.' '.optional($a->client)->last_name),
                    'month' => optional($a->billing_period)->format('M Y'),
                    'amount' => (float) $a->paid_amount,
                    'note' => ($v = $this->variance($a)) !== null && $v < 0 && $v >= -self::TOLERANCE ? '−$'.number_format(abs($v), 2).' rounding · confirms with the check' : null,
                ])->values()->all(),
            ];
        })->sortByDesc('age')->values();

        $today = $confirmed->filter(fn ($a) => $a->deposit_confirmed_at->isToday());
        $confirmedGroups = $confirmed->sortByDesc('deposit_confirmed_at')->groupBy(fn ($a) => $this->depositGroupKey($a))->take(50)->map(function ($g) {
            $first = $g->first();

            return [
                'label' => $first->payer_reference ? 'chk / EFT '.$first->payer_reference : 'Paid '.optional($first->payment_date)->format('M j, Y'),
                'program' => self::programLabel($first->billingProgram()),
                'count' => $g->count(),
                'total' => (float) $g->sum('paid_amount'),
                'when' => $first->deposit_confirmed_at->format('M j, Y'),
            ];
        })->values();

        $conn = BankConnection::query()->when($orgId !== null, fn ($q) => $q->where('organization_id', $orgId))->latest()->first();

        return [
            'dt' => in_array($f['dt'] ?? 'wait', ['wait', 'done'], true) ? ($f['dt'] ?? 'wait') : 'wait',
            'start' => $start->format('M j, Y'),
            'groups' => $groups->all(),
            'awaiting_total' => (float) $groups->sum('total'),
            'awaiting_n' => $groups->count(),
            'oldest' => $groups->max('age'),
            'today_n' => $today->count(),
            'today_total' => (float) $today->sum('paid_amount'),
            'confirmed_n' => $confirmed->count(),
            'confirmed_total' => (float) $confirmed->sum('paid_amount'),
            'confirmed_groups' => $confirmedGroups->all(),
            'bank' => [
                'plaid_configured' => filled(config('services.plaid.client_id')) && filled(config('services.plaid.secret')),
                'plaid_env' => config('services.plaid.env', 'sandbox'),
                'connected' => (bool) $conn,
                'institution' => $conn?->institution,
                'last_synced' => optional($conn?->last_synced_at)->format('M j, g:i A'),
                'imported_n' => BankTransaction::query()->when($orgId !== null, fn ($q) => $q->where('organization_id', $orgId))->count(),
                'last_import' => optional(BankTransaction::query()->when($orgId !== null, fn ($q) => $q->where('organization_id', $orgId))->latest()->first()?->created_at)->format('M j, g:i A'),
            ],
        ];
    }
}