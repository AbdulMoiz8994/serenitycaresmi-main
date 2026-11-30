<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use App\Traits\BelongsToOrganization;

class CareDetail extends Model
{
    use HasFactory, BelongsToOrganization;

    /** Renewal should be started this many days before the authorization expires (EMR protocol). */
    public const RENEWAL_WINDOW_DAYS = 45;

    protected $fillable = [
        'evv_rule', 'evv_set_days',
        'client_id',
        'program',
        'billing_code',
        'authorization_number',
        'service_description',
        'billing_modifier',
        'start_date',
        'end_date',
        'total_units',
        'units_basis',
        'units_per_period',
        'frequency',
        'diagnosis_code',
        'diagnosis_description',
        'units_used',
        'hours_per_week',
        'required_days_per_week',
        'task_schedule',
        'monthly_hours',
        'status',
        'status_changed_at',
        'status_changed_by',
        'status_note',
        'suspended_at',
        'resumed_at',
        'authorized_by',
        'document_id',
        'organization_id',
    ];

    /** Authorization lifecycle statuses. */
    public const STATUS_ACTIVE = 'Active';

    public const STATUS_SUPERSEDED = 'Superseded';

    public const STATUS_SUSPENDED = 'Suspended';

    /** The uploaded source document — signed Time & Task Sheet (DHS) or PA letter (MICH). */
    public function document()
    {
        return $this->belongsTo(Document::class);
    }

    protected $casts = [
        'evv_set_days' => 'array',
        'start_date' => 'date',
        'end_date' => 'date',
        'hours_per_week' => 'float',
        'monthly_hours' => 'float',
        'required_days_per_week' => 'integer',
        'task_schedule' => 'array',
        'status_changed_at' => 'datetime',
        'suspended_at' => 'date',
        'resumed_at' => 'date',
    ];

    /** Units are entered as a total for the whole start..end period (not per week). */
    public const BASIS_PERIOD_TOTAL = 'period_total';

    /** True when total_units is a whole-period total rather than a weekly figure. */
    public function isPeriodTotalBasis(): bool
    {
        return strcasecmp((string) $this->units_basis, self::BASIS_PERIOD_TOTAL) === 0;
    }

    /**
     * Currently suspended = a suspension date has arrived and no resume date has
     * arrived yet. This is the payer "suspended as of X" state (distinct from the
     * manual Superseded/void status); the auth stays the reference authorization.
     */
    public function isCurrentlySuspended(?\Carbon\Carbon $asOf = null): bool
    {
        if (! $this->suspended_at) {
            return false;
        }
        $asOf = ($asOf ?: \Carbon\Carbon::today())->copy()->startOfDay();

        if ($this->suspended_at->copy()->startOfDay()->greaterThan($asOf)) {
            return false; // suspension is in the future
        }

        return ! ($this->resumed_at && $this->resumed_at->copy()->startOfDay()->lessThanOrEqualTo($asOf));
    }

    /**
     * Number of calendar days within [from, to] (inclusive) that fall inside this
     * authorization's suspension gap [suspended_at, resumed_at). resumed_at is
     * exclusive; when it's null the gap runs open-ended. Used to drop suspended
     * days from a month's authorized hours (calendar-day proration).
     */
    public function suspendedDaysBetween(\Carbon\Carbon $from, \Carbon\Carbon $to): int
    {
        if (! $this->suspended_at) {
            return 0;
        }
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();
        $gapStart = $this->suspended_at->copy()->startOfDay();
        // Open-ended when no resume date; otherwise the gap ends the day BEFORE resume.
        $gapEnd = $this->resumed_at ? $this->resumed_at->copy()->startOfDay()->subDay() : $to->copy();

        $lo = $from->greaterThan($gapStart) ? $from : $gapStart;
        $hi = $to->lessThan($gapEnd) ? $to : $gapEnd;

        return $lo->greaterThan($hi) ? 0 : $lo->diffInDays($hi) + 1;
    }

    /** True when this record is the manually-paused (Suspended) one. */
    public function isSuspended(): bool
    {
        return strcasecmp((string) $this->status, self::STATUS_SUSPENDED) === 0;
    }

    /** True when this record has been retired by a newer authorization. */
    public function isSuperseded(): bool
    {
        return strcasecmp((string) $this->status, self::STATUS_SUPERSEDED) === 0;
    }

    /**
     * DHS required service days per week — a flexible COUNT on ANY days, not
     * fixed weekdays. Uses the explicit field if set, otherwise derives it from
     * the task schedule (the most-frequent per-week task's day count). Null when
     * neither is available (e.g. MICH, which is hours-based).
     */
    public function requiredDaysPerWeek(): ?int
    {
        if ($this->required_days_per_week) {
            return (int) $this->required_days_per_week;
        }

        if (is_array($this->task_schedule)) {
            $max = 0;
            foreach ($this->task_schedule as $t) {
                if (($t['unit'] ?? 'week') === 'week') {
                    $max = max($max, (int) round((float) ($t['count'] ?? 0)));
                }
            }

            return $max > 0 ? min($max, 7) : null;
        }

        return null;
    }

    /**
     * Weeks in an average month (365 / 12 / 7). Used to turn a per-week task
     * frequency into monthly occurrences on the DHS Time & Task sheet.
     */
    public const WEEKS_PER_MONTH = 4.345;

    /**
     * Total approved minutes per month across every task on the DHS Time & Task
     * sheet. Each task carries minutes/day and a frequency (per week or per
     * month); this rolls them all up. Returns null when there's no schedule.
     */
    public function getTaskMinutesPerMonthAttribute(): ?int
    {
        if (empty($this->task_schedule) || ! is_array($this->task_schedule)) {
            return null;
        }

        $total = 0.0;
        foreach ($this->task_schedule as $task) {
            $minutes = (float) ($task['minutes_per_day'] ?? 0);
            $count = (float) ($task['count'] ?? 0);
            $unit = $task['unit'] ?? 'week';
            $perMonth = $unit === 'month' ? $count : $count * self::WEEKS_PER_MONTH;
            $total += $minutes * $perMonth;
        }

        return (int) round($total);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    /**
     * Weekly authorized hours. Prefers the stored value, else derives it from
     * 15-minute units: T1019 is billed in 15-min units, so units / 4 = hours/week.
     */
    public function getHoursPerWeekValueAttribute(): ?float
    {
        if ($this->hours_per_week !== null) {
            return round((float) $this->hours_per_week, 2);
        }

        return $this->total_units ? round($this->total_units / 4, 2) : null;
    }

    /** Average hours per day — weekly hours spread across 7 days. */
    public function getHoursPerDayAttribute(): ?float
    {
        $weekly = $this->hours_per_week_value;

        return $weekly !== null ? round($weekly / 7, 2) : null;
    }

    /**
     * Average hours per month. DHS Time & Task carries an explicit monthly total
     * (stored, or summed from the task schedule) — prefer that; otherwise fall
     * back to weekly hours spread over the average 4.345-week month (MICH).
     */
    public function getHoursPerMonthAttribute(): ?float
    {
        if ($this->monthly_hours !== null) {
            return round((float) $this->monthly_hours, 1);
        }

        $taskMinutes = $this->task_minutes_per_month;
        if ($taskMinutes !== null) {
            return round($taskMinutes / 60, 1);
        }

        $weekly = $this->hours_per_week_value;

        return $weekly !== null ? round($weekly * (365 / 12 / 7), 1) : null;
    }

    /**
     * The authorized hours to count for ONE day of a given month.
     *
     * DHS Time & Task carries an explicit monthly total, so a day is that total
     * spread evenly across the month (month total stays fixed regardless of length).
     * MICH is unit/weekly-based: a day is weekly hours ÷ 7, so summing across the
     * month gives weekly ÷ 7 × (days in month) — i.e. the authorized amount grows
     * or shrinks with a 28 / 30 / 31-day month, which is how MICH units accrue.
     */
    public function dailyAuthorizedHours(\Carbon\Carbon $month): ?float
    {
        $daysInMonth = $month->daysInMonth;

        if ($this->monthly_hours !== null) {
            return round((float) $this->monthly_hours / $daysInMonth, 4);
        }

        $taskMinutes = $this->task_minutes_per_month;
        if ($taskMinutes !== null) {
            return round(($taskMinutes / 60) / $daysInMonth, 4);
        }

        // MICH units / weekly rate → daily share is weekly ÷ 7 (day-count driven).
        $weekly = $this->hours_per_week_value;

        return $weekly !== null ? round($weekly / 7, 4) : null;
    }

    /**
     * Authorized service hours for a specific calendar month, with proration —
     * the single figure the chart displays and payroll pays against.
     *
     * hours = daily_rate × days served that month, where "days served" is the
     * calendar month clipped to this authorization's own start/end dates and to
     * an optional service start (a caregiver/client who began mid-month),
     * then reduced by any missed service days. Consequences, confirmed with the
     * agency: a full DHS month equals the flat authorized figure exactly; a
     * mid-month start prorates by calendar days remaining; each missed day
     * removes one day's share; and MICH rises/falls with month length because
     * its daily rate (weekly ÷ 7) is multiplied by the actual day count.
     */
    public function authorizedHoursForMonth(\Carbon\Carbon $month, ?\Carbon\Carbon $serviceStart = null, int $missedDays = 0): ?float
    {
        $daily = $this->dailyAuthorizedHours($month);
        if ($daily === null) {
            return null;
        }

        $firstServed = $month->copy()->startOfMonth();
        foreach ([$serviceStart, $this->start_date] as $lower) {
            if ($lower && $lower->copy()->startOfDay()->greaterThan($firstServed)) {
                $firstServed = $lower->copy()->startOfDay();
            }
        }

        $lastServed = $month->copy()->endOfMonth();
        if ($this->end_date && $this->end_date->copy()->startOfDay()->lessThan($lastServed)) {
            $lastServed = $this->end_date->copy()->startOfDay();
        }

        $servedDays = $firstServed->greaterThan($lastServed)
            ? 0
            : $firstServed->diffInDays($lastServed) + 1; // inclusive

        // A mid-period suspension removes the suspended calendar days from the
        // served window (services stopped as of the suspend date until resume).
        $suspendedDays = $servedDays > 0
            ? $this->suspendedDaysBetween($firstServed, $lastServed)
            : 0;

        $servedDays = (int) max(0, $servedDays - $suspendedDays - max(0, $missedDays));

        return round($daily * $servedDays, 2);
    }

    /**
     * The specific day-of-month numbers actually served this month — inside the
     * authorization window (start/end + a mid-month service start), with suspended
     * days and any $excludeDays (hospital / missed) removed. This is the source of
     * truth the MSA-1904 grid uses so a partial or suspended month only X-marks the
     * days that were really served (e.g. suspended Aug 2 → only Aug 1 is marked).
     *
     * @param  array<int>  $excludeDays  day numbers to leave out (hospital / missed)
     * @return array<int>  day-of-month numbers that were served
     */
    public function servedDaysForMonth(\Carbon\Carbon $month, ?\Carbon\Carbon $serviceStart = null, array $excludeDays = []): array
    {
        $monthStart = $month->copy()->startOfMonth();
        $monthEnd = $month->copy()->endOfMonth();

        $firstServed = $monthStart->copy();
        foreach ([$serviceStart, $this->start_date] as $lower) {
            if ($lower && $lower->copy()->startOfDay()->greaterThan($firstServed)) {
                $firstServed = $lower->copy()->startOfDay();
            }
        }

        $lastServed = $monthEnd->copy();
        if ($this->end_date && $this->end_date->copy()->startOfDay()->lessThan($lastServed)) {
            $lastServed = $this->end_date->copy()->startOfDay();
        }

        if ($firstServed->greaterThan($lastServed)) {
            return [];
        }

        $days = [];
        for ($d = $firstServed->copy(); $d->lessThanOrEqualTo($lastServed); $d->addDay()) {
            if ($d->format('Y-m') !== $month->format('Y-m')) {
                continue;
            }
            $dayNum = (int) $d->day;
            if (in_array($dayNum, $excludeDays, true)) {
                continue;
            }
            // Skip mid-period suspended days (services paused as of the suspend date).
            if ($this->suspendedDaysBetween($d->copy(), $d->copy()) > 0) {
                continue;
            }
            $days[] = $dayNum;
        }

        return $days;
    }

    /** Signed days until expiry: positive = future, negative = already expired, null = no end date. */
    public function getDaysUntilExpiryAttribute(): ?int
    {
        if (! $this->end_date) {
            return null;
        }

        return (int) now()->startOfDay()->diffInDays($this->end_date->copy()->startOfDay(), false);
    }

    public function getIsExpiredAttribute(): bool
    {
        $days = $this->days_until_expiry;

        return $days !== null && $days < 0;
    }

    /** True when the authorization is within the renewal window and not yet expired. */
    public function getNeedsRenewalAttribute(): bool
    {
        $days = $this->days_until_expiry;

        return $days !== null && $days >= 0 && $days <= self::RENEWAL_WINDOW_DAYS;
    }

    /**
     * Live coverage status derived from dates (does not depend on a cron flip).
     * Program-aware when the client relation is loaded; otherwise treats as MICH PA rules.
     */
    public function getEffectiveStatusAttribute(): string
    {
        return $this->effectiveStatusForProgram($this->client?->program_label ?? 'MICH');
    }

    /** Agency registry auth ref — TT-* for DHS Time/Task, PA-* for MICH prior auths. */
    public function authRefForProgram(string $program): string
    {
        $year = $this->start_date?->format('Y') ?? now()->format('Y');

        if ($program === 'DHS') {
            return 'TT-'.$year.'-'.str_pad((string) $this->id, 2, '0', STR_PAD_LEFT);
        }

        return 'PA-'.$year.'-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Display status honoring program rules (mirrors the Authorizations registry).
     * DHS Time/Task never reads "Expired"; overdue DHS reads "Reassessment due".
     */
    public function effectiveStatusForProgram(string $program): string
    {
        // A mid-period (payer) suspension takes precedence over date-based status.
        if ($this->isCurrentlySuspended()) {
            return 'Suspended';
        }

        if ($program === 'DHS') {
            $reassessDate = $this->end_date ?? ($this->start_date?->copy()->addMonths(6));
            if (! $reassessDate) {
                return 'Active';
            }

            $daysToReassess = (int) now()->startOfDay()->diffInDays($reassessDate->copy()->startOfDay(), false);

            if ($daysToReassess <= 0) {
                return 'Reassessment due';
            }
            if ($daysToReassess <= 60) {
                return 'Reassess soon';
            }

            return 'Active';
        }

        if ($program === '—') {
            if ($this->is_expired) {
                return 'Verify program';
            }
            if ($this->needs_renewal) {
                return 'Expiring Soon';
            }

            return 'Active';
        }

        if ($this->is_expired) {
            return 'Expired';
        }

        if ($this->needs_renewal) {
            return 'Expiring Soon';
        }

        return 'Active';
    }
}
