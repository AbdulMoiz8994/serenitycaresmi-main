<?php

namespace App\Support;

/**
 * Default onboarding / enrollment checklist for caregivers. Mirrors the client
 * onboarding-step pattern (per-step status + history). The list is a shipped
 * default for now; it becomes admin-editable later (parallel to OnboardingSteps
 * for clients).
 */
class CaregiverOnboardingSteps
{
    public static function list(): array
    {
        return [
            ['label' => 'Full Application & Policies Signed', 'sub' => 'Application + agency policies initialed'],
            ['label' => 'MSA-204 / CHAMPS Enrollment', 'sub' => 'Enrolled and associated in CHAMPS'],
            ['label' => 'Activated & linked to client', 'sub' => 'Caregiver active and assigned to a client'],
            ['label' => 'Direct Deposit Slip', 'sub' => 'Bank details collected for payroll'],
            ['label' => 'Add to Payroll Portal', 'sub' => 'Set up in AccountantsWorld'],
            ['label' => 'ICHAT background Check', 'sub' => 'State criminal background cleared'],
            ['label' => 'SAM.gov / OIG screening cleared', 'sub' => 'Federal exclusion screening'],
            ['label' => 'Set-up App for Caregiver', 'sub' => 'Mobile app activation issued'],
            ['label' => 'Provide Welcome Packet', 'sub' => 'Welcome / onboarding packet handed off'],
        ];
    }

    public static function labels(): array
    {
        return array_map(fn ($s) => $s['label'], self::list());
    }
}
