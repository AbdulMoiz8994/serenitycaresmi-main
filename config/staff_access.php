<?php

/*
|--------------------------------------------------------------------------
| Staff access catalog (Sep 29 2026)
|--------------------------------------------------------------------------
| One checkbox ("box") = one plain-English permission a person can be given.
| Each box grants one or more permission slugs; route middleware and views
| check the slugs. A person's access = the union of the slugs of their
| checked boxes. Role (staff type) defaults are stored in permission_role;
| per-person changes are stored in permission_user (granted 1 / 0).
|
| Existing slugs are kept and mapped into boxes so older routes keep working.
*/

return [

    'groups' => [
        'clients' => ['label' => 'Clients', 'boxes' => [
            'cl_view' => ['See clients', null, ['view_clients']],
            'cl_edit' => ['Add & edit clients', null, ['add_clients', 'edit_clients', 'send_client_requests']],
            'cl_ssn' => ['See SSN & Medicaid ID', null, ['view_client_ssn']],
            'cl_del' => ['Delete clients', null, ['delete_clients']],
        ]],
        'caregivers' => ['label' => 'Caregivers', 'boxes' => [
            'cg_view' => ['See caregivers', null, ['view_caregivers']],
            'cg_edit' => ['Add & edit caregivers', null, ['edit_caregivers']],
            'cg_stubs' => ['See caregiver pay stubs', 'Their own pay stubs and what they are owed', ['view_pay_stubs']],
            'cg_ssn' => ['See caregiver SSN', null, ['view_caregiver_ssn']],
        ]],
        'care' => ['label' => 'Care', 'boxes' => [
            'au_view' => ['See authorizations', null, ['view_authorizations']],
            'au_edit' => ['Edit & renew authorizations', null, ['edit_authorizations']],
            'cal' => ['Calendar & assessments', null, ['view_calendar', 'manage_schedules']],
            'evv' => ['Compliance & EVV', 'Visit log, check-ins, wellness calls', ['view_compliance', 'view_visit_reports', 'manage_visit_reports']],
            'forms' => ['Forms & e-sign', null, ['view_forms', 'manage_forms']],
        ]],
        'background' => ['label' => 'Background checks', 'boxes' => [
            'bg_view' => ['See results', null, ['view_background_checks']],
            'bg_run' => ['Run checks & clear matches', null, ['run_background_checks']],
        ]],
        'billing' => ['label' => 'Billing', 'boxes' => [
            'bi_status' => ['See invoice & claim status', 'No dollar amounts', ['view_invoice_status']],
            'bi_amt' => ['See dollar amounts', 'Billed, paid, balances, rates', ['view_invoice_status', 'view_billing_amounts', 'view_billing', 'view_billing_claims_audit']],
            'bi_run' => ['Create & submit invoices / claims', null, ['run_billing', 'manage_invoices', 'edit_billing_claims_audit', 'override_billing_claims_audit']],
            'bi_pay' => ['Record & match payments', null, ['record_payments']],
        ]],
        'payroll' => ['label' => 'Payroll', 'boxes' => [
            'pr_totals' => ['See payroll totals & pay rates', null, ['view_payroll', 'export_payroll', 'view_pay_stubs']],
            'pr_run' => ['Run the pay batch', null, ['run_payroll', 'edit_payroll']],
            'pr_hold' => ['Release pay holds', null, ['release_payroll_hold']],
        ]],
        'communications' => ['label' => 'Communications', 'boxes' => [
            'co_case' => ['Calls & messages with case workers', 'ASWs and case coordinators', ['view_casework_comms', 'view_communications', 'view_notifications']],
            'co_client' => ['Client & family messages', null, ['view_client_comms', 'view_communications', 'view_notifications']],
            'co_cg' => ['Caregiver messages', null, ['view_caregiver_comms', 'view_communications', 'view_notifications']],
            'co_send' => ['Send emails, texts & faxes', null, ['send_communications', 'send_faxes', 'manage_secure_messages']],
        ]],
        'reports' => ['label' => 'Reports', 'boxes' => [
            'rp_ops' => ['Reports without dollar amounts', 'Also Data Exploration', ['view_reports', 'view_data_exploration']],
            'rp_money' => ['Money reports', 'Revenue, AR, payroll & margin, money in Data Exploration', ['view_money_reports']],
        ]],
        'office' => ['label' => 'Office', 'boxes' => [
            'dash' => ['Dashboard', null, ['view_dashboard']],
            'dir' => ['Directory', null, ['view_directory']],
            'wq' => ['Workflow Queues & tasks', null, ['view_workflow_queue', 'view_tasks', 'manage_tasks']],
            'wq_ok' => ['Approve, only while Away mode is on', 'For the Office Manager', ['approve_away_mode']],
            'staff' => ['Staff, agents & security settings', 'Owner level', ['view_staff', 'add_staff', 'edit_staff', 'delete_staff', 'manage_permissions', 'manage_ai_agents', 'manage_settings', 'approve_queue_items', 'manage_communication_templates', 'manage_request_templates', 'manage_notifications', 'view_locations', 'add_locations', 'edit_locations', 'delete_locations', 'switch_locations']],
        ]],
    ],

    /* Module label used for new permission rows (existing rows keep theirs). */
    'new_slugs' => [
        'view_caregivers' => 'Caregivers', 'edit_caregivers' => 'Caregivers', 'view_pay_stubs' => 'Caregivers', 'view_caregiver_ssn' => 'Caregivers',
        'view_authorizations' => 'Authorizations', 'edit_authorizations' => 'Authorizations', 'view_compliance' => 'Compliance',
        'view_background_checks' => 'Background Checks', 'run_background_checks' => 'Background Checks',
        'view_invoice_status' => 'Billing', 'view_billing_amounts' => 'Billing', 'record_payments' => 'Billing',
        'view_casework_comms' => 'Communications', 'view_client_comms' => 'Communications', 'view_caregiver_comms' => 'Communications', 'send_faxes' => 'Communications',
        'view_reports' => 'Reports', 'view_money_reports' => 'Reports',
        'view_directory' => 'Directory', 'view_workflow_queue' => 'Workflow Queue', 'approve_away_mode' => 'Workflow Queue', 'manage_settings' => 'Settings',
    ],

    /*
    | Staff types. role = roles.name (existing roles keep their names).
    | 'all' = every box. Types flagged 'legacy' still work but are not offered.
    */
    'types' => [
        'owner' => ['role' => 'Administrator', 'label' => 'Owner', 'desc' => 'Everything, the only approver, and staff, agent and security settings.', 'all' => true],
        'manager' => ['role' => 'Office Manager', 'label' => 'Office Manager', 'desc' => 'Runs the office when you are out. Everything except staff and security settings. Approves only while Away mode is on.',
            'boxes' => ['cl_view', 'cl_edit', 'cl_ssn', 'cg_view', 'cg_edit', 'cg_stubs', 'cg_ssn', 'au_view', 'au_edit', 'cal', 'evv', 'forms', 'bg_view', 'bg_run', 'bi_status', 'bi_amt', 'bi_run', 'bi_pay', 'pr_totals', 'pr_run', 'pr_hold', 'co_case', 'co_client', 'co_cg', 'co_send', 'rp_ops', 'rp_money', 'dash', 'dir', 'wq', 'wq_ok']],
        'billing' => ['role' => 'Billing & Payroll', 'label' => 'Billing & Payroll', 'desc' => 'Billing, claims, payments and payroll with full dollar amounts. Sees clients and caregivers but not SSNs.',
            'boxes' => ['cl_view', 'cg_view', 'cg_stubs', 'au_view', 'evv', 'bi_status', 'bi_amt', 'bi_run', 'bi_pay', 'pr_totals', 'pr_run', 'pr_hold', 'co_case', 'co_send', 'rp_ops', 'rp_money', 'dash', 'dir', 'wq']],
        'coordinator' => ['role' => 'Case Coordinator', 'label' => 'Case Coordinator', 'desc' => 'Clients, intake, authorizations and case-worker calls. Sees caregiver pay stubs and invoice status, never billing dollar amounts.',
            'boxes' => ['cl_view', 'cl_edit', 'cg_view', 'cg_stubs', 'au_view', 'au_edit', 'cal', 'evv', 'forms', 'bg_view', 'bi_status', 'co_case', 'co_client', 'co_cg', 'co_send', 'rp_ops', 'dash', 'dir', 'wq']],
        'compliance' => ['role' => 'Compliance & HR', 'label' => 'Compliance & HR', 'desc' => 'Caregivers, background checks, documents, EVV and wellness calls. No billing or payroll money.',
            'boxes' => ['cl_view', 'cg_view', 'cg_edit', 'au_view', 'cal', 'evv', 'forms', 'bg_view', 'bg_run', 'co_case', 'co_cg', 'co_send', 'rp_ops', 'dash', 'dir', 'wq']],
        'readonly' => ['role' => 'Read-only / Auditor', 'label' => 'Read-only / Auditor', 'desc' => 'See and export only, for an accountant, auditor or state reviewer. Set an access end date.',
            'boxes' => ['cl_view', 'cg_view', 'cg_stubs', 'au_view', 'evv', 'bg_view', 'bi_status', 'bi_amt', 'pr_totals', 'rp_ops', 'rp_money', 'dash', 'dir']],
        'legacy_ops' => ['role' => 'Operations Staff', 'label' => 'Operations Staff (old)', 'legacy' => true,
            'boxes' => ['cl_view', 'cl_edit', 'cg_view', 'cg_stubs', 'au_view', 'au_edit', 'cal', 'evv', 'forms', 'bg_view', 'bi_status', 'co_case', 'co_client', 'co_cg', 'co_send', 'rp_ops', 'dash', 'dir', 'wq']],
    ],

    /* Roles that are office staff (web portal users). */
    'office_roles' => ['Administrator', 'Office Manager', 'Billing & Payroll', 'Case Coordinator', 'Compliance & HR', 'Read-only / Auditor', 'Operations Staff'],

    /*
    | Area guard: first URL segment => any one of these slugs is enough.
    | Checked for every signed-in, non-super-admin user on web routes.
    */
    'areas' => [
        'dashboard' => ['view_dashboard'],
        'clients' => ['view_clients'], 'intakes' => ['view_clients'], 'intake-tracker' => ['view_clients'], 'leads' => ['view_clients'], 'live-in' => ['view_clients'], 'ai' => ['view_clients'],
        'caregivers' => ['view_caregivers'], 'employees' => ['view_caregivers'],
        'authorizations' => ['view_authorizations'],
        'compliance' => ['view_compliance'], 'visit-reports' => ['view_compliance'],
        'documents' => ['view_clients', 'view_caregivers'],
        'background-checks' => ['view_background_checks'],
        'billing-claims-audit' => ['view_billing_amounts'], 'billing-claims-audit-bulk-import' => ['view_billing_amounts'],
        'billing-deposits' => ['view_billing_amounts'], 'billing-payment-reviews' => ['view_billing_amounts'], 'caregiver-deductions' => ['view_billing_amounts'],
        'payroll' => ['view_payroll'],
        'communications' => ['view_communications'], 'efax' => ['view_communications'], 'messages' => ['view_communications'],
        'calendar' => ['view_calendar'], 'schedule' => ['view_calendar'], 'work-shifts' => ['view_calendar'],
        'directory' => ['view_directory'], 'contacts' => ['view_directory'],
        'reports' => ['view_reports'],
        'data-exploration' => ['view_data_exploration'], 'exploration' => ['view_data_exploration'],
        'forms' => ['view_forms'], 'forms-library' => ['view_forms'], 'request-templates' => ['view_forms'],
        'workflow-queues' => ['view_workflow_queue'], 'tasks' => ['view_workflow_queue'],
        'staff' => ['view_staff'], 'users' => ['view_staff'], 'roles' => ['view_staff'],
        'settings' => ['manage_settings'], 'api-keys' => ['manage_settings'], 'locations' => ['manage_settings'], 'integrations' => ['manage_settings'],
    ],

    /* Exact paths that open with a narrower permission than their area. */
    'exceptions' => [
        'billing-claims-audit' => ['view_invoice_status'],  // status-only page when amounts are not allowed
    ],
    'patterns' => [
        '#^payroll/\d+/stub$#' => ['view_pay_stubs'],
    ],

    /* Leftover template demo pages: super admin only. */
    'demo_segments' => ['add-product', 'alerts', 'avatars', 'bar-chart', 'basic-tables', 'blank', 'breadcrumb', 'buttons', 'buttons-group', 'cards', 'carousel', 'chat', 'code-generator', 'coming-soon', 'create-invoice', 'data-tables', 'dropdowns', 'error-404', 'error-500', 'error-503', 'faq', 'file-manager', 'form-elements', 'form-layout', 'image', 'image-generator', 'inbox-details', 'invoices', 'line-chart', 'links', 'list', 'modals', 'pagination', 'pie-chart', 'popovers', 'pricing-tables', 'products-list', 'progress-bar', 'ribbons', 'single-invoice', 'single-transaction', 'spinners', 'success', 'support-ticket-reply', 'support-tickets', 'tabs', 'task-kanban', 'task-list', 'template', 'text-generator', 'tooltips', 'transactions', 'video-generator', 'videos'],

    /* Pages where stray dollar amounts are masked for people without "See dollar amounts". */
    'mask_money_on' => ['dashboard', 'clients', 'workflow-queues', 'tasks', 'compliance', 'authorizations', 'calendar', 'reports', 'data-exploration', 'directory', 'communications', 'intakes', 'intake-tracker', 'leads', 'billing-claims-audit'],

    /* Reports hub pages that show dollars. */
    'money_reports' => ['overview', 'revenue', 'ar', 'payroll'],

    'invite_hours' => 72,
];
