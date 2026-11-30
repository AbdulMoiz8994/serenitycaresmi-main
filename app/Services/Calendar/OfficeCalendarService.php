<?php

namespace App\Services\Calendar;

use App\Models\BackgroundCheck;
use App\Models\CareDetail;
use App\Models\Client;
use App\Models\Schedule;
use App\Models\Task;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Office calendar (Sep 28 2026): assessments, appointments, deadlines and the
 * automatic payroll/billing dates. Everyday care visits are NOT on it — most
 * are unscheduled clock-ins — only visits someone booked ahead of time
 * (layer "visits", off by default).
 *
 * Every event says where it comes from, so nothing is typed twice:
 * - schedules (HRA / reassessment schedulers, manual adds, wellness calls)
 * - the client's current authorization end date (grouped per day)
 * - open tasks with a due date (expiring documents etc.)
 * - ICHAT next-due dates
 * - payroll/billing rules (generated)
 */
class OfficeCalendarService
{
    public const LAYERS = [
        'assess' => ['label' => 'Assessments', 'c' => '#0E6B5C', 'bg' => '#e4f1ed', 'on' => true],
        'appt' => ['label' => 'Appointments & meetings', 'c' => '#7FA69C', 'bg' => '#edf4f2', 'on' => true],
        'deadline' => ['label' => 'Deadlines', 'c' => '#b7791f', 'bg' => '#fdf4e3', 'on' => true],
        'calls' => ['label' => 'Wellness calls', 'c' => '#0E7A68', 'bg' => '#e9f3f0', 'on' => true],
        'office' => ['label' => 'Payroll & billing dates', 'c' => '#7a8583', 'bg' => '#eff2f1', 'on' => true, 'muted' => true],
        'visits' => ['label' => 'Scheduled visits', 'c' => '#138F80', 'bg' => '#e6f4f1', 'on' => false],
    ];

    /** Scheduler-made task titles — already on the calendar as schedule rows. */
    private const SCHEDULER_TASK_TITLES = [
        'Health Risk Assessment', 'Health Risk Assessment — Prep', 'Assessment', 'Assessment — Prep',
        'Reassessment', 'Reassessment reminder',
    ];

    public function events(Carbon $from, Carbon $to): Collection
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();

        return collect()
            ->merge($this->scheduleEvents($from, $to))
            ->merge($this->authorizationEvents($from, $to))
            ->merge($this->taskEvents($from, $to))
            ->merge($this->ichatEvents($from, $to))
            ->merge($this->officeEvents($from, $to))
            ->sortBy(fn ($e) => $e['date'].' '.($e['start'] ?? '00:00').' '.$e['title'])
            ->values();
    }

    // ── schedules ─────────────────────────────────────────────────────────
    private function scheduleEvents(Carbon $from, Carbon $to): Collection
    {
        $today = today();

        return Schedule::query()
            ->with(['client:id,first_name,last_name,coverage_type_id', 'client.coverageType:id,name', 'employee:id,first_name,last_name'])
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->where(function ($q) {
                $q->where('status', '!=', Schedule::STATUS_CANCELLED)->orWhereNull('status');
            })
            ->where(function ($q) {
                // Care visits only when booked ahead (created before the visit day).
                $q->where('event_type', '!=', Schedule::EVENT_CARE_VISIT)
                    ->orWhereRaw('DATE(created_at) < date');
            })
            ->get()
            ->map(function (Schedule $s) use ($today) {
                $meta = (array) ($s->metadata ?? []);
                $kind = (string) ($meta['kind'] ?? '');
                $source = (string) ($meta['source'] ?? '');
                $client = $s->client;
                $who = $client ? trim($client->first_name.' '.$client->last_name) : null;
                $emp = $s->employee ? trim($s->employee->first_name.' '.$s->employee->last_name) : null;
                $prog = $client ? $client->program_label : null;
                $prog = $prog === '—' ? null : $prog;

                $layer = match (true) {
                    $s->event_type === Schedule::EVENT_CARE_VISIT => 'visits',
                    $s->event_type === Schedule::EVENT_WELLNESS_CALL => 'calls',
                    in_array($s->event_type, [Schedule::EVENT_INTAKE, Schedule::EVENT_REASSESSMENT], true),
                    $source === 'hra', ($meta['layer'] ?? null) === 'assess' => 'assess',
                    default => 'appt',
                };
                $small = in_array($kind, ['hra_prep', 'reassessment_reminder'], true);

                $base = match (true) {
                    $kind === 'hra' && $prog === 'DHS' => 'Assessment',
                    $kind === 'hra' => 'Health Risk Assessment',
                    $kind === 'hra_prep' => ($prog === 'DHS' ? 'Assessment prep' : 'HRA prep'),
                    $kind === 'reassessment' => 'Reassessment',
                    $kind === 'reassessment_reminder' => 'Reassessment reminder',
                    $s->event_type === Schedule::EVENT_CARE_VISIT => 'Visit',
                    default => (string) $s->title,
                };
                $short = match (true) {
                    $kind === 'hra' && $prog === 'DHS' => 'Assessment',
                    $kind === 'hra' => 'HRA',
                    $kind === 'hra_prep' => 'Prep',
                    $kind === 'reassessment' => 'Reassess',
                    $kind === 'reassessment_reminder' => 'Reminder',
                    default => null,
                };
                $hasName = $who && stripos($base, $who) !== false;
                $title = $s->event_type === Schedule::EVENT_CARE_VISIT
                    ? 'Visit — '.($emp ?? 'caregiver').($who ? ' → '.$who : '')
                    : ($who && ! $hasName ? $base.' — '.$who : $base);
                $shortTitle = $short ? $short.($who ? ' · '.$who : '') : null;

                $done = in_array($s->status, [Schedule::STATUS_COMPLETED], true);
                $past = $s->date && $s->date->lt($today);
                $need = ! $done && $past && ! $small && in_array($layer, ['assess', 'appt'], true);

                $timed = ! $s->all_day && $s->start_time;
                $src = match (true) {
                    $source === 'hra' => $small ? 'Automatic prep reminder, the business day before the assessment.' : 'From the assessment date on the client\'s Intake tab. Changing the date here changes it there too.',
                    $source === 'reassessment' => $small ? 'Automatic reminder, the business day before the reassessment.' : 'From the reassessment date on the client\'s chart. Changing the date here changes it there too.',
                    $layer === 'calls' => 'Wellness call on the calendar.',
                    $layer === 'visits' => 'A visit someone booked ahead of time. Unscheduled clock-ins aren\'t shown here — see EVV.',
                    ($meta['source'] ?? '') === 'calendar' => 'Added on the calendar'.($s->creator ? ' by '.$s->creator->name : '').'.',
                    default => 'Calendar event.',
                };

                return [
                    'id' => 's'.$s->id,
                    'schedule_id' => $s->id,
                    'layer' => $layer,
                    'kind' => $kind ?: $s->event_type,
                    'title' => $title,
                    'short' => $shortTitle,
                    'date' => $s->date?->toDateString(),
                    'start' => $timed ? substr((string) $s->start_time, 0, 5) : null,
                    'end' => $timed && $s->end_time ? substr((string) $s->end_time, 0, 5) : null,
                    'who' => $who,
                    'client_id' => $s->client_id,
                    'caregiver' => $emp,
                    'program' => $prog,
                    'by' => $this->doneBy($s, $kind, $prog, $layer),
                    'desc' => $s->description,
                    'small' => $small,
                    'done' => $done,
                    'need' => $need,
                    'why' => $need ? 'Date has passed — mark it done or reschedule.' : null,
                    'src' => $src,
                    'url' => route('schedule.show', $s->id),
                    'client_url' => $s->client_id ? route('clients.show', $s->client_id) : null,
                    'can_move' => ! $small,
                    'can_done' => ! $small && $layer !== 'visits' && ! $done,
                ];
            });
    }

    private function doneBy(Schedule $s, string $kind, ?string $prog, string $layer): ?string
    {
        $meta = (array) ($s->metadata ?? []);
        if (! empty($meta['done_by'])) {
            return (string) $meta['done_by'];
        }

        return match (true) {
            $kind === 'hra' && $prog === 'DHS' => 'ASW home visit',
            $kind === 'hra' => 'Case coordinator / MCO nurse',
            $kind === 'reassessment' && $prog === 'DHS' => 'ASW review',
            $kind === 'reassessment' => 'Case coordinator',
            $layer === 'visits' => 'Booked visit',
            in_array($kind, ['hra_prep', 'reassessment_reminder'], true) => 'Office',
            default => null,
        };
    }

    // ── authorizations (grouped per end date) ─────────────────────────────
    private function authorizationEvents(Carbon $from, Carbon $to): Collection
    {
        $today = today();
        $clientIds = CareDetail::query()
            ->whereBetween('end_date', [$from->toDateString(), $to->toDateString()])
            ->pluck('client_id')->unique()->filter();
        if ($clientIds->isEmpty()) {
            return collect();
        }

        $rows = Client::query()
            ->whereIn('id', $clientIds)
            ->whereNotIn('status', ['Discharged', 'Inactive'])
            ->with('careDetails')
            ->get(['id', 'first_name', 'last_name', 'status'])
            ->map(function (Client $c) use ($from, $to) {
                $auth = $c->currentAuthorization();
                if (! $auth || ! $auth->end_date || ! $auth->end_date->between($from, $to)) {
                    return null;
                }

                return ['id' => $c->id, 'name' => trim($c->first_name.' '.$c->last_name), 'end' => $auth->end_date->toDateString()];
            })->filter();

        return $rows->groupBy('end')->map(function (Collection $g, string $date) use ($today) {
            $d = Carbon::parse($date);
            $days = $today->diffInDays($d, false);
            $n = $g->count();
            $one = $n === 1 ? $g->first() : null;
            $need = $days >= -14 && $days <= 30;

            return [
                'id' => 'auth'.$date,
                'layer' => 'deadline',
                'kind' => 'authorization',
                'title' => $one ? 'Authorization ends — '.$one['name'] : $n.' authorizations end',
                'short' => $one ? 'Auth ends · '.$one['name'] : $n.' auths end',
                'date' => $date,
                'who' => $g->pluck('name')->sort()->implode(', '),
                'clients' => $g->map(fn ($r) => ['name' => $r['name'], 'url' => route('clients.show', ['id' => $r['id'], 'tab' => 'authorization'])])->values(),
                'client_id' => $one['id'] ?? null,
                'by' => 'Authorizations',
                'need' => $need,
                'why' => $need ? ($days < 0 ? 'Ended — no newer authorization on file.' : 'Renewal needed'.($n > 1 ? ' for '.$n.' clients.' : '.')) : null,
                'src' => 'From each client\'s current authorization end date.',
                'url' => route('authorizations'),
                'client_url' => $one ? route('clients.show', ['id' => $one['id'], 'tab' => 'authorization']) : null,
            ];
        })->values();
    }

    // ── open tasks with due dates (documents etc.) ───────────────────────
    private function taskEvents(Carbon $from, Carbon $to): Collection
    {
        $today = today();

        return Task::query()
            ->with('client:id,first_name,last_name')
            ->whereNotNull('due_date')
            ->whereBetween('due_date', [$from->toDateString(), $to->toDateString()])
            ->whereNotIn('status', [Task::STATUS_DONE])
            ->where(function ($q) {
                $q->whereNull('related_type')->orWhereNotIn('related_type', [CareDetail::class, Schedule::class]);
            })
            ->whereNotIn('title', self::SCHEDULER_TASK_TITLES)
            ->get()
            ->map(function (Task $t) use ($today) {
                $d = Carbon::parse($t->due_date);
                $who = $t->client ? trim($t->client->first_name.' '.$t->client->last_name) : null;
                $title = (string) $t->title;
                if ($who && stripos($title, $who) === false) {
                    $title .= ' — '.$who;
                }
                $days = $today->diffInDays($d, false);
                $need = $days <= 7;
                try {
                    $url = $t->relatedUrl();
                } catch (\Throwable $e) {
                    $url = null;
                }

                return [
                    'id' => 't'.$t->id,
                    'task_id' => $t->id,
                    'layer' => 'deadline',
                    'kind' => 'task',
                    'title' => $title,
                    'short' => null,
                    'date' => $d->toDateString(),
                    'who' => $who,
                    'client_id' => $t->client_id,
                    'by' => 'Task board',
                    'need' => $need,
                    'why' => $need ? ($days < 0 ? 'Overdue task.' : 'Task due '.($days === 0 ? 'today.' : 'in '.$days.' day'.($days === 1 ? '' : 's').'.')) : null,
                    'src' => 'Open task with a due date.'.($t->description ? ' '.$t->description : ''),
                    'url' => $url,
                    'client_url' => $t->client_id ? route('clients.show', $t->client_id) : null,
                ];
            });
    }

    // ── ICHAT renewals ────────────────────────────────────────────────────
    private function ichatEvents(Carbon $from, Carbon $to): Collection
    {
        $today = today();

        return BackgroundCheck::query()
            ->with('employee:id,first_name,last_name')
            ->where('type', 'ICHAT')
            ->whereHas('employee')
            ->whereBetween('next_due', [$from->toDateString(), $to->toDateString()])
            ->get()
            ->unique('employee_id')
            ->map(function (BackgroundCheck $b) use ($today) {
                $name = trim($b->employee->first_name.' '.$b->employee->last_name);
                $d = Carbon::parse($b->next_due);
                $need = $today->diffInDays($d, false) <= 30;

                return [
                    'id' => 'ichat'.$b->id,
                    'layer' => 'deadline',
                    'kind' => 'ichat',
                    'title' => 'ICHAT renewal — '.$name,
                    'short' => 'ICHAT · '.$name,
                    'date' => $d->toDateString(),
                    'who' => $name,
                    'by' => 'Background checks',
                    'need' => $need,
                    'why' => $need ? 'Annual ICHAT is due.' : null,
                    'src' => 'From the caregiver\'s ICHAT next-due date.',
                    'url' => route('caregivers.show', $b->employee_id),
                ];
            })->values();
    }

    // ── payroll & billing dates (generated) ───────────────────────────────
    private function officeEvents(Carbon $from, Carbon $to): Collection
    {
        $out = collect();
        foreach (CarbonPeriod::create($from->copy()->startOfMonth(), '1 month', $to->copy()->endOfMonth()) as $m) {
            $first = $m->copy()->startOfMonth();
            $prev = $first->copy()->subMonthNoOverflow();
            $payDay = $first->copy()->firstOfMonth(Carbon::FRIDAY)->addWeek();   // 2nd Friday
            $cutoff = $payDay->copy()->subDays(2);                                // that week's Wednesday

            $out->push($this->office('bill'.$first->format('Ym'), 'Billing opens for '.$prev->format('F'), 'Billing opens', $first, 'Billing', 'Bills go out as each client\'s monthly compliance check is verified.', url('/billing-claims-audit')));
            $out->push($this->office('sam'.$first->format('Ym'), 'SAM + OIG monthly screening', 'SAM + OIG', $first, 'Background checks', 'Monthly exclusion screening for every active caregiver.', route('background-checks')));

            foreach (CarbonPeriod::create($first, $first->copy()->endOfMonth()) as $d) {
                if (! $d->isWednesday()) {
                    continue;
                }
                $isCut = $d->isSameDay($cutoff);
                $out->push($this->office(
                    'pay'.$d->format('Ymd'),
                    $isCut ? 'Payroll batch — last call for '.$prev->format('F').' pay' : 'Weekly payroll batch',
                    $isCut ? 'Payroll cutoff' : 'Payroll batch',
                    $d->copy(), 'Payroll',
                    $isCut ? 'Compliance calls done by today are paid on '.$payDay->format('M j').'. Later calls go into the next Wednesday batch.' : 'Caregivers whose compliance call is done (and not on hold) go into this week\'s batch.',
                    route('payroll')
                ));
            }
            $out->push($this->office('payday'.$first->format('Ym'), 'Pay day — '.$prev->format('F').' hours', 'Pay day', $payDay, 'Payroll', 'Second Friday of the month, for last month\'s hours.', route('payroll')));
        }

        return $out->filter(fn ($e) => Carbon::parse($e['date'])->between($from, $to))->values();
    }

    private function office(string $id, string $title, string $short, Carbon $date, string $by, string $src, ?string $url): array
    {
        return [
            'id' => $id, 'layer' => 'office', 'kind' => 'office', 'title' => $title, 'short' => $short,
            'date' => $date->toDateString(), 'by' => $by, 'need' => false, 'src' => $src, 'url' => $url, 'auto' => true,
        ];
    }
}
