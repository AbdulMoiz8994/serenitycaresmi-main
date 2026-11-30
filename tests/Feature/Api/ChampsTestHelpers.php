<?php

// Shared by the CHAMPS agent-API tests (loaded with require_once; not a test file itself).

if (! function_exists('champsCaregiver')) {
    function champsCaregiver(int $orgId, string $first, string $last, array $attrs = [])
    {
        return test()->createEmployee($orgId, array_merge(['first_name' => $first, 'last_name' => $last, 'position' => 'Caregiver'], $attrs));
    }

    function champsRows(string $table = 'champs_status')
    {
        return collect(test()->getJson("/api/software/v1/{$table}")->assertOk()->json('rows'));
    }
}
