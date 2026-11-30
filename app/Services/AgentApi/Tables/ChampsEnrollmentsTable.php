<?php

namespace App\Services\AgentApi\Tables;

use App\Models\Employee;
use App\Services\AgentApi\AgentScope;
use App\Services\AgentApi\AgentTable;
use App\Services\DocumentChecklistService;
use App\Support\PhoneNumber;

/**
 * champs_enrollments (DH-07 enrollment driver): the caregivers whose CHAMPS enrollment has not been
 * started, and whether the agent may start it.
 *
 *   caregiver_id, caregiver_name, ready, missing, first_name, last_name, dob, email, address, zip,
 *   phone, county, client_name, msa_204, has_login
 *
 * Staff enroll a caregiver on their behalf only because the caregiver signed the MSA-204 authorization,
 * so `ready` is "yes" only when that form is on file, the chart holds the caregiver's MiLogin user ID + password
 * (`has_login`), AND every field the application needs is present.
 * Personal details are served ONLY for ready rows; everyone else gets just their name and what is missing.
 * The full SSN is never stored in this app and is not served — it comes from the agents' own secret.
 */
class ChampsEnrollmentsTable extends AgentTable
{
    private const LEFT = '/terminat|inactive|resign|separat|former/i';

    public function __construct(private readonly DocumentChecklistService $checklist) {}

    public function name(): string
    {
        return 'champs_enrollments';
    }

    public function columns(): array
    {
        return ['caregiver_id', 'caregiver_name', 'ready', 'missing', 'first_name', 'last_name', 'dob', 'email', 'address', 'zip', 'phone', 'county', 'client_name', 'msa_204', 'has_login'];
    }

    protected function build(AgentScope $scope): array
    {
        return $this->caregivers($scope)
            ->with(['backgroundChecks' => fn ($q) => $q->where('type', 'CHAMPS'), 'activeAssignment.client', 'documents'])
            ->orderBy('employees.id')
            ->get()
            ->reject(fn (Employee $e) => preg_match(self::LEFT, (string) $e->status) || $this->alreadyStarted($e))
            ->map(function (Employee $e) {
                $msa = collect($this->checklist->forCaregiver($e))->firstWhere('key', 'msa_204')['checked'] ?? false;
                $fields = [
                    'first_name' => trim((string) $e->first_name),
                    'last_name' => trim((string) $e->last_name),
                    'dob' => $e->date_of_birth ? $this->date($e->date_of_birth) : '',
                    'email' => strtolower(trim((string) $e->email)),
                    'address' => $this->addressLine($e),
                    'zip' => $this->zip($e),
                    'phone' => substr(PhoneNumber::digits($e->phone) ?? '', -10),
                ];
                $missing = array_keys(array_filter($fields, fn ($v) => $v === ''));
                if (! $msa) {
                    array_unshift($missing, 'msa_204');
                }
                $hasLogin = $this->hasChampsLogin($e);
                if (! $hasLogin) {
                    $missing[] = 'champs_login';
                }
                if ($fields['email'] !== '' && ! filter_var($fields['email'], FILTER_VALIDATE_EMAIL)) {
                    $missing[] = 'valid_email';
                }
                $ready = ! $missing;

                $row = [
                    'caregiver_id' => $e->id,
                    'caregiver_name' => $this->caregiverName($e),
                    'ready' => $this->yesNo($ready),
                    'missing' => implode(',', array_unique($missing)),
                    'msa_204' => $this->yesNo($msa),
                    'has_login' => $this->yesNo($hasLogin),
                ];

                return $ready
                    ? $row + $fields + ['county' => trim((string) $e->county), 'client_name' => $this->clientName($e->activeAssignment?->client)]
                    : $row;
            })
            ->values()
            ->all();
    }

    /** A Provider ID, an application id, a status or a CHAMPS check row means someone already started. */
    private function alreadyStarted(Employee $e): bool
    {
        if ($e->champs_provider_id || $e->champs_application_id || $e->champs_submitted_at || $e->champs_association_date) {
            return true;
        }
        $status = strtolower(trim((string) $e->champs_status));
        if ($status !== '' && ! preg_match('/^(none|not started|pending|enrolling)$/', $status)) {
            return true;
        }
        $check = $e->backgroundChecks->first();

        return (bool) ($check && ($check->provider_id || in_array(strtolower((string) $check->status), ['submitted', 'clear', 'flagged', 'on file'], true)));
    }

    /** "123 Main St, Detroit MI" -> "123 Main St". CHAMPS fills in city, state and county from the zip. */
    private function addressLine(Employee $e): string
    {
        return trim(explode(',', (string) $e->address)[0]);
    }

    private function zip(Employee $e): string
    {
        $zip = preg_replace('/\D/', '', (string) $e->zip_code);

        return strlen($zip) >= 5 ? substr($zip, 0, 5) : '';
    }

    /** The CHAMPS forms take the date as MM/DD/YYYY. */
    protected function date(mixed $value): string
    {
        $iso = parent::date($value);

        return $iso !== '' && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $iso, $m) ? "{$m[2]}/{$m[3]}/{$m[1]}" : '';
    }
}
