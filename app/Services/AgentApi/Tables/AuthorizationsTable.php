<?php

namespace App\Services\AgentApi\Tables;

use App\Models\CareDetail;
use App\Services\AgentApi\AgentScope;
use App\Services\AgentApi\AgentTable;
use Illuminate\Database\Eloquent\Builder;

/**
 * authorizations: client_name, program, pa_start, pa_end, approval_date
 * (+ the unit/PA fields EN-07 reads: pa_number, service_code, member_id, health_plan,
 *  units_authorized, units_used)
 *
 * One row per authorization (CareDetail). DHS Home Help rows carry a reassessment date
 * in `pa_end`, not an expiry — the agent already branches on the program name.
 */
class AuthorizationsTable extends AgentTable
{
    public function name(): string
    {
        return 'authorizations';
    }

    public function columns(): array
    {
        return [
            'client_id', 'client_name', 'program', 'pa_number', 'pa_start', 'pa_end', 'approval_date',
            'service_code', 'member_id', 'health_plan', 'units_authorized', 'units_used', 'status',
        ];
    }

    protected function build(AgentScope $scope): array
    {
        $clientIds = $this->clients($scope)->pluck('clients.id');

        return CareDetail::withoutGlobalScopes()
            ->where('organization_id', $scope->organizationId)
            ->whereIn('client_id', $clientIds)
            ->with('client.coverageType')
            ->orderBy('client_id')
            ->orderByDesc('end_date')
            ->get()
            ->filter(fn (CareDetail $a) => $a->client && $scope->allowsProgram($this->program($a->client)))
            ->map(function (CareDetail $a) {
                $program = $this->program($a->client);
                $isDhs = $a->client->program_label === 'DHS';

                return [
                    'client_id' => $a->client_id,
                    'client_name' => $this->clientName($a->client),
                    'program' => $program,
                    'pa_number' => $a->authRefForProgram($a->client->program_label),
                    // DHS Home Help has no PA expiry (its end date is the 6-month reassessment, see
                    // the `reassessments` table). Ali's sample leaves DHS pa_start/pa_end blank, and
                    // the agents read a past pa_end as EXPIRED => URGENT => billing HOLD.
                    'pa_start' => $isDhs ? '' : $this->date($a->start_date),
                    'pa_end' => $isDhs ? '' : $this->date($a->end_date),
                    // We do not store a separate approval date; the app itself dates the DHS
                    // 6-month reassessment from start_date (CareDetail::effectiveStatusForProgram).
                    'approval_date' => $this->date($a->start_date),
                    'service_code' => (string) $a->billing_code,
                    'member_id' => (string) $a->client->member_id,
                    'health_plan' => (string) $a->client->mco_name,
                    'units_authorized' => $a->total_units,
                    'units_used' => $a->units_used,
                    'status' => $a->effective_status,
                ];
            })
            ->values()
            ->all();
    }
}
