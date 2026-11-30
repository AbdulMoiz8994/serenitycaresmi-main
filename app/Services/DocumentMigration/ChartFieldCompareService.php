<?php

namespace App\Services\DocumentMigration;

use App\Models\CareDetail;
use App\Models\CaregiverAssignment;
use App\Models\Client;
use App\Models\Employee;
use App\Support\DocumentMigrationNormalizer;
use Illuminate\Database\Eloquent\Model;

class ChartFieldCompareService
{
    /**
     * @param  array<string, mixed>  $extracted  key => value (DriveFieldMap keys)
     * @return array{fills: list<array<string, mixed>>, conflicts: list<array<string, mixed>>, skipped: list<array<string, mixed>>}
     */
    public function compare(Model $entity, string $documentType, array $extracted, ?string $sourcePath = null): array
    {
        $def = DriveFieldMap::definition($documentType);
        if (! $def || $extracted === []) {
            return ['fills' => [], 'conflicts' => [], 'skipped' => []];
        }

        $fills = [];
        $conflicts = [];
        $skipped = [];

        foreach ($extracted as $key => $proposed) {
            $path = $def['paths'][$key] ?? null;
            if (! $path || $proposed === null || $proposed === '') {
                continue;
            }

            // Live-In paths that don't apply to this entity type
            if ($entity instanceof Client && str_starts_with($path, 'employee.')) {
                continue;
            }
            if ($entity instanceof Employee && str_starts_with($path, 'client.')) {
                continue;
            }

            $current = $this->readPath($entity, $path);
            $currentNorm = $this->normalizeForCompare($key, $current);
            $proposedNorm = $this->normalizeForCompare($key, $proposed);

            if ($proposedNorm === null || $proposedNorm === '') {
                continue;
            }

            // Never stage known-fake / placeholder OCR values.
            if ($this->looksFabricated($key, $proposedNorm)) {
                continue;
            }

            $row = [
                'key' => $key,
                'path' => $path,
                'document_type' => $documentType,
                'source_path' => $sourcePath,
                'current' => $current,
                'proposed' => $proposed,
            ];

            // Treat prior fabricated fills as empty so a genuine PDF value can replace them.
            if ($this->isEmpty($currentNorm) || $this->looksFabricated($key, $currentNorm)) {
                $fills[] = $row;
                continue;
            }

            if ($this->valuesEqual($key, $currentNorm, $proposedNorm)) {
                $skipped[] = $row;
                continue;
            }

            // Name fields: always conflict when both set (never silent overwrite)
            $conflicts[] = $row;
        }

        return compact('fills', 'conflicts', 'skipped');
    }

    /**
     * Merge multiple compare results (later docs append; fills win over skip for same path if earlier empty).
     *
     * @param  list<array{fills: list<array<string, mixed>>, conflicts: list<array<string, mixed>>, skipped: list<array<string, mixed>>}>  $parts
     * @return array{fills: list<array<string, mixed>>, conflicts: list<array<string, mixed>>, skipped: list<array<string, mixed>>}
     */
    public function merge(array $parts): array
    {
        $fillsByPath = [];
        $conflictsByPath = [];
        $skippedByPath = [];

        foreach ($parts as $part) {
            foreach ($part['fills'] ?? [] as $row) {
                $path = (string) ($row['path'] ?? '');
                if ($path === '') {
                    continue;
                }
                $existing = $fillsByPath[$path] ?? null;
                if ($existing === null || $this->documentTypePriority((string) ($row['document_type'] ?? ''))
                    >= $this->documentTypePriority((string) ($existing['document_type'] ?? ''))) {
                    $fillsByPath[$path] = $row;
                    unset($conflictsByPath[$path], $skippedByPath[$path]);
                }
            }
            foreach ($part['conflicts'] ?? [] as $row) {
                $path = (string) ($row['path'] ?? '');
                if ($path !== '' && ! isset($fillsByPath[$path])) {
                    $conflictsByPath[$path] = $row;
                    unset($skippedByPath[$path]);
                }
            }
            foreach ($part['skipped'] ?? [] as $row) {
                $path = (string) ($row['path'] ?? '');
                if ($path !== '' && ! isset($fillsByPath[$path]) && ! isset($conflictsByPath[$path])) {
                    $skippedByPath[$path] = $row;
                }
            }
        }

        return [
            'fills' => array_values($fillsByPath),
            'conflicts' => array_values($conflictsByPath),
            'skipped' => array_values($skippedByPath),
        ];
    }

    /**
     * Prefer insurance/ID sources over application/referral when the same path appears twice.
     */
    protected function documentTypePriority(string $type): int
    {
        return match ($type) {
            'Insurance Card' => 100,
            'ID', 'Caregiver ID', 'Driver License' => 90,
            'Prior Authorization Request', 'Time & Task Sheet', 'MCO Authorization' => 85,
            'MDHHS-6200 Medical Needs' => 70,
            'Client Application (signed)' => 60,
            'Referral Form' => 50,
            'Live-In Attestation' => 45,
            default => 40,
        };
    }

    public function readPath(Model $entity, string $path): mixed
    {
        $parts = explode('.', $path);
        $root = array_shift($parts);

        if ($root === 'client' && ! $entity instanceof Client) {
            return null;
        }
        if ($root === 'employee' && ! $entity instanceof Employee) {
            return null;
        }
        if ($root === 'authorization') {
            if (! $entity instanceof Client) {
                return null;
            }
            $detail = $this->activeCareDetail($entity);
            $attr = $parts[0] ?? null;

            return ($detail && $attr) ? ($detail->{$attr} ?? null) : null;
        }
        if ($root === 'assignment') {
            if (! $entity instanceof Client) {
                return null;
            }
            $assignment = $this->soleActiveAssignment($entity);
            $attr = $parts[0] ?? null;

            return ($assignment && $attr) ? ($assignment->{$attr} ?? null) : null;
        }

        if (($parts[0] ?? null) === 'ssn') {
            if ($entity instanceof Client || $entity instanceof Employee) {
                $last4 = $entity->ssn_last4 ?? null;
                $enc = $entity->ssn_encrypted ?? null;

                return ($last4 || $enc) ? ($last4 ?: '********') : null;
            }
        }

        if (($parts[0] ?? null) === 'emergency' && $entity instanceof Client) {
            $field = $parts[1] ?? null;
            $contact = $entity->relationLoaded('contacts')
                ? $entity->contacts->first(fn ($c) => str_contains(strtolower((string) ($c->pivot->role ?? '')), 'emergency'))
                : $entity->contacts()->get()->first(fn ($c) => str_contains(strtolower((string) ($c->pivot->role ?? '')), 'emergency'));
            if (! $contact || ! $field) {
                return null;
            }
            if ($field === 'relationship') {
                $role = (string) ($contact->pivot->role ?? '');

                return trim(str_ireplace(['emergency', '·', '•'], '', $role)) ?: null;
            }

            return $contact->{$field} ?? null;
        }

        if (($parts[0] ?? null) === 'application_details' && $entity instanceof Employee) {
            $details = $entity->application_details ?? [];
            if (! is_array($details)) {
                $details = [];
            }

            return $details[$parts[1] ?? ''] ?? null;
        }

        if (($parts[0] ?? null) === 'metadata' && $entity instanceof Employee) {
            $meta = $entity->metadata ?? [];
            if (! is_array($meta)) {
                $meta = [];
            }

            return $meta[$parts[1] ?? ''] ?? null;
        }

        if (($parts[0] ?? null) === 'pcp_name' && $entity instanceof Client) {
            return $this->pcpContact($entity)?->name;
        }

        if (($parts[0] ?? null) === 'pcp_phone' && $entity instanceof Client) {
            return $this->pcpContact($entity)?->phone;
        }

        $attr = $parts[0] ?? null;

        return $attr ? ($entity->{$attr} ?? null) : null;
    }

    protected function isEmpty(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }
        if (is_string($value)) {
            return trim($value) === '' || $value === '********';
        }
        if (is_array($value)) {
            return $value === [];
        }

        return false;
    }

    /**
     * Detect placeholder / hallucinated values that must never be kept as chart data.
     */
    public function looksFabricated(string $key, mixed $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }
        if (is_array($value)) {
            return false;
        }

        $s = trim((string) $value);
        $upper = strtoupper($s);
        if (preg_match('/\b(TEST|SAMPLE|DEMO|PLACEHOLDER|N\/A|UNKNOWN|XXX+)\b/', $upper)) {
            return true;
        }

        if ($key === 'member_id') {
            $digits = preg_replace('/\D/', '', $s) ?? '';

            return $digits !== '' && (
                preg_match('/^(\d)\1{5,}$/', $digits)
                || preg_match('/^10{5,}$/', $digits)
                || in_array($digits, ['100000000000', '1234567890', '0123456789', '1111111111', '0000000000'], true)
                || preg_match('/^123456/', $digits)
                || strlen($digits) < 9
                || strlen($digits) > 11
            );
        }

        if ($key === 'medicare_id') {
            $alnum = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $s));
            // Medicare MBIs include letters. A pure numeric value is a misfiled Medicaid ID.
            if ($alnum !== '' && preg_match('/^\d{9,11}$/', $alnum)) {
                return true;
            }
        }

        if (in_array($key, ['intake_date', 'signature_date'], true)) {
            try {
                $dt = new \DateTimeImmutable($s);
            } catch (\Throwable) {
                return true;
            }

            return $dt < new \DateTimeImmutable('2015-01-01')
                || $dt > (new \DateTimeImmutable('today'))->modify('+1 year');
        }

        if ($key === 'address') {
            // Common sample/placeholder street patterns from hallucinated ID cards.
            if (preg_match('/\b(1234|123\s+main|sample|test)\b/i', $s) && preg_match('/\b(elm|main|test)\b/i', $s)) {
                return true;
            }
            if (str_contains($s, '_')) {
                return true;
            }
        }

        if (in_array($key, ['city', 'state'], true)) {
            if (str_contains($s, '_') || preg_match('/\b(date of birth|zip code|state zip|city:)\b/i', $s)) {
                return true;
            }
            if ($key === 'state' && strlen(preg_replace('/[^A-Za-z]/', '', $s) ?? '') !== 2) {
                return true;
            }
        }

        if ($key === 'medical_conditions' && preg_match('/\b(deceased spouse|select yes or no)\b/i', $s)) {
            return true;
        }

        if ($key === 'email' && preg_match('/^(info|admin|office|billing|intake|contact|hello)@/i', $s)) {
            return true;
        }

        if ($key === 'bank_name') {
            if (strlen($s) > 40 || preg_match('/\b(authorize|withdrawal|named below|deposit)\b/i', $s)) {
                return true;
            }
        }

        return false;
    }

    protected function normalizeForCompare(string $key, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if (in_array($key, ['phone', 'cell_phone', 'emergency_phone', 'pcp_phone'], true)) {
            return DocumentMigrationNormalizer::phone(is_string($value) ? $value : (string) $value);
        }
        if (in_array($key, ['email', 'emergency_email'], true)) {
            return DocumentMigrationNormalizer::email(is_string($value) ? $value : (string) $value);
        }
        if ($key === 'ssn') {
            $digits = preg_replace('/\D/', '', (string) $value) ?? '';

            return strlen($digits) >= 4 ? $digits : null;
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_array($value)) {
            return json_encode($value);
        }

        return mb_strtolower(trim((string) $value));
    }

    protected function valuesEqual(string $key, mixed $a, mixed $b): bool
    {
        if ($key === 'ssn') {
            $da = preg_replace('/\D/', '', (string) $a) ?? '';
            $db = preg_replace('/\D/', '', (string) $b) ?? '';
            if (strlen($da) === 9 && strlen($db) === 9) {
                return $da === $db;
            }
            if (strlen($da) === 4 || strlen($db) === 4) {
                return substr($da, -4) === substr($db, -4);
            }
        }

        return $a === $b;
    }

    public function activeCareDetail(Client $client): ?CareDetail
    {
        if ($client->relationLoaded('migrationCareDetail') && $client->getRelation('migrationCareDetail') instanceof CareDetail) {
            return $client->getRelation('migrationCareDetail');
        }

        return $client->careDetails()
            ->where('status', CareDetail::STATUS_ACTIVE)
            ->orderByDesc('id')
            ->first();
    }

    public function soleActiveAssignment(Client $client): ?CaregiverAssignment
    {
        $active = CaregiverAssignment::query()
            ->where('client_id', $client->id)
            ->where('status', 'Active')
            ->whereNull('ended_at')
            ->get();

        return $active->count() === 1 ? $active->first() : null;
    }

    protected function pcpContact(Client $client): ?\App\Models\Contact
    {
        if (! $client->relationLoaded('contacts')) {
            $client->load('contacts');
        }

        return $client->contacts->first(function ($contact) {
            $type = strtolower((string) ($contact->type ?? ''));
            $role = strtolower((string) ($contact->pivot->role ?? ''));

            return str_contains($type, 'primary care')
                || str_contains($role, 'primary care')
                || str_contains($role, 'pcp');
        });
    }
}
