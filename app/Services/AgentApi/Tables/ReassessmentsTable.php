<?php

namespace App\Services\AgentApi\Tables;

use App\Models\CareDetail;
use App\Services\AgentApi\AgentScope;
use App\Services\AgentApi\AgentTable;

/**
 * reassessments: client_name, program, last_assessment_date, reassessment_due
 *
 * DHS Home Help is Time/Task: service never expires, the authorization is re-assessed every
 * 6 months. This is where that date lives for the agents (see AuthorizationsTable, which leaves
 * DHS PA dates blank so the expiry logic does not read a reassessment as an expired PA).
 * One row per DHS client, from their latest authorization.
 */
class ReassessmentsTable extends AgentTable
{
    public function name(): string
    {
        return 'reassessments';
    }

    public function columns(): array
    {
        return ['client_id', 'client_name', 'program', 'last_assessment_date', 'reassessment_due'];
    }

    protected function build(AgentScope $scope): array
    {
        $clientIds = $this->clients($scope)->pluck('clients.id');

        return CareDetail::withoutGlobalScopes()
            ->where('organization_id', $scope->organizationId)
            ->whereIn('client_id', $clientIds)
            ->with('client.coverageType')
            ->orderByDesc('end_date')
            ->get()
            ->filter(fn (CareDetail $a) => $a->client
                && $a->client->program_label === 'DHS'
                && $scope->allowsProgram($this->program($a->client)))
            ->unique('client_id')
            ->sortBy('client_id')
            ->map(fn (CareDetail $a) => [
                'client_id' => $a->client_id,
                'client_name' => $this->clientName($a->client),
                'program' => $this->program($a->client),
                'last_assessment_date' => $this->date($a->start_date),
                'reassessment_due' => $this->date($a->end_date ?? $a->start_date?->copy()->addMonths(6)),
            ])
            ->values()
            ->all();
    }
}
