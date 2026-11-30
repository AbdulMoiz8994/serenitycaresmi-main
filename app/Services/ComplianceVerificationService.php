<?php

namespace App\Services;

use App\Models\BillingClaimAudit;
use App\Models\Client;

use App\Models\Communication;
use App\Models\ComplianceForm;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * The single source of truth for "is this month's compliance fully verified?".
 *
 * A month only becomes VERIFIED — the gate payroll and billing read — when the
 * program's whole verification cadence is satisfied:
 *   • DHS / monthly  → one wellness check for the month.
 *   • MICH (live-in) → BOTH half-months (1–15 and 16–end) that actually have
 *     authorized service. A half with no authorized service days (auth ended,
 *     suspended, or every day missed) needs no check. So a genuine partial month
 *     can fully verify on a single check, but a normal month with only the 2nd
 *     half checked stays SUBMITTED (not payroll-ready) until the 1st half is done.
 *
 * Authorization coverage is resolved DAY-BY-DAY (via authorizationForDate), the
 * same way the Compliance figures are, so a past month reads its own covering
 * authorization rather than whatever is active today.
 */
class ComplianceVerificationService
{
    /**
     * Recompute (upsert) the month's ComplianceForm from ALL of the client's
     * logged wellness checks for that period, applying the program's full-cadence
     * gate. Idempotent — safe to call on every log / edit / inbound call.
     */
    public function recompute(Client $client, string $period): ComplianceForm
    {
        $program = $client->program_label;
        $wellnessDrivesHours = true; // Ali Sep 28 2026: the compliance call sets the hours for EVERY program (DHS, MICH, live-in); EVV clock-ins never set or block them.

        $month = Carbon::parse($period.'-01')->startOfMonth();

        $assignment = $client->active_assignment;
        $caregiver = $client->primary_caregiver;
        $serviceStart = $assignment?->assigned_since ? Carbon::parse($assignment->assigned_since) : null;

        // Every completed wellness check for this client in this month. Queued AI
        // calls (not yet completed) don't verify anything, so they're excluded.
        $checks = Communication::withoutGlobalScopes()
            ->where('related_type', Client::class)
            ->where('related_id', $client->id)
            ->whereJsonContains('metadata->wellness_call', true)
            ->where('status', '!=', Communication::STATUS_QUEUED)
            ->get()
            ->filter(function ($c) use ($period) {
                $p = $c->metadata['period'] ?? ($c->sent_at ? Carbon::parse($c->sent_at)->format('Y-m') : null);

                return $p === $period;
            });

        $form = ComplianceForm::firstOrNew([
            'client_id' => $client->id,
            'period' => $period,
        ]);
        if (! $form->exists) {
            $form->organization_id = $client->organization_id;
        }
        if ($caregiver) {
            $form->employee_id = $caregiver->id;
        }
        // compliance_forms.employee_id is required: with no caregiver on the case
        // there is nothing to verify or pay, so don't try to create the month
        // (it used to throw and leave the call logged but the month uncleared).
        if (! $form->exists && ! $form->employee_id) {
            return $form;
        }

        // Union of every check's missed days + the half-months they cover.
        $missed = collect();
        $periods = collect();
        foreach ($checks as $c) {
            $missed = $missed->merge(collect($c->metadata['missed_dates'] ?? []));
            $day = $c->sent_at ? Carbon::parse($c->sent_at)->day : 1;
            $periods->push($day <= 15 ? '1-15' : '16-end');
        }
        $merged = $missed
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->unique()
            ->filter(fn ($d) => Str::startsWith($d, $period))
            ->sort()->values()->all();
        $periods = $periods->unique()->sort()->values()->all();

        $form->missed_dates = $merged;
        $form->verification_periods = $periods;

        $missedDayNums = array_map(fn ($d) => (int) Carbon::parse($d)->day, $merged);

        // A reversed month stays intentionally un-verified — it must not re-verify
        // itself off the still-logged wellness checks until it is reopened.
        $fullyVerified = ! $form->isReversed()
            && $this->fullyVerified($program, $client, $month, $serviceStart, $periods, $merged);

        // Authorized (full) and delivered (authorized minus each missed day's share)
        // — resolved day-by-day across the month's covering authorization(s).
        $authorized = $this->authorizedHours($client, $month, $serviceStart, false, []);
        if ($authorized !== null) {
            $form->authorized_hours = $authorized;
            if ($wellnessDrivesHours) {
                $form->delivered_hours = $this->authorizedHours($client, $month, $serviceStart, true, $missedDayNums);
            }
        }

        $form->service_start = $serviceStart;
        $form->status = $fullyVerified
            ? ComplianceForm::STATUS_VERIFIED
            : ComplianceForm::STATUS_SUBMITTED;
        if (! $form->submitted_at) {
            $form->submitted_at = now();
        }

                $form->save();
        $this->syncOpenClaims($client, $month, $form);

        return $form;
    }

    /**
     * Keep an already-prepared claim for this month in step with the compliance
     * call. Editing a call after "Prepare claim" used to leave the board showing
     * the old hours/amount. Unsent MICH claims are rebuilt; anything that can't
     * be rebuilt automatically is flagged for review. Sent claims are never
     * changed — they only get a note that a corrected claim may be needed.
     */
    protected function syncOpenClaims(Client $client, Carbon $month, ComplianceForm $form): void
    {
        try {
            if (! $form->wasRecentlyCreated
                && ! $form->wasChanged(['delivered_hours', 'authorized_hours', 'status', 'missed_dates'])) {
                return;
            }
                        // Pay lines already in a batch keep what they sent; the difference
            // becomes a top-up or an owed item on the payroll desk.
            try {
                app(\App\Services\Payroll\PayrollDeskService::class)->syncLockedForForm($form);
            } catch (\Throwable $e) {
                report($e);
            }

            $open = [
                BillingClaimAudit::BILLING_NOT_READY, BillingClaimAudit::BILLING_READY,
                BillingClaimAudit::BILLING_BLOCKED, BillingClaimAudit::BILLING_DRAFT,
                BillingClaimAudit::BILLING_NEEDS_REVIEW,
            ];
            $claims = BillingClaimAudit::withoutGlobalScopes()
                ->where('client_id', $client->id)
                ->whereDate('billing_period', $month->copy()->startOfMonth()->toDateString())
                ->get();
            if ($claims->isEmpty()) {
                return;
            }
            $verified = $form->status === ComplianceForm::STATUS_VERIFIED;
            $restagedMich = false;
            foreach ($claims as $claim) {
                if (! in_array($claim->billing_status, $open, true)) {
                    if ($claim->billing_status !== BillingClaimAudit::BILLING_VOIDED) {
                        $claim->status_detail = 'The compliance call for this month changed after this claim was sent ('
                            .number_format((float) $form->delivered_hours, 2).' hrs now). A corrected claim may be needed.';
                        $claim->save();
                    }
                    continue;
                }
                if ($claim->program_type === BillingClaimAudit::PROGRAM_MICH && $verified) {
                    if (! $restagedMich) {
                        app(MichClaimStager::class)->stageForClient($client, $month->copy());
                        $restagedMich = true;
                    }
                    continue;
                }
                                $claim->billing_status = BillingClaimAudit::BILLING_BLOCKED;
                $claim->status_detail = $verified
                    ? 'The compliance call for this month changed after this claim was prepared. Prepare it again so the hours and amount match.'
                    : 'This month is no longer cleared. The claim can\'t go out until the compliance call clears it again.';
                $claim->save();
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }


    /**
     * Is the month fully verified for the program's cadence? The gate payroll and
     * the Compliance tab both read. $missedDates are Y-m-d strings.
     *
     * @param  array<int, string>  $verificationPeriods  e.g. ['1-15','16-end']
     * @param  array<int, string>  $missedDates
     */
    public function fullyVerified(
        string $program,
        Client $client,
        Carbon $month,
        ?Carbon $serviceStart,
        array $verificationPeriods,
        array $missedDates
    ): bool {
        // Nothing logged yet → never verified.
        if (empty($verificationPeriods)) {
            return false;
        }

        // DHS / monthly cadence: a single monthly check completes the month.
        if ($program !== 'MICH') {
            return true;
        }

        // MICH live-in: both half-months that carry authorized service must be
        // checked. Halves with no authorized service (auth ended / suspended /
        // fully missed) need no check.
        $missedDayNums = array_map(fn ($d) => (int) Carbon::parse($d)->day, $missedDates);
        $servedDays = $this->servedDayNumbers($client, $month, $serviceStart, $missedDayNums);

        $half1HasService = collect($servedDays)->contains(fn ($d) => $d <= 15);
        $half2HasService = collect($servedDays)->contains(fn ($d) => $d >= 16);

        // No authorized service anywhere this month → a wellness check can't make an
        // empty month "payroll-ready"; there is nothing to pay or verify.
        if (! $half1HasService && ! $half2HasService) {
            return false;
        }

        $has1 = in_array('1-15', $verificationPeriods, true);
        $has2 = in_array('16-end', $verificationPeriods, true);

        $half1ok = $has1 || ! $half1HasService;
        $half2ok = $has2 || ! $half2HasService;

        return $half1ok && $half2ok;
    }

    /**
     * The day-of-month numbers with authorized service this month — resolved
     * per day from the covering authorization, minus suspended days, days before
     * a mid-month service start, and $missedDayNums.
     *
     * @param  array<int, int>  $missedDayNums
     * @return array<int, int>
     */
    protected function servedDayNumbers(Client $client, Carbon $month, ?Carbon $serviceStart, array $missedDayNums): array
    {
        $monthStart = $month->copy()->startOfMonth();
        $days = [];

        // Authorization coverage (start/end window via authorizationForDate) is the
        // source of truth for whether a day carries authorized service — the same
        // basis the Compliance tab's "Authorized this month" figure uses. We do NOT
        // clip by the current caregiver-assignment start: that's the active
        // assignment, which is meaningless for a past month a different caregiver
        // may have covered, and the displayed authorized hours ignore it too.
        for ($i = 0; $i < $month->daysInMonth; $i++) {
            $day = $monthStart->copy()->addDays($i);
            $dnum = (int) $day->day;

            if (in_array($dnum, $missedDayNums, true)) {
                continue;
            }
            $auth = $client->authorizationForDate($day);
            if (! $auth) {
                continue;
            }
            if ($auth->suspendedDaysBetween($day->copy(), $day->copy()) > 0) {
                continue;
            }
            $days[] = $dnum;
        }

        return $days;
    }

    /**
     * Authorized hours for the month, resolved day-by-day across the covering
     * authorization(s) — the same engine the Compliance tab uses. When
     * $subtractMissed is true, each missed day's share is left out (delivered
     * hours); otherwise the full authorized figure is returned. Null when no
     * authorization covers any day of the month.
     *
     * @param  array<int, int>  $missedDayNums
     */
    protected function authorizedHours(Client $client, Carbon $month, ?Carbon $serviceStart, bool $subtractMissed, array $missedDayNums): ?float
    {
        $monthStart = $month->copy()->startOfMonth();
        $total = 0.0;
        $any = false;

        for ($i = 0; $i < $month->daysInMonth; $i++) {
            $day = $monthStart->copy()->addDays($i);
            $dnum = (int) $day->day;

            $auth = $client->authorizationForDate($day);
            if (! $auth) {
                continue;
            }
            if ($auth->suspendedDaysBetween($day->copy(), $day->copy()) > 0) {
                continue;
            }
            $daily = $auth->dailyAuthorizedHours($month);
            if ($daily === null) {
                continue;
            }

            $any = true; // an authorized day exists (counts toward authorized total)

            if ($subtractMissed && in_array($dnum, $missedDayNums, true)) {
                continue; // delivered: this missed day contributes no hours
            }

            $total += $daily;
        }

        return $any ? round($total, 2) : null;
    }
}