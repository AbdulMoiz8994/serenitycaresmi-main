<?php

namespace App\Services\DocumentMigration;

use App\Models\Client;
use App\Models\Employee;
use App\Models\Intake;
use App\Support\DocumentMigrationNormalizer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class DocumentMigrationMatcher
{
    /**
     * @param  array<string, mixed>  $person
     * @return array{entity_type: ?string, entity_id: ?int, method: ?string, confidence: string, reason: ?string}
     */
    public function match(array $person, ?int $organizationId = null): array
    {
        return ($person['entity_type'] ?? '') === 'caregiver'
            ? $this->matchCaregiver($person, $organizationId)
            : $this->matchClient($person, $organizationId);
    }

    /**
     * @param  array<string, mixed>  $person
     * @return array{entity_type: ?string, entity_id: ?int, method: ?string, confidence: string, reason: ?string}
     */
    public function matchClient(array $person, ?int $organizationId = null): array
    {
        if ($id = DocumentMigrationNormalizer::id($person['medicaid_id'] ?? null)) {
            $hits = $this->clients($organizationId)->where('member_id', $id)->limit(5)->get();
            if ($unique = $this->uniqueHit($hits)) {
                return $this->ok(Client::class, $unique->id, 'medicaid_id', 'exact');
            }
            if ($hits->count() > 1) {
                return $this->review('ambiguous medicaid_id matches');
            }
        }

        if ($id = DocumentMigrationNormalizer::id($person['medicare_id'] ?? null)) {
            $hits = $this->clients($organizationId)->where('medicare_id', $id)->limit(5)->get();
            if ($unique = $this->uniqueHit($hits)) {
                return $this->ok(Client::class, $unique->id, 'medicare_id', 'exact');
            }
            if ($hits->count() > 1) {
                return $this->review('ambiguous medicare_id matches');
            }
        }

        $name = $this->personName($person);
        $dob = $person['dob'] ?? null;
        if ($name !== '' && $dob) {
            $hits = $this->clients($organizationId)->get()->filter(function (Client $c) use ($name, $dob) {
                return DocumentMigrationNormalizer::name($c->first_name, $c->last_name) === $name
                    && optional($c->dob)?->format('Y-m-d') === $dob;
            })->values();
            if ($unique = $this->uniqueHit($hits)) {
                return $this->ok(Client::class, $unique->id, 'name_dob', 'exact');
            }
            if ($hits->count() > 1) {
                return $this->review('ambiguous name+DOB matches');
            }
        }

        $phone = $person['phone_normalized'] ?? null;
        if ($name !== '' && $phone) {
            $hits = $this->clients($organizationId)->get()->filter(function (Client $c) use ($name, $phone) {
                return DocumentMigrationNormalizer::name($c->first_name, $c->last_name) === $name
                    && DocumentMigrationNormalizer::phone($c->phone) === $phone;
            })->values();
            if ($unique = $this->uniqueHit($hits)) {
                return $this->ok(Client::class, $unique->id, 'name_phone', 'exact');
            }
            if ($hits->count() > 1) {
                return $this->review('ambiguous name+phone matches');
            }
        }

        $email = $person['email_normalized'] ?? null;
        if ($name !== '' && $email) {
            $hits = $this->clients($organizationId)->get()->filter(function (Client $c) use ($name, $email) {
                return DocumentMigrationNormalizer::name($c->first_name, $c->last_name) === $name
                    && DocumentMigrationNormalizer::email($c->email) === $email;
            })->values();
            if ($unique = $this->uniqueHit($hits)) {
                return $this->ok(Client::class, $unique->id, 'name_email', 'exact');
            }
            if ($hits->count() > 1) {
                return $this->review('ambiguous name+email matches');
            }
        }

        if ($name !== '') {
            $hits = $this->clients($organizationId)->get()->filter(function (Client $c) use ($name) {
                return DocumentMigrationNormalizer::name($c->first_name, $c->last_name) === $name;
            })->values();
            if ($unique = $this->uniqueHit($hits)) {
                return $this->ok(Client::class, $unique->id, 'name_unique', 'high');
            }
            if ($hits->count() > 1) {
                return $this->review('ambiguous name-only matches');
            }
        }

        $status = strtolower((string) ($person['excel_status'] ?? ''));
        if (str_contains($status, 'pending') || str_contains($status, 'intake')) {
            $intake = $this->matchIntake($person, $organizationId);
            if ($intake['entity_id']) {
                return $intake;
            }
        }

        return $this->review('no deterministic Laravel match');
    }

    /**
     * @param  array<string, mixed>  $person
     * @return array{entity_type: ?string, entity_id: ?int, method: ?string, confidence: string, reason: ?string}
     */
    public function matchCaregiver(array $person, ?int $organizationId = null): array
    {
        if ($id = DocumentMigrationNormalizer::id($person['champs_provider_id'] ?? null)) {
            $hits = $this->employees($organizationId)->where('champs_provider_id', $id)->limit(5)->get();
            if ($unique = $this->uniqueHit($hits)) {
                return $this->ok(Employee::class, $unique->id, 'champs_provider_id', 'exact');
            }
            if ($hits->count() > 1) {
                return $this->review('ambiguous champs_provider_id matches');
            }
        }

        $name = $this->personName($person);
        $phone = $person['phone_normalized'] ?? null;
        if ($name !== '' && $phone) {
            $hits = $this->employees($organizationId)->get()->filter(function (Employee $e) use ($name, $phone) {
                return DocumentMigrationNormalizer::name($e->first_name, $e->last_name) === $name
                    && DocumentMigrationNormalizer::phone($e->phone) === $phone;
            })->values();
            if ($unique = $this->uniqueHit($hits)) {
                return $this->ok(Employee::class, $unique->id, 'name_phone', 'exact');
            }
            if ($hits->count() > 1) {
                return $this->review('ambiguous name+phone matches');
            }
        }

        $email = $person['email_normalized'] ?? null;
        if ($name !== '' && $email) {
            $hits = $this->employees($organizationId)->get()->filter(function (Employee $e) use ($name, $email) {
                return DocumentMigrationNormalizer::name($e->first_name, $e->last_name) === $name
                    && DocumentMigrationNormalizer::email($e->email) === $email;
            })->values();
            if ($unique = $this->uniqueHit($hits)) {
                return $this->ok(Employee::class, $unique->id, 'name_email', 'exact');
            }
            if ($hits->count() > 1) {
                return $this->review('ambiguous name+email matches');
            }
        }

        $dob = $person['dob'] ?? null;
        if ($name !== '' && $dob) {
            $hits = $this->employees($organizationId)->get()->filter(function (Employee $e) use ($name, $dob) {
                return DocumentMigrationNormalizer::name($e->first_name, $e->last_name) === $name
                    && optional($e->date_of_birth)?->format('Y-m-d') === $dob;
            })->values();
            if ($unique = $this->uniqueHit($hits)) {
                return $this->ok(Employee::class, $unique->id, 'name_dob', 'exact');
            }
            if ($hits->count() > 1) {
                return $this->review('ambiguous name+DOB matches');
            }
        }

        if ($name !== '') {
            $hits = $this->employees($organizationId)->get()->filter(function (Employee $e) use ($name) {
                return DocumentMigrationNormalizer::name($e->first_name, $e->last_name) === $name;
            })->values();
            if ($unique = $this->uniqueHit($hits)) {
                return $this->ok(Employee::class, $unique->id, 'name_unique', 'high');
            }
            if ($hits->count() > 1) {
                return $this->review('ambiguous name-only matches');
            }
        }

        return $this->review('no deterministic Laravel match');
    }

    /**
     * @param  array<string, mixed>  $person
     * @return array{entity_type: ?string, entity_id: ?int, method: ?string, confidence: string, reason: ?string}
     */
    protected function matchIntake(array $person, ?int $organizationId = null): array
    {
        $name = $this->personName($person);
        $dob = $person['dob'] ?? null;
        if ($name !== '' && $dob) {
            $hits = $this->intakes($organizationId)->get()->filter(function (Intake $i) use ($name, $dob) {
                return DocumentMigrationNormalizer::name($i->first_name, $i->last_name) === $name
                    && optional($i->dob)?->format('Y-m-d') === $dob;
            })->values();
            if ($unique = $this->uniqueHit($hits)) {
                return $this->ok(Intake::class, $unique->id, 'intake_name_dob', 'high');
            }
        }

        $phone = $person['phone_normalized'] ?? null;
        if ($name !== '' && $phone) {
            $hits = $this->intakes($organizationId)->get()->filter(function (Intake $i) use ($name, $phone) {
                return DocumentMigrationNormalizer::name($i->first_name, $i->last_name) === $name
                    && DocumentMigrationNormalizer::phone($i->phone) === $phone;
            })->values();
            if ($unique = $this->uniqueHit($hits)) {
                return $this->ok(Intake::class, $unique->id, 'intake_name_phone', 'high');
            }
        }

        return $this->review('no deterministic Laravel match');
    }

    /**
     * @param  array<string, mixed>  $person
     */
    protected function personName(array $person): string
    {
        $name = trim((string) ($person['normalized_name'] ?? ''));
        if ($name !== '') {
            return $name;
        }

        return DocumentMigrationNormalizer::name(
            $person['first_name'] ?? null,
            $person['last_name'] ?? null
        );
    }

    protected function clients(?int $organizationId): Builder
    {
        return Client::withoutGlobalScopes()
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId));
    }

    protected function employees(?int $organizationId): Builder
    {
        return Employee::withoutGlobalScopes()
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId));
    }

    protected function intakes(?int $organizationId): Builder
    {
        return Intake::withoutGlobalScopes()
            ->when($organizationId, fn ($q) => $q->where('organization_id', $organizationId));
    }

    protected function uniqueHit(Collection $hits): mixed
    {
        return $hits->count() === 1 ? $hits->first() : null;
    }

    /**
     * @return array{entity_type: string, entity_id: int, method: string, confidence: string, reason: null}
     */
    protected function ok(string $type, int $id, string $method, string $confidence): array
    {
        return [
            'entity_type' => $type,
            'entity_id' => $id,
            'method' => $method,
            'confidence' => $confidence,
            'reason' => null,
        ];
    }

    /**
     * @return array{entity_type: null, entity_id: null, method: null, confidence: string, reason: string}
     */
    protected function review(string $reason): array
    {
        return [
            'entity_type' => null,
            'entity_id' => null,
            'method' => null,
            'confidence' => str_contains($reason, 'ambiguous') ? 'ambiguous' : 'not_found',
            'reason' => $reason,
        ];
    }
}
