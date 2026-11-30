<?php

namespace App\Services\AgentApi\Tables;

use App\Models\Document;
use App\Models\Employee;
use App\Services\AgentApi\AgentScope;
use App\Services\AgentApi\AgentTable;
use App\Services\DocumentChecklistService;

/**
 * credentials: first_name, last_name, <thing>_expiry…, onboarding_<doc>…
 *
 * CR-09 treats any `*_expiry` column as a dated credential (blank = not tracked) and any
 * `onboarding_*` column as a document that is on file (yes) or missing (no). We derive both
 * from the caregiver's uploaded documents: an expiry comes from the latest `expires_at` of a
 * document whose name/type/category matches, and the onboarding flags come from the same
 * document checklist the caregiver profile shows.
 */
class CredentialsTable extends AgentTable
{
    /** Expiry column => pattern matched against "name type category" of a document. */
    private const EXPIRY_PATTERNS = [
        'tb_test_expiry' => '/\b(tb|tuberculosis)\b/i',
        'cpr_expiry' => '/\bcpr\b/i',
        'annual_training_expiry' => '/training|in-?service/i',
        'license_expiry' => '/licen[sc]e/i',
    ];

    public function __construct(private readonly DocumentChecklistService $checklist) {}

    public function name(): string
    {
        return 'credentials';
    }

    public function columns(): array
    {
        return [
            'caregiver_id', 'first_name', 'last_name',
            'tb_test_expiry', 'cpr_expiry', 'annual_training_expiry', 'license_expiry',
            'onboarding_i9', 'onboarding_w4', 'onboarding_id_card', 'onboarding_ssn',
            'onboarding_direct_deposit', 'onboarding_msa_204',
        ];
    }

    protected function build(AgentScope $scope): array
    {
        return $this->caregivers($scope)
            ->with('documents')
            ->orderBy('employees.id')
            ->get()
            ->map(function (Employee $e) {
                $row = [
                    'caregiver_id' => $e->id,
                    'first_name' => (string) $e->first_name,
                    'last_name' => (string) $e->last_name,
                ];

                foreach (self::EXPIRY_PATTERNS as $column => $pattern) {
                    $row[$column] = $this->latestExpiry($e, $pattern);
                }

                foreach ($this->checklist->forCaregiver($e) as $item) {
                    $row['onboarding_'.$item['key']] = $this->yesNo($item['checked']);
                }

                return $row;
            })
            ->all();
    }

    private function latestExpiry(Employee $employee, string $pattern): string
    {
        $latest = $employee->documents
            ->filter(fn (Document $d) => $d->expires_at
                && preg_match($pattern, trim(($d->name ?? '').' '.($d->type ?? '').' '.($d->category ?? ''))))
            ->max(fn (Document $d) => $d->expires_at->timestamp);

        return $latest ? date('Y-m-d', $latest) : '';
    }
}
