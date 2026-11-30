<?php

namespace App\Services\AgentApi;

use App\Models\AiAgent;
use App\Models\User;

/**
 * What an agent token is allowed to see: always its own organization, optionally
 * narrowed by the linked Staff → AI Agents record (scope_location_ids /
 * scope_client_ids / scope_programs). Empty list = no narrowing on that axis.
 */
final class AgentScope
{
    /**
     * @param  array<int,int>  $locationIds
     * @param  array<int,int>  $clientIds
     * @param  array<int,string>  $programs
     */
    public function __construct(
        public readonly int $organizationId,
        public readonly array $locationIds = [],
        public readonly array $clientIds = [],
        public readonly array $programs = [],
    ) {}

    public static function forUser(User $user): self
    {
        $agent = AiAgent::query()->where('user_id', $user->id)->first();

        return new self(
            (int) $user->organization_id,
            self::ints($agent?->scope_location_ids),
            self::ints($agent?->scope_client_ids),
            array_values(array_filter(array_map('strval', $agent?->scope_programs ?? []))),
        );
    }

    /** A program name ("DHS Home Help", "MICH ICO", …) passes when no program scope is set or one matches. */
    public function allowsProgram(string $programName): bool
    {
        if ($this->programs === []) {
            return true;
        }

        foreach ($this->programs as $program) {
            if (stripos($programName, $program) !== false) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int,int> */
    private static function ints(?array $values): array
    {
        return array_values(array_filter(array_map('intval', $values ?? [])));
    }
}
