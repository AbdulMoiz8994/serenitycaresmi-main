<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Rippling REST Platform API v2 (payroll / HRIS)
    |--------------------------------------------------------------------------
    |
    | Client decision: use Rippling for payroll — do not use AccountantsWorld.
    | Auth for customer/internal integrations: Bearer API token from
    | Rippling → Developer → API credentials (inherits creator permissions).
    | Base: https://rest.ripplingapis.com  (do not start new work on V1 api.rippling.com)
    |
    */
    'api_token' => env('RIPPLING_API_TOKEN'),
    'base_url' => env('RIPPLING_BASE_URL', 'https://rest.ripplingapis.com'),
    'api_version' => env('RIPPLING_API_VERSION', '2024-01-01'),
    'timeout' => (int) env('RIPPLING_TIMEOUT', 30),
];
