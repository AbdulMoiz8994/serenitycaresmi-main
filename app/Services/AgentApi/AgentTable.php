<?php

namespace App\Services\AgentApi;

use App\Models\Client;
use App\Models\Employee;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * One table of the orchestrator's data contract (agents/datasource.py load_table).
 *
 * Column names are the orchestrator's CSV headers, kept EXACTLY so no agent code changes;
 * the translation from our models happens here. `client_id` / `caregiver_id` are extra
 * columns (names are not unique) — agents ignore columns they do not know.
 */
abstract class AgentTable
{
    /** The table name the orchestrator asks for (GET /api/software/v1/{name}). */
    abstract public function name(): string;

    /** @return array<int,string> documented column order */
    abstract public function columns(): array;

    /** @return array<int,array<string,mixed>> raw rows, before normalisation */
    abstract protected function build(AgentScope $scope): array;

    /**
     * Rows ready to serialise: contract columns only, never null (the orchestrator
     * stringifies values and treats "" as missing).
     *
     * @return array<int,array<string,mixed>>
     */
    public function fetch(AgentScope $scope): array
    {
        $columns = $this->columns();

        return array_map(function (array $row) use ($columns) {
            $out = [];
            foreach ($columns as $column) {
                $value = $row[$column] ?? '';
                $out[$column] = $value === null ? '' : $value;
            }

            return $out;
        }, $this->build($scope));
    }

    /** Clients in the token's organization, narrowed by the agent scope. */
    protected function clients(AgentScope $scope): Builder
    {
        return Client::withoutGlobalScopes()
            ->where('clients.organization_id', $scope->organizationId)
            ->when($scope->locationIds, fn (Builder $q) => $q->whereIn('clients.location_id', $scope->locationIds))
            ->when($scope->clientIds, fn (Builder $q) => $q->whereIn('clients.id', $scope->clientIds));
    }

    /** Caregivers (employees with the Caregiver position) in the token's organization. */
    protected function caregivers(AgentScope $scope): Builder
    {
        return Employee::withoutGlobalScopes()
            ->where('employees.organization_id', $scope->organizationId)
            ->where('employees.position', 'Caregiver')
            ->when($scope->locationIds, fn (Builder $q) => $q->whereIn('employees.location_id', $scope->locationIds));
    }

    protected function clientName(?Client $client): string
    {
        return $client ? trim($client->first_name.' '.$client->last_name) : '';
    }

    protected function caregiverName(?Employee $employee): string
    {
        return $employee ? trim($employee->first_name.' '.$employee->last_name) : '';
    }

    /** The coverage type name is the program the agents branch on ("DHS Home Help", "MICH ICO", "DAAA"). */
    protected function program(?Client $client): string
    {
        return trim((string) ($client?->coverageType?->name ?? ''));
    }

    protected function date(mixed $value): string
    {
        if ($value instanceof CarbonInterface) {
            return $value->toDateString();
        }

        return $value ? substr((string) $value, 0, 10) : '';
    }

    protected function yesNo(bool $value): string
    {
        return $value ? 'yes' : 'no';
    }

    /**
     * Does the caregiver chart hold a MiLogin user ID AND a password? (Only the fact is served in tables; the login itself
     * is only ever handed out by the audited champs-login endpoint.) Checks the raw column, so nothing is decrypted here.
     */
    protected function hasChampsLogin(Employee $e): bool
    {
        return trim((string) ($e->milogin_user_id ?: $e->champs_username)) !== ''
            && trim((string) $e->getRawOriginal('milogin_password')) !== '';
    }
}
