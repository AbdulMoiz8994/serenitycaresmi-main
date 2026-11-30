<?php

namespace App\Services\AgentApi\Tables;

use App\Models\Employee;
use App\Services\AgentApi\AgentScope;
use App\Services\AgentApi\AgentTable;

/** caregivers: caregiver_name, active, assigned_client, start_date */
class CaregiversTable extends AgentTable
{
    public function name(): string
    {
        return 'caregivers';
    }

    public function columns(): array
    {
        return ['caregiver_id', 'caregiver_name', 'active', 'assigned_client', 'start_date', 'champs_provider_id'];
    }

    protected function build(AgentScope $scope): array
    {
        return $this->caregivers($scope)
            ->with(['activeAssignment.client'])
            ->orderBy('employees.id')
            ->get()
            ->map(fn (Employee $e) => [
                'caregiver_id' => $e->id,
                'caregiver_name' => $this->caregiverName($e),
                'active' => $this->yesNo(strcasecmp((string) $e->status, 'Active') === 0),
                'assigned_client' => $this->clientName($e->activeAssignment?->client),
                'start_date' => $this->date($e->hire_date),
                'champs_provider_id' => (string) $e->champs_provider_id,
            ])
            ->all();
    }
}
