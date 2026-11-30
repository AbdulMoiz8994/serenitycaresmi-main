<?php

namespace App\Services\DocumentMigration;

use App\Models\CareDetail;
use App\Models\CaregiverAssignment;
use App\Models\Client;
use App\Models\Contact;
use App\Models\DocumentMigrationPerson;
use App\Models\Employee;
use App\Models\User;
use App\Services\AuditLogQueryService;
use App\Support\CaregiverApplication;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class ChartFieldApplyService
{
    /** Authorization keys must never be written into medical_conditions. */
    private const AUTH_KEYS = [
        'program', 'authorization_number', 'authorized_hours', 'monthly_hours',
        'start_date', 'end_date', 'billing_code', 'billing_modifier', 'service_description',
        'total_units', 'units_per_period', 'frequency', 'task_schedule', 'authorized_by',
        'diagnosis_code', 'diagnosis_description',
    ];

    private const AUTH_ATTRS = [
        'program', 'authorization_number', 'start_date', 'end_date',
        'billing_code', 'billing_modifier', 'service_description',
        'monthly_hours', 'total_units', 'units_per_period', 'frequency',
        'diagnosis_code', 'diagnosis_description', 'task_schedule', 'authorized_by',
    ];

    private const RELATIONSHIPS = [
        'Spouse', 'Parent', 'Child', 'Sibling', 'Grandparent', 'Grandchild',
        'Other relative', 'Friend', 'Neighbor', 'Professional', 'Other',
    ];

    public function __construct(
        protected ChartFieldCompareService $compare,
    ) {}

    /**
     * Apply approved fills (and optional conflict resolutions: use_pdf paths).
     *
     * @param  list<string>|null  $paths  null = all fills; otherwise only these paths
     * @param  list<string>  $conflictUsePdf  conflict paths to overwrite with proposed
     * @return array{applied: int, skipped: int}
     */
    public function applyForPerson(
        DocumentMigrationPerson $person,
        User $actor,
        ?array $paths = null,
        array $conflictUsePdf = []
    ): array {
        $entity = $this->resolveEntity($person);
        if (! $entity) {
            throw new \RuntimeException('Person has no Laravel match to apply fields to.');
        }

        $fills = $person->field_fills ?? [];
        $conflicts = $person->field_conflicts ?? [];
        if (! is_array($fills)) {
            $fills = [];
        }
        if (! is_array($conflicts)) {
            $conflicts = [];
        }

        $toApply = [];
        foreach ($fills as $row) {
            if (! is_array($row) || empty($row['path'])) {
                continue;
            }
            if ($paths !== null && ! in_array($row['path'], $paths, true)) {
                continue;
            }
            $toApply[] = $row;
        }
        foreach ($conflicts as $row) {
            if (! is_array($row) || empty($row['path'])) {
                continue;
            }
            if (! in_array($row['path'], $conflictUsePdf, true)) {
                continue;
            }
            $toApply[] = $row;
        }

        $applied = 0;
        $skipped = 0;
        $appliedPaths = [];
        $provenance = is_array($person->field_provenance) ? $person->field_provenance : [];

        usort($toApply, function (array $a, array $b) {
            $rank = function (string $path): int {
                return match (true) {
                    str_ends_with($path, 'pcp_name') => 0,
                    str_starts_with($path, 'authorization.') => 1,
                    str_ends_with($path, 'pcp_phone') => 3,
                    default => 2,
                };
            };

            return $rank((string) ($a['path'] ?? '')) <=> $rank((string) ($b['path'] ?? ''));
        });

        DB::transaction(function () use ($entity, $person, $actor, $toApply, &$applied, &$skipped, &$appliedPaths, &$provenance, $fills, $conflicts, $conflictUsePdf) {
            $entity->refresh();
            if ($entity instanceof Client) {
                $entity->load('contacts');
            }

            foreach ($toApply as $row) {
                $path = (string) $row['path'];
                $proposed = $row['proposed'] ?? null;
                $key = (string) ($row['key'] ?? '');
                if ($key !== '' && in_array($key, self::AUTH_KEYS, true) && str_contains($path, 'medical_conditions')) {
                    $skipped++;
                    continue;
                }
                if (($row['reason'] ?? '') === 'low_confidence' && ! in_array($path, $conflictUsePdf, true)) {
                    $skipped++;
                    continue;
                }
                // Re-check empty unless this was an explicit conflict overwrite
                $isConflictOverwrite = in_array($path, $conflictUsePdf, true);
                $current = $this->compare->readPath($entity, $path);
                $currentIsFake = $key !== '' && $this->compare->looksFabricated($key, $current);
                if (! $isConflictOverwrite && ! $this->isEmptyCurrent($path, $current) && ! $currentIsFake) {
                    $skipped++;
                    continue;
                }
                if ($key !== '' && $this->compare->looksFabricated($key, $proposed)) {
                    $skipped++;
                    continue;
                }
                if (! $this->writePath($entity, $path, $proposed)) {
                    $skipped++;
                    continue;
                }
                $applied++;
                $appliedPaths[] = $path;
                $provenance[] = [
                    'path' => $path,
                    'key' => $key !== '' ? $key : null,
                    'source_path' => $row['source_path'] ?? null,
                    'document_type' => $row['document_type'] ?? null,
                    'method' => $row['method'] ?? null,
                    'migration_run_id' => $person->migration_run_id,
                    'applied_at' => now()->toIso8601String(),
                    'mode' => $isConflictOverwrite ? 'staff_approved' : 'auto',
                ];
            }

            $entity->save();

            $remainingFills = array_values(array_filter(
                $fills,
                fn ($r) => is_array($r) && ! in_array($r['path'] ?? '', $appliedPaths, true)
            ));
            $remainingConflicts = array_values(array_filter(
                $conflicts,
                fn ($r) => is_array($r) && ! in_array($r['path'] ?? '', $conflictUsePdf, true)
                    && ! in_array($r['path'] ?? '', $appliedPaths, true)
            ));

            $status = 'applied';
            if ($remainingFills !== [] || $remainingConflicts !== []) {
                $status = 'partial';
            }
            if ($remainingFills === [] && $remainingConflicts === [] && $applied === 0) {
                $status = 'none';
            }

            $person->forceFill([
                'field_fills' => $remainingFills,
                'field_conflicts' => $remainingConflicts,
                'field_extract_status' => $status,
                'field_provenance' => $provenance,
            ])->save();

            AuditLogQueryService::log($actor, 'Chart fields filled from Drive migration', $entity, [
                'migration_person_id' => $person->id,
                'migration_run_id' => $person->migration_run_id,
                'applied_paths' => $appliedPaths,
                'applied_count' => $applied,
            ], $entity->organization_id ?? null);
        });

        return ['applied' => $applied, 'skipped' => $skipped];
    }

    protected function resolveEntity(DocumentMigrationPerson $person): ?Model
    {
        if (! $person->laravel_entity_type || ! $person->laravel_entity_id) {
            return null;
        }
        $type = $person->laravel_entity_type;
        if ($type === Client::class || str_ends_with($type, '\\Client')) {
            return Client::withoutGlobalScopes()->find($person->laravel_entity_id);
        }
        if ($type === Employee::class || str_ends_with($type, '\\Employee')) {
            return Employee::withoutGlobalScopes()->find($person->laravel_entity_id);
        }

        return null;
    }

    protected function isEmptyCurrent(string $path, mixed $current): bool
    {
        if ($current === null) {
            return true;
        }
        if (is_string($current)) {
            return trim($current) === '' || $current === '********';
        }
        if (is_array($current)) {
            return $current === [];
        }

        return false;
    }

    protected function writePath(Model $entity, string $path, mixed $value): bool
    {
        $parts = explode('.', $path);
        $root = array_shift($parts);

        if ($root === 'client' && ! $entity instanceof Client) {
            return false;
        }
        if ($root === 'employee' && ! $entity instanceof Employee) {
            return false;
        }
        if ($root === 'authorization' && $entity instanceof Client) {
            return $this->writeAuthorization($entity, (string) ($parts[0] ?? ''), $value);
        }
        if ($root === 'assignment' && $entity instanceof Client) {
            return $this->writeAssignment($entity, (string) ($parts[0] ?? ''), $value);
        }

        if (($parts[0] ?? null) === 'ssn') {
            $digits = preg_replace('/\D/', '', (string) $value) ?? '';
            if (strlen($digits) === 9) {
                $entity->ssn_encrypted = $digits;
                $entity->ssn_last4 = substr($digits, -4);

                return true;
            }

            return false;
        }

        if (($parts[0] ?? null) === 'emergency' && $entity instanceof Client) {
            return $this->upsertEmergency($entity, $parts[1] ?? '', $value);
        }

        if (($parts[0] ?? null) === 'application_details' && $entity instanceof Employee) {
            $key = (string) ($parts[1] ?? '');
            if ($key === '') {
                return false;
            }
            $details = is_array($entity->application_details) ? $entity->application_details : [];
            $details[$key] = $value;
            $cleaned = CaregiverApplication::clean($details);
            if (! array_key_exists($key, $cleaned)) {
                return false;
            }
            $entity->application_details = $cleaned;

            return true;
        }

        if (($parts[0] ?? null) === 'metadata' && $entity instanceof Employee) {
            $key = (string) ($parts[1] ?? '');
            if ($key === '') {
                return false;
            }
            $meta = is_array($entity->metadata) ? $entity->metadata : [];
            $meta[$key] = $value;
            $entity->metadata = $meta;

            return true;
        }

        if (in_array($parts[0] ?? '', ['pcp_name', 'pcp_phone'], true) && $entity instanceof Client) {
            return $this->upsertPcp($entity, (string) $parts[0], $value);
        }

        $attr = $parts[0] ?? null;
        if (! $attr || ! in_array($attr, $entity->getFillable(), true)) {
            return false;
        }

        if ($attr === 'services_requested') {
            if (is_string($value)) {
                $value = preg_split('/[,;]+/', $value) ?: [$value];
                $value = array_values(array_filter(array_map('trim', $value), fn ($v) => $v !== ''));
            }
            if (is_array($value)) {
                $current = is_array($entity->services_requested) ? $entity->services_requested : [];
                $merged = [];
                foreach (array_merge($current, $value) as $item) {
                    $item = trim((string) $item);
                    if ($item === '') {
                        continue;
                    }
                    $merged[mb_strtolower($item)] = $item;
                }
                $value = array_values($merged);
            }
        }

        if (in_array($attr, ['medical_conditions'], true) && is_string($value) && filled($entity->{$attr})) {
            $current = trim((string) $entity->{$attr});
            $line = trim($value);
            if ($line !== '' && ! str_contains($current, $line)) {
                $entity->{$attr} = trim($current."\n".$line);
            }

            return true;
        }

        if ($attr === 'requires_translator') {
            $entity->requires_translator = $value ? 'Yes' : 'No';

            return true;
        }

        if (in_array($attr, ['lives_with_caregiver'], true) && $entity instanceof Client) {
            $entity->{$attr} = (bool) $value;
            $this->syncAssignmentLiveIn($entity, (bool) $value);

            return true;
        }

        if (in_array($attr, ['live_in', 'lives_with_client'], true) && $entity instanceof Employee && $value) {
            $entity->{$attr} = true;
            $this->syncEmployeeAssignmentLiveIn($entity);

            return true;
        }

        if ($attr === 'member_id' && $entity instanceof Client && $this->compare->looksFabricated('medicare_id', $entity->medicare_id)) {
            // Clear a digit-only value that was previously misfiled as Medicare.
            $entity->medicare_id = null;
        }

        $entity->{$attr} = $value;

        return true;
    }

    protected function writeAuthorization(Client $client, string $attr, mixed $value): bool
    {
        if (! in_array($attr, self::AUTH_ATTRS, true) || $value === null || $value === '') {
            return false;
        }

        $detail = $this->editableCareDetail($client);
        if ($attr === 'monthly_hours') {
            $hours = (float) $value;
            $detail->monthly_hours = $hours;
            $detail->hours_per_week = round($hours / CareDetail::WEEKS_PER_MONTH, 2);
        } else {
            $detail->{$attr} = $value;
        }

        if (! $detail->status) {
            $detail->status = CareDetail::STATUS_ACTIVE;
        }
        if (! $detail->exists) {
            $detail->client_id = $client->id;
            $detail->organization_id = $client->organization_id;
            $detail->status_note = 'Imported by document migration — confirm before billing';
            // care_details.billing_code defaults to T019. DHS Time & Task has no code.
            if ($attr !== 'billing_code' && $detail->billing_code === null) {
                $detail->billing_code = null;
            }
        }
        $detail->save();
        $client->setRelation('migrationCareDetail', $detail);

        if ($attr === 'diagnosis_code' && $this->isEmptyCurrent('client.diagnosis_code', $client->diagnosis_code)) {
            $client->diagnosis_code = (string) $value;
        }
        if ($attr === 'diagnosis_description' && $this->isEmptyCurrent('client.diagnosis_description', $client->diagnosis_description)) {
            $client->diagnosis_description = (string) $value;
        }
        if (in_array($attr, ['diagnosis_code', 'diagnosis_description'], true)) {
            $existing = is_array($client->diagnoses) ? $client->diagnoses : [];
            if ($existing === [] && filled($client->diagnosis_code)) {
                $client->diagnoses = [[
                    'code' => (string) ($client->diagnosis_code ?? ''),
                    'description' => (string) ($client->diagnosis_description ?? ''),
                ]];
            }
        }

        return true;
    }

    protected function editableCareDetail(Client $client): CareDetail
    {
        $cached = $client->relationLoaded('migrationCareDetail')
            ? $client->getRelation('migrationCareDetail')
            : null;
        if ($cached instanceof CareDetail) {
            return $cached;
        }

        $active = $client->careDetails()
            ->where('status', CareDetail::STATUS_ACTIVE)
            ->orderByDesc('id')
            ->first();
        if ($active) {
            $client->setRelation('migrationCareDetail', $active);

            return $active;
        }

        $detail = new CareDetail;
        $client->setRelation('migrationCareDetail', $detail);

        return $detail;
    }

    protected function writeAssignment(Client $client, string $attr, mixed $value): bool
    {
        if ($attr !== 'relationship') {
            return false;
        }
        $relationship = trim((string) $value);
        if (! in_array($relationship, self::RELATIONSHIPS, true)) {
            return false;
        }
        $assignment = $this->compare->soleActiveAssignment($client);
        if (! $assignment || filled($assignment->relationship)) {
            return false;
        }
        $assignment->relationship = $relationship;
        $assignment->save();

        return true;
    }

    protected function syncAssignmentLiveIn(Client $client, bool $liveIn): void
    {
        if (! $liveIn) {
            return;
        }
        $assignment = $this->compare->soleActiveAssignment($client);
        if (! $assignment || $assignment->live_in) {
            return;
        }
        $assignment->live_in = true;
        $assignment->save();
        $client->lives_with_caregiver = true;
    }

    protected function syncEmployeeAssignmentLiveIn(Employee $employee): void
    {
        $active = CaregiverAssignment::query()
            ->where('employee_id', $employee->id)
            ->where('status', 'Active')
            ->whereNull('ended_at')
            ->get();
        if ($active->count() !== 1) {
            return;
        }
        $assignment = $active->first();
        if ($assignment->live_in) {
            return;
        }
        $assignment->live_in = true;
        $assignment->save();
        $client = Client::withoutGlobalScopes()->find($assignment->client_id);
        if ($client && $client->lives_with_caregiver !== true) {
            $client->lives_with_caregiver = true;
            $client->save();
        }
    }

    protected function upsertPcp(Client $client, string $field, mixed $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }
        $client->load('contacts');
        $pcp = $client->contacts->first(function ($contact) {
            $type = strtolower((string) ($contact->type ?? ''));
            $role = strtolower((string) ($contact->pivot->role ?? ''));

            return str_contains($type, 'primary care')
                || str_contains($role, 'primary care')
                || str_contains($role, 'pcp');
        });

        if ($field === 'pcp_name') {
            if (! $pcp) {
                $contact = new Contact([
                    'name' => (string) $value,
                    'type' => Contact::TYPE_PCP,
                    'is_active' => true,
                ]);
                $contact->organization_id = $client->organization_id;
                $contact->save();
                $client->contacts()->attach($contact->id, ['role' => Contact::TYPE_PCP]);
                $client->unsetRelation('contacts');
                $client->load('contacts');

                return true;
            }
            if (trim((string) $pcp->name) === '') {
                $pcp->name = (string) $value;
                $pcp->save();

                return true;
            }

            return false;
        }

        if ($field === 'pcp_phone' && $pcp && $this->isEmptyCurrent('client.pcp_phone', $pcp->phone)) {
            $pcp->phone = $value;
            $pcp->save();

            return true;
        }

        return false;
    }

    protected function upsertEmergency(Client $client, string $field, mixed $value): bool
    {
        if ($field === '') {
            return false;
        }

        $client->loadMissing('contacts');
        $emergency = $client->contacts->first(fn ($c) => str_contains(strtolower((string) ($c->pivot->role ?? '')), 'emergency'));

        if (! $emergency) {
            if ($field !== 'name' || ! $value) {
                return false;
            }
            $contact = new Contact([
                'name' => (string) $value,
                'type' => Contact::TYPE_FAMILY_EMERGENCY,
            ]);
            $contact->organization_id = $client->organization_id;
            $contact->save();
            $client->contacts()->attach($contact->id, ['role' => 'emergency · ']);
            $client->unsetRelation('contacts');
            $client->load('contacts');

            return true;
        }

        if ($field === 'relationship') {
            $client->contacts()->updateExistingPivot($emergency->id, [
                'role' => 'emergency · '.(string) $value,
            ]);

            return true;
        }

        if (in_array($field, ['name', 'phone', 'email'], true)) {
            if (! $this->isEmptyCurrent('client.emergency.'.$field, $emergency->{$field})) {
                return false;
            }
            $emergency->{$field} = $value;
            $emergency->save();

            return true;
        }

        return false;
    }
}
