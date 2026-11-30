<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'availity' => [
        'env' => env('AVAILITY_ENV', 'demo'),
        'app_id' => env('AVAILITY_APP_ID'),
        'demo_key' => env('AVAILITY_DEMO_KEY'),
        'demo_secret' => env('AVAILITY_DEMO_SECRET'),
        'prod_key' => env('AVAILITY_PROD_KEY'),
        'prod_secret' => env('AVAILITY_PROD_SECRET'),
        'token_url' => env('AVAILITY_TOKEN_URL', 'https://api.availity.com/v1/token'),
        'api_base_url' => env('AVAILITY_API_BASE_URL', 'https://api.availity.com/availity/v1'),
        'base_url_demo' => env('AVAILITY_BASE_URL_DEMO', 'https://api.availity.com/availity/v1'),
        'base_url_prod' => env('AVAILITY_BASE_URL_PROD', 'https://api.availity.com/availity/v1'),
        'scope_demo' => env('AVAILITY_SCOPE_DEMO', 'healthcare-hipaa-transactions-demo healthcare-hipaa-transactions-demo-demo'),
        'scope_prod' => env('AVAILITY_SCOPE_PROD', 'healthcare-hipaa-transactions'),
        'request_type_code' => env('AVAILITY_REQUEST_TYPE', 'PRE_DETERMINATION'),
        'default_payer_id' => env('AVAILITY_DEFAULT_PAYER_ID', 'BCBSF'),
        'default_diagnosis_code' => env('AVAILITY_DEFAULT_DIAGNOSIS_CODE', 'Z74.8'),
        'place_of_service_code' => env('AVAILITY_PLACE_OF_SERVICE', '12'),
        'patient_relationship_code' => env('AVAILITY_PATIENT_RELATIONSHIP', '18'),
        'submitter_id' => env('AVAILITY_SUBMITTER_ID'),
        'mock_scenario_id' => env('AVAILITY_MOCK_SCENARIO_ID'),
        'endpoints' => [
            'professional_claims' => env('AVAILITY_PROFESSIONAL_CLAIMS_PATH', '/professional-claims'),
            'claim_statuses' => env('AVAILITY_CLAIM_STATUSES_PATH', '/claim-statuses'),
            'configurations' => env('AVAILITY_CONFIGURATIONS_PATH', '/configurations'),
            'coverages' => env('AVAILITY_COVERAGES_PATH', '/coverages'),
        ],
        'token_cache_seconds' => (int) env('AVAILITY_TOKEN_CACHE_SECONDS', 240),
        'timeout' => (int) env('AVAILITY_TIMEOUT', 30),
        'http_retries' => (int) env('AVAILITY_HTTP_RETRIES', 2),
        'http_retry_delay' => (int) env('AVAILITY_HTTP_RETRY_DELAY', 200),
    ],

    'google_maps' => [
        'key' => env('GOOGLE_MAPS_API_KEY'),
    ],

    'claimmd' => [
        // Confirmed at EDI enrollment; overridable without a code change.
        'base_url' => env('CLAIMMD_BASE_URL', 'https://svc.claim.md'),
    ],

    'stedi' => [
        // Real-time eligibility (270/271) + Insurance Discovery.
        // API key stored encrypted in the Credential Vault; base URL/paths
        // confirmable at connection without a code change.
        'base_url' => env('STEDI_BASE_URL', 'https://healthcare.us.stedi.com/2024-04-01'),
        'eligibility_path' => env('STEDI_ELIGIBILITY_PATH', '/change/medicalnetwork/eligibility/v3'),
        'discovery_path' => env('STEDI_DISCOVERY_PATH', '/insurance-discovery/check/v1'),
        'timeout' => (int) env('STEDI_TIMEOUT', 30),
    ],

    // Caregiver exclusion screening.
    'sam_gov' => [
        // SAM.gov Entity/Exclusions API — free API key stored in the Credential
        // Vault. Guarded: no key = no live screening.
        'base_url' => env('SAM_GOV_BASE_URL', 'https://api.sam.gov/entity-information/v4/exclusions'),
        'timeout' => (int) env('SAM_GOV_TIMEOUT', 30),
    ],
    'oig_leie' => [
        // OIG LEIE monthly exclusions file (no key). Off by default because the
        // file is large; enable to have the monthly batch fetch + match it.
        'enabled' => (bool) env('OIG_LEIE_ENABLED', false),
        'file_url' => env('OIG_LEIE_FILE_URL', 'https://oig.hhs.gov/exclusions/downloadables/UPDATED.csv'),
        'timeout' => (int) env('OIG_LEIE_TIMEOUT', 120),
    ],

    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('ANTHROPIC_MODEL', 'claude-sonnet-4-6'),
        'version' => env('ANTHROPIC_VERSION', '2023-06-01'),
        'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
        'timeout' => (int) env('ANTHROPIC_TIMEOUT', 60),
        'retries' => (int) env('ANTHROPIC_RETRIES', 1),
    ],

    'openai' => [
        'key' => env('OPENAI_API_KEY'),
        // Document field extract needs a vision-capable model (scanned PDFs).
        'model' => env('OPENAI_MODEL', 'gpt-4o'),
        'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com'),
        'timeout' => (int) env('OPENAI_TIMEOUT', 90),
        // Optional staff-entered prepaid total (USD). Used only to estimate remaining = prepaid − logged spend.
        // OpenAI does not expose exact remaining credits via API.
        'prepaid_balance_usd' => env('OPENAI_PREPAID_BALANCE_USD'),
        // Approximate list prices ($ / 1M tokens). Adjust when OpenAI changes rates.
        'pricing' => [
            'default' => [
                'input_per_million' => (float) env('OPENAI_PRICE_INPUT_PER_M', 2.50),
                'output_per_million' => (float) env('OPENAI_PRICE_OUTPUT_PER_M', 10.00),
            ],
            'gpt-4o' => [
                'input_per_million' => (float) env('OPENAI_PRICE_GPT4O_INPUT_PER_M', 2.50),
                'output_per_million' => (float) env('OPENAI_PRICE_GPT4O_OUTPUT_PER_M', 10.00),
            ],
            'gpt-4o-mini' => [
                'input_per_million' => (float) env('OPENAI_PRICE_GPT4O_MINI_INPUT_PER_M', 0.15),
                'output_per_million' => (float) env('OPENAI_PRICE_GPT4O_MINI_OUTPUT_PER_M', 0.60),
            ],
        ],
    ],

    // Bank feed for Billing & Claims → Deposits (read-only). sandbox | development | production
    'plaid' => [
        'client_id' => env('PLAID_CLIENT_ID'),
        'secret' => env('PLAID_SECRET'),
        'env' => env('PLAID_ENV', 'sandbox'),
    ],

    // EVV reminders: texts and AI calls only go out when this is true (app notifications always do).
    'evv_reminders' => [
        'live' => (bool) env('EVV_REMINDERS_LIVE', false),
    ],

    'billing' => [
        // Deposits tab only tracks payments on or after this date.
        'deposit_tracking_start' => env('BILLING_DEPOSIT_TRACKING_START', '2026-08-01'),
    ],

];
