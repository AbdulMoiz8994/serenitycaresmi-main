<?php

/*
|--------------------------------------------------------------------------
| Settings menu (Sep 30 2026)
|--------------------------------------------------------------------------
| One place that defines the Settings left menu, which sections are locked
| (Owner only + authenticator code to save), which routes belong to which
| section (for Change history and the save guard), and search keywords.
|
| route  : [route name, params]  — where the menu item opens
| match  : route names (or "settings.global:<tab>") that belong to the section
| lock   : true = Owner only, code required to save
| notify : true = the Owner is emailed when someone else changes it
| tabs   : merged pages shown as a tab strip above the section
| link   : true = opens another part of the app (no settings panel)
*/

return [
    'groups' => [
        'Agency' => [
            ['key' => 'agency', 'label' => 'Agency profile', 'route' => ['settings.global', ['tab' => 'agency-profile']], 'lock' => true, 'notify' => true,
                'match' => ['settings.global:agency-profile', 'settings.global.agency', 'settings.global.agency.signature', 'settings.global.agency.signature.remove'],
                'keywords' => 'legal name npi ein tax id medicaid provider champs taxonomy address phone efax signature representative'],
            ['key' => 'locations', 'label' => 'Locations', 'route' => ['locations.index', []], 'lock' => true,
                'match' => ['locations.index', 'locations.store', 'locations.update', 'locations.destroy'],
                'keywords' => 'office location branch state'],
        ],
        'Money' => [
            ['key' => 'rates', 'label' => 'Rates', 'route' => ['settings.billing-rates', []], 'lock' => true, 'notify' => true,
                'match' => ['settings.billing-rates', 'settings.billing-rates.update'],
                'keywords' => 'mich dhs hourly rate unit rate mco payer t1019 billing rate price'],
            ['key' => 'payroll', 'label' => 'Payroll rules', 'route' => ['settings.employment-defaults', []], 'lock' => true, 'notify' => true,
                'match' => ['settings.employment-defaults', 'settings.employment-defaults.update'],
                'keywords' => 'wage pay rate pay schedule w-2 1099 grace window batch pay day late forms employment defaults'],
            ['key' => 'billing', 'label' => 'Billing submission', 'route' => ['settings.global', ['tab' => 'billing-claims']], 'lock' => true, 'notify' => true,
                'match' => ['settings.global:billing-claims'],
                'keywords' => 'asw email sigma portal availity submission channel generate submit'],
        ],
        'Client setup' => [
            ['key' => 'statuses', 'label' => 'Client statuses', 'route' => ['settings.client-statuses', []],
                'match' => ['settings.client-statuses', 'settings.client-statuses.update'],
                'keywords' => 'status active pending hold discharged change status'],
            ['key' => 'intake', 'label' => 'Intake steps', 'route' => ['settings.onboarding-steps', []],
                'match' => ['settings.onboarding-steps', 'settings.onboarding-steps.update'],
                'keywords' => 'onboarding screening intake steps workflow'],
            ['key' => 'payers', 'label' => 'Insurers & payer rules', 'route' => ['settings.insurers', []],
                'match' => ['settings.insurers', 'settings.insurers.update', 'settings.payer-request-rules', 'settings.payer-request-rules.update'],
                'tabs' => [['label' => 'Insurers & extra steps', 'route' => ['settings.insurers', []]], ['label' => 'How each payer takes requests', 'route' => ['settings.payer-request-rules', []]]],
                'keywords' => 'insurance insurer mco payer request fax portal email prior authorization rules'],
            ['key' => 'checklists', 'label' => 'Checklists', 'route' => ['settings.document-checklist', []],
                'match' => ['settings.document-checklist', 'settings.document-checklist.update', 'settings.care-tasks', 'settings.care-tasks.update'],
                'tabs' => [['label' => 'Client documents', 'route' => ['settings.document-checklist', []]], ['label' => 'Care tasks (clock-out)', 'route' => ['settings.care-tasks', []]]],
                'keywords' => 'document checklist care task clock-out ipad'],
            ['key' => 'doc_migration', 'label' => 'Document migration', 'route' => ['settings.document-migration', []],
                'match' => [
                    'settings.document-migration',
                    'settings.document-migration.verify-drive',
                    'settings.document-migration.excel.inspect',
                    'settings.document-migration.dry-scan.start',
                    'settings.document-migration.dry-scan.drive',
                    'settings.document-migration.dry-scan.batch',
                    'settings.document-migration.dry-scan.finalize',
                    'settings.document-migration.dry-scan.resume',
                    'settings.document-migration.dry-scan.stop',
                    'settings.document-migration.progress',
                    'settings.document-migration.import',
                    'settings.document-migration.clear-all',
                    'settings.document-migration.export',
                ],
                'keywords' => 'document migration google drive excel import one-time'],
            ['key' => 'registry_import', 'label' => 'CSV Import / Export', 'route' => ['settings.registry-import', []],
                'match' => [
                    'settings.registry-import',
                    'settings.registry-import.template',
                    'settings.registry-import.store',
                ],
                'keywords' => 'csv import export clients caregivers users staff assignments compliance bulk upload upsert'],
            ['key' => 'dx', 'label' => 'Diagnosis codes', 'route' => ['settings.diagnosis-codes', []],
                'match' => ['settings.diagnosis-codes', 'settings.diagnosis-codes.update'],
                'keywords' => 'icd-10 icd10 diagnosis code'],
        ],
        'Templates' => [
            ['key' => 'emails', 'label' => 'Email templates', 'route' => ['settings.reassessment-email', []],
                'match' => ['settings.reassessment-email', 'settings.reassessment-email.update', 'settings.time-task-request-email', 'settings.time-task-request-email.update', 'settings.prior-auth-request-email', 'settings.prior-auth-request-email.update', 'settings.live-in-exemption-email', 'settings.live-in-exemption-email.update'],
                'tabs' => [
                    ['label' => 'Reassessment request', 'route' => ['settings.reassessment-email', []]],
                    ['label' => 'Time & Task sheet request', 'route' => ['settings.time-task-request-email', []]],
                    ['label' => 'Prior authorization request', 'route' => ['settings.prior-auth-request-email', []]],
                    ['label' => 'Live-in exemption', 'route' => ['settings.live-in-exemption-email', []]],
                    ['label' => 'Request templates', 'route' => ['request-templates.index', []], 'external' => true],
                ],
                'keywords' => 'email template reassessment time task prior authorization live-in exemption request template'],
            ['key' => 'fax', 'label' => 'Fax cover sheet', 'route' => ['settings.fax-cover-sheet', []],
                'match' => ['settings.fax-cover-sheet', 'settings.fax-cover-sheet.update'],
                'keywords' => 'fax cover confidentiality notice'],
            ['key' => 'languages', 'label' => 'Languages', 'route' => ['settings.global', ['tab' => 'notifications-language']], 'lock' => true,
                'match' => ['settings.global:notifications-language'],
                'keywords' => 'language arabic english'],
        ],
        'Connections' => [
            ['key' => 'integrations', 'label' => 'Integrations', 'route' => ['settings.global', ['tab' => 'integrations']], 'lock' => true, 'notify' => true,
                'match' => ['settings.global:integrations', 'settings.global.integrations.test'],
                'keywords' => 'integration connection test accountantsworld hhaexchange ringcentral availity google docusign retell champs sigma ichat mdhhs'],
            ['key' => 'vault', 'label' => 'Credential vault', 'route' => ['settings.global', ['tab' => 'credential-vault']], 'lock' => true, 'notify' => true,
                'match' => ['settings.global:credential-vault', 'settings.global.credential-vault', 'settings.global.google.connect', 'settings.global.google.callback'],
                'keywords' => 'password login secret api key credential vault gmail google connect'],
            ['key' => 'esign_api', 'label' => 'Partner e-sign API', 'route' => ['settings.esign-api-keys', []], 'lock' => false, 'notify' => true,
                'match' => ['settings.esign-api-keys', 'settings.esign-api-keys.store', 'settings.esign-api-keys.destroy'],
                'keywords' => 'esign e-sign partner api key token mobile docusign valora sandbox swagger'],
        ],
        'People' => [
            ['key' => 'staff', 'label' => 'Staff & permissions', 'route' => ['staff.index', ['tab' => 'staff']], 'link' => true, 'lock' => true, 'notify' => true,
                'match' => ['staff.security', 'staff.types.update', 'staff.away'],
                'keywords' => 'staff user permission type authenticator 2fa away mode invite'],
            ['key' => 'app', 'label' => 'Caregiver app access', 'route' => ['settings.global', ['tab' => 'access-activation']], 'lock' => true,
                'match' => ['settings.global:access-activation', 'settings.global.activation-codes.store', 'settings.global.activation-codes.resend', 'settings.global.activation-codes.revoke'],
                'keywords' => 'activation code caregiver app invite'],
        ],
        'Security' => [
            ['key' => 'security', 'label' => 'Security', 'route' => ['settings.global', ['tab' => 'security-compliance']], 'lock' => true, 'notify' => true,
                'match' => ['settings.global:security-compliance', 'settings.global.audit-log'],
                'keywords' => 'security session timeout inactivity upload maintenance retention go-live debug'],
            ['key' => 'history', 'label' => 'Change history', 'route' => ['settings.history', []], 'lock' => true,
                'match' => ['settings.history', 'settings.history.undo'],
                'keywords' => 'change history audit undo who changed'],
        ],
        'AI' => [
            ['key' => 'ai', 'label' => 'AI guardrails', 'route' => ['settings.global', ['tab' => 'ai-automation']], 'lock' => true, 'notify' => true,
                'match' => ['settings.global:ai-automation'],
                'keywords' => 'ai agent miss rate ceiling approval threshold hard rules automation'],
        ],
    ],

    /* Friendly names for stored setting keys (Change history). Prefix match. */
    'key_labels' => [
        'intake.onboarding_steps' => 'Intake steps',
        'intake.insurer_addon_steps' => 'Insurer extra steps',
        'authorizations.payer_request_rules' => 'Payer request rules',
        'caregiver.employment_defaults' => 'Caregiver employment defaults',
        'authorization.reassessment_email' => 'Reassessment request email',
        'communications.fax_cover_sheet' => 'Fax cover sheet',
        'medical.icd10_codes' => 'Diagnosis codes',
        'programs.dhs_hourly_rate' => 'DHS Home Help hourly rate',
        'programs.mich_hourly_rate' => 'MICH default hourly rate',
        'billing.mich_unit_rates' => 'Per-payer unit rates',
        'compliance.care_task_checklist' => 'Care task checklist',
        'documents.checklist' => 'Document checklist',
        'approvals.away_mode' => 'Away mode',
        'approvals.away_until' => 'Away mode turns off on',
        'security.2fa_mode' => 'Sign-in method',
        'security.2fa_every_login' => 'Code at every sign-in',
        'security.2fa_email_fallback' => 'Email code fallback',
        'security.2fa_lockout' => 'Lock after 5 wrong codes',
        'security.reauth_minutes' => 'One code unlocks saving for (minutes)',
        'security.session_timeout_minutes' => 'Sign out after inactivity (minutes)',
        'uploads.max_file_size_kb' => 'Largest upload (KB)',
        'flags.maintenance_mode' => 'Maintenance mode',
        'flags.esign_testing_mode' => 'E-sign API testing mode',
    ],
];
