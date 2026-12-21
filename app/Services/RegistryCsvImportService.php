<?php

namespace App\Services;

use App\Models\CaregiverAssignment;
use App\Models\Client;
use App\Models\ComplianceForm;
use App\Models\Employee;
use App\Models\User;
use App\Support\CsvStream;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin CSV import/upsert for registry data: clients, caregivers, staff users,
 * assignments, and monthly compliance forms.
 */
class RegistryCsvImportService
{
    public const TYPES = [
        'clients' => 'Clients',
        'caregivers' => 'Caregivers',
        'users' => 'Staff users',
        'assignments' => 'Assignments',
        'compliances' => 'Compliance forms',
    ];

    public function __construct(
        protected CaregiverAssignmentService $assignments
    ) {}

    /**
     * @return array{created:int,updated:int,skipped:int,errors:list<string>}
     */
    public function import(string $type, UploadedFile $file, int $organizationId, ?int $locationId = null): array
    {
        if (! isset(self::TYPES[$type])) {
            throw new \InvalidArgumentException('Unknown import type.');
        }

        $rows = $this->parseCsv($file);
        if ($rows === []) {
            return ['created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => ['The CSV has no data rows.']];
        }

        return match ($type) {
            'clients' => $this->importClients($rows, $organizationId, $locationId),
            'caregivers' => $this->importCaregivers($rows, $organizationId, $locationId),
            'users' => $this->importUsers($rows, $organizationId),
            'assignments' => $this->importAssignments($rows, $organizationId),
            'compliances' => $this->importCompliances($rows, $organizationId),
        };
    }

    /**
     * Selection / enum fields shown on the import page and in template guide rows.
     *
     * @return array<string, string>
     */
    public function selectionFields(string $type): array
    {
        return match ($type) {
            'clients' => [
                'status' => 'Active | Pending | Hold | Discharged | Recovery',
                'gender' => 'F | M | Other',
                'state' => 'MI (2-letter state code)',
                'mco_name' => 'Molina | Aetna | Meridian | HAP | Priority Health | (or blank)',
            ],
            'caregivers' => [
                'status' => 'Active | On Hold | Inactive | Pending',
                'caregiver_type' => 'Agency | Family | Independent',
                'gender' => 'F | M | Other',
                'state' => 'MI (2-letter state code)',
            ],
            'users' => [
                'role' => 'Administrator | Operations Staff | Employee',
                'is_active' => '1 (yes) | 0 (no)',
            ],
            'assignments' => [
                'live_in' => '0 (no) | 1 (yes)',
                'status' => 'Active | Ended',
                'program' => 'MICH | ICO | DAAA | (or blank)',
                'relationship' => 'Daughter | Son | Spouse | Friend | Agency | (free text)',
            ],
            'compliances' => [
                'status' => 'Due | Submitted | Awaiting | Verified',
                'period' => 'YYYY-MM (example: 2025-11)',
            ],
            default => [],
        };
    }

    /**
     * Required vs optional columns for the UI (matches template header tags).
     *
     * @return array{required: list<string>, optional: list<string>, note:?string}
     */
    public function fieldRequirements(string $type): array
    {
        return match ($type) {
            'clients' => [
                'required' => ['first_name', 'last_name', 'member_id'],
                'optional' => ['dob', 'email', 'phone', 'address', 'city', 'state', 'zip', 'county', 'status', 'mco_name', 'gender', 'medicare_id'],
                'note' => 'member_id (Medicaid) is the upsert key. If blank, email is used to match an existing client.',
            ],
            'caregivers' => [
                'required' => ['first_name', 'last_name', 'email'],
                'optional' => ['phone', 'champs_provider_id', 'date_of_birth', 'address', 'city', 'state', 'zip_code', 'county', 'status', 'caregiver_type', 'hire_date', 'hourly_wage', 'gender'],
                'note' => 'email is the upsert key. champs_provider_id is also matched when present.',
            ],
            'users' => [
                'required' => ['name', 'email'],
                'optional' => ['phone', 'role', 'is_active', 'password'],
                'note' => 'email is unique. Leave password blank to auto-generate on create.',
            ],
            'assignments' => [
                'required' => ['client_member_id', 'caregiver_email'],
                'optional' => ['relationship', 'live_in', 'assigned_since', 'program', 'authorized_hours', 'status'],
                'note' => 'Client and caregiver must already exist (import them first).',
            ],
            'compliances' => [
                'required' => ['client_member_id', 'period'],
                'optional' => ['caregiver_email', 'status', 'authorized_hours', 'delivered_hours', 'service_start', 'service_end'],
                'note' => 'period is YYYY-MM. If caregiver_email is blank, the client’s active caregiver is used.',
            ],
            default => ['required' => [], 'optional' => [], 'note' => null],
        };
    }

    public function template(string $type): StreamedResponse
    {
        [$baseHeaders, $rows] = match ($type) {
            'clients' => [
                ['first_name', 'last_name', 'member_id', 'dob', 'email', 'phone', 'address', 'city', 'state', 'zip', 'county', 'status', 'mco_name', 'gender', 'medicare_id'],
                [
                    // Guide row (skipped on import — first cell starts with #)
                    ['# GUIDE — selection fields', '', 'unique Medicaid ID', 'MM/DD/YYYY', '', '', '', '', 'MI', '', '', 'Active|Pending|Hold|Discharged|Recovery', 'Molina|Aetna|Meridian|HAP|Priority Health', 'F|M|Other', 'optional'],
                    ['Jane', 'Doe', 'M1234567', '01/15/1950', 'jane.doe@example.com', '3135550100', '123 Main St', 'Detroit', 'MI', '48201', 'Wayne', 'Active', 'Molina', 'F', ''],
                    ['Robert', 'Nguyen', 'M7654321', '08/22/1942', 'robert.nguyen@example.com', '2485550144', '88 Maple Rd', 'Troy', 'MI', '48083', 'Oakland', 'Pending', 'Aetna', 'M', '1EG4TE5MK72'],
                    ['Aisha', 'Hassan', 'M9988776', '03/09/1968', 'aisha.hassan@example.com', '7345550199', '410 Huron Ave', 'Ann Arbor', 'MI', '48104', 'Washtenaw', 'Hold', 'Meridian', 'F', ''],
                ],
            ],
            'caregivers' => [
                ['first_name', 'last_name', 'email', 'phone', 'champs_provider_id', 'date_of_birth', 'address', 'city', 'state', 'zip_code', 'county', 'status', 'caregiver_type', 'hire_date', 'hourly_wage', 'gender'],
                [
                    ['# GUIDE — selection fields', '', 'unique email', '', 'optional CHAMPS ID', 'MM/DD/YYYY', '', '', 'MI', '', '', 'Active|On Hold|Inactive|Pending', 'Agency|Family|Independent', 'MM/DD/YYYY', 'number', 'F|M|Other'],
                    ['Maria', 'Lopez', 'maria.lopez@example.com', '3135550200', 'CG-1001', '05/20/1985', '45 Oak Ave', 'Dearborn', 'MI', '48126', 'Wayne', 'Active', 'Agency', '03/01/2024', '15.50', 'F'],
                    ['James', 'Carter', 'james.carter@example.com', '2485550211', 'CG-2044', '11/02/1979', '12 Pine Ct', 'Southfield', 'MI', '48075', 'Oakland', 'Pending', 'Family', '06/15/2025', '14.00', 'M'],
                    ['Fatima', 'Ali', 'fatima.ali@example.com', '7345550222', '', '09/18/1992', '77 Liberty St', 'Ypsilanti', 'MI', '48197', 'Washtenaw', 'On Hold', 'Independent', '01/10/2023', '16.75', 'F'],
                ],
            ],
            'users' => [
                ['name', 'email', 'phone', 'role', 'is_active', 'password'],
                [
                    ['# GUIDE — selection fields', 'unique email', '', 'Administrator|Operations Staff|Employee', '1|0', 'leave blank to auto-generate'],
                    ['Office Manager', 'office.manager@example.com', '3135550300', 'Operations Staff', '1', ''],
                    ['Billing Lead', 'billing.lead@example.com', '2485550311', 'Administrator', '1', 'TempPass123!'],
                    ['Field Worker', 'field.worker@example.com', '7345550322', 'Employee', '0', ''],
                ],
            ],
            'assignments' => [
                ['client_member_id', 'caregiver_email', 'relationship', 'live_in', 'assigned_since', 'program', 'authorized_hours', 'status'],
                [
                    ['# GUIDE — must match existing client + caregiver', 'must match caregiver email', 'Daughter|Son|Spouse|Friend|Agency|free text', '0|1', 'MM/DD/YYYY', 'MICH|ICO|DAAA', 'hours/month', 'Active|Ended'],
                    ['M1234567', 'maria.lopez@example.com', 'Daughter', '0', '01/01/2025', 'MICH', '80', 'Active'],
                    ['M7654321', 'james.carter@example.com', 'Son', '1', '02/15/2025', 'ICO', '120', 'Active'],
                    ['M9988776', 'fatima.ali@example.com', 'Friend', '0', '03/01/2024', 'DAAA', '60', 'Ended'],
                ],
            ],
            'compliances' => [
                ['client_member_id', 'caregiver_email', 'period', 'status', 'authorized_hours', 'delivered_hours', 'service_start', 'service_end'],
                [
                    ['# GUIDE — client + caregiver must already exist', '', 'YYYY-MM', 'Due|Submitted|Awaiting|Verified', 'hours', 'hours', 'MM/DD/YYYY', 'MM/DD/YYYY'],
                    ['M1234567', 'maria.lopez@example.com', '2025-11', 'Due', '80', '0', '11/01/2025', '11/30/2025'],
                    ['M7654321', 'james.carter@example.com', '2025-10', 'Submitted', '120', '118', '10/01/2025', '10/31/2025'],
                    ['M9988776', 'fatima.ali@example.com', '2025-09', 'Verified', '60', '60', '09/01/2025', '09/30/2025'],
                ],
            ],
            default => throw new \InvalidArgumentException('Unknown import type.'),
        };

        $headers = $this->taggedHeaders($type, $baseHeaders);

        return CsvStream::download("{$type}-import-template.csv", $headers, $rows);
    }

    /**
     * Append (required) / (optional) to template header names (Option A).
     *
     * @param  list<string>  $headers
     * @return list<string>
     */
    protected function taggedHeaders(string $type, array $headers): array
    {
        $req = $this->fieldRequirements($type);
        $required = array_fill_keys($req['required'], true);

        return array_map(
            fn (string $h) => $h.(isset($required[$h]) ? ' (required)' : ' (optional)'),
            $headers
        );
    }

    /**
     * @return list<array<string, string>>
     */
    protected function parseCsv(UploadedFile $file): array
    {
        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            throw new \RuntimeException('Could not read the uploaded file.');
        }

        $headerRow = fgetcsv($handle);
        if (! is_array($headerRow) || $headerRow === []) {
            fclose($handle);

            return [];
        }

        // Strip UTF-8 BOM from first cell.
        if (isset($headerRow[0])) {
            $headerRow[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headerRow[0]) ?? (string) $headerRow[0];
        }

        $headers = array_map(fn ($h) => $this->norm((string) $h), $headerRow);
        $rows = [];

        while (($data = fgetcsv($handle)) !== false) {
            if ($this->rowEmpty($data)) {
                continue;
            }
            // Template guide rows start with "# …" in the first cell — never import them.
            $first = trim((string) ($data[0] ?? ''));
            if (str_starts_with($first, '#')) {
                continue;
            }
            $assoc = [];
            foreach ($headers as $i => $key) {
                if ($key === '') {
                    continue;
                }
                $assoc[$key] = trim((string) ($data[$i] ?? ''));
            }
            $rows[] = $assoc;
        }

        fclose($handle);

        return $rows;
    }

    protected function norm(string $value): string
    {
        // Option A templates tag headers as "field (required)" / "field (optional)".
        $value = preg_replace('/\((required|optional|req|opt)\)/i', '', $value) ?? $value;

        return preg_replace('/[^a-z0-9]/', '', strtolower(trim($value))) ?? '';
    }

    /**
     * @param  list<string|null>  $data
     */
    protected function rowEmpty(array $data): bool
    {
        foreach ($data as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, string>  $row
     */
    protected function val(array $row, string ...$aliases): string
    {
        foreach ($aliases as $alias) {
            $key = $this->norm($alias);
            if (isset($row[$key]) && $row[$key] !== '') {
                return $row[$key];
            }
        }

        return '';
    }

    protected function parseDate(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function parseBool(string $value): bool
    {
        return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'y', 'on'], true);
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array{created:int,updated:int,skipped:int,errors:list<string>}
     */
    protected function importClients(array $rows, int $organizationId, ?int $locationId): array
    {
        $created = $updated = $skipped = 0;
        $errors = [];

        foreach ($rows as $i => $row) {
            $line = $i + 2;
            $first = $this->val($row, 'first_name', 'firstname', 'first');
            $last = $this->val($row, 'last_name', 'lastname', 'last');
            if ($first === '' || $last === '') {
                $errors[] = "Row {$line}: first_name and last_name are required.";
                $skipped++;

                continue;
            }

            $memberId = $this->val($row, 'member_id', 'medicaid_id', 'medicaidid', 'medicaid');
            $email = strtolower($this->val($row, 'email'));
            $medicareId = $this->val($row, 'medicare_id', 'medicareid');

            $existing = null;
            if ($memberId !== '') {
                $existing = Client::withoutGlobalScopes()
                    ->where('organization_id', $organizationId)
                    ->where('member_id', $memberId)
                    ->first();
            }
            if (! $existing && $email !== '') {
                $existing = Client::withoutGlobalScopes()
                    ->where('organization_id', $organizationId)
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->first();
            }
            if (! $existing && $medicareId !== '') {
                $existing = Client::withoutGlobalScopes()
                    ->where('organization_id', $organizationId)
                    ->where('medicare_id', $medicareId)
                    ->first();
            }

            $payload = array_filter([
                'first_name' => $first,
                'last_name' => $last,
                'member_id' => $memberId !== '' ? $memberId : null,
                'medicare_id' => $medicareId !== '' ? $medicareId : null,
                'dob' => $this->parseDate($this->val($row, 'dob', 'date_of_birth', 'birthdate')),
                'email' => $email !== '' ? $email : null,
                'phone' => $this->val($row, 'phone', 'mobile') ?: null,
                'address' => $this->val($row, 'address', 'street') ?: null,
                'city' => $this->val($row, 'city') ?: null,
                'state' => $this->val($row, 'state') ?: null,
                'zip' => $this->val($row, 'zip', 'zip_code', 'postal') ?: null,
                'county' => $this->val($row, 'county') ?: null,
                'status' => $this->val($row, 'status') ?: 'Active',
                'mco_name' => $this->val($row, 'mco_name', 'mco', 'program', 'program_label') ?: null,
                'gender' => $this->val($row, 'gender') ?: null,
            ], fn ($v) => $v !== null && $v !== '');

            if ($existing) {
                $existing->update($payload);
                $updated++;
            } else {
                Client::withoutGlobalScopes()->create(array_merge($payload, [
                    'organization_id' => $organizationId,
                    'location_id' => $locationId,
                ]));
                $created++;
            }
        }

        return compact('created', 'updated', 'skipped', 'errors');
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array{created:int,updated:int,skipped:int,errors:list<string>}
     */
    protected function importCaregivers(array $rows, int $organizationId, ?int $locationId): array
    {
        $created = $updated = $skipped = 0;
        $errors = [];

        foreach ($rows as $i => $row) {
            $line = $i + 2;
            $first = $this->val($row, 'first_name', 'firstname', 'first');
            $last = $this->val($row, 'last_name', 'lastname', 'last');
            if ($first === '' || $last === '') {
                $errors[] = "Row {$line}: first_name and last_name are required.";
                $skipped++;

                continue;
            }

            $email = strtolower($this->val($row, 'email'));
            $phone = $this->val($row, 'phone', 'mobile');
            $champs = $this->val($row, 'champs_provider_id', 'champs', 'provider_id');

            $existing = null;
            if ($champs !== '') {
                $existing = Employee::withoutGlobalScopes()
                    ->where('organization_id', $organizationId)
                    ->where('champs_provider_id', $champs)
                    ->first();
            }
            if (! $existing && $email !== '') {
                $existing = Employee::withoutGlobalScopes()
                    ->where('organization_id', $organizationId)
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->first();
            }
            if (! $existing && $phone !== '') {
                $existing = Employee::withoutGlobalScopes()
                    ->where('organization_id', $organizationId)
                    ->where('first_name', $first)
                    ->where('last_name', $last)
                    ->where('phone', $phone)
                    ->first();
            }

            $payload = array_filter([
                'first_name' => $first,
                'last_name' => $last,
                'email' => $email !== '' ? $email : null,
                'phone' => $phone !== '' ? $phone : null,
                'champs_provider_id' => $champs !== '' ? $champs : null,
                'date_of_birth' => $this->parseDate($this->val($row, 'date_of_birth', 'dob', 'birthdate')),
                'address' => $this->val($row, 'address', 'street') ?: null,
                'city' => $this->val($row, 'city') ?: null,
                'state' => $this->val($row, 'state') ?: null,
                'zip_code' => $this->val($row, 'zip_code', 'zip', 'postal') ?: null,
                'county' => $this->val($row, 'county') ?: null,
                'status' => $this->val($row, 'status') ?: 'Active',
                'caregiver_type' => $this->val($row, 'caregiver_type', 'type') ?: null,
                'hire_date' => $this->parseDate($this->val($row, 'hire_date', 'hired_at')),
                'hourly_wage' => $this->val($row, 'hourly_wage', 'wage') !== '' ? $this->val($row, 'hourly_wage', 'wage') : null,
                'gender' => $this->val($row, 'gender') ?: null,
            ], fn ($v) => $v !== null && $v !== '');

            if ($existing) {
                $existing->update($payload);
                $updated++;
            } else {
                Employee::withoutGlobalScopes()->create(array_merge($payload, [
                    'organization_id' => $organizationId,
                    'location_id' => $locationId,
                ]));
                $created++;
            }
        }

        return compact('created', 'updated', 'skipped', 'errors');
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array{created:int,updated:int,skipped:int,errors:list<string>}
     */
    protected function importUsers(array $rows, int $organizationId): array
    {
        $created = $updated = $skipped = 0;
        $errors = [];
        $allowedRoles = [
            User::ROLE_ADMIN,
            User::ROLE_STAFF,
            User::ROLE_EMPLOYEE,
        ];

        foreach ($rows as $i => $row) {
            $line = $i + 2;
            $name = $this->val($row, 'name', 'full_name');
            $email = strtolower($this->val($row, 'email'));
            if ($name === '' || $email === '') {
                $errors[] = "Row {$line}: name and email are required.";
                $skipped++;

                continue;
            }

            $role = $this->val($row, 'role') ?: User::ROLE_STAFF;
            if ($role === User::ROLE_SUPER_ADMIN) {
                $errors[] = "Row {$line}: cannot import Super Administrator via CSV.";
                $skipped++;

                continue;
            }
            if (! in_array($role, $allowedRoles, true)) {
                // Accept short aliases
                $map = [
                    'admin' => User::ROLE_ADMIN,
                    'administrator' => User::ROLE_ADMIN,
                    'staff' => User::ROLE_STAFF,
                    'operations' => User::ROLE_STAFF,
                    'operationsstaff' => User::ROLE_STAFF,
                    'employee' => User::ROLE_EMPLOYEE,
                    'caregiver' => User::ROLE_EMPLOYEE,
                ];
                $role = $map[$this->norm($role)] ?? null;
                if ($role === null) {
                    $errors[] = "Row {$line}: invalid role. Use Administrator, Operations Staff, or Employee.";
                    $skipped++;

                    continue;
                }
            }

            $existing = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();
            $activeRaw = $this->val($row, 'is_active', 'active');
            $isActive = $activeRaw === '' ? true : $this->parseBool($activeRaw);

            $payload = [
                'name' => $name,
                'email' => $email,
                'phone' => $this->val($row, 'phone') ?: null,
                'role' => $role,
                'is_active' => $isActive,
                'organization_id' => $organizationId,
            ];

            $password = $this->val($row, 'password');
            if ($existing) {
                if ($password !== '') {
                    $payload['password'] = $password; // cast hashed on model
                }
                $existing->update($payload);
                $updated++;
            } else {
                $payload['password'] = $password !== '' ? $password : Str::password(16);
                User::create($payload);
                $created++;
            }
        }

        return compact('created', 'updated', 'skipped', 'errors');
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array{created:int,updated:int,skipped:int,errors:list<string>}
     */
    protected function importAssignments(array $rows, int $organizationId): array
    {
        $created = $updated = $skipped = 0;
        $errors = [];

        foreach ($rows as $i => $row) {
            $line = $i + 2;
            $client = $this->findClient($organizationId, $row);
            $caregiver = $this->findCaregiver($organizationId, $row);

            if (! $client || ! $caregiver) {
                $errors[] = "Row {$line}: could not match client and/or caregiver (need client_member_id / caregiver_email).";
                $skipped++;

                continue;
            }

            $status = $this->val($row, 'status') ?: 'Active';
            $existing = CaregiverAssignment::query()
                ->where('organization_id', $organizationId)
                ->where('client_id', $client->id)
                ->where('employee_id', $caregiver->id)
                ->where('status', 'Active')
                ->whereNull('ended_at')
                ->first();

            $liveIn = $this->parseBool($this->val($row, 'live_in', 'livein'));
            $relationship = $this->val($row, 'relationship') ?: null;
            $since = $this->parseDate($this->val($row, 'assigned_since', 'start_date', 'since'));

            if (strcasecmp($status, 'Active') !== 0) {
                if ($existing) {
                    $this->assignments->endAssignment($existing, $this->parseDate($this->val($row, 'ended_at')) ?: null, $this->val($row, 'ended_reason') ?: 'CSV import');
                    $updated++;
                } else {
                    $skipped++;
                    $errors[] = "Row {$line}: no active assignment to end.";
                }

                continue;
            }

            if ($existing) {
                $existing->update(array_filter([
                    'relationship' => $relationship,
                    'live_in' => $liveIn,
                    'assigned_since' => $since,
                    'program' => $this->val($row, 'program') ?: null,
                    'authorized_hours' => $this->val($row, 'authorized_hours') !== '' ? $this->val($row, 'authorized_hours') : null,
                ], fn ($v) => $v !== null && $v !== ''));
                $client->employees()->syncWithoutDetaching([$caregiver->id]);
                $updated++;
            } else {
                $assignment = $this->assignments->assignToClient(
                    $client,
                    $caregiver->id,
                    $relationship,
                    $liveIn,
                    $since
                );
                $extra = array_filter([
                    'program' => $this->val($row, 'program') ?: null,
                    'authorized_hours' => $this->val($row, 'authorized_hours') !== '' ? $this->val($row, 'authorized_hours') : null,
                ], fn ($v) => $v !== null && $v !== '');
                if ($extra !== []) {
                    $assignment->update($extra);
                }
                $created++;
            }
        }

        return compact('created', 'updated', 'skipped', 'errors');
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array{created:int,updated:int,skipped:int,errors:list<string>}
     */
    protected function importCompliances(array $rows, int $organizationId): array
    {
        $created = $updated = $skipped = 0;
        $errors = [];

        foreach ($rows as $i => $row) {
            $line = $i + 2;
            $client = $this->findClient($organizationId, $row);
            $period = $this->val($row, 'period', 'month', 'ym');

            if (! $client || $period === '') {
                $errors[] = "Row {$line}: client_member_id and period (YYYY-MM) are required.";
                $skipped++;

                continue;
            }

            // Normalize period to Y-m
            try {
                if (preg_match('/^\d{4}-\d{2}$/', $period)) {
                    $periodKey = $period;
                } else {
                    $periodKey = Carbon::parse($period)->format('Y-m');
                }
            } catch (\Throwable) {
                $errors[] = "Row {$line}: invalid period '{$period}'.";
                $skipped++;

                continue;
            }

            $caregiver = $this->findCaregiver($organizationId, $row);
            if (! $caregiver) {
                // Fall back to client's primary / active assignment
                $caregiver = $client->primary_caregiver;
            }
            if (! $caregiver) {
                $errors[] = "Row {$line}: no caregiver matched and client has no active assignment.";
                $skipped++;

                continue;
            }

            $existing = ComplianceForm::query()
                ->where('organization_id', $organizationId)
                ->where('client_id', $client->id)
                ->where('employee_id', $caregiver->id)
                ->where('period', $periodKey)
                ->first();

            $start = $this->parseDate($this->val($row, 'service_start', 'start'));
            $end = $this->parseDate($this->val($row, 'service_end', 'end'));
            if (! $start) {
                $start = Carbon::createFromFormat('Y-m', $periodKey)->startOfMonth()->toDateString();
            }
            if (! $end) {
                $end = Carbon::createFromFormat('Y-m', $periodKey)->endOfMonth()->toDateString();
            }

            $payload = array_filter([
                'organization_id' => $organizationId,
                'client_id' => $client->id,
                'employee_id' => $caregiver->id,
                'period' => $periodKey,
                'period_label' => Carbon::createFromFormat('Y-m', $periodKey)->format('F Y'),
                'status' => $this->val($row, 'status') ?: 'Due',
                'authorized_hours' => $this->val($row, 'authorized_hours') !== '' ? $this->val($row, 'authorized_hours') : null,
                'delivered_hours' => $this->val($row, 'delivered_hours') !== '' ? $this->val($row, 'delivered_hours') : null,
                'service_start' => $start,
                'service_end' => $end,
            ], fn ($v) => $v !== null && $v !== '');

            if ($existing) {
                $existing->update($payload);
                $updated++;
            } else {
                ComplianceForm::create($payload);
                $created++;
            }
        }

        return compact('created', 'updated', 'skipped', 'errors');
    }

    /**
     * @param  array<string, string>  $row
     */
    protected function findClient(int $organizationId, array $row): ?Client
    {
        $memberId = $this->val($row, 'client_member_id', 'member_id', 'medicaid_id', 'medicaid');
        $email = strtolower($this->val($row, 'client_email'));
        $name = $this->val($row, 'client_name');

        if ($memberId !== '') {
            $hit = Client::withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->where('member_id', $memberId)
                ->first();
            if ($hit) {
                return $hit;
            }
        }
        if ($email !== '') {
            $hit = Client::withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();
            if ($hit) {
                return $hit;
            }
        }
        if ($name !== '') {
            $parts = preg_split('/\s+/', trim($name), 2) ?: [];
            if (count($parts) === 2) {
                return Client::withoutGlobalScopes()
                    ->where('organization_id', $organizationId)
                    ->where('first_name', $parts[0])
                    ->where('last_name', $parts[1])
                    ->first();
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $row
     */
    protected function findCaregiver(int $organizationId, array $row): ?Employee
    {
        $email = strtolower($this->val($row, 'caregiver_email', 'employee_email'));
        $champs = $this->val($row, 'caregiver_champs_id', 'champs_provider_id', 'champs');
        $name = $this->val($row, 'caregiver_name', 'employee_name');

        if ($champs !== '') {
            $hit = Employee::withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->where('champs_provider_id', $champs)
                ->first();
            if ($hit) {
                return $hit;
            }
        }
        if ($email !== '') {
            $hit = Employee::withoutGlobalScopes()
                ->where('organization_id', $organizationId)
                ->whereRaw('LOWER(email) = ?', [$email])
                ->first();
            if ($hit) {
                return $hit;
            }
        }
        if ($name !== '') {
            $parts = preg_split('/\s+/', trim($name), 2) ?: [];
            if (count($parts) === 2) {
                return Employee::withoutGlobalScopes()
                    ->where('organization_id', $organizationId)
                    ->where('first_name', $parts[0])
                    ->where('last_name', $parts[1])
                    ->first();
            }
        }

        return null;
    }
}
