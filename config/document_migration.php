<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Local Google Drive for Desktop root
    |--------------------------------------------------------------------------
    |
    | Absolute path to the shared Drive folder mounted on this machine.
    | Used when drive_source = desktop. Google Drive API is not required.
    |
    */

    'drive_root' => env('DRIVE_MIGRATION_ROOT', ''),

    /*
    |--------------------------------------------------------------------------
    | Local server directory (extracted ZIP / copied PDFs)
    |--------------------------------------------------------------------------
    |
    | Absolute path on this server used when drive_source = local.
    | Same filesystem scan/import as Desktop — useful after uploading a ZIP
    | of the shared Drive folder and extracting it under storage/.
    |
    */

    'local_root' => env('DRIVE_MIGRATION_LOCAL_ROOT') ?: storage_path('app/document-migration-local'),

    /*
    |--------------------------------------------------------------------------
    | Default Drive connection mode
    |--------------------------------------------------------------------------
    |
    | google_api — OAuth client_id / client_secret / refresh_token + folder id (default)
    | desktop    — Google Drive for Desktop local path (DRIVE_MIGRATION_ROOT)
    | local      — server directory path (DRIVE_MIGRATION_LOCAL_ROOT / extracted ZIP)
    |
    */

    'drive_source_default' => env('DRIVE_MIGRATION_SOURCE', 'google_api'),

    /*
    |--------------------------------------------------------------------------
    | Google Drive API — dedicated OAuth client (Drive scope only)
    |--------------------------------------------------------------------------
    |
    | Separate from GOOGLE_WORKSPACE_* (Gmail / Workspace). Use an OAuth client
    | whose refresh token was granted:
    |   https://www.googleapis.com/auth/drive
    |
    | Required: DRIVE_MIGRATION_GOOGLE_CLIENT_ID / SECRET / REFRESH_TOKEN / FOLDER_ID
    | Token endpoint: https://oauth2.googleapis.com/token
    | Drive API: https://www.googleapis.com/drive/v3/...
    |
    */

    'google' => [
        'client_id' => env('DRIVE_MIGRATION_GOOGLE_CLIENT_ID'),
        'client_secret' => env('DRIVE_MIGRATION_GOOGLE_CLIENT_SECRET'),
        'refresh_token' => env('DRIVE_MIGRATION_GOOGLE_REFRESH_TOKEN'),
        'folder_id' => env('DRIVE_MIGRATION_GOOGLE_FOLDER_ID', ''),
        'account_label' => env('DRIVE_MIGRATION_GOOGLE_ACCOUNT', ''),
        'scope' => env('DRIVE_MIGRATION_GOOGLE_SCOPE', 'https://www.googleapis.com/auth/drive'),
        // Seconds per HTTP call. Raise on slow networks; downloads use max(120, timeout).
        'timeout' => (int) env('DRIVE_MIGRATION_GOOGLE_TIMEOUT', 120),
        'cache_path' => env('DRIVE_MIGRATION_GOOGLE_CACHE', storage_path('app/document-migration-drive-cache')),
        // Retries for timeouts / 429 / 5xx on list + download.
        'max_retries' => (int) env('DRIVE_MIGRATION_GOOGLE_MAX_RETRIES', 4),
        'retry_base_ms' => (int) env('DRIVE_MIGRATION_GOOGLE_RETRY_BASE_MS', 500),
        // Concurrent folder listChildren during dry-scan BFS (clamped 1–12).
        'list_max_parallel' => (int) env('DRIVE_MIGRATION_GOOGLE_LIST_MAX_PARALLEL', 8),
        // Drive files.list page size (API max 1000) — fewer round-trips for big folders.
        'list_page_size' => (int) env('DRIVE_MIGRATION_GOOGLE_LIST_PAGE_SIZE', 1000),
        // Reuse completed tree index across dry scans (0 = always live BFS).
        'tree_cache_ttl_seconds' => (int) env('DRIVE_MIGRATION_GOOGLE_TREE_CACHE_TTL', 43200),
    ],

    /*
    |--------------------------------------------------------------------------
    | Environment gate (local validation first)
    |--------------------------------------------------------------------------
    |
    | Dry-run and import are allowed in local/testing by default. Production
    | (and other non-local envs) stay blocked until DRIVE_MIGRATION_ALLOW_NON_LOCAL
    | is explicitly set to true on that environment after local validation.
    | Chart files always land on the private "local" disk used by DocumentStorageService.
    |
    */

    'allowed_environments' => ['local', 'testing'],

    'allow_non_local' => (bool) env('DRIVE_MIGRATION_ALLOW_NON_LOCAL', false),

    /*
    |--------------------------------------------------------------------------
    | Upload constraints (aligned with portal uploads)
    |--------------------------------------------------------------------------
    */

    'max_kilobytes' => (int) env('DRIVE_MIGRATION_MAX_KILOBYTES', env('UPLOAD_MAX_KILOBYTES', 10240)),

    'allowed_extensions' => [
        'pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'gif', 'heic', 'webp', 'tif', 'tiff',
    ],

    /*
    |--------------------------------------------------------------------------
    | Excel people sheets used for identity matching
    |--------------------------------------------------------------------------
    */

    'people_sheets' => [
        'clients_active' => '1_Clients_Active',
        'client_status' => '10_Client_Status',
        'pending_intake' => '14_Pending_Intake',
        'caregivers' => '2_Caregivers',
        'caregiver_status' => '13_Caregiver_Status',
        'assignments' => '3_Assignments',
    ],

    'queue' => env('DRIVE_MIGRATION_QUEUE', 'default'),

    /*
    |--------------------------------------------------------------------------
    | Dry-scan people matching
    |--------------------------------------------------------------------------
    |
    | After Drive indexing finishes (one worker), Excel people are split into
    | chunk jobs (people per chunk). Run multiple queue:work processes so
    | matching scales across workers. dry_scan_chunk_size aliases batch size.
    |
    */

    'dry_scan_batch_size' => (int) env('DRIVE_MIGRATION_DRY_SCAN_BATCH', 25),

    // People per matching chunk job (falls back to dry_scan_batch_size when unset).
    'dry_scan_chunk_size' => (int) (env('DRIVE_MIGRATION_DRY_SCAN_CHUNK') ?: env('DRIVE_MIGRATION_DRY_SCAN_BATCH', 25)),

    /*
    |--------------------------------------------------------------------------
    | Import parallelism
    |--------------------------------------------------------------------------
    |
    | READY documents are split into chunk jobs. Run multiple queue:work
    | processes to import chunks in parallel.
    |
    */

    'import_chunk_size' => (int) env('DRIVE_MIGRATION_IMPORT_CHUNK', 25),

    /*
    |--------------------------------------------------------------------------
    | Post-import form field extract
    |--------------------------------------------------------------------------
    |
    | After READY PDFs are imported into charts, matched people are split into
    | short chunk jobs (default 5 people each) so form fill stays under the
    | database queue retry_after window. Run multiple queue:work processes to
    | fill many charts in parallel. Disabled in unit/feature tests unless enabled.
    |
    */

    'field_extract_chunk_size' => (int) env('DRIVE_MIGRATION_FIELD_EXTRACT_CHUNK', 5),

    'field_extract_in_tests' => (bool) env('DRIVE_MIGRATION_FIELD_EXTRACT_IN_TESTS', false),

    /*
    | Cap concurrent Google Drive downloads across queue workers (Cache lock slots).
    | Keeps many queue:work processes from stampeding the Drive API.
    */
    'field_extract_max_parallel' => (int) env('DRIVE_MIGRATION_FIELD_EXTRACT_MAX_PARALLEL', 4),

    /*
    | Try regex / auth-parser before OpenAI/Claude when PDF text is extractable.
    | Set false to restore AI-first behavior for debugging.
    */
    'field_extract_regex_first' => (bool) env('DRIVE_MIGRATION_FIELD_EXTRACT_REGEX_FIRST', true),

    /*
    | Max vision Chat Completions attempts per document (image crops + optional PDF upload).
    */
    'field_extract_max_vision_attempts' => (int) env('DRIVE_MIGRATION_FIELD_EXTRACT_MAX_VISION', 2),

    /*
    | AI fill confidence floor (openai/claude). Below this → conflict low_confidence.
    */
    'field_extract_ai_min_confidence' => (float) env('DRIVE_MIGRATION_FIELD_EXTRACT_AI_MIN_CONFIDENCE', 0.85),

    /*
    | Same document-type: extract top-K files when scores are close (1 = winner-only).
    */
    'field_extract_max_files_per_type' => (int) env('DRIVE_MIGRATION_FIELD_EXTRACT_MAX_FILES_PER_TYPE', 2),

    /*
    | Second file is kept only when fileScore is within this gap of the winner.
    */
    'field_extract_multi_file_score_gap' => (int) env('DRIVE_MIGRATION_FIELD_EXTRACT_MULTI_FILE_SCORE_GAP', 200000),

];
