<?php

namespace App\Support;

use App\Models\Employee;

class CaregiverRegistryMetrics
{
    /**
     * @return array{
     *     status: string,
     *     checks_expiring: bool,
     *     checks_flagged: bool,
     *     compliance_missing: bool,
     *     program: string,
     *     type: string,
     *     live_in: bool
     * }
     */
    public static function rowFlags(Employee $caregiver): array
    {
        // Single, shared definition of the caregiver's check status — the same one
        // the agency Background Checks page uses — so the two pages never disagree.
        $check = CaregiverCheckStatus::overall($caregiver);

        $assignment = $caregiver->assignments->firstWhere('status', 'Active') ?? $caregiver->assignments->first();

        return [
            'status' => CaregiverStatus::normalize($caregiver),
            'check_label' => $check['label'],
            'check_tone' => $check['tone'],
            'checks_expiring' => $check['key'] === 'expiring',
            'checks_overdue' => $check['key'] === 'overdue',
            'checks_flagged' => $check['key'] === 'flagged',
            'checks_incomplete' => $check['key'] === 'incomplete',
            'compliance_missing' => $caregiver->complianceForms
                ->where('period', now()->format('Y-m'))
                ->whereIn('status', ['Due', 'Awaiting'])
                ->isNotEmpty(),
            'program' => (string) ($assignment->program ?? 'MICH'),
            // Family only when the type is explicitly a family relationship;
            // a blank type is agency-sourced. Matches the Workforce/Census
            // definition so the "% family" figure agrees across pages (was
            // defaulting blank types to Family, which read as ~96% family).
            'type' => (stripos((string) ($caregiver->caregiver_type ?? ''), 'family') !== false) ? 'Family' : 'Agency',
            'live_in' => (bool) $caregiver->live_in,
            'visits_expiring' => self::visitsExpiring($caregiver),
        ];
    }

    /**
     * True when the caregiver has a visit scheduled in the next 14 days.
     */
    public static function visitsExpiring(Employee $caregiver): bool
    {
        if (! $caregiver->relationLoaded('schedules')) {
            return false;
        }

        $from = now()->startOfDay();
        $until = now()->addDays(14)->endOfDay();

        return $caregiver->schedules->contains(function ($schedule) use ($from, $until) {
            $date = $schedule->date ?? $schedule->start_at;
            if (! $date) {
                return false;
            }
            $status = (string) ($schedule->status ?? '');

            return $date->between($from, $until)
                && in_array($status, ['Scheduled', 'Clocked In', 'In-Progress'], true);
        });
    }

    /**
     * @param  iterable<int, array<string, mixed>>  $rows
     * @return array<string, int>
     */
    public static function filterCounts(iterable $rows): array
    {
        $counts = [
            'total' => 0,
            'active' => 0,
            'pending' => 0,
            'on_hold' => 0,
            'checks_expiring' => 0,
            'checks_flagged' => 0,
            'compliance_missing' => 0,
        ];

        foreach ($rows as $row) {
            $counts['total']++;

            match ($row['status'] ?? '') {
                'Active' => $counts['active']++,
                'Pending' => $counts['pending']++,
                'On Hold' => $counts['on_hold']++,
                default => null,
            };
            if ($row['checks_expiring'] ?? false) {
                $counts['checks_expiring']++;
            }
            if ($row['checks_flagged'] ?? false) {
                $counts['checks_flagged']++;
            }
            if ($row['compliance_missing'] ?? false) {
                $counts['compliance_missing']++;
            }
        }

        return $counts;
    }
}
