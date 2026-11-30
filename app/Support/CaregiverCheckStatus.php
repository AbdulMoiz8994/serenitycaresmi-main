<?php

namespace App\Support;

use App\Models\Employee;

/**
 * One definition of a caregiver's overall background-check status, shared by the
 * agency Background Checks page and the Caregiver Registry so the two can never
 * disagree. Mirrors BackgroundCheckController::buildRow: it weighs all four
 * checks (CHAMPS, ICHAT, SAM.gov, OIG LEIE) with per-check renewal windows —
 * ICHAT 30d, CHAMPS 60d, SAM/OIG 7d — and returns the most urgent state.
 */
class CaregiverCheckStatus
{
    /** Renewal windows in days, per check type. */
    private const WINDOWS = ['CHAMPS' => 60, 'ICHAT' => 30, 'SAM' => 7, 'OIG' => 7];

    /**
     * @return array{key:string,label:string,tone:string}
     *   key:   flagged | overdue | incomplete | expiring | clear
     *   tone:  flag | overdue | progress | due | clear  (drives the row colour)
     */
    public static function overall(Employee $caregiver): array
    {
        $checks = $caregiver->backgroundChecks->keyBy('type');

        $champs = self::evaluate($checks->get('CHAMPS'), 'CHAMPS');
        $ichat  = self::evaluate($checks->get('ICHAT'), 'ICHAT');
        $sam    = self::evaluate($checks->get('SAM'), 'SAM');
        $oig    = self::evaluate($checks->get('OIG'), 'OIG');

        $flagged     = $champs['flag'] || $ichat['flag'] || $sam['flag'] || $oig['flag'];
        $anyExpired  = $champs['expired'] || $ichat['expired'] || $sam['expired'] || $oig['expired'];
        $anyExpiring = $champs['expiring'] || $ichat['expiring'] || $sam['expiring'] || $oig['expiring'];
        // Only CHAMPS/ICHAT gate "incomplete" (association / on-file), same as the
        // agency page; a missing SAM/OIG run does not by itself read as incomplete.
        $incomplete  = $champs['pending'] || $ichat['pending'] || $checks->isEmpty();

        if ($flagged) {
            return ['key' => 'flagged', 'label' => 'Verify — On Hold', 'tone' => 'flag'];
        }
        if ($anyExpired) {
            return ['key' => 'overdue', 'label' => 'Renewal overdue', 'tone' => 'overdue'];
        }
        if ($incomplete) {
            return ['key' => 'incomplete', 'label' => 'Checks incomplete', 'tone' => 'progress'];
        }
        if ($anyExpiring) {
            return ['key' => 'expiring', 'label' => 'Renewal due soon', 'tone' => 'due'];
        }

        return ['key' => 'clear', 'label' => 'All clear', 'tone' => 'clear'];
    }

    /**
     * Per-check booleans, matching the agency page's cell logic.
     *
     * @return array{flag:bool,expired:bool,expiring:bool,pending:bool}
     */
    private static function evaluate($check, string $type): array
    {
        $none = ['flag' => false, 'expired' => false, 'expiring' => false, 'pending' => false];

        if (! $check) {
            // CHAMPS/ICHAT with no record are still awaited (incomplete); SAM/OIG are not.
            return array_merge($none, ['pending' => in_array($type, ['CHAMPS', 'ICHAT'], true)]);
        }

        if ((string) $check->status === 'Flagged') {
            return array_merge($none, ['flag' => true]);
        }

        if ($type === 'CHAMPS') {
            $associated = $check->provider_id
                || in_array((string) $check->status, ['Clear', 'Approved', 'Associated', 'Assoc.'], true);
            if (! $associated) {
                return array_merge($none, ['pending' => true]);
            }
        }

        [$expired, $expiring] = self::expiry($check->next_due, self::WINDOWS[$type] ?? 30);

        return ['flag' => false, 'expired' => $expired, 'expiring' => $expiring, 'pending' => false];
    }

    /** @return array{0:bool,1:bool} [expired, expiring] */
    private static function expiry($nextDue, int $window): array
    {
        if (! $nextDue) {
            return [false, false];
        }

        $days = (int) now()->startOfDay()->diffInDays($nextDue->copy()->startOfDay(), false);

        if ($days < 0) {
            return [true, false];
        }
        if ($days <= $window) {
            return [false, true];
        }

        return [false, false];
    }
}
