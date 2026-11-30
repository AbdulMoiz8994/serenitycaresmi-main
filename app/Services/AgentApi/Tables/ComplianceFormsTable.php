<?php

namespace App\Services\AgentApi\Tables;

use App\Models\ComplianceForm;
use App\Services\AgentApi\AgentScope;
use App\Services\AgentApi\AgentTable;

/**
 * compliance_forms: client_name, program, period, form_received_date, due_day
 *
 * The caregiver's monthly certification. `form_received_date` is only set once the form
 * is Submitted/Verified — an empty value is what makes CP-08 block billing. Last 12 months.
 */
class ComplianceFormsTable extends AgentTable
{
    /** CP-08's pre-bill gate expects the form by the 10th of the following month. */
    private const DUE_DAY = 10;

    public function name(): string
    {
        return 'compliance_forms';
    }

    public function columns(): array
    {
        return ['client_id', 'caregiver_id', 'client_name', 'program', 'period', 'form_received_date', 'due_day', 'status'];
    }

    protected function build(AgentScope $scope): array
    {
        $clientIds = $this->clients($scope)->pluck('clients.id');

        return ComplianceForm::query()
            ->where('organization_id', $scope->organizationId)
            ->whereIn('client_id', $clientIds)
            ->where('period', '>=', now()->subMonths(12)->format('Y-m'))
            ->with('client.coverageType')
            ->orderBy('period')
            ->orderBy('client_id')
            ->get()
            ->filter(fn (ComplianceForm $f) => $f->client && $scope->allowsProgram($this->program($f->client)))
            ->map(function (ComplianceForm $f) {
                $received = in_array($f->status, [ComplianceForm::STATUS_SUBMITTED, ComplianceForm::STATUS_VERIFIED], true);

                return [
                    'client_id' => $f->client_id,
                    'caregiver_id' => $f->employee_id,
                    'client_name' => $this->clientName($f->client),
                    'program' => $this->program($f->client),
                    'period' => $f->period,
                    'form_received_date' => $received ? $this->date($f->submitted_at ?? $f->updated_at) : '',
                    'due_day' => self::DUE_DAY,
                    'status' => $f->status,
                ];
            })
            ->values()
            ->all();
    }
}
