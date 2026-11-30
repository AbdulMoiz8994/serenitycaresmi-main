<?php

namespace App\Services;

use App\Models\Client;
use App\Support\BillingRates;
use Carbon\Carbon;

/**
 * Program-aware billing engine. Prices a client's month from verified delivered
 * hours (the same figure Compliance shows) using the rates in Admin Settings.
 *
 * - DHS Home Help: HOURLY. One invoice per calendar month =
 *   verified hours × DHS hourly rate. Delivered as a Home Help invoice → ASW.
 * - MICH / ICO / DAAA: 15-MINUTE UNITS (T1019). TWO claims per month
 *   (1st–15th and 16th–end). Each = delivered hours × 4 units × the MCO's
 *   per-unit rate. A client whose MCO has no rate on file is HELD (missing rate).
 */
class BillingCalculator
{
    public function __construct(protected ClientComplianceService $compliance) {}

    /**
     * @return array<string, mixed>
     */
    public function forClient(Client $client, ?Carbon $month = null): array
    {
        $month = $month ? $month->copy()->startOfMonth() : Carbon::now()->startOfMonth();
        $monthStart = $month->copy()->startOfMonth();
        $monthEnd = $month->copy()->endOfMonth();
        $program = $client->program_label;

        if ($program === 'DHS') {
            return $this->dhs($client, $month, $monthStart, $monthEnd);
        }

        return $this->michLike($client, $program, $month, $monthStart, $monthEnd);
    }

    /**
     * Billable hours for a period. Clients with no EVV source (live-in exempt +
     * DHS Home Help) bill from the wellness-check-verified delivered hours (already
     * prorated for missed days / a partial month) so the invoice matches the chart
     * the moment a check is logged. MICH EVV clients bill from clocked visits.
     * A whole-month period uses the monthly figure directly; a MICH half splits it
     * by its share of calendar days.
     */
    protected function resolvedHours(Client $client, Carbon $start, Carbon $end, Carbon $month): float
    {
        $visitHours = $this->compliance->deliveredHoursBetween($client, $start, $end);

        $wellnessDrivesHours = true; // Ali Sep 28 2026: the compliance call sets the hours for EVERY program (DHS, MICH, live-in); EVV clock-ins never set or block them.
        if (! $wellnessDrivesHours) {
            return $visitHours;
        }

        $form = \App\Models\ComplianceForm::where('client_id', $client->id)
            ->where('period', $month->format('Y-m'))->first();
        if (! $form || empty($form->verification_periods) || $form->delivered_hours === null || $form->isReversed()) {
            return $visitHours; // no (or reversed) wellness check → fall back to visits
        }

        $monthly = (float) $form->delivered_hours;
        $mStart = $month->copy()->startOfMonth();
        $mEnd = $month->copy()->endOfMonth();
        if ($start->isSameDay($mStart) && $end->isSameDay($mEnd)) {
            return $monthly; // whole-month invoice (DHS)
        }

        // A MICH half: add up THAT half's own days — each covered day's authorized
// share, minus the missed / hospital days logged on the compliance calls —
// so a mid-month start or a missed day lands in the right half (not a flat
// calendar-day split of the month).
$missed = array_map(fn ($d) => (int) Carbon::parse($d)->day, (array) ($form->missed_dates ?? []));

return $this->servedSpan($client, $start, $end, $month, $missed)['hours'];
    }

    protected function dhs(Client $client, Carbon $month, Carbon $monthStart, Carbon $monthEnd): array
    {
        $hours = $this->resolvedHours($client, $monthStart, $monthEnd, $month);
        $rate = BillingRates::dhsHourlyRate();
        $amount = round($hours * $rate, 2);

        return [
            'program' => 'DHS',
            'basis' => 'hourly',
            'monthLabel' => $month->format('F Y'),
            'channel' => 'Home Help invoice (Word/PDF) → ASW email',
            'paymentProof' => 'Sigma Portal warrant',
            'missingRate' => false,
            'claims' => [[
                'label' => $month->format('M j').' – '.$monthEnd->format('M j, Y'),
                'hours' => $hours,
                'rate' => $rate,
                'rateLabel' => '$'.number_format($rate, 2).' / hr',
                'amount' => $amount,
            ]],
            'total' => $amount,
        ];
    }

    /**
 * Authorized hours actually served between two dates of a month (covered
 * days only, missed days left out), plus the first/last covered day — the
 * service dates a claim line should carry.
 *
 * @param array<int, int> $missedDayNums
 * @return array{hours: float, from: ?string, to: ?string}
 */
public function servedSpan(Client $client, Carbon $start, Carbon $end, Carbon $month, array $missedDayNums = []): array
{
$mStart = $month->copy()->startOfMonth();
$sum = 0.0;
$from = null;
$to = null;
for ($d = $start->copy()->startOfDay(); $d->lte($end->copy()->startOfDay()); $d->addDay()) {
$a = $client->authorizationForDate($d->copy());
if (! $a || $a->suspendedDaysBetween($d->copy(), $d->copy()) > 0) {
continue;
}
$from ??= $d->toDateString();
$to = $d->toDateString();
$daily = $a->dailyAuthorizedHours($mStart);
if ($daily === null || in_array((int) $d->day, $missedDayNums, true)) {
continue;
}
$sum += $daily;
}

return ['hours' => round($sum, 2), 'from' => $from, 'to' => $to];
}

protected function michLike(Client $client, string $program, Carbon $month, Carbon $monthStart, Carbon $monthEnd): array
{
        $mco = $client->mco_name;
        $rate = BillingRates::unitRateForMco($mco);
        $missing = $rate === null;

        $mid = $month->copy()->day(15);
        $halves = [
            ['label' => $monthStart->format('M j').'–15', 'start' => $monthStart, 'end' => $mid],
            ['label' => $monthStart->format('M').' 16–'.$monthEnd->format('j'), 'start' => $month->copy()->day(16), 'end' => $monthEnd],
        ];

        $claims = [];
        $total = 0.0;
        foreach ($halves as $h) {
            $hours = $this->resolvedHours($client, $h['start'], $h['end'], $month);
$units = (int) round($hours * 4);
// Service dates for the claim line: the half clamped to the days the
// prior authorization actually covers.
$span = $this->servedSpan($client, $h['start'], $h['end'], $month);
            $amount = $missing ? null : round($units * $rate, 2);
            $total += $amount ?? 0;
            $claims[] = [
                'label' => $h['label'],
                'hours' => $hours,
                'units' => $units,
                'rate' => $rate,
                'rateLabel' => $missing ? 'no rate on file' : '$'.number_format($rate, 2).' / unit',
'amount' => $amount,
'from' => $span['from'],
'to' => $span['to'],
];
        }

        return [
            'program' => $program,
            'basis' => 'unit',
            'monthLabel' => $month->format('F Y'),
            'mco' => $mco ?: '—',
            'channel' => '837P / T1019 claim (staged — submission channel pending)',
            'paymentProof' => 'MCO EOB',
            'missingRate' => $missing,
            'claims' => $claims,
            'total' => round($total, 2),
        ];
    }
}