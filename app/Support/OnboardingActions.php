<?php

namespace App\Support;

use App\Models\Client;

/**
 * Maps an onboarding / screening step to a contextual action (and to the
 * real-world condition that auto-completes it). Steps are matched by keyword so
 * this keeps working even when the labels are customized per program in
 * Admin Settings.
 */
class OnboardingActions
{
    /**
     * Resolve the contextual action for a step label, or null if the step has no
     * one-click action. Returns an action descriptor used to render a button.
     *
     * @return array{type:string, label:string, route:string}|null
     */
    public static function forLabel(string $label): ?array
    {
        $l = strtolower($label);

        if (str_contains($l, 'eligib')) {
            return ['type' => 'eligibility', 'label' => 'Run eligibility', 'route' => 'clients.eligibility.verify'];
        }

        if (str_contains($l, 'medical needs')) {
            return ['type' => 'fax_medical_needs', 'label' => 'Fax Medical Needs form', 'route' => 'clients.onboarding.fax-medical-needs'];
        }

        if (str_contains($l, 'county')) {
            return ['type' => 'fax_county', 'label' => 'Fax to county', 'route' => 'clients.onboarding.fax-county'];
        }

        if (str_contains($l, 'prior auth')) {
            return ['type' => 'request_pa', 'label' => 'Request PA', 'route' => 'clients.onboarding.request-pa'];
        }

        return null;
    }

    /**
     * Whether the real-world condition for a step is satisfied, so the AI/backend
     * can auto-complete it. Returns null when a step has no automatic condition
     * (it stays fully manual).
     */
    public static function isSatisfied(string $label, Client $client): ?bool
    {
        $l = strtolower($label);

        if (str_contains($l, 'eligib')) {
            return strtolower((string) $client->eligibility_status) === 'active'
                || $client->eligibility_result === 'Eligible';
        }

        if (str_contains($l, 'program determined') || str_contains($l, 'chart created')) {
            return $client->coverage_type_id !== null; // program chosen = chart set up
        }

        if (str_contains($l, 'case coordinator') || str_contains($l, 'coordinator saved') || str_contains($l, 'coordinator identified')) {
            return $client->caseCoordinator() !== null; // coordinator on file
        }

        if (str_contains($l, 'prior auth') || (str_contains($l, 'authorization') && ! str_contains($l, 'live-in'))) {
            $auth = method_exists($client, 'currentAuthorization') ? $client->currentAuthorization() : null;

            return $auth && ! ($auth->is_expired ?? false);
        }

        if (str_contains($l, 'caregiver') && (str_contains($l, 'background') || str_contains($l, 'check'))) {
            $cg = $client->activeCaregiver ?? null;
            if (! $cg && method_exists($client, 'caregiverAssignments')) {
                $assignment = $client->caregiverAssignments()->whereNull('ended_at')->latest('assigned_since')->first();
                $cg = $assignment?->employee;
            }
            if (! $cg) {
                return false;
            }
            $summary = app(\App\Services\CaregiverCheckSummary::class)->overall($cg);

            return str_starts_with($summary, 'all current');
        }

        // Activation is a deliberate human step — completing it is what sets the
        // client Active, so it must never auto-complete (that would be circular).
        if (str_contains($l, 'activated') || str_contains($l, 'services live')) {
            return null;
        }

        return null; // no automatic condition — manual only
    }
}
