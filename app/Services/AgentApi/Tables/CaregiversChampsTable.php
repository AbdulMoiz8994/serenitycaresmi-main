<?php

namespace App\Services\AgentApi\Tables;

use App\Models\Employee;
use App\Services\AgentApi\AgentScope;
use App\Services\AgentApi\AgentTable;

/**
 * caregivers_champs: caregiver_name, champs_provider_id, champs_checked_date
 *
 * DH-06's rule is "a caregiver is CHAMPS-cleared only when a Provider ID is on file", so the
 * id comes from the CHAMPS background-check row, falling back to the id on the caregiver profile.
 */
class CaregiversChampsTable extends AgentTable
{
    public function name(): string
    {
        return 'caregivers_champs';
    }

    public function columns(): array
    {
        return ['caregiver_id', 'caregiver_name', 'champs_provider_id', 'champs_checked_date'];
    }

    protected function build(AgentScope $scope): array
    {
        return $this->caregivers($scope)
            ->with(['backgroundChecks' => fn ($q) => $q->where('type', 'CHAMPS')])
            ->orderBy('employees.id')
            ->get()
            ->map(function (Employee $e) {
                $check = $e->backgroundChecks->first();

                return [
                    'caregiver_id' => $e->id,
                    'caregiver_name' => $this->caregiverName($e),
                    'champs_provider_id' => (string) ($check?->provider_id ?: $e->champs_provider_id),
                    'champs_checked_date' => $this->date($check?->last_run),
                ];
            })
            ->all();
    }
}
