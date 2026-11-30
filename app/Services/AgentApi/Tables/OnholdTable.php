<?php

namespace App\Services\AgentApi\Tables;

use App\Models\Client;
use App\Services\AgentApi\AgentScope;
use App\Services\AgentApi\AgentTable;
use Illuminate\Database\Eloquent\Builder;

/**
 * onhold: client_name, program, status, on_hold_since, reason
 *
 * Only clients currently on hold are returned (the agent ignores everything else).
 * `on_hold_since` is when the client entered the status; `reason` is the reason recorded
 * on that status change.
 */
class OnholdTable extends AgentTable
{
    public function name(): string
    {
        return 'onhold';
    }

    public function columns(): array
    {
        return ['client_id', 'client_name', 'program', 'status', 'on_hold_since', 'reason'];
    }

    protected function build(AgentScope $scope): array
    {
        return $this->clients($scope)
            ->where(function (Builder $q) {
                $q->where('clients.status', 'like', '%hold%')
                    ->orWhereHas('statusRecord', fn (Builder $s) => $s->where('name', 'like', '%hold%'));
            })
            ->with(['coverageType', 'statusRecord', 'statusHistories'])
            ->orderBy('clients.id')
            ->get()
            ->filter(fn (Client $c) => $scope->allowsProgram($this->program($c)))
            ->map(function (Client $c) {
                $status = $c->current_status_name;
                $entry = $c->statusHistories->firstWhere('to_status', $status);

                return [
                    'client_id' => $c->id,
                    'client_name' => $this->clientName($c),
                    'program' => $this->program($c),
                    'status' => $status,
                    'on_hold_since' => $this->date($c->current_status_since),
                    'reason' => (string) ($entry?->reason ?? ''),
                ];
            })
            ->values()
            ->all();
    }
}
