<?php

namespace App\Services\Evv;

use App\Models\CaregiverAssignment;
use App\Models\ComplianceForm;
use App\Models\EvvReminder;
use App\Models\Schedule;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Compliance › EVV tracker (VELORA, Sep 28 2026).
 *
 * One row per active caregiver + client pair that must clock in. Pairs with an
 * APPROVED live-in exemption are left out entirely (not listed, not counted).
 *
 * Two measures:
 *  - State (HHAeXchange): visits recorded with no manual fix ÷ all visits,
 *    judged per payer, per quarter (85% line).
 *  - Ours: did the caregiver meet the pair's EVV rule each week
 *    (EvvRuleService: days a week, hours a week, set days, units on set days).
 *
 * Days the compliance call marks as not served (hospital / missed) are excused.
 * The week math runs in the page so the period picker is instant; this service
 * ships the raw pairs, rules and visits for the quarter.
 */
class EvvTrackerService
{
    public function __construct(
        protected EvvRuleService $rules,
        protected EvvReminderService $reminders,
    ) {}

    public const ISSUES = [
        'nout' => ['Missed clock-out', 'crit'],
        'nin' => ['Missed clock-in', 'crit'],
        'none' => ['Never clocked in or out', 'crit'],
        'offevv' => ['Not recorded on EVV', ''],
        'edit' => ['Time entered by hand', ''],
    ];

    public function build(?int $orgId, ?Carbon $now = null): array
    {
        $now = ($now ?? now())->copy();
        $today = $now->toDateString();
        $qFrom = $now->copy()->firstOfQuarter()->startOfDay();
        $qTo = $now->copy()->lastOfQuarter()->startOfDay();
        $start = $qFrom->copy()->min($now->copy()->subDays(42))->startOfWeek();
        $weeks = [];
        for ($w = $start->copy(); $w->lte($now); $w->addWeek()) {
            $weeks[] = $w->toDateString();
        }

        $assignments = $this->reminders->assignments()
            ->filter(fn ($a) => ! $orgId || (int) ($a->client->organization_id ?? $orgId) === (int) $orgId)
            ->values();

        $pairs = [];
        $exempt = [];
        $keep = collect();
        foreach ($assignments as $a) {
            $client = $a->client;
            $emp = $a->employee;
            $ex = $this->rules->exemptStatus($emp, $a, $client);
            if ($ex['exempt']) {
                $exempt[] = ['id' => $a->id, 'cg' => $this->name($emp), 'cl' => $this->name($client)];

                continue;
            }
            $keep->push($a);
        }

        $empIds = $keep->pluck('employee_id')->unique()->values();
        $cliIds = $keep->pluck('client_id')->unique()->values();

        $visits = Schedule::withoutGlobalScopes()
            ->whereIn('employee_id', $empIds)->whereIn('client_id', $cliIds)
            ->where('event_type', Schedule::EVENT_CARE_VISIT)
            ->whereBetween('date', [$start->toDateString(), $today])
            ->whereNotIn('status', ['Cancelled', 'Canceled', 'cancelled', 'Missed', 'No Show'])
            ->get()
            ->groupBy(fn ($v) => $v->employee_id.'|'.$v->client_id);

        $months = collect(range(0, 4))->map(fn ($i) => $start->copy()->startOfMonth()->addMonthsNoOverflow($i))
            ->filter(fn ($m) => $m->lte($now))->map(fn ($m) => $m->format('Y-m'));
        $periods = $months->flatMap(fn ($m) => [$m, $m.'-01'])->values()->all();
        $excused = [];
        ComplianceForm::query()->whereIn('client_id', $cliIds)->whereIn('period', $periods)->whereNull('reversed_at')->get()
            ->each(function ($f) use (&$excused) {
                $ym = substr((string) $f->period, 0, 7);
                foreach ((array) $f->days as $row) {
                    $state = strtolower(trim((string) (is_array($row) ? ($row['state'] ?? '') : '')));
                    if (in_array($state, ['excluded', 'hospital', 'hospitalized', 'facility', 'nursing', 'missed', 'not worked', 'not_worked'], true)) {
                        $d = $row['date'] ?? (isset($row['day']) ? $ym.'-'.str_pad((string) (int) $row['day'], 2, '0', STR_PAD_LEFT) : null);
                        if ($d) {
                            $excused[$f->client_id][substr((string) $d, 0, 10)] = true;
                        }
                    }
                }
                foreach ((array) $f->missed_dates as $d) {
                    try {
                        $excused[$f->client_id][Carbon::parse($d)->toDateString()] = true;
                    } catch (\Throwable) {
                    }
                }
            });

        $steps = EvvReminder::query()->whereIn('employee_id', $empIds)->whereNull('resolved_at')
            ->get()->groupBy(fn ($r) => $r->employee_id.'|'.$r->client_id)->map(fn ($g) => (int) $g->max('step'));

        foreach ($keep as $a) {
            $client = $a->client;
            $emp = $a->employee;
            $cd = $this->rules->activeCareDetail($client);
            $program = $this->rules->programFor($a->program, $cd, $client);
            $rule = $this->rules->ruleFor($cd, $program);
            $ex = $this->rules->exemptStatus($emp, $a, $client);
            $key = $a->employee_id.'|'.$a->client_id;

            $pairs[] = [
                'id' => $a->id,
                'cg' => $this->name($emp),
                'cg_id' => $emp->id,
                'cl' => $this->name($client),
                'cl_id' => $client->id,
                'prog' => $program,
                'payer' => $this->payer($client, $program),
                'rule' => $this->ruleForPage($rule),
                'live' => $ex['pending'] ? 'pending' : 'none',
                'since' => $a->assigned_since ? Carbon::parse($a->assigned_since)->toDateString() : null,
                'excused' => array_keys($excused[$client->id] ?? []),
                'stage' => (int) ($steps[$key] ?? 0),
                'visits' => ($visits[$key] ?? collect())->map(fn ($v) => $this->visitRow($v, $now))->filter()->sortBy('date')->values()->all(),
                'urls' => [
                    'client' => route('clients.show', $client->id),
                    'auth' => route('clients.show', ['id' => $client->id, 'tab' => 'authorization']),
                    'caregiver' => url('/caregivers/'.$emp->id).'?tab=evv',
                    'remind' => route('compliance.evv.remind', $a->id),
                ],
            ];
        }

        $all = collect($pairs)->flatMap(fn ($p) => $p['visits']);
        $q = $all->filter(fn ($v) => $v['date'] >= $qFrom->toDateString() && $v['date'] <= $qTo->toDateString());

        return [
            'today' => $today,
            'weeks' => $weeks,
            'quarter' => ['from' => $qFrom->toDateString(), 'to' => $qTo->toDateString(), 'label' => 'Q'.$now->quarter.' ('.$qFrom->format('M').' – '.$qTo->format('M').')', 'short' => 'Q'.$now->quarter],
            'month' => ['from' => $now->copy()->startOfMonth()->toDateString(), 'to' => $now->copy()->endOfMonth()->toDateString(), 'label' => $now->format('F')],
            'pairs' => $pairs,
            'exempt' => $exempt,
            'quarter_rate' => $q->count() ? (int) round($q->whereNull('ex')->count() / $q->count() * 100) : null,
            'issues' => self::ISSUES,
            'reasons' => [
                'Caregiver forgot to clock in',
                'Caregiver forgot to clock out',
                'Phone or app problem',
                'No GPS signal at the home',
                "Client's phone (IVR) not available",
                'Time corrected after the compliance call',
                'Visit happened; entered from the compliance call',
            ],
            'fix_url' => route('compliance.evv.fix', 0),
            'cap_url' => route('compliance.evv.cap', 0),
            'cap' => EvvRuleService::DAILY_CAP,
        ];
    }

    /**
     * EVV issue for one visit, or null when it was recorded cleanly.
     * Returns 'skip' for a visit still in progress (not judged yet).
     */
    public function issueFor(Schedule $v, Carbon $now): ?string
    {
        $in = $v->actual_clock_in;
        $out = $v->actual_clock_out;
        $meta = $this->meta($v);
        $date = $v->date ? Carbon::parse($v->date)->toDateString() : null;

        if (! $in && ! $out) {
            return $date && $date < $now->toDateString() ? 'none' : 'skip';
        }
        if (! $in) {
            return 'nin';
        }
        if (! $out) {
            return Carbon::parse($in)->lte($now->copy()->subHours(12)) ? 'nout' : 'skip';
        }
        if (! empty($meta['manual_added']) || ! empty($meta['evv_manual_edit'])) {
            return 'edit';
        }
        if ((int) $v->evv_status !== 1) {
            return 'offevv';
        }

        return null;
    }

    protected function visitRow(Schedule $v, Carbon $now): ?array
    {
        $ex = $this->issueFor($v, $now);
        if ($ex === 'skip' || ! $v->date) {
            return null;
        }
        $meta = $this->meta($v);
        $in = $v->actual_clock_in ? Carbon::parse($v->actual_clock_in) : null;
        $out = $v->actual_clock_out ? Carbon::parse($v->actual_clock_out) : null;
        $hrs = ($in && $out) ? max(0, min(24, $in->diffInMinutes($out, false) / 60)) : 0;
        $date = Carbon::parse($v->date);

        return [
            'id' => $v->id,
            'date' => $date->toDateString(),
            'dow' => $date->dayOfWeekIso - 1,
            'in' => $in?->format('g:i A'),
            'out' => $out?->format('g:i A'),
            'hrs' => round($hrs, 2),
            'ex' => $ex,
            'fix' => ! empty($meta['evv_fix']) ? ['reason' => (string) ($meta['evv_fix']['reason'] ?? ''), 'note' => (string) ($meta['evv_fix']['note'] ?? '')] : null,
            'cap_ok' => ! empty($meta['evv_cap_ok']),
        ];
    }

    /**
     * No-fix rate for one caregiver + client in a month (the Billing chip).
     *
     * @return array{rate:?int, visits:int, exempt:bool}
     */
    public function monthFor(int $employeeId, int $clientId, Carbon $month): array
    {
        $a = CaregiverAssignment::query()->where('employee_id', $employeeId)->where('client_id', $clientId)
            ->with(['employee', 'client'])->orderByDesc('id')->first();
        if ($a && $this->rules->exemptStatus($a->employee, $a, $a->client)['exempt']) {
            return ['rate' => null, 'visits' => 0, 'exempt' => true, 'pair' => $a->id];
        }
        $now = now();
        $rows = Schedule::withoutGlobalScopes()
            ->where('employee_id', $employeeId)->where('client_id', $clientId)
            ->where('event_type', Schedule::EVENT_CARE_VISIT)
            ->whereBetween('date', [$month->copy()->startOfMonth()->toDateString(), min($month->copy()->endOfMonth()->toDateString(), $now->toDateString())])
            ->whereNotIn('status', ['Cancelled', 'Canceled', 'cancelled', 'Missed', 'No Show'])
            ->get()->map(fn ($v) => $this->issueFor($v, $now))->reject(fn ($x) => $x === 'skip');

        return [
            'rate' => $rows->count() ? (int) round($rows->filter(fn ($x) => $x === null)->count() / $rows->count() * 100) : null,
            'visits' => $rows->count(),
            'exempt' => false,
            'pair' => $a?->id,
        ];
    }

    protected function ruleForPage(array $r): array
    {
        $idx = fn (array $keys) => array_values(array_map(fn ($d) => array_search($d, array_keys(EvvRuleService::WEEKDAYS), true), $keys));
        $out = ['label' => $r['label'], 'note' => $r['note'], 'default' => $r['default']];

        return $out + match ($r['rule']) {
            'days_per_week' => ['t' => 'days', 'n' => (int) $r['days']],
            'set_days' => ['t' => 'set', 'd' => $idx($r['set_days'])],
            'day_units' => ['t' => 'daaa', 'd' => $idx(array_keys($r['day_units'])), 'du' => (object) collect($r['day_units'])->mapWithKeys(fn ($u, $d) => [array_search($d, array_keys(EvvRuleService::WEEKDAYS), true) => $u])->all()],
            default => [
                't' => 'weekly',
                'wk' => $r['weekly_hours'] ?? ($r['monthly_hours'] ? round($r['monthly_hours'] * 12 / 52, 2) : null),
                'plan' => $r['plan'],
            ],
        };
    }

    protected function payer($client, string $program): string
    {
        if ($program === 'DHS') {
            return 'MDHHS Home Help';
        }
        $name = trim((string) ($client->mco_name ?: optional($client->coverageType)->plan_name ?: optional($client->coverageType)->name));

        return $name !== '' ? $name.($program === 'DAAA' && ! str_contains(strtoupper($name), 'DAAA') ? ' (DAAA)' : '') : ($program === 'DAAA' ? 'DAAA' : 'MICH (plan not set)');
    }

    protected function meta(Schedule $v): array
    {
        $m = $v->metadata;

        return is_array($m) ? $m : (json_decode((string) $m, true) ?: []);
    }

    protected function name($m): string
    {
        return $m ? trim($m->first_name.' '.$m->last_name) : '—';
    }
}
