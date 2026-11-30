<?php

namespace App\Services;

use App\Models\CareDetail;
use App\Models\Client;
use Carbon\Carbon;

/**
 * Derives the client Compliance tab's monthly figures from real data — the
 * client's schedule events (visits) and the active authorization — instead of
 * the hard-coded sample values the tab previously showed.
 */
class ClientComplianceService
{
    /** Statuses that count as a delivered / served visit. */
    protected array $servedStatuses = ['Completed', 'Clocked In', 'In-Progress', 'completed', 'clocked in', 'in-progress'];

    /** Statuses that count as a scheduled-but-not-delivered day. */
    protected array $missedStatuses = ['Missed', 'No Show', 'Cancelled', 'missed', 'no show', 'cancelled'];

    /**
     * @return array<string, mixed>
     */
    public function forClient(Client $client, ?CareDetail $authDetail = null, ?Carbon $month = null): array
    {
        // The tab can look at any month (prev/next navigation). Default = now.
        $month = $month ? $month->copy()->startOfMonth() : Carbon::now()->startOfMonth();
        $isCurrentMonth = $month->isSameMonth(Carbon::now());
        $monthStart = $month->copy()->startOfMonth();
        $monthEnd = $month->copy()->endOfMonth();

        $monthVisits = $client->schedules->filter(function ($s) use ($monthStart, $monthEnd) {
            $day = $this->visitDate($s);

            return $day && $day->betweenIncluded($monthStart, $monthEnd);
        });

        // Manually-added visits (staff backfill) are shown but, per the agency's
        // rule, don't count toward delivered/compliance hours until they're
        // verified against HHAeXchange. They get their own calendar state.
        $manualDays = $monthVisits
            ->filter(fn ($s) => $this->isManualUnverified($s) && $this->isServed($s))
            ->map(fn ($s) => (int) $this->visitDate($s)->day)
            ->unique()->values()->all();

        $servedDays = $monthVisits
            ->filter(fn ($s) => $this->isServed($s) && ! $this->isManualUnverified($s))
            ->map(fn ($s) => (int) $this->visitDate($s)->day)
            ->unique()->values()->all();

        $missedDays = $monthVisits
            ->filter(fn ($s) => in_array(strtolower((string) $s->status), array_map('strtolower', $this->missedStatuses), true))
            ->map(fn ($s) => (int) $this->visitDate($s)->day)
            ->unique()->values()->all();

        // Delivered hours: verified visits only (manual-unverified excluded).
        $deliveredMinutes = $monthVisits
            ->filter(fn ($s) => $this->isServed($s) && ! $this->isManualUnverified($s))
            ->sum(fn ($s) => $this->visitMinutes($s));
        $deliveredHours = round($deliveredMinutes / 60, 1);

        $manualPendingCount = $monthVisits
            ->filter(fn ($s) => $this->isManualUnverified($s))
            ->count();

        // Authorized hours for the month — prorated across authorizations by the
        // days each is in effect. A month covered by one authorization gets its
        // full monthly amount; a month split by a mid-month change (a new sheet /
        // PA that supersedes an older one) is allocated day-by-day, so e.g. an
        // April switch on the 15th counts the old auth for Apr 1–14 and the new
        // one for Apr 15–30. Works identically for DHS (monthly hours) and MICH
        // (units → monthly hours). Missed visits never change this figure — it is
        // date-driven; only delivered hours move with actual visits.
        [$authorizedHours, $authBreakdown] = $this->authorizedHoursForMonth($client, $month);

        // Program-aware compliance. DHS is DAYS-based (a required day-count each
        // week, met on ANY days); MICH is HOURS-based (authorized monthly hours).
        $program = $client->program_label;
        $isDhs = $program === 'DHS';
        $requiredDaysPerWeek = ($isDhs && $authDetail) ? $authDetail->requiredDaysPerWeek() : null;
        $daysBasis = $isDhs && $requiredDaysPerWeek !== null;
        $weekBreakdown = [];

        if ($daysBasis) {
            // DHS: was the required weekly day-count met? (missed extra days that
            // still hit the count don't prorate; short weeks are flagged).
            [$status, $statusTone, $weekBreakdown] = $this->weeklyDayCompliance(
                $month, $servedDays, $requiredDaysPerWeek, $isCurrentMonth
            );
        } else {
            // MICH (and DHS with no day-count set): honest hours-based status.
            // PDF on file without Care Detail is not "missing" — staff still need to enter it.
            $status = $client->hasAuthorizationDocument()
                ? 'Authorization not entered'
                : 'No authorization on file';
            $statusTone = 'gray';
            if ($authorizedHours) {
                if ($deliveredHours <= 0) {
                    $status = 'Awaiting wellness check';
                    $statusTone = 'amber';
                } elseif ($deliveredHours >= $authorizedHours * 0.95) {
                    $status = 'Compliant';
                    $statusTone = 'green';
                } else {
                    $status = 'Below authorized hours';
                    $statusTone = 'amber';
                }
            } elseif ($deliveredHours > 0) {
                $status = 'Visits recorded';
                $statusTone = 'green';
            }
        }

        // A logged wellness check is the monthly verification for EVERY client — it
        // drives the status (and, for clients with no EVV source, the delivered hours
        // + missed days) instead of visit data. This keeps compliance, the header
        // and billing in sync the moment a check is logged.
        $verifyForm = \App\Models\ComplianceForm::where('client_id', $client->id)
            ->where('period', $month->format('Y-m'))
            ->first();
        // Self-heal: when the Time & Task sheet / PA was edited after the month was
        // computed (e.g. approved hours corrected), refresh the month's figures.
        $latestAuthEdit = $client->careDetails->max('updated_at');
        if ($verifyForm && $latestAuthEdit && $verifyForm->updated_at
            && $verifyForm->updated_at->lt($latestAuthEdit) && ! empty($verifyForm->verification_periods)) {
            try {
                $verifyForm = app(\App\Services\ComplianceVerificationService::class)->recompute($client, $month->format('Y-m'));
            } catch (\Throwable $e) {
                report($e);
            }
        }
        // Self-heal: a completed check logged while the month couldn't be saved
        // (e.g. before a caregiver was assigned) is picked up as soon as it can be.
        if (! $verifyForm && $client->primary_caregiver) {
            $hasCheck = \App\Models\Communication::withoutGlobalScopes()
                ->where('related_type', Client::class)->where('related_id', $client->id)
                ->whereJsonContains('metadata->wellness_call', true)
                ->where('status', '!=', \App\Models\Communication::STATUS_QUEUED)
                ->where(function ($q) use ($month) {
                    $q->where('metadata->period', $month->format('Y-m'))
                      ->orWhereBetween('sent_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()]);
                })->exists();
            if ($hasCheck) {
                try {
                    $verifyForm = app(\App\Services\ComplianceVerificationService::class)->recompute($client, $month->format('Y-m'));
                    $verifyForm = $verifyForm->exists ? $verifyForm : null;
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }
        $wellnessLogged = $verifyForm && ! empty($verifyForm->verification_periods);
        // Default: the stored VERIFIED gate. When a wellness check drives the month,
        // the live full-cadence result below overrides it — so a form left VERIFIED
        // by older logic can never overstate "cleared" once the rule tightened.
        $payrollReady = $verifyForm
            && $verifyForm->status === \App\Models\ComplianceForm::STATUS_VERIFIED;
        if ($wellnessLogged) {
            $missedDates = $verifyForm->missed_dates ?? [];
            $missedDays = array_values(array_unique(array_map(fn ($d) => (int) Carbon::parse($d)->day, $missedDates)));

            // Live-in exempt + DHS Home Help have no EVV, so delivered comes from the
            // check (prorated authorization). MICH EVV clients keep their clocked hours.
            $wellnessDrivesHours = true; // Ali Sep 28 2026: the compliance call sets the hours for EVERY program (DHS, MICH, live-in); EVV clock-ins never set or block them.
            if ($wellnessDrivesHours && $verifyForm->delivered_hours !== null) {
                $deliveredHours = (float) $verifyForm->delivered_hours;
            }

            // Full-cadence verification is decided by one shared rule (both MICH
            // half-months that carry authorized service must be checked), so the tab
            // and the payroll gate never disagree.
            $assignment = $client->active_assignment;
            $serviceStart = $assignment?->assigned_since ? Carbon::parse($assignment->assigned_since) : null;
            $periods = $verifyForm->verification_periods ?? [];
            $fullyVerified = app(\App\Services\ComplianceVerificationService::class)
                ->fullyVerified($program, $client, $month, $serviceStart, $periods, $verifyForm->missed_dates ?? []);

            // The live result is the truth for the badge — never overstate "cleared".
            $payrollReady = $fullyVerified;

            if (! $fullyVerified) {
                            $status = $verifyForm->isReversed()
                ? 'Reversed · reopen to clear'
                : (count($periods) === 1 && ($program === 'MICH' || $client->evv_exempt ?? false)
                    ? 'Awaiting the other half-month\'s compliance call'
                    : 'Compliance call not verified yet');
                $statusTone = 'amber';
            } elseif (count($missedDays) > 0) {
                $status = 'Compliant/Prorated';
                $statusTone = 'green';
            } else {
                $status = 'Compliant';
                $statusTone = 'green';
            }
        }

        // A reversed month is intentionally un-verified — it drops off billing and
        // payroll until it is edited and reopened/re-verified.
        $isReversed = $verifyForm && $verifyForm->isReversed();
        if ($isReversed) {
            $payrollReady = false;
            $status = 'Reversed — re-verification needed';
            $statusTone = 'red';
        }

        return [
            'servedDays' => $servedDays,
            'missedDays' => $missedDays,
            'manualDays' => $manualDays,
            'manualPendingCount' => $manualPendingCount,
            'servedCount' => count($servedDays),
            'authorizedHours' => $authorizedHours,
            // Per-authorization split of the month (only >1 entry when a mid-month
            // change prorated the month across two authorizations).
            'authBreakdown' => $authBreakdown,
            'deliveredHours' => $deliveredHours,
            'status' => $status,
            'statusTone' => $statusTone,
            // Cleared for payroll: met every compliance requirement and authorized to
            // be processed for payroll (the same VERIFIED gate payroll itself reads).
            'payrollReady' => $payrollReady,
            'payrollReadyLabel' => 'Cleared for payroll',
            // Reversal: a compliant month can be reversed for any reason; a reversed
            // month can be reopened (edit → re-verify). Drives the tab's controls.
            'isReversed' => $isReversed,
            'reversalReason' => $verifyForm?->reversal_reason,
            'canReverse' => (bool) $wellnessLogged && ! $isReversed,
            // Program-aware compliance basis (DHS days vs MICH hours).
            'program' => $program,
            'daysBasis' => $daysBasis,
            'requiredDaysPerWeek' => $requiredDaysPerWeek,
            'weekBreakdown' => $weekBreakdown,
            // Month context for the calendar + prev/next navigation.
            'month' => $month->format('Y-m'),
            'monthLabel' => $month->format('F Y'),
            'monthNameOnly' => $month->format('F'),
            'isCurrentMonth' => $isCurrentMonth,
            'prevMonth' => $month->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $month->copy()->addMonth()->format('Y-m'),
            'canGoNext' => $month->copy()->addMonth()->startOfMonth()->lessThanOrEqualTo(Carbon::now()->startOfMonth()),
            'daysInMonth' => $month->daysInMonth,
            'startDow' => (int) $monthStart->format('w'),
            'todayDay' => $isCurrentMonth ? (int) Carbon::now()->day : null,
            'monthCards' => $this->monthCards($client, $month),
            // Per-day visit detail for the clickable Daily Visit Log (item 5.x):
            // click a day → see the actual clock-in/out, hours, EVV state, logged
            // tasks and notes for every visit on that day.
            'dayVisits' => $this->dayVisits($monthVisits),
            'lastVisit' => $this->lastVisitDetail($client),
            // Billing pipeline (item 6): delivered visits this period that have not
            // yet been rolled into an invoice — shows what will bill at the next cycle.
            'accrual' => $this->billingAccrual($client, $monthVisits),
            // Whether this client is EVV-exempt (live-in) — drives the compliance-call
            // verification model instead of HHAeXchange clock-ins.
            'isExempt' => $client->isEvvExempt(),
            // How many visits this month actually carried an EVV clock-in. A wellness
            // call is only *needed* when this is zero or the month's hours weren't met.
            'evvClockInCount' => $monthVisits->filter(fn ($s) => $s->actual_clock_in !== null && ! $this->isManualUnverified($s))->count(),
        ];
    }

    /**
     * Post-visit questionnaire answers, if the visit carries any. Stored on the
     * schedule's metadata (metadata.questionnaire) as either a list of
     * {question, answer} rows or a flat question=>answer map. Empty until the
     * HHAeXchange / in-app clock-out questionnaire is wired to write it.
     *
     * @return array<int, array{q:string, a:string}>
     */
    protected function questionnaireFor($s): array
    {
        $meta = $s->metadata ?? null;
        if (! is_array($meta)) {
            return [];
        }
        $q = $meta['questionnaire'] ?? ($meta['clockout_questionnaire'] ?? null);
        if (! is_array($q) || $q === []) {
            return [];
        }

        $rows = [];
        foreach ($q as $key => $val) {
            if (is_array($val) && (isset($val['question']) || isset($val['q']))) {
                $rows[] = [
                    'q' => (string) ($val['question'] ?? $val['q'] ?? ''),
                    'a' => (string) ($val['answer'] ?? $val['a'] ?? ''),
                ];
            } elseif (is_scalar($val)) {
                $rows[] = [
                    'q' => is_string($key) ? ucfirst(str_replace('_', ' ', $key)) : (string) $key,
                    'a' => (string) $val,
                ];
            }
        }

        return $rows;
    }

    /**
     * Delivered-but-not-yet-invoiced hours for the current period, priced at the
     * client's billing rate. A visit is "invoiced" once a billing cycle links it
     * (schedule.billing_id); until then it accrues here.
     *
     * @param  \Illuminate\Support\Collection  $monthVisits
     * @return array<string, mixed>
     */
    protected function billingAccrual(Client $client, $monthVisits): array
    {
        $rate = (float) ($client->billing_rate ?? 25.00);

        $unbilled = $monthVisits->filter(fn ($s) => $this->isServed($s) && empty($s->billing_id));

        $hours = round($unbilled->sum(fn ($s) => $this->visitHours($s)), 1);

        return [
            'rate' => $rate,
            'hours' => $hours,
            'amount' => round($hours * $rate, 2),
            'visitCount' => $unbilled->count(),
            'periodLabel' => Carbon::now()->format('F Y'),
        ];
    }

    /** Hours for a visit: clocked duration, falling back to stored total_hours. */
    protected function visitHours($schedule): float
    {
        $minutes = $this->visitMinutes($schedule);
        if ($minutes > 0) {
            return round($minutes / 60, 2);
        }

        return (float) ($schedule->total_hours ?? 0);
    }

    /**
     * Build a day-of-month → [visit, …] map for the current month, each visit
     * carrying the real clock/EVV/task detail the day-view drawer renders.
     *
     * @param  \Illuminate\Support\Collection  $monthVisits
     * @return array<int, array<int, array<string, mixed>>>
     */
    protected function dayVisits($monthVisits): array
    {
        $byDay = [];

        foreach ($monthVisits as $s) {
            $day = $this->visitDate($s);
            if (! $day) {
                continue;
            }
            $byDay[(int) $day->day][] = $this->visitDetail($s);
        }

        // Sort each day's visits by clock-in / scheduled start.
        foreach ($byDay as $d => $visits) {
            usort($visits, fn ($a, $b) => strcmp((string) $a['sortKey'], (string) $b['sortKey']));
            $byDay[$d] = $visits;
        }

        return $byDay;
    }

    /**
     * The most recent visit that actually has a clock-in, for the HHAeXchange
     * verification panel's "last verified visit" line.
     *
     * @return array<string, mixed>|null
     */
    protected function lastVisitDetail(Client $client): ?array
    {
        $visit = $client->schedules
            ->filter(fn ($s) => $s->actual_clock_in !== null && ! $this->isManualUnverified($s))
            ->sortByDesc(fn ($s) => Carbon::parse($s->actual_clock_in)->timestamp)
            ->first();

        return $visit ? $this->visitDetail($visit) : null;
    }

    /**
     * Flatten one schedule into the shape the day-view renders.
     *
     * @return array<string, mixed>
     */
    protected function visitDetail($s): array
    {
        $in = $s->actual_clock_in ?? $s->start_at;
        $out = $s->actual_clock_out ?? $s->end_at;
        $clockedIn = $s->actual_clock_in;
        $clockedOut = $s->actual_clock_out;

        $minutes = $this->visitMinutes($s);
        $hours = $minutes > 0 ? round($minutes / 60, 2) : (float) ($s->total_hours ?? 0);

        // Tasks logged on the visit (care checklist).
        $tasks = [];
        $tasksDone = 0;
        if (method_exists($s, 'relationLoaded') && $s->relationLoaded('visitTasks')) {
            foreach ($s->visitTasks as $t) {
                $done = (bool) $t->is_completed;
                $tasksDone += $done ? 1 : 0;
                $tasks[] = [
                    'label' => $t->label,
                    'category' => $t->category,
                    'done' => $done,
                ];
            }
        }

        $served = $this->isServed($s);
        $missed = in_array(strtolower((string) $s->status), array_map('strtolower', $this->missedStatuses), true);
        $manual = $this->isManualUnverified($s);

        return [
            'id' => $s->id,
            'caregiver' => $s->employee ? trim($s->employee->first_name.' '.$s->employee->last_name) : null,
            'title' => $s->title ?: 'Home care visit',
            'status' => $s->status ?: ($served ? 'Completed' : 'Scheduled'),
            'state' => $manual ? 'manual' : ($missed ? 'missed' : ($served ? 'served' : 'scheduled')),
            'manual' => $manual,
            'scheduledStart' => $this->fmtTime($s->start_at ?? $s->start_time),
            'scheduledEnd' => $this->fmtTime($s->end_at ?? $s->end_time),
            'clockIn' => $clockedIn ? Carbon::parse($clockedIn)->format('g:i A') : null,
            'clockOut' => $clockedOut ? Carbon::parse($clockedOut)->format('g:i A') : null,
            'hours' => $hours > 0 ? $hours : null,
            'evvVerified' => $clockedIn !== null && ! $manual,
            'hasGps' => $s->clock_in_latitude !== null && $s->clock_in_longitude !== null,
            'tasks' => $tasks,
            'tasksDone' => $tasksDone,
            'tasksTotal' => count($tasks),
            'notes' => $this->notesText($s->visit_notes),
            'dateLabel' => optional($this->visitDate($s))->format('l, F j, Y'),
            'sortKey' => $in ? Carbon::parse($in)->format('H:i') : '99:99',
            // Post-clock-out questionnaire answers (empty until wired).
            'questionnaire' => $this->questionnaireFor($s),
        ];
    }

    /**
     * Format a datetime or "HH:MM[:SS]" time string as "g:i A"; null-safe.
     */
    protected function fmtTime($value): ?string
    {
        if (empty($value)) {
            return null;
        }
        try {
            return Carbon::parse($value)->format('g:i A');
        } catch (\Throwable $e) {
            return is_string($value) ? $value : null;
        }
    }

    /**
     * visit_notes is JSON-cast; normalise it to a readable string.
     */
    protected function notesText($notes): ?string
    {
        if (empty($notes)) {
            return null;
        }
        if (is_string($notes)) {
            return trim($notes) ?: null;
        }
        if (is_array($notes)) {
            $parts = [];
            foreach ($notes as $k => $v) {
                if (is_array($v)) {
                    $v = implode(', ', array_map(fn ($x) => is_scalar($x) ? (string) $x : '', $v));
                }
                if (! is_scalar($v) && $v !== null) {
                    continue;
                }
                $val = trim((string) $v);
                if ($val === '') {
                    continue;
                }
                $parts[] = is_string($k) ? ucfirst(str_replace('_', ' ', $k)).': '.$val : $val;
            }

            return $parts ? implode(' · ', $parts) : null;
        }

        return null;
    }

    /**
     * Six-month strip: whether each month had delivered visits.
     *
     * @return array<int, array{label:string, state:string, note:string}>
     */
    protected function monthCards(Client $client, ?Carbon $selectedMonth = null): array
    {
        $selectedKey = ($selectedMonth ?? Carbon::now())->format('Y-m');
        $cards = [];
        for ($i = -4; $i <= 1; $i++) {
            $m = Carbon::now()->startOfMonth()->addMonths($i);
            $mEnd = $m->copy()->endOfMonth();

            $served = $client->schedules->contains(function ($s) use ($m, $mEnd) {
                $day = $this->visitDate($s);

                return $day && $day->betweenIncluded($m, $mEnd) && $this->isServed($s);
            });

            if ($m->isFuture() && ! $m->isSameMonth(Carbon::now())) {
                $state = 'future';
                $note = '—';
            } elseif ($m->isSameMonth(Carbon::now())) {
                $state = 'current';
                $note = $served ? 'Visits in progress' : 'Awaiting visits';
            } else {
                $state = $served ? 'served' : 'none';
                $note = $served ? 'Services provided' : 'No visits recorded';
            }

            $cards[] = [
                'label' => $m->format('M Y'),
                'state' => $state,
                'note' => $note,
                // Past + current months are viewable; future months are not yet.
                'month' => $m->format('Y-m'),
                'selectable' => ! ($m->isFuture() && ! $m->isSameMonth(Carbon::now())),
                'selected' => $m->format('Y-m') === $selectedKey,
            ];
        }

        return $cards;
    }

    /**
     * Prorated authorized hours for a month, plus a per-authorization breakdown.
     * Iterates each day, finds the authorization in effect (program-aware,
     * overlap-aware), and adds that auth's daily share (monthly hours ÷ days in
     * month). Returns [?float $hours, array $breakdown].
     *
     * @return array{0: float|null, 1: array<int, array<string, mixed>>}
     */
    protected function authorizedHoursForMonth(Client $client, Carbon $month): array
    {
        $daysInMonth = $month->daysInMonth;
        $monthStart = $month->copy()->startOfMonth();
        $program = $client->program_label;

        $total = 0.0;
        $anyAuth = false;
        $byAuth = [];

        for ($i = 0; $i < $daysInMonth; $i++) {
            $day = $monthStart->copy()->addDays($i);
            $auth = $client->authorizationForDate($day);
            if (! $auth) {
                continue;
            }
            // Per-day authorized share for THIS month: DHS = fixed monthly ÷ days,
            // MICH = weekly ÷ 7 (so the month total tracks the actual day count).
            $daily = $auth->dailyAuthorizedHours($month);
            if ($daily === null) {
                continue;
            }

            // Skip days inside a payer-suspension gap — services stopped as of the
            // suspend date, so those days carry no authorized share (calendar-day
            // proration). Matches CareDetail::authorizedHoursForMonth.
            if ($auth->suspendedDaysBetween($day, $day) > 0) {
                continue;
            }

            $anyAuth = true;
            $total += $daily;

            if (! isset($byAuth[$auth->id])) {
                $byAuth[$auth->id] = ['auth' => $auth, 'days' => 0, 'hours' => 0.0];
            }
            $byAuth[$auth->id]['days']++;
            $byAuth[$auth->id]['hours'] += $daily;
        }

        // Earliest-effective authorization reads first in the split.
        usort($byAuth, fn ($x, $y) => (optional($x['auth']->start_date)->timestamp ?? 0)
            <=> (optional($y['auth']->start_date)->timestamp ?? 0));

        $breakdown = array_map(function ($b) use ($program) {
            /** @var CareDetail $a */
            $a = $b['auth'];

            return [
                'ref' => $a->authorization_number ?: $a->authRefForProgram($program),
                'startLabel' => optional($a->start_date)->format('M j'),
                'endLabel' => optional($a->end_date)->format('M j, Y'),
                'days' => $b['days'],
                'hours' => round($b['hours'], 1),
                'monthlyHours' => $a->hours_per_month,
            ];
        }, $byAuth);

        return [$anyAuth ? round($total, 2) : null, $breakdown];
    }

    /**
     * DHS day-count compliance: for each week overlapping the month, compare the
     * served day-count to the required days/week. Days are a flexible COUNT on
     * ANY days (no fixed weekday grid), so a caregiver who misses their usual
     * days but still works the required number that week is fully compliant.
     * Partial edge weeks require only the days that fall inside the month. Future
     * weeks (current month) aren't judged.
     *
     * @return array{0:string,1:string,2:array<int,array<string,mixed>>}
     */
    protected function weeklyDayCompliance(Carbon $month, array $servedDays, int $required, bool $isCurrentMonth): array
    {
        $monthStart = $month->copy()->startOfMonth();
        $monthEnd = $month->copy()->endOfMonth();
        $today = Carbon::now()->startOfDay();
        $servedSet = array_flip(array_map('intval', $servedDays));

        $weeks = [];
        $cursor = $monthStart->copy()->startOfWeek(Carbon::MONDAY);
        while ($cursor->lessThanOrEqualTo($monthEnd)) {
            $wStart = $cursor->copy();
            $wEnd = $cursor->copy()->endOfWeek(Carbon::SUNDAY);

            $daysInMonth = [];
            for ($d = $wStart->copy(); $d->lessThanOrEqualTo($wEnd); $d->addDay()) {
                if ($d->betweenIncluded($monthStart, $monthEnd)) {
                    $daysInMonth[] = (int) $d->day;
                }
            }

            if (count($daysInMonth) > 0) {
                $partial = count($daysInMonth) < 7;
                $req = min($required, count($daysInMonth));
                $servedCount = 0;
                foreach ($daysInMonth as $dm) {
                    if (isset($servedSet[$dm])) {
                        $servedCount++;
                    }
                }

                if ($isCurrentMonth && $wStart->greaterThan($today)) {
                    $state = 'future';
                    $met = null;
                } elseif ($isCurrentMonth && $wEnd->greaterThanOrEqualTo($today)) {
                    $state = 'current';
                    $met = $servedCount >= $req;
                } else {
                    $state = 'past';
                    $met = $servedCount >= $req;
                }

                $weeks[] = [
                    'label' => 'Wk of '.$wStart->format('M j'),
                    'required' => $req,
                    'served' => $servedCount,
                    'met' => $met,
                    'state' => $state,
                    // Weeks split across a month boundary are informational only —
                    // their service may fall in the adjacent month, so they never
                    // fail the month's status on their own.
                    'partial' => $partial,
                ];
            }

            $cursor->addWeek();
        }

        $anyServed = array_sum(array_map(fn ($w) => $w['served'], $weeks)) > 0;
        $anyShort = false;
        foreach ($weeks as $w) {
            if ($w['state'] === 'past' && $w['met'] === false && ! $w['partial']) {
                $anyShort = true;
                break;
            }
        }

        if (! $anyServed) {
            return ['Awaiting wellness check', 'amber', $weeks];
        }
        if ($anyShort) {
            return ['Below required days', 'amber', $weeks];
        }

        return ['Compliant (days met)', 'green', $weeks];
    }

    /**
     * Verified delivered hours between two dates (inclusive) — the figure the
     * billing engine prices. Excludes manual-unverified visits, exactly like the
     * monthly delivered-hours total, so Billing and Compliance never disagree.
     */
    public function deliveredHoursBetween(Client $client, Carbon $start, Carbon $end): float
    {
        $minutes = $client->schedules
            ->filter(function ($s) use ($start, $end) {
                $d = $this->visitDate($s);

                return $d && $d->betweenIncluded($start, $end)
                    && $this->isServed($s) && ! $this->isManualUnverified($s);
            })
            ->sum(fn ($s) => $this->visitMinutes($s));

        return round($minutes / 60, 2);
    }

    protected function isServed($schedule): bool
    {
        return in_array(strtolower((string) $schedule->status), array_map('strtolower', $this->servedStatuses), true)
            || $schedule->actual_clock_in !== null;
    }

    /**
     * A visit staff added by hand (backfill) that hasn't been verified against
     * HHAeXchange yet — shown in the log but excluded from delivered hours.
     */
    protected function isManualUnverified($schedule): bool
    {
        $meta = $schedule->metadata ?? [];
        if (! is_array($meta)) {
            return false;
        }

        return (bool) ($meta['manual_added'] ?? false) && ! ($meta['verified'] ?? false);
    }

    protected function visitDate($schedule): ?Carbon
    {
        $raw = $schedule->date ?? $schedule->start_at ?? $schedule->actual_clock_in;

        return $raw ? Carbon::parse($raw) : null;
    }

    protected function visitMinutes($schedule): int
    {
        $in = $schedule->actual_clock_in ?? $schedule->start_at;
        $out = $schedule->actual_clock_out ?? $schedule->end_at;

        if ($in && $out) {
            return (int) Carbon::parse($in)->diffInMinutes(Carbon::parse($out));
        }

        return 0;
    }
}