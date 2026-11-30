<?php

namespace App\Services\Evv;

use App\Models\CareDetail;
use App\Models\Client;
use App\Models\Employee;

/**
 * How EVV is measured for a caregiver + client, per program (Ali, Sep 28 2026).
 *
 * - days_per_week Clock in on N days a week, any days (DHS Time & Task default).
 * - weekly_hours  Clock the authorization's weekly hours (MICH / ICO default).
 *                 Weekly hours = weekly units ÷ 4, or a 6-month period total
 *                 (UnitedHealthcare) ÷ the weeks in the authorization. No set
 *                 days: plan 3–5 days a week, never more than 8 hours a day
 *                 unless the office overrides a visit.
 * - day_units     Units on specific weekdays (DAAA / Compass PAs, e.g. Mon 5,
 *                 Thu 5). Each listed weekday is a required day.
 * - set_days      Clock in on specific weekdays (clients with set days).
 * - monthly_hours Legacy: meet the month's hours (kept for existing records).
 *
 * The rule lives on the client's authorization (care detail) and can be changed
 * there per client / insurance. EVV never blocks billing or pay: the monthly
 * compliance call is what confirms days worked; EVV is the required backup.
 */
class EvvRuleService
{
    public const RULES = [
        'days_per_week' => 'Days per week (any days)',
        'weekly_hours' => 'Hours per week (plan 3–5 days, 8 hrs a day max)',
        'set_days' => 'Set days',
        'day_units' => 'Units on set days (DAAA / Compass)',
        'monthly_hours' => 'Monthly hours',
    ];

    public const WEEKDAYS = ['mon' => 'Mon', 'tue' => 'Tue', 'wed' => 'Wed', 'thu' => 'Thu', 'fri' => 'Fri', 'sat' => 'Sat', 'sun' => 'Sun'];

    /** Most hours in one day that count toward an hours plan without an override. */
    public const DAILY_CAP = 8.0;

    public function programFor(?string $assignmentProgram, ?CareDetail $cd, ?Client $client): string
    {
        // The client's authorization is the source of truth; assignment text and
        // coverage type are fallbacks.
        $text = strtoupper(trim((string) ($cd?->program ?: ($assignmentProgram ?: optional(optional($client)->coverageType)->name))));
        $coverage = strtoupper((string) optional(optional($client)->coverageType)->name);
        if (str_contains($text, 'DAAA') || str_contains($text, 'AREA AGENCY') || str_contains($coverage, 'DAAA')) {
            return 'DAAA';
        }
        if (preg_match('/\b(MICH|ICO)\b/', $text)) {
            return 'MICH';
        }

        return 'DHS';
    }

    public function activeCareDetail(Client $client): ?CareDetail
    {
        return $client->careDetails
            ->filter(fn ($cd) => strcasecmp((string) $cd->status, CareDetail::STATUS_ACTIVE) === 0)
            ->sortByDesc(fn ($cd) => (optional($cd->start_date)->timestamp ?? 0) * 100000 + $cd->id)
            ->first();
    }

    public function setDays(?CareDetail $cd): array
    {
        $raw = $cd?->evv_set_days;
        $days = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);

        return array_values(array_intersect(array_keys(self::WEEKDAYS), array_map('strtolower', array_filter($days, 'is_string'))));
    }

    /**
     * Units per weekday for a DAAA-style authorization, e.g. ['mon' => 5, 'thu' => 5].
     *
     * @return array<string, float>
     */
    public function dayUnits(?CareDetail $cd): array
    {
        $raw = $cd?->evv_day_units ?? null;
        $map = is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
        $out = [];
        foreach (array_keys(self::WEEKDAYS) as $d) {
            $u = isset($map[$d]) && is_numeric($map[$d]) ? (float) $map[$d] : 0.0;
            if ($u > 0) {
                $out[$d] = round($u, 2);
            }
        }

        return $out;
    }

    /**
     * Weekly authorized hours for an hours-based plan. A period-total
     * authorization (UnitedHealthcare) is spread over the weeks it covers.
     */
    public function weeklyHours(?CareDetail $cd): ?float
    {
        if (! $cd) {
            return null;
        }
        if ($cd->isPeriodTotalBasis() && $cd->total_units && $cd->start_date && $cd->end_date) {
            $days = max(1, $cd->start_date->copy()->startOfDay()->diffInDays($cd->end_date->copy()->startOfDay()) + 1);

            return round(((float) $cd->total_units / ($days / 7)) / 4, 2);
        }
        if ($cd->hours_per_week !== null && (float) $cd->hours_per_week > 0) {
            return round((float) $cd->hours_per_week, 2);
        }
        if (! $cd->isPeriodTotalBasis() && $cd->total_units) {
            return round((float) $cd->total_units / 4, 2);
        }
        if ($cd->monthly_hours !== null && (float) $cd->monthly_hours > 0) {
            return round((float) $cd->monthly_hours * 12 / 52, 2);
        }

        return null;
    }

    /**
     * Suggested week for an hours plan: 3–5 days, at most 8 hours a day.
     *
     * @return array{days:int, per_day:float}|null
     */
    public function plan(?float $weeklyHours): ?array
    {
        if (! $weeklyHours || $weeklyHours <= 0) {
            return null;
        }
        $k = (int) min(5, max(3, ceil($weeklyHours / self::DAILY_CAP)));
        if ($weeklyHours / $k > self::DAILY_CAP) {
            $k = (int) min(7, ceil($weeklyHours / self::DAILY_CAP));
        }

        return ['days' => $k, 'per_day' => round(min(self::DAILY_CAP, $weeklyHours / $k), 1)];
    }

    /**
     * @return array{rule:string, label:string, days:?int, set_days:array, day_units:array, monthly_hours:?float, weekly_hours:?float, plan:?array, note:?string, default:bool}
     */
    public function ruleFor(?CareDetail $cd, string $program): array
    {
        $chosen = $cd?->evv_rule;
        $dayUnits = $this->dayUnits($cd);
        $default = $program === 'DHS' ? 'days_per_week' : (($program === 'DAAA' && $dayUnits) ? 'day_units' : 'weekly_hours');
        $rule = $chosen ?: $default;
        $days = $cd?->required_days_per_week !== null ? (int) $cd->required_days_per_week : ($cd?->requiredDaysPerWeek());
        $set = $this->setDays($cd);
        $monthly = $cd?->monthly_hours !== null && (float) $cd->monthly_hours > 0
            ? (float) $cd->monthly_hours
            : ($cd?->hours_per_week ? round((float) $cd->hours_per_week * 30 / 7, 1) : null); // same monthly figure the charts use
        $weekly = $this->weeklyHours($cd);
        $note = null;

        if ($rule === 'day_units' && ! $dayUnits) {
            $note = 'Units per day not entered yet';
            $rule = 'weekly_hours';
        }
        if ($rule === 'set_days' && ! $set) {
            $note = 'Set days not picked yet';
            $rule = $days ? 'days_per_week' : 'weekly_hours';
        }
        if ($rule === 'days_per_week' && ! $days) {
            $note = $note ?: 'Required days per week not entered (Time & Task)';
            $rule = 'weekly_hours';
        }
        if ($rule === 'day_units') {
            $set = array_keys($dayUnits);
            $days = count($set);
        }
        if ($rule === 'set_days') {
            $days = count($set);
        }
        $plan = in_array($rule, ['weekly_hours', 'monthly_hours'], true) ? $this->plan($weekly ?? ($monthly ? $monthly * 12 / 52 : null)) : null;
        $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');

        $label = match ($rule) {
            'set_days' => 'Set days: '.implode(', ', array_map(fn ($d) => self::WEEKDAYS[$d], $set)),
            'day_units' => 'Units on set days: '.implode(', ', array_map(fn ($d) => self::WEEKDAYS[$d].' '.$fmt($dayUnits[$d]).'u', $set)),
            'days_per_week' => $days.' day'.($days === 1 ? '' : 's').' a week, any days',
            'weekly_hours' => $weekly ? $fmt($weekly).' hrs a week'.($plan ? ' (plan '.$plan['days'].' days × '.$fmt($plan['per_day']).' hrs)' : '') : 'Hours a week (not entered)',
            default => $monthly ? 'Monthly hours: '.$fmt($monthly).' hrs' : 'Monthly hours (not entered)',
        };

        return ['rule' => $rule, 'label' => $label, 'days' => $days, 'set_days' => $set, 'day_units' => $dayUnits, 'monthly_hours' => $monthly, 'weekly_hours' => $weekly, 'plan' => $plan, 'note' => $note, 'default' => ! $chosen];
    }

    /**
     * EVV is required unless the caregiver is exempt. A live-in caregiver is
     * exempt ONLY once the exemption is approved (ASW for DHS, Case Coordinator
     * for MICH) and not expired.
     *
     * @return array{exempt:bool, label:string, pending:bool}
     */
    public function exemptStatus(?Employee $e, $assignment, ?Client $client): array
    {
        $now = now()->startOfDay();
        $pairStatus = strtolower(trim((string) $assignment?->live_in_exemption));
        // The pair's exemption is the source of truth; the client record is a
        // fallback only when the pair has nothing filed. A caregiver "exempt"
        // flag with no approval on file does NOT count (Ali, Sep 28 2026).
        $approvedAssignment = $pairStatus !== 'denied' && $assignment?->live_in_exemption_approved_at
            && (! $assignment->exemption_renew_at || \Carbon\Carbon::parse($assignment->exemption_renew_at)->gte($now));
        $approvedClient = $pairStatus === '' && ! $assignment?->live_in_exemption_approved_at
            && $client && strcasecmp((string) $client->live_in_exemption_status, 'approved') === 0 && $client->live_in_exemption_approved_at
            && (! $client->live_in_exemption_expires_at || \Carbon\Carbon::parse($client->live_in_exemption_expires_at)->gte($now));

        if ($approvedAssignment || $approvedClient) {
            return ['exempt' => true, 'label' => 'Exempt · live-in exemption approved', 'pending' => false];
        }
        $liveIn = ($assignment?->live_in) || ($e?->live_in) || ($client?->lives_with_caregiver);
        if ($liveIn) {
            return ['exempt' => false, 'label' => 'EVV required · live-in exemption not approved yet', 'pending' => true];
        }

        return ['exempt' => false, 'label' => 'EVV required', 'pending' => false];
    }
}
