<?php

namespace App\Services\AgentApi\Tables;

use App\Models\CaregiverAssignment;
use App\Services\AgentApi\AgentScope;
use App\Services\AgentApi\AgentTable;

/**
 * provider_linkage (DH-03): caregiver_name, client_name, program, provider_id,
 *                           champs_association_date, case_start_date
 *
 * One row per active caregiver ↔ client assignment. DH-03 pays from the LATER of the case start and the
 * CHAMPS association date, so both dates are served exactly as stored.
 */
class ProviderLinkageTable extends AgentTable
{
    public function name(): string
    {
        return 'provider_linkage';
    }

    public function columns(): array
    {
        return ['caregiver_id', 'client_id', 'caregiver_name', 'client_name', 'program', 'provider_id', 'champs_association_date', 'case_start_date'];
    }

    protected function build(AgentScope $scope): array
    {
        $clients = $this->clients($scope)->with('coverageType')->get()
            ->filter(fn ($c) => $scope->allowsProgram($this->program($c)))
            ->keyBy('id');
        $caregivers = $this->caregivers($scope)->with(['backgroundChecks' => fn ($q) => $q->where('type', 'CHAMPS')])->get()->keyBy('id');

        return CaregiverAssignment::query()
            ->where('status', 'Active')
            ->whereIn('client_id', $clients->keys())
            ->whereIn('employee_id', $caregivers->keys())
            ->orderBy('id')
            ->get()
            ->map(function (CaregiverAssignment $a) use ($clients, $caregivers) {
                $caregiver = $caregivers[$a->employee_id];
                $client = $clients[$a->client_id];

                return [
                    'caregiver_id' => $caregiver->id,
                    'client_id' => $client->id,
                    'caregiver_name' => $this->caregiverName($caregiver),
                    'client_name' => $this->clientName($client),
                    'program' => $this->program($client),
                    'provider_id' => (string) ($caregiver->backgroundChecks->first()?->provider_id ?: $caregiver->champs_provider_id),
                    'champs_association_date' => $this->date($caregiver->champs_association_date),
                    'case_start_date' => $this->date($a->assigned_since),
                ];
            })
            ->all();
    }
}
