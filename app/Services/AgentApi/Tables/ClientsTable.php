<?php

namespace App\Services\AgentApi\Tables;

use App\Models\Client;
use App\Services\AgentApi\AgentScope;
use App\Services\AgentApi\AgentTable;
use App\Services\DocumentChecklistService;

/** clients: client_name, status, program, eligibility_verified, intake_docs_complete */
class ClientsTable extends AgentTable
{
    public function __construct(private readonly DocumentChecklistService $checklist) {}

    public function name(): string
    {
        return 'clients';
    }

    public function columns(): array
    {
        return ['client_id', 'client_name', 'status', 'program', 'eligibility_verified', 'intake_docs_complete'];
    }

    protected function build(AgentScope $scope): array
    {
        return $this->clients($scope)
            ->with(['coverageType', 'statusRecord', 'documents'])
            ->orderBy('clients.id')
            ->get()
            ->filter(fn (Client $c) => $scope->allowsProgram($this->program($c)))
            ->map(fn (Client $c) => [
                'client_id' => $c->id,
                'client_name' => $this->clientName($c),
                'status' => $c->current_status_name,
                'program' => $this->program($c),
                'eligibility_verified' => $this->yesNo($c->eligibility_verified_date !== null),
                'intake_docs_complete' => $this->yesNo($this->checklist->summary($this->checklist->forClient($c))['complete']),
            ])
            ->values()
            ->all();
    }
}
