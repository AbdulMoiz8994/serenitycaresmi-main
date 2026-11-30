<?php

/*
| Agent software API — write-back policy (POST /api/software/v1/{table}).
|
| The orchestrator (agents/writeback.py) POSTs {key, ...fields} per record. Every accepted write is
| recorded in `agent_actions` (the audit trail). What a write then DOES is decided in
| App\Services\AgentApi\AgentActionApplier: tasks and notes on a client / caregiver are applied
| straight away; a proposed change to authorization data waits for a person to approve it; the rest is
| only recorded. There is deliberately no applier for email, claims/billing or the MDHHS-6200.
*/
return [
    // Tables the orchestrator is allowed to write to (every table its agents write_record() to today).
    'write_tables' => [
        'active_clients', 'applications', 'approvals', 'assignments', 'authorizations', 'calendar_events',
        'caregiver_calls', 'caregiver_client_relations', 'caregivers', 'champs_status', 'claims', 'client_quality_scores',
        'clients', 'compass_notices', 'coverage_checks', 'daaa_pipeline', 'documents', 'eligibility_results', 'evv_weekly_actions',
        'inbound_emails', 'inbound_faxes', 'intake_extracted', 'leads', 'medicaid_assist_status', 'mich_roster',
        'month_close_readiness', 'open_requests', 'ops_digests', 'outbound_fax_queue', 'outreach_leads',
        'prefill_drafts', 'reply_queue', 'sms_threads', 'social_drafts', 'tasks', 'three_way_calls',
    ],

    // Field names never stored, whatever the agent sends.
    'redact_fields' => '/ssn|routing|account_?n|password|secret|token/i',

    'max_fields_bytes' => 65536,
];
