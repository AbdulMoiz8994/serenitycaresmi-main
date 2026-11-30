<?php

namespace App\Services\Evv;

use App\Models\CaregiverAssignment;
use App\Models\Client;
use App\Models\Communication;
use App\Models\ComplianceForm;
use App\Models\Employee;
use App\Models\EvvReminder;
use App\Models\Schedule;
use App\Models\User;
use App\Services\Communication\CommunicationChannelManager;
use App\Services\Communication\CommunicationNotificationService;
use App\Services\Integrations\RetellClient;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * EVV reminders for caregivers who are NOT exempt (Ali, Sep 28 2026).
 *
 * EVV never blocks a bill or pay. The monthly compliance call is what confirms
 * the days worked; EVV is the required backup, and we push for the highest EVV
 * rate possible. Each EVV issue climbs a ladder:
 *   1. App notification as soon as it's noticed (e.g. no clock-in on a set day).
 *   2. Text message if it's still open the next day.
 *   3. AI check-in call 3-4 days in, near the end of the week (one a week max).
 *
 * What counts as an issue depends on the client's EVV rule (EvvRuleService):
 * monthly hours, N days a week on any days, or set days. Open visits with no
 * clock-out are an issue for everyone.
 *
 * Texts and calls go out only when services.evv_reminders.live is true;
 * otherwise they're logged as "staged" (app notifications are always created).
 */
class EvvReminderService
{
    public function __construct(
        protected EvvRuleService $rules,
    ) {}

    public function live(): bool
    {
        return (bool) config('services.evv_reminders.live', false);
    }

    /** Active caregiver-client pairs. */
    public function assignments(?int $employeeId = null): Collection
    {
        return CaregiverAssignment::query()
            ->when($employeeId, fn ($q) => $q->where('employee_id', $employeeId))
            ->where('status', 'Active')->whereNull('ended_at')
            ->with(['employee', 'client.careDetails', 'client.coverageType'])
            ->get()
            ->filter(fn ($a) => $a->employee && $a->client);
    }

    /** Everything the charts show for one pair. */
    public function pairStatus($assignment, ?Carbon $now = null): array
    {
        $now = $now ?? now();
        $client = $assignment->client;
        $employee = $assignment->employee;
        $cd = $this->rules->activeCareDetail($client);
        $program = $this->rules->programFor($assignment->program, $cd, $client);
        $rule = $this->rules->ruleFor($cd, $program);
        $exempt = $this->rules->exemptStatus($employee, $assignment, $client);

        $weekStart = $now->copy()->startOfWeek();
        $monthStart = $now->copy()->startOfMonth();
        $visits = $this->visits($employee->id, $client->id, $monthStart->lt($weekStart) ? $monthStart : $weekStart, $now);
        $weekDays = $visits->filter(fn ($v) => $v->date && $v->date->gte($weekStart))->map(fn ($v) => $v->date->toDateString())->unique()->count();
        $monthHours = round($visits->filter(fn ($v) => $v->date && $v->date->gte($monthStart))->sum(fn ($v) => $this->hours($v)), 1);
        $expected = $rule['monthly_hours'] ? round($rule['monthly_hours'] * $now->day / $now->daysInMonth, 1) : null;

        $weekHours = round($visits->filter(fn ($v) => $v->date && $v->date->gte($weekStart))->sum(fn ($v) => min($this->hours($v), EvvRuleService::DAILY_CAP)), 1);
        $progress = match ($rule['rule']) {
            'weekly_hours' => $rule['weekly_hours'] ? $weekHours.' of '.rtrim(rtrim(number_format($rule['weekly_hours'], 1), '0'), '.').' hrs clocked this week' : $weekHours.' hrs clocked this week',
            'monthly_hours' => $rule['monthly_hours'] ? $monthHours.' of '.rtrim(rtrim(number_format($rule['monthly_hours'], 1), '0'), '.').' hrs clocked this month (on pace: ~'.$expected.')' : $monthHours.' hrs clocked this month',
            default => $weekDays.' of '.$rule['days'].' EVV days this week',
        };

        return [
            'assignment' => $assignment,
            'client' => $client,
            'employee' => $employee,
            'program' => $program,
            'rule' => $rule,
            'exempt' => $exempt,
            'week_days' => $weekDays,
            'week_hours' => $weekHours,
            'month_hours' => $monthHours,
            'expected_hours' => $expected,
            'progress' => $progress,
            'care_detail' => $cd,
        ];
    }

    /**
     * Detect issues, resolve fixed ones, and move open ones up the ladder.
     *
     * @return array{pairs:int, exempt:int, new:int, resolved:int, app:int, text:int, call:int, actions:array}
     */
    public function run(?Carbon $now = null, bool $dry = false): array
    {
        $now = $now ?? now();
        $out = ['pairs' => 0, 'exempt' => 0, 'new' => 0, 'resolved' => 0, 'app' => 0, 'text' => 0, 'call' => 0, 'actions' => []];

        foreach ($this->assignments() as $assignment) {
            $s = $this->pairStatus($assignment, $now);
            $out['pairs']++;
            $employee = $s['employee'];
            $client = $s['client'];
            $open = EvvReminder::where('employee_id', $employee->id)->where('client_id', $client->id)->whereNull('resolved_at')->get();

            if ($s['exempt']['exempt']) {
                $out['exempt']++;
                foreach ($open as $r) {
                    $out['resolved']++;
                    if (! $dry) {
                        $r->update(['resolved_at' => $now, 'resolved_reason' => 'Caregiver is EVV-exempt']);
                    }
                }

                continue;
            }

            $issues = $this->detect($s, $now);
            $keys = [];
            foreach ($issues as $issue) {
                $keys[$issue['type'].'|'.$issue['key']] = true;
                $existing = EvvReminder::where('employee_id', $employee->id)->where('client_id', $client->id)
                    ->where('issue_type', $issue['type'])->where('issue_key', $issue['key'])->first();
                if (! $existing) {
                    $out['new']++;
                    $out['actions'][] = 'NEW '.$employee->first_name.' '.$employee->last_name.' / '.$client->first_name.' '.$client->last_name.': '.$issue['title'];
                    if (! $dry) {
                        $existing = EvvReminder::create([
                            'organization_id' => $employee->organization_id ?? $client->organization_id,
                            'employee_id' => $employee->id, 'client_id' => $client->id,
                            'issue_type' => $issue['type'], 'issue_key' => $issue['key'],
                            'title' => $issue['title'], 'detail' => $issue['detail'], 'step' => 0,
                        ]);
                    }
                } elseif ($existing->isOpen() && ! $dry && ($existing->title !== $issue['title'] || $existing->detail !== $issue['detail'])) {
                    $existing->update(['title' => $issue['title'], 'detail' => $issue['detail']]);
                }
            }

            // Resolve issues that no longer apply.
            foreach ($open as $r) {
                if (! isset($keys[$r->issue_type.'|'.$r->issue_key])) {
                    $out['resolved']++;
                    if (! $dry) {
                        $r->update(['resolved_at' => $now, 'resolved_reason' => $this->resolvedReason($r, $s, $now)]);
                    }
                }
            }

            if ($dry) {
                continue;
            }

            // Ladder for what's still open.
            $calledThisWeek = EvvReminder::where('employee_id', $employee->id)->where('call_placed_at', '>=', $now->copy()->startOfWeek())->exists();
            foreach (EvvReminder::where('employee_id', $employee->id)->where('client_id', $client->id)->whereNull('resolved_at')->orderBy('id')->get() as $r) {
                if ($r->step < EvvReminder::STEP_APP) {
                    $this->sendApp($r, $employee, $client);
                    $out['app']++;
                } elseif ($r->step < EvvReminder::STEP_TEXT && $r->app_sent_at && $r->app_sent_at->lte($now->copy()->subHours(20))) {
                    $this->sendText($r, $employee, $client);
                    $out['text']++;
                } elseif ($r->step < EvvReminder::STEP_CALL && ! $calledThisWeek
                    && $r->created_at->lte($now->copy()->subDays(3))
                    && in_array($now->dayOfWeekIso, [4, 5, 6], true)) {
                    $this->placeCall($r, $employee, $client);
                    $calledThisWeek = true;
                    $out['call']++;
                }
            }
        }

        return $out;
    }

    /** @return list<array{type:string,key:string,title:string,detail:string}> */
    public function detect(array $s, Carbon $now): array
    {
        $issues = [];
        $e = $s['employee'];
        $c = $s['client'];
        $rule = $s['rule'];
        $since = $s['assignment']->assigned_since ? Carbon::parse($s['assignment']->assigned_since)->startOfDay() : null;
        $clientName = trim($c->first_name.' '.$c->last_name);

        // 1. Clocked in, never clocked out (12h+).
        $openVisits = Schedule::withoutGlobalScopes()
            ->where('employee_id', $e->id)->where('client_id', $c->id)
            ->where('event_type', Schedule::EVENT_CARE_VISIT)
            ->whereNotNull('actual_clock_in')->whereNull('actual_clock_out')
            ->where('actual_clock_in', '<=', $now->copy()->subHours(12))
            ->where('actual_clock_in', '>=', $now->copy()->subDays(14))
            ->get();
        foreach ($openVisits as $v) {
            $when = Carbon::parse($v->actual_clock_in);
            $issues[] = ['type' => 'open_visit', 'key' => 'v'.$v->id,
                'title' => 'No clock-out for '.$when->format('D, M j'),
                'detail' => 'Clocked in at '.$when->format('g:i A').' for '.$clientName.' but never clocked out. Clock out in the app, or call the office to fix the time.'];
        }

        // Only look back over days they were assigned.
        $floor = fn (Carbon $d) => ! $since || $d->gte($since);

        if (in_array($rule['rule'], ['set_days', 'day_units'], true)) {
            // Today (evening run) and yesterday.
            $check = [$now->copy()->subDay()->startOfDay()];
            if ($now->hour >= 18) {
                $check[] = $now->copy()->startOfDay();
            }
            foreach ($check as $day) {
                $dow = strtolower($day->format('D'));
                if (! in_array($dow, $rule['set_days'], true) || ! $floor($day)) {
                    continue;
                }
                $has = Schedule::withoutGlobalScopes()->where('employee_id', $e->id)->where('client_id', $c->id)
                    ->where('event_type', Schedule::EVENT_CARE_VISIT)->whereNotNull('actual_clock_in')
                    ->whereDate('date', $day->toDateString())->exists();
                if (! $has) {
                    $issues[] = ['type' => 'set_day_missed', 'key' => 'd'.$day->toDateString(),
                        'title' => 'No clock-in on '.$day->format('D, M j').' (a set day)',
                        'detail' => $clientName.' must be served on '.implode(', ', array_map(fn ($d) => EvvRuleService::WEEKDAYS[$d], $rule['set_days'])).'. Clock in and out in the app every visit. If you worked, the compliance call still confirms it; EVV is required as backup.'];
                }
            }
            // Keep open set-day issues from earlier this week alive until they lapse (7 days).
            foreach (EvvReminder::where('employee_id', $e->id)->where('client_id', $c->id)->where('issue_type', 'set_day_missed')->whereNull('resolved_at')->get() as $r) {
                $d = Carbon::parse(substr($r->issue_key, 1));
                $fixed = Schedule::withoutGlobalScopes()->where('employee_id', $e->id)->where('client_id', $c->id)
                    ->where('event_type', Schedule::EVENT_CARE_VISIT)->whereNotNull('actual_clock_in')->whereDate('date', $d->toDateString())->exists();
                if (! $fixed && $d->gte($now->copy()->subDays(7)->startOfDay())) {
                    $issues[] = ['type' => 'set_day_missed', 'key' => $r->issue_key, 'title' => $r->title, 'detail' => (string) $r->detail];
                }
            }
        } elseif ($rule['rule'] === 'days_per_week' && $rule['days']) {
            $weekStart = $now->copy()->startOfWeek();
            $done = $s['week_days'];
            $need = $rule['days'] - $done;
            $clockedToday = Schedule::withoutGlobalScopes()->where('employee_id', $e->id)->where('client_id', $c->id)
                ->where('event_type', Schedule::EVENT_CARE_VISIT)->whereNotNull('actual_clock_in')->whereDate('date', $now->toDateString())->exists();
            $left = $now->copy()->endOfWeek()->startOfDay()->diffInDays($now->copy()->startOfDay()) + (! $clockedToday && $now->hour < 18 ? 1 : 0);
            if ($need > 0 && $need >= $left - 1 && $floor($weekStart)) {
                $issues[] = ['type' => 'days_behind', 'key' => 'w'.$weekStart->toDateString(),
                    'title' => $need.' more EVV day'.($need === 1 ? '' : 's').' needed this week',
                    'detail' => $clientName.' needs '.$rule['days'].' days a week (any days). '.$done.' clocked so far, '.$left.' day'.($left === 1 ? '' : 's').' left. Clock in and out in the app every visit.'];
            }
        } elseif ($rule['rule'] === 'weekly_hours' && ! empty($rule['weekly_hours']) && $now->dayOfWeekIso >= 4) {
            $weekStart = $now->copy()->startOfWeek();
            $expected = round($rule['weekly_hours'] * ($now->dayOfWeekIso - 1) / 7, 1);
            if ($expected > 0 && ($s['week_hours'] ?? 0) < 0.6 * $expected && $floor($weekStart)) {
                $issues[] = ['type' => 'hours_behind', 'key' => 'w'.$weekStart->toDateString(),
                    'title' => 'Behind on clocked hours this week',
                    'detail' => ($s['week_hours'] ?? 0).' hrs clocked for '.$clientName.' this week; about '.$expected.' expected by now ('.rtrim(rtrim(number_format($rule['weekly_hours'], 1), '0'), '.').' hrs a week, up to 8 hrs a day). Clock in and out in the app every visit.'];
            }
        } elseif ($rule['monthly_hours'] && $now->day >= 7) {
            $expected = (float) $s['expected_hours'];
            if ($expected > 0 && $s['month_hours'] < 0.6 * $expected && $floor($now->copy()->startOfMonth())) {
                $issues[] = ['type' => 'hours_behind', 'key' => 'm'.$now->format('Y-m').'-w'.$now->weekOfMonth,
                    'title' => 'Behind on clocked hours this month',
                    'detail' => $s['month_hours'].' hrs clocked for '.$clientName.' so far; about '.$expected.' expected by now ('.rtrim(rtrim(number_format($rule['monthly_hours'], 1), '0'), '.').' authorized this month). Clock in and out in the app every visit.'];
            }
        }

        // The monthly compliance call is the authority for days worked: once a
        // month is verified, that month's EVV issues are closed.
        $verified = ComplianceForm::withoutGlobalScopes()->where('employee_id', $e->id)->where('client_id', $c->id)
            ->where('status', ComplianceForm::STATUS_VERIFIED)->pluck('period')->map(fn ($p) => (string) $p)->all();
        if ($verified) {
            $issues = array_values(array_filter($issues, function ($i) use ($verified) {
                $month = match (true) {
                    str_starts_with($i['key'], 'd'), str_starts_with($i['key'], 'w') => substr($i['key'], 1, 7),
                    str_starts_with($i['key'], 'm') => substr($i['key'], 1, 7),
                    default => null,
                };

                return ! $month || ! in_array($month, $verified, true);
            }));
        }

        return $issues;
    }

    /** Office-sent app reminder from Compliance › EVV (outside the automatic ladder). */
    public function remindNow($assignment): string
    {
        $e = $assignment->employee;
        $c = $assignment->client;
        if (! $e || ! $c) {
            return 'missing';
        }
        $r = EvvReminder::create([
            'organization_id' => $e->organization_id ?? $c->organization_id,
            'employee_id' => $e->id, 'client_id' => $c->id,
            'issue_type' => 'manual', 'issue_key' => 'm'.now()->format('YmdHis'),
            'title' => 'Please clock in and out for every visit',
            'detail' => 'Reminder from the office: EVV is required for '.$c->first_name.'. Clock in and out in the app for every visit.',
            'step' => 0,
        ]);
        $this->sendApp($r, $e, $c);
        $r->refresh();
        $r->update(['resolved_at' => now(), 'resolved_reason' => 'Manual reminder sent from Compliance › EVV']);

        return (string) $r->app_status;
    }

    protected function resolvedReason(EvvReminder $r, array $s, Carbon $now): string
    {
        return match ($r->issue_type) {
            'open_visit' => 'Clock-out recorded or visit corrected',
            'set_day_missed' => 'Clock-in found, or lapsed after 7 days (compliance call confirms days worked)',
            'days_behind' => $s['week_days'] >= (int) $s['rule']['days'] ? 'Weekly EVV days met' : 'Week ended; compliance call confirms days worked',
            'hours_behind' => 'Back on pace, or a new week / month started',
            default => 'No longer applies',
        };
    }

    protected function sendApp(EvvReminder $r, Employee $e, Client $c): void
    {
        $user = $e->user_id ? User::find($e->user_id) : null;
        $status = 'no app account';
        if ($user) {
            try {
                app(CommunicationNotificationService::class)->create($user, 'evv_reminder', 'EVV: '.$r->title, (string) $r->detail, $r);
                $status = 'sent';
            } catch (\Throwable $ex) {
                $status = 'failed';
            }
        }
        $r->update(['step' => EvvReminder::STEP_APP, 'app_sent_at' => now(), 'app_status' => $status]);
    }

    protected function sendText(EvvReminder $r, Employee $e, Client $c): void
    {
        $body = 'Supportive Solutions: Hi '.$e->first_name.', '.lcfirst($r->title).' ('.$c->first_name.' '.substr((string) $c->last_name, 0, 1).'.). EVV is required: please clock in and out in the app for every visit. Questions? Call the office.';
        $status = 'staged';
        if (! $e->phone) {
            $status = 'no phone';
        } elseif ($this->live()) {
            try {
                $comm = Communication::create([
                    'organization_id' => $e->organization_id ?? $c->organization_id,
                    'related_type' => Employee::class, 'related_id' => $e->id,
                    'channel' => Communication::CHANNEL_SMS, 'direction' => Communication::DIRECTION_OUTBOUND,
                    'body' => $body, 'status' => Communication::STATUS_QUEUED,
                    'recipient_type' => Employee::class, 'recipient_id' => $e->id,
                    'recipient_name' => trim($e->first_name.' '.$e->last_name), 'recipient_phone' => $e->phone,
                    'metadata' => ['handled_by' => 'agent', 'handled_by_name' => 'EVV reminders', 'composed_via' => 'evv_reminders', 'evv_reminder_id' => $r->id],
                ]);
                $res = app(CommunicationChannelManager::class)->driver(Communication::CHANNEL_SMS)->send($comm);
                $comm->update(['status' => $res->success ? Communication::STATUS_SENT : Communication::STATUS_FAILED, 'provider_message_id' => $res->providerMessageId, 'failure_reason' => $res->failureReason, 'sent_at' => $res->success ? now() : null]);
                $status = $res->success ? 'sent' : 'failed';
            } catch (\Throwable $ex) {
                $status = 'failed';
            }
        }
        $r->update(['step' => EvvReminder::STEP_TEXT, 'text_sent_at' => now(), 'text_status' => $status]);
    }

    protected function placeCall(EvvReminder $r, Employee $e, Client $c): void
    {
        $status = 'staged';
        $callId = null;
        if (! $e->phone) {
            $status = 'no phone';
        } elseif ($this->live()) {
            try {
                $res = app(RetellClient::class)->createOutboundCall($e->phone, [
                    'call_purpose' => 'evv_checkin',
                    'caregiver_name' => trim($e->first_name.' '.$e->last_name),
                    'client_name' => trim($c->first_name.' '.$c->last_name),
                    'issue' => $r->title,
                    'issue_detail' => (string) $r->detail,
                ]);
                $status = $res['success'] ? 'placed' : 'failed';
                $callId = $res['call_id'] ?? null;
            } catch (\Throwable $ex) {
                $status = 'failed';
            }
        }
        $r->update(['step' => EvvReminder::STEP_CALL, 'call_placed_at' => now(), 'call_status' => $status, 'call_id' => $callId]);
    }

    protected function visits(int $employeeId, int $clientId, Carbon $from, Carbon $to): Collection
    {
        return Schedule::withoutGlobalScopes()
            ->where('employee_id', $employeeId)->where('client_id', $clientId)
            ->where('event_type', Schedule::EVENT_CARE_VISIT)
            ->whereNotNull('actual_clock_in')
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->whereNotIn('status', [Schedule::STATUS_CANCELLED, 'cancelled'])
            ->get();
    }

    protected function hours(Schedule $v): float
    {
        if ($v->actual_clock_in && $v->actual_clock_out) {
            $mins = Carbon::parse($v->actual_clock_in)->diffInMinutes(Carbon::parse($v->actual_clock_out), false);

            return $mins > 0 && $mins < 24 * 60 ? $mins / 60 : 0.0;
        }

        return 0.0;
    }
}
