<?php

namespace App\Services\Billing;

use App\Models\Client;
use App\Models\ComplianceForm;
use App\Models\Schedule;
use App\Services\VisitReportService;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Decides which clients get a bill for a service month.
 *
 * Rule (Ali, Sep 28 2026): a client is billed for a month when
 *   1. the month's check-in (compliance form) is VERIFIED and not reversed,
 *   2. services were delivered (hours > 0), and
 *   3. an authorization covers the month.
 * "Check-in" here = the monthly compliance form verified by the compliance
 * call — NOT clock-in / clock-out. The compliance call always overrides EVV:
 * hours are the verified form's delivered hours (already net of missed /
 * hospital days). Clocked visits are only a fallback when the form has no
 * delivered hours. EVV never blocks a bill.
 */
class BillingEligibilityScanService
{
public const REASON_WAITING = 'Waiting on compliance call';

    public const REASON_UNVERIFIED = 'Compliance call not done yet';

    public const REASON_REVERSED = 'Compliance month reversed';

    public const REASON_NO_AUTH = 'No active authorization';

    public const REASON_NO_HOURS = 'No hours delivered';

    public function __construct(
        protected VisitReportService $visitReports,
    ) {}

    /**
     * @return Collection<int, array{client: Client, payable_hours: float}>
     */
    public function scanEligibleClients(?int $organizationId, Carbon $period): Collection
    {
        $periodStart = $period->copy()->startOfMonth();
        $periodEnd = $period->copy()->endOfMonth();

        $eligible = collect();

        foreach ($this->candidateClientIds($organizationId, $period) as $clientId) {
            $client = Client::withoutGlobalScopes()
                ->with(['coverageType', 'employees', 'careDetails'])
                ->find($clientId);

            if (! $client || ($organizationId && (int) $client->organization_id !== (int) $organizationId)) {
                continue;
            }

            $hours = $this->billableHours($client, $period);

            if ($hours <= 0 || ! $this->clientHasValidAuthForPeriod($client, $periodStart, $periodEnd)) {
                continue;
            }

            $eligible->push([
                'client' => $client,
                'payable_hours' => $hours,
            ]);
        }

        return $eligible->values();
    }

    public function eligibleCount(?int $organizationId, Carbon $period): int
    {
        return $this->scanEligibleClients($organizationId, $period)->count();
    }

    public function isClientEligible(Client $client, Carbon $period): bool
    {
        return $this->reasonNotBillable($client, $period) === null;
    }

    /**
     * Why a client can't be billed for $period yet, or null when it can.
     */
    public function reasonNotBillable(Client $client, Carbon $period): ?string
    {
        $form = $this->checkInForm($client, $period);

        if (! $form || in_array($form->status, [ComplianceForm::STATUS_DUE, ComplianceForm::STATUS_AWAITING], true)) {
            return self::REASON_WAITING;
        }
        if ($form->isReversed()) {
            return self::REASON_REVERSED;
        }
        if ($form->status !== ComplianceForm::STATUS_VERIFIED) {
            return self::REASON_UNVERIFIED;
        }
        if (! $this->clientHasValidAuthForPeriod($client, $period->copy()->startOfMonth(), $period->copy()->endOfMonth())) {
            return self::REASON_NO_AUTH;
        }
        if ($this->billableHours($client, $period) <= 0) {
            return self::REASON_NO_HOURS;
        }

        return null;
    }

    /**
     * The month's check-in (compliance form). One per client per month; older
     * rows stored the period as Y-m-01, so both spellings are matched. A
     * verified form wins over any other status.
     */
    public function checkInForm(Client $client, Carbon $period): ?ComplianceForm
    {
        $ym = $period->format('Y-m');

        return ComplianceForm::query()
            ->where('client_id', $client->id)
            ->whereIn('period', [$ym, $ym.'-01'])
            ->orderByRaw("CASE WHEN status = ? THEN 0 ELSE 1 END", [ComplianceForm::STATUS_VERIFIED])
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Hours to bill for the month. 0 unless the check-in is verified.
     */
    public function billableHours(Client $client, Carbon $period): float
    {
        $form = $this->checkInForm($client, $period);

        if (! $form || $form->isReversed() || $form->status !== ComplianceForm::STATUS_VERIFIED) {
            return 0.0;
        }

        // The compliance call always wins (Ali, Sep 28 2026): when the verified
        // month carries delivered hours, bill those — even if the caregiver also
        // clocked in and out. Clock-in / clock-out (EVV) is only a fallback when
        // the form has no delivered hours, and it never blocks a bill.
        // DAAA / Compass: units on named weekdays; hospital / not-served days come off.
        $daaa = $this->daaaUnitsHours($client, $period, $form);
        if ($daaa !== null) {
            return $daaa;
        }

        $delivered = $form->delivered_hours !== null ? (float) $form->delivered_hours : null;

        if ($delivered !== null && $delivered > 0) {
            return round($delivered, 2);
        }

        $visits = $this->payableHoursForClient($client, $period->copy()->startOfMonth(), $period->copy()->endOfMonth());

        if ($visits > 0) {
            return round($visits, 2);
        }

        // No delivered hours on the verified form and no clean clocked visits: nothing to bill.
        return 0.0;
    }

    /**
     * Hours for a DAAA authorization that lists units on specific weekdays
     * (e.g. Mon 5, Thu 5): every such day in the month inside the authorization,
     * minus days the compliance call marks as hospital / not served. Null when
     * the client isn't DAAA or no day units are entered.
     */
    protected function daaaUnitsHours(Client $client, Carbon $period, ComplianceForm $form): ?float
    {
        $rules = app(\App\Services\Evv\EvvRuleService::class);
        $cd = $rules->activeCareDetail($client);
        if (! $cd || $rules->programFor(null, $cd, $client) !== 'DAAA') {
            return null;
        }
        $map = $rules->dayUnits($cd);
        if (! $map) {
            return null;
        }
        $keys = array_keys(\App\Services\Evv\EvvRuleService::WEEKDAYS);
        $excused = [];
        foreach ((array) $form->missed_dates as $d) {
            try {
                $excused[Carbon::parse($d)->toDateString()] = true;
            } catch (\Throwable) {
            }
        }
        foreach ((array) $form->days as $row) {
            if (is_array($row) && ! empty($row['date']) && in_array(strtolower(trim((string) ($row['state'] ?? ''))), ['excluded', 'hospital', 'hospitalized', 'facility', 'nursing', 'missed', 'not worked', 'not_worked'], true)) {
                $excused[substr((string) $row['date'], 0, 10)] = true;
            }
        }
        $start = $period->copy()->startOfMonth();
        $end = $period->copy()->endOfMonth()->startOfDay();
        if ($cd->start_date && $cd->start_date->copy()->startOfDay()->gt($start)) {
            $start = $cd->start_date->copy()->startOfDay();
        }
        if ($cd->end_date && $cd->end_date->copy()->startOfDay()->lt($end)) {
            $end = $cd->end_date->copy()->startOfDay();
        }
        $units = 0.0;
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            $k = $keys[$d->dayOfWeekIso - 1];
            if (isset($map[$k]) && ! isset($excused[$d->toDateString()])) {
                $units += $map[$k];
            }
        }

        return round($units / 4, 2);
    }

    public function clientHasValidAuthForPeriod(Client $client, Carbon $periodStart, Carbon $periodEnd): bool
    {
        $auth = $client->currentAuthorization();

        if (! $auth) {
            return false;
        }

        if ($auth->start_date && $auth->start_date->copy()->startOfDay()->gt($periodEnd)) {
            return false;
        }

        // DHS Time/Task: reassessment dates never block billing eligibility.
        if ($client->program_label === 'DHS') {
            return true;
        }

        if (! $auth->end_date) {
            return false;
        }

        // Authorization must cover at least part of the billed service month.
        if ($auth->end_date->copy()->startOfDay()->lt($periodStart)) {
            return false;
        }

        return true;
    }

    /**
     * Clients worth checking for the month: anyone with a verified check-in,
     * plus anyone with completed visits (so a verified month is never missed).
     *
     * @return Collection<int, int>
     */
    protected function candidateClientIds(?int $organizationId, Carbon $period): Collection
    {
        $periodStart = $period->copy()->startOfMonth();
        $periodEnd = $period->copy()->endOfMonth();
        $ym = $period->format('Y-m');

        $fromCheckIns = ComplianceForm::query()
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))
            ->whereIn('period', [$ym, $ym.'-01'])
            ->where('status', ComplianceForm::STATUS_VERIFIED)
            ->whereNull('reversed_at')
            ->pluck('client_id');

        $fromVisits = Schedule::withoutGlobalScopes()
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId))
            ->whereBetween('date', [$periodStart->toDateString(), $periodEnd->toDateString()])
            ->whereIn('status', [Schedule::STATUS_COMPLETED, 'Verified', 'completed'])
            ->distinct()
            ->pluck('client_id');

        return $fromCheckIns->merge($fromVisits)->filter()->map(fn ($id) => (int) $id)->unique()->values();
    }

    protected function payableHoursForClient(Client $client, Carbon $periodStart, Carbon $periodEnd): float
    {
        return $this->visitReports->payableHours(
            $client->organization_id,
            $periodStart->toDateString(),
            $periodEnd->toDateString(),
            $client->id,
        );
    }
}
