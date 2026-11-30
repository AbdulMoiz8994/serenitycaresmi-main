<?php

namespace App\Services\AgentApi\Tables;

use App\Models\Document;
use App\Models\Employee;
use App\Services\AgentApi\AgentScope;
use App\Services\AgentApi\AgentTable;

/** caregivers_ichat: caregiver_name, active, ichat_last_date, ichat_pdf_on_file */
class CaregiversIchatTable extends AgentTable
{
    public function name(): string
    {
        return 'caregivers_ichat';
    }

    public function columns(): array
    {
        return ['caregiver_id', 'caregiver_name', 'active', 'ichat_last_date', 'ichat_pdf_on_file'];
    }

    protected function build(AgentScope $scope): array
    {
        return $this->caregivers($scope)
            ->with(['backgroundChecks' => fn ($q) => $q->where('type', 'ICHAT'), 'documents'])
            ->orderBy('employees.id')
            ->get()
            ->map(function (Employee $e) {
                $check = $e->backgroundChecks->first();
                $pdf = $e->documents->contains(fn (Document $d) => (bool) preg_match(
                    '/ichat/i',
                    trim(($d->name ?? '').' '.($d->type ?? '').' '.($d->category ?? ''))
                ));

                return [
                    'caregiver_id' => $e->id,
                    'caregiver_name' => $this->caregiverName($e),
                    'active' => $this->yesNo(strcasecmp((string) $e->status, 'Active') === 0),
                    'ichat_last_date' => $this->date($check?->last_run),
                    'ichat_pdf_on_file' => $this->yesNo($pdf),
                ];
            })
            ->all();
    }
}
