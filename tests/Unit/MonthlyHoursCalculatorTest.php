<?php

namespace Tests\Unit;

use App\Models\CareDetail;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * A-to-Z verification of the monthly authorized-hours math for MICH and DHS,
 * exercising the exact production method CareDetail::authorizedHoursForMonth()
 * that both the client chart and payroll now run through. Numbers here are the
 * contract — confirmed with the agency owner.
 */
class MonthlyHoursCalculatorTest extends TestCase
{
    private function mich(float $hoursPerWeek, array $extra = []): CareDetail
    {
        return new CareDetail(array_merge(['hours_per_week' => $hoursPerWeek], $extra));
    }

    private function dhs(float $monthlyHours, array $extra = []): CareDetail
    {
        return new CareDetail(array_merge(['monthly_hours' => $monthlyHours], $extra));
    }

    // ---- MICH: weekly rate ÷ 7 × days-in-month (varies with month length) ----

    public function test_mich_varies_by_month_length(): void
    {
        // 26.25 hrs/week (= 105 units/wk ÷ 4) → 3.75 hrs/day.
        $auth = $this->mich(26.25);

        $this->assertSame(105.0, $auth->authorizedHoursForMonth(Carbon::parse('2026-02-01')));  // 28 days
        $this->assertSame(112.5, $auth->authorizedHoursForMonth(Carbon::parse('2026-04-01')));  // 30 days
        $this->assertSame(116.25, $auth->authorizedHoursForMonth(Carbon::parse('2026-05-01'))); // 31 days
    }

    public function test_mich_mid_month_start_prorates_by_calendar_days(): void
    {
        // Client starts Feb 15 2026 → served Feb 15–28 = 14 days × 3.75 = 52.5.
        $auth = $this->mich(26.25);
        $hours = $auth->authorizedHoursForMonth(Carbon::parse('2026-02-01'), Carbon::parse('2026-02-15'));

        $this->assertSame(52.5, $hours);
    }

    // ---- DHS: flat monthly hours; proportional to days served ----

    public function test_dhs_full_month_is_flat_regardless_of_month_length(): void
    {
        $auth = $this->dhs(60);

        $this->assertSame(60.0, $auth->authorizedHoursForMonth(Carbon::parse('2026-04-01'))); // 30 days
        $this->assertSame(60.0, $auth->authorizedHoursForMonth(Carbon::parse('2026-02-01'))); // 28 days — still 60
    }

    public function test_dhs_mid_month_start_prorates_by_calendar_days(): void
    {
        // 60 hrs/month, start April 16 → 15 of 30 days → 30h.
        $auth = $this->dhs(60);
        $hours = $auth->authorizedHoursForMonth(Carbon::parse('2026-04-01'), Carbon::parse('2026-04-16'));

        $this->assertSame(30.0, $hours);
    }

    public function test_dhs_missed_days_reduce_proportionally(): void
    {
        // 60 hrs/month April (2 hrs/day) with 3 missed days → 27 × 2 = 54h.
        $auth = $this->dhs(60);

        $this->assertSame(54.0, $auth->authorizedHoursForMonth(Carbon::parse('2026-04-01'), null, 3));
    }

    public function test_dhs_daily_rate_times_worked_days_equals_payroll_hours(): void
    {
        // Payroll multiplies the daily rate by worked days from the Time & Task form.
        $auth = $this->dhs(60);
        $daily = $auth->dailyAuthorizedHours(Carbon::parse('2026-04-01')); // 2.0

        $this->assertSame(2.0, $daily);
        $this->assertSame(54.0, round($daily * 27, 2)); // 27 worked days
        $this->assertSame(60.0, round($daily * 30, 2)); // full month
    }

    public function test_authorization_end_date_clips_the_month(): void
    {
        // Auth ends April 10 → only 10 of 30 days served → 20h for a 60/mo DHS auth.
        $auth = $this->dhs(60, ['end_date' => '2026-04-10']);

        $this->assertSame(20.0, $auth->authorizedHoursForMonth(Carbon::parse('2026-04-01')));
    }
}
