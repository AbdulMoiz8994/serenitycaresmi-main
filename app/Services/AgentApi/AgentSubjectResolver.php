<?php

namespace App\Services\AgentApi;

use App\Models\Client;
use App\Models\Employee;

/**
 * Finds the client / caregiver an agent write is about. Agents identify people by name, so a
 * match must be unique inside the organization — an ambiguous or unknown name resolves to null
 * and the write is only recorded, never attached to the wrong person.
 */
class AgentSubjectResolver
{
    public function client(int $organizationId, string $key, array $fields): ?Client
    {
        $query = Client::withoutGlobalScopes()->where('organization_id', $organizationId);

        if (! empty($fields['client_id'])) {
            return (clone $query)->whereKey((int) $fields['client_id'])->first();
        }

        return $this->byName($query, (string) ($fields['client'] ?? $key));
    }

    public function caregiver(int $organizationId, string $key, array $fields): ?Employee
    {
        $query = Employee::withoutGlobalScopes()
            ->where('organization_id', $organizationId)
            ->where('position', 'Caregiver');

        if (! empty($fields['caregiver_id'])) {
            return (clone $query)->whereKey((int) $fields['caregiver_id'])->first();
        }

        return $this->byName($query, (string) ($fields['caregiver'] ?? $key));
    }

    /** "First Last" (extra words go to the last name); exactly one match or null. */
    private function byName($query, string $name)
    {
        $parts = preg_split('/\s+/', trim($name), 2);
        if (count($parts) < 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        $matches = $query
            ->whereRaw('LOWER(first_name) = ?', [mb_strtolower($parts[0])])
            ->whereRaw('LOWER(last_name) = ?', [mb_strtolower($parts[1])])
            ->limit(2)
            ->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }
}
