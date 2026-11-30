<?php

namespace App\Services\AgentApi\Tables;

use App\Models\BackgroundCheck;
use App\Models\Employee;
use App\Services\AgentApi\AgentScope;
use App\Services\AgentApi\AgentTable;

/**
 * champs_status (DH-07): caregiver_name, program, champs_status, submitted_date, provider_id
 *
 * champs_status is one of none | in_progress | submitted | in_review | active | denied — DH-07 branches on none / denied / active and treats
 * the rest as pending (in_progress = an application exists but has not been submitted to the state).
 * A Provider ID always means "active" (that is how CHAMPS says "approved"); otherwise the status comes
 * from the caregiver profile, then the CHAMPS background-check row. The application id is extra: it is
 * what staff quote to the state when a Provider ID has not appeared after 24–48 business hours.
 */
class ChampsStatusTable extends AgentTable
{
    /** Caregivers who have left do not need chasing. */
    private const LEFT = '/terminat|inactive|resign|separat|former/i';

    public function name(): string
    {
        return 'champs_status';
    }

    public function columns(): array
    {
        return ['caregiver_id', 'caregiver_name', 'program', 'champs_status', 'submitted_date', 'provider_id', 'application_id', 'has_login'];
    }

    protected function build(AgentScope $scope): array
    {
        return $this->caregivers($scope)
            ->with(['backgroundChecks' => fn ($q) => $q->where('type', 'CHAMPS'), 'activeAssignment.client.coverageType'])
            ->orderBy('employees.id')
            ->get()
            ->reject(fn (Employee $e) => preg_match(self::LEFT, (string) $e->status))
            ->map(function (Employee $e) {
                $check = $e->backgroundChecks->first();
                $providerId = (string) ($check?->provider_id ?: $e->champs_provider_id);
                $status = $this->status($e, $check, $providerId);

                return [
                    'caregiver_id' => $e->id,
                    'caregiver_name' => $this->caregiverName($e),
                    'program' => $this->program($e->activeAssignment?->client),
                    'champs_status' => $status,
                    'submitted_date' => $this->date($e->champs_submitted_at
                        ?? (in_array($status, ['submitted', 'in_review'], true) ? $check?->last_run : null)),
                    'provider_id' => $providerId,
                    'application_id' => (string) $e->champs_application_id,
                    'has_login' => $this->yesNo($this->hasChampsLogin($e)),
                ];
            })
            ->values()
            ->all();
    }

    private function status(Employee $e, ?BackgroundCheck $check, string $providerId): string
    {
        if ($providerId !== '') {
            return 'active';
        }

        $profile = strtolower(trim((string) $e->champs_status));
        $checkStatus = strtolower(trim((string) $check?->status));

        foreach ([$profile, $checkStatus] as $text) {
            if ($text === '') {
                continue;
            }
            // "Flagged" is a problem a person has to resolve, which is exactly what DH-07 does with "denied".
            if (preg_match('/denied|reject|flagged/', $text)) {
                return 'denied';
            }
            if (preg_match('/review/', $text)) {
                return 'in_review';
            }
            // Started (an application id exists) but not yet submitted to the state — DH-07 treats it as pending.
            if (preg_match('/progress/', $text)) {
                return 'in_progress';
            }
            // "Pending" and "Enrolling" are the defaults for a caregiver nobody has started — only an application id says otherwise.
            if (preg_match('/submitted/', $text)) {
                return 'submitted';
            }
            if (preg_match('/active|approved|enrolled|clear|on file|exempt/', $text)) {
                return 'active';
            }
        }

        if ($e->champs_submitted_at) {
            return 'submitted';
        }

        return $e->champs_application_id ? 'in_progress' : 'none';
    }
}
