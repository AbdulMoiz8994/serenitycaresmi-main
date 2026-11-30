<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\PasswordResetController;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect(\App\Helpers\MenuHelper::getLandingRoute());
    }
    return app(MarketingController::class)->landing();
})->name('home');

Route::get('/privacy', [MarketingController::class, 'privacy'])->name('privacy');
Route::get('/terms', [MarketingController::class, 'terms'])->name('terms');

// Temporary public page to verify GitHub Actions → Hostinger deploy.
Route::view('/deploy-smoke-test', 'pages.deploy-smoke-test', [
    'title' => 'Deploy Smoke Test',
])->name('deploy.smoke-test');

Route::get('/esign/{token}', [\App\Http\Controllers\FormEsignController::class, 'show'])->name('forms.esign.show');
Route::post('/esign/{token}', [\App\Http\Controllers\FormEsignController::class, 'sign'])->name('forms.esign.sign');

    Route::middleware(['auth', '2fa', 'area', 'settings.guard', 'track.device'])->group(function () {
        
        // 1. Super Admin Only Routes
        Route::middleware(['role:Super Administrator'])->group(function () {
            // User Management (CRUD)
            // Sep 30 2026: User Management moved to Staff & AI Agents › Staff (it skipped the staff rules).
        Route::get('/users', fn () => redirect()->route('staff.index', ['tab' => 'staff']))->name('users.index');
            Route::post('/users', fn () => redirect()->route('staff.index', ['tab' => 'staff'])->with('warning', 'Add people on the Staff tab.'))->name('users.store');
            Route::put('/users/{id}', fn () => redirect()->route('staff.index', ['tab' => 'staff'])->with('warning', 'Edit people on the Staff tab.'))->name('users.update');
            Route::delete('/users/{id}', fn () => redirect()->route('staff.index', ['tab' => 'staff'])->with('warning', 'People are deactivated on the Staff tab, never deleted.'))->name('users.destroy');

            // API Key Management (Super Admin only)
            Route::get('/api-keys', [\App\Http\Controllers\ApiKeyController::class, 'index'])->name('api-keys');
            Route::post('/api-keys', [\App\Http\Controllers\ApiKeyController::class, 'store'])->name('api-keys.store');
            Route::put('/api-keys/{id}', [\App\Http\Controllers\ApiKeyController::class, 'update'])->name('api-keys.update');
            Route::delete('/api-keys/{id}', [\App\Http\Controllers\ApiKeyController::class, 'destroy'])->name('api-keys.destroy');
            Route::put('/api-keys/{id}/toggle', [\App\Http\Controllers\ApiKeyController::class, 'toggleActive'])->name('api-keys.toggle');
            Route::post('/api-keys/{id}/regenerate', [\App\Http\Controllers\ApiKeyController::class, 'regenerate'])->name('api-keys.regenerate');
        });

        // Settings home (platform + agency administrators)
        Route::middleware(['role:Super Administrator,Administrator'])->group(function () {
            // Partner e-sign API keys (live) — Settings page + Swagger sandbox Generate
            Route::get('/settings/esign-api-keys', [\App\Http\Controllers\EsignApiKeyController::class, 'index'])
                ->name('settings.esign-api-keys');
            Route::post('/settings/esign-api-keys', [\App\Http\Controllers\EsignApiKeyController::class, 'store'])
                ->name('settings.esign-api-keys.store');
            Route::delete('/settings/esign-api-keys/{id}', [\App\Http\Controllers\EsignApiKeyController::class, 'destroy'])
                ->whereNumber('id')->name('settings.esign-api-keys.destroy');

            // Location Management (CRUD)
            Route::get('/locations', [\App\Http\Controllers\LocationManagementController::class, 'index'])->name('locations.index');
            Route::post('/locations', [\App\Http\Controllers\LocationManagementController::class, 'store'])->name('locations.store');
            Route::put('/locations/{id}', [\App\Http\Controllers\LocationManagementController::class, 'update'])->name('locations.update');
            Route::delete('/locations/{id}', [\App\Http\Controllers\LocationManagementController::class, 'destroy'])->name('locations.destroy');

            // Global Settings (Owner + platform admin; SettingsGuard adds code-to-save)
            Route::get('/settings/global', [\App\Http\Controllers\GlobalSettingsController::class, 'index'])->name('settings.global');
            Route::post('/settings/global', [\App\Http\Controllers\GlobalSettingsController::class, 'update'])->name('settings.global.update');
            Route::post('/settings/global/agency', [\App\Http\Controllers\GlobalSettingsController::class, 'updateAgencyIdentity'])->name('settings.global.agency');
            Route::post('/settings/global/agency/signature', [\App\Http\Controllers\GlobalSettingsController::class, 'uploadAgencySignature'])->name('settings.global.agency.signature');
            Route::delete('/settings/global/agency/signature', [\App\Http\Controllers\GlobalSettingsController::class, 'removeAgencySignature'])->name('settings.global.agency.signature.remove');
            Route::get('/settings/global/agency/signature/preview', [\App\Http\Controllers\GlobalSettingsController::class, 'previewAgencySignature'])->name('settings.global.agency.signature.preview');
            Route::post('/settings/global/credential-vault', [\App\Http\Controllers\GlobalSettingsController::class, 'updateCredentialVault'])->name('settings.global.credential-vault');
            Route::get('/settings/global/audit-log', [\App\Http\Controllers\GlobalSettingsController::class, 'auditLog'])->name('settings.global.audit-log');
            Route::post('/settings/global/activation-codes', [\App\Http\Controllers\GlobalSettingsController::class, 'generateActivationCode'])->name('settings.global.activation-codes.store');
            Route::post('/settings/global/activation-codes/{activationCode}/resend', [\App\Http\Controllers\GlobalSettingsController::class, 'resendActivationCode'])->name('settings.global.activation-codes.resend');
            Route::post('/settings/global/activation-codes/{activationCode}/revoke', [\App\Http\Controllers\GlobalSettingsController::class, 'revokeActivationCode'])->name('settings.global.activation-codes.revoke');
            Route::get('/settings/global/google/connect', [\App\Http\Controllers\GoogleOAuthController::class, 'connect'])->name('settings.global.google.connect');
            Route::get('/settings/global/google/callback', [\App\Http\Controllers\GoogleOAuthController::class, 'callback'])->name('settings.global.google.callback');
            Route::post('/settings/global/integrations/test', [\App\Http\Controllers\GlobalSettingsController::class, 'testIntegration'])->name('settings.global.integrations.test');

        // Settings security (Sep 30 2026)
        Route::get('/settings/history', [\App\Http\Controllers\SettingsSecurityController::class, 'history'])->name('settings.history');
        Route::post('/settings/history/{id}/undo', [\App\Http\Controllers\SettingsSecurityController::class, 'undo'])->name('settings.history.undo')->whereNumber('id');
        Route::post('/settings/lock', [\App\Http\Controllers\SettingsSecurityController::class, 'lock'])->name('settings.lock');

        Route::get('/settings', [\App\Http\Controllers\SettingsController::class, 'index'])->name('settings.index');
            Route::get('/settings/roles', [\App\Http\Controllers\SettingsController::class, 'roles'])->name('settings.roles');
            Route::get('/settings/api-keys', [\App\Http\Controllers\SettingsController::class, 'apiKeys'])->name('settings.api-keys');
            Route::get('/settings/onboarding-steps', [\App\Http\Controllers\SettingsController::class, 'onboardingSteps'])->name('settings.onboarding-steps');
            Route::post('/settings/onboarding-steps', [\App\Http\Controllers\SettingsController::class, 'updateOnboardingSteps'])->name('settings.onboarding-steps.update');
            Route::get('/settings/insurers', [\App\Http\Controllers\SettingsController::class, 'insurers'])->name('settings.insurers');
            Route::post('/settings/insurers', [\App\Http\Controllers\SettingsController::class, 'updateInsurers'])->name('settings.insurers.update');
    Route::get('/settings/payer-request-rules', [\App\Http\Controllers\SettingsController::class, 'payerRequestRules'])->name('settings.payer-request-rules');
    Route::post('/settings/payer-request-rules', [\App\Http\Controllers\SettingsController::class, 'updatePayerRequestRules'])->name('settings.payer-request-rules.update');
            Route::get('/settings/employment-defaults', [\App\Http\Controllers\SettingsController::class, 'employmentDefaults'])->name('settings.employment-defaults');
            Route::post('/settings/employment-defaults', [\App\Http\Controllers\SettingsController::class, 'updateEmploymentDefaults'])->name('settings.employment-defaults.update');
            Route::get('/settings/reassessment-email', [\App\Http\Controllers\SettingsController::class, 'reassessmentEmail'])->name('settings.reassessment-email');
            Route::post('/settings/reassessment-email', [\App\Http\Controllers\SettingsController::class, 'updateReassessmentEmail'])->name('settings.reassessment-email.update');
            Route::get('/settings/time-task-request-email', [\App\Http\Controllers\SettingsController::class, 'timeTaskRequestEmail'])->name('settings.time-task-request-email');
            Route::post('/settings/time-task-request-email', [\App\Http\Controllers\SettingsController::class, 'updateTimeTaskRequestEmail'])->name('settings.time-task-request-email.update');
    Route::get('/settings/prior-auth-request-email', [\App\Http\Controllers\SettingsController::class, 'priorAuthRequestEmail'])->name('settings.prior-auth-request-email');
    Route::post('/settings/prior-auth-request-email', [\App\Http\Controllers\SettingsController::class, 'updatePriorAuthRequestEmail'])->name('settings.prior-auth-request-email.update');
            Route::get('/settings/live-in-exemption-email', [\App\Http\Controllers\SettingsController::class, 'liveInExemptionEmail'])->name('settings.live-in-exemption-email');
            Route::post('/settings/live-in-exemption-email', [\App\Http\Controllers\SettingsController::class, 'updateLiveInExemptionEmail'])->name('settings.live-in-exemption-email.update');
            Route::get('/settings/fax-cover-sheet', [\App\Http\Controllers\SettingsController::class, 'faxCoverSheet'])->name('settings.fax-cover-sheet');
            Route::post('/settings/fax-cover-sheet', [\App\Http\Controllers\SettingsController::class, 'updateFaxCoverSheet'])->name('settings.fax-cover-sheet.update');
            Route::get('/settings/diagnosis-codes', [\App\Http\Controllers\SettingsController::class, 'diagnosisCodes'])->name('settings.diagnosis-codes');
            Route::post('/settings/diagnosis-codes', [\App\Http\Controllers\SettingsController::class, 'updateDiagnosisCodes'])->name('settings.diagnosis-codes.update');
            Route::get('/settings/client-statuses', [\App\Http\Controllers\SettingsController::class, 'clientStatuses'])->name('settings.client-statuses');
            Route::post('/settings/client-statuses', [\App\Http\Controllers\SettingsController::class, 'updateClientStatuses'])->name('settings.client-statuses.update');
            Route::get('/settings/care-tasks', [\App\Http\Controllers\SettingsController::class, 'careTasks'])->name('settings.care-tasks');
            Route::post('/settings/care-tasks', [\App\Http\Controllers\SettingsController::class, 'updateCareTasks'])->name('settings.care-tasks.update');
            Route::get('/settings/document-checklist', [\App\Http\Controllers\SettingsController::class, 'documentChecklist'])->name('settings.document-checklist');
            Route::post('/settings/document-checklist', [\App\Http\Controllers\SettingsController::class, 'updateDocumentChecklist'])->name('settings.document-checklist.update');

            // One-time Drive document migration (local Google Drive for Desktop path only)
            Route::get('/settings/document-migration', [\App\Http\Controllers\DocumentMigrationController::class, 'index'])->name('settings.document-migration');
            Route::post('/settings/document-migration/verify-drive', [\App\Http\Controllers\DocumentMigrationController::class, 'verifyDrive'])->name('settings.document-migration.verify-drive');
            Route::post('/settings/document-migration/excel/inspect', [\App\Http\Controllers\DocumentMigrationController::class, 'excelInspect'])->name('settings.document-migration.excel.inspect');
            Route::post('/settings/document-migration/preview-people', [\App\Http\Controllers\DocumentMigrationController::class, 'previewPeople'])->name('settings.document-migration.preview-people');
            Route::post('/settings/document-migration/dry-scan/start', [\App\Http\Controllers\DocumentMigrationController::class, 'dryScanStart'])->name('settings.document-migration.dry-scan.start');
            Route::post('/settings/document-migration/{run}/dry-scan/drive', [\App\Http\Controllers\DocumentMigrationController::class, 'dryScanDrive'])->name('settings.document-migration.dry-scan.drive')->whereNumber('run');
            Route::post('/settings/document-migration/{run}/dry-scan/batch', [\App\Http\Controllers\DocumentMigrationController::class, 'dryScanBatch'])->name('settings.document-migration.dry-scan.batch')->whereNumber('run');
            Route::post('/settings/document-migration/{run}/dry-scan/finalize', [\App\Http\Controllers\DocumentMigrationController::class, 'dryScanFinalize'])->name('settings.document-migration.dry-scan.finalize')->whereNumber('run');
            Route::post('/settings/document-migration/{run}/dry-scan/resume', [\App\Http\Controllers\DocumentMigrationController::class, 'dryScanResume'])->name('settings.document-migration.dry-scan.resume')->whereNumber('run');
            Route::post('/settings/document-migration/{run}/dry-scan/stop', [\App\Http\Controllers\DocumentMigrationController::class, 'dryScanStop'])->name('settings.document-migration.dry-scan.stop')->whereNumber('run');
            Route::get('/settings/document-migration/{run}/progress', [\App\Http\Controllers\DocumentMigrationController::class, 'progress'])->name('settings.document-migration.progress')->whereNumber('run');
            Route::get('/settings/document-migration/my-active', [\App\Http\Controllers\DocumentMigrationController::class, 'myActive'])->name('settings.document-migration.my-active');
            Route::post('/settings/document-migration/import', [\App\Http\Controllers\DocumentMigrationController::class, 'import'])->name('settings.document-migration.import');
            Route::post('/settings/document-migration/documents/{document}/mark-ready', [\App\Http\Controllers\DocumentMigrationController::class, 'markReady'])->name('settings.document-migration.mark-ready')->whereNumber('document');
            Route::post('/settings/document-migration/mark-ready-bulk', [\App\Http\Controllers\DocumentMigrationController::class, 'markReadyBulk'])->name('settings.document-migration.mark-ready-bulk');
            Route::post('/settings/document-migration/extract-fields', [\App\Http\Controllers\DocumentMigrationController::class, 'extractFields'])->name('settings.document-migration.extract-fields');
            Route::post('/settings/document-migration/retry-openai-quota', [\App\Http\Controllers\DocumentMigrationController::class, 'retryOpenAiQuota'])->name('settings.document-migration.retry-openai-quota');
            Route::post('/settings/document-migration/apply-proposed', [\App\Http\Controllers\DocumentMigrationController::class, 'applyProposed'])->name('settings.document-migration.apply-proposed');
            Route::post('/settings/document-migration/apply-fields', [\App\Http\Controllers\DocumentMigrationController::class, 'applyFields'])->name('settings.document-migration.apply-fields');
            Route::post('/settings/document-migration/clear-all', [\App\Http\Controllers\DocumentMigrationController::class, 'clearAll'])->name('settings.document-migration.clear-all');
            Route::delete('/settings/document-migration/{run}', [\App\Http\Controllers\DocumentMigrationController::class, 'destroy'])->name('settings.document-migration.destroy')->whereNumber('run');
            Route::get('/settings/document-migration/{run}/export', [\App\Http\Controllers\DocumentMigrationController::class, 'export'])->name('settings.document-migration.export')->whereNumber('run');

            // Registry CSV import (clients, caregivers, users, assignments, compliances)
            Route::get('/settings/registry-import', [\App\Http\Controllers\RegistryImportController::class, 'index'])->name('settings.registry-import');
            Route::get('/settings/registry-import/template', [\App\Http\Controllers\RegistryImportController::class, 'template'])->name('settings.registry-import.template');
            Route::post('/settings/registry-import', [\App\Http\Controllers\RegistryImportController::class, 'import'])->name('settings.registry-import.store');

            // ID Photo agent moved to Staff & AI Agents — keep Settings URLs as redirects
            Route::get('/settings/id-photo-agent', fn () => redirect()->route('staff.id-photo-agent'))->name('settings.id-photo-agent');

            Route::get('/settings/billing-rates', [\App\Http\Controllers\SettingsController::class, 'billingRates'])->name('settings.billing-rates');
            Route::post('/settings/billing-rates', [\App\Http\Controllers\SettingsController::class, 'updateBillingRates'])->name('settings.billing-rates.update');
        });

        // 2. Admin & Staff (Office Team) Routes
        Route::middleware(['role:Super Administrator,Administrator,Operations Staff'])->group(function () {
            Route::get('/dashboard', [\App\Http\Controllers\DashboardController::class, 'index'])->name('dashboard')->middleware('permission:view_dashboard');
            Route::post('/dashboard/approve/{type}/{id}', [\App\Http\Controllers\DashboardController::class, 'approve'])->name('dashboard.approve')->whereNumber('id')->middleware('permission:approve_queue_items');
            Route::get('/sidebar/badges', \App\Http\Controllers\SidebarBadgesController::class)->name('sidebar.badges');

            // Sidebar / dashboard nav modules awaiting their own designs — safe placeholders for now.
            Route::get('/workflow-queues', [\App\Http\Controllers\WorkflowQueuesController::class, 'index'])->name('workflow-queues');
            Route::get('/workflow-queues/approvals', [\App\Http\Controllers\WorkflowQueuesController::class, 'loadApprovals'])->name('workflow-queues.approvals');
            Route::post('/workflow-queues/{slug}/action', [\App\Http\Controllers\WorkflowQueuesController::class, 'action'])->name('workflow-queues.action')->middleware('permission:approve_queue_items');
            Route::post('/workflow-queues/snooze', [\App\Http\Controllers\WorkflowQueuesController::class, 'snooze'])->name('workflow-queues.snooze')->middleware('permission:approve_queue_items');
            Route::get('/authorizations', [\App\Http\Controllers\AuthorizationController::class, 'index'])->name('authorizations');
            // Eligibility: every active client's insurance coverage on one page; check one or everyone (Claim.MD)
            Route::get('/eligibility', [\App\Http\Controllers\EligibilityController::class, 'index'])->name('eligibility.index')->middleware('permission:view_clients');
            Route::post('/eligibility/check-all', [\App\Http\Controllers\EligibilityController::class, 'checkAll'])->name('eligibility.check-all')->middleware('permission:edit_clients');
            Route::post('/eligibility/{id}/check', [\App\Http\Controllers\EligibilityController::class, 'check'])->name('eligibility.check')->whereNumber('id')->middleware('permission:edit_clients');
            Route::post('/authorizations/bulk-request', [\App\Http\Controllers\AuthorizationController::class, 'bulkRequest'])->name('authorizations.bulk-request')->middleware('permission:edit_clients');
            Route::post('/authorizations/{id}/log-response', [\App\Http\Controllers\AuthorizationController::class, 'logResponse'])->name('authorizations.log-response')->whereNumber('id')->middleware('permission:edit_clients');
            Route::get('/authorizations/{id}/request-preview', [\App\Http\Controllers\AuthorizationController::class, 'requestPreview'])->name('authorizations.request-preview')->whereNumber('id');
            Route::post('/authorizations/{id}/stage-request', [\App\Http\Controllers\AuthorizationController::class, 'stageRequest'])->name('authorizations.stage-request')->whereNumber('id')->middleware('permission:edit_clients');
            Route::get('/background-checks', [\App\Http\Controllers\BackgroundCheckController::class, 'index'])->name('background-checks');
Route::get('/background-checks/export', [\App\Http\Controllers\BackgroundCheckController::class, 'export'])->name('background-checks.export');
            Route::post('/background-checks/bulk-run', [\App\Http\Controllers\CaregiverController::class, 'bulkRunChecks'])->name('background-checks.bulk-run');
            Route::get('/reports', [\App\Http\Controllers\Reports\ReportsHubController::class, 'index'])->name('reports.index');
            Route::get('/reports/visit', fn () => redirect()->route('visit-reports'))->name('reports.visit');
            Route::get('/reports/schedule', [\App\Http\Controllers\Reports\ReportsController::class, 'scheduleForm'])->name('reports.schedule');
            Route::post('/reports/schedule', [\App\Http\Controllers\Reports\ReportsController::class, 'scheduleStore'])->name('reports.schedule.store');
            Route::delete('/reports/schedule/{schedule}', [\App\Http\Controllers\Reports\ReportsController::class, 'scheduleDestroy'])->name('reports.schedule.destroy');
            Route::post('/reports/custom/run', [\App\Http\Controllers\Reports\ReportsController::class, 'customRun'])->name('reports.custom.run');
            Route::post('/reports/custom/save', [\App\Http\Controllers\Reports\ReportsController::class, 'customSave'])->name('reports.custom.save');
            // Reports › Communications (replaces the Communications tab, Sep 28 2026) — must sit before /reports/{report}
Route::get('/reports/communications', [\App\Http\Controllers\Reports\ReportsHubController::class, 'communications'])->name('reports.communications')->middleware('permission:view_communications');
Route::get('/reports/communications/export', [\App\Http\Controllers\Reports\CommunicationsReportController::class, 'export'])->name('reports.communications.export')->middleware('permission:view_communications');
Route::get('/reports/classic', [\App\Http\Controllers\Reports\ReportsController::class, 'index'])->name('reports.classic');
Route::get('/reports/{report}/export', [\App\Http\Controllers\Reports\ReportsHubController::class, 'export'])->name('reports.export');
            Route::get('/reports/{report}', [\App\Http\Controllers\Reports\ReportsHubController::class, 'show'])->name('reports.show');
            Route::get('/forms', [\App\Http\Controllers\FormsTrackingController::class, 'index'])->name('forms')->middleware('permission:view_forms');
            Route::get('/forms/templates/create', [\App\Http\Controllers\FormsTrackingController::class, 'createTemplate'])->name('forms.templates.create')->middleware('permission:manage_forms');
            Route::post('/forms/templates', [\App\Http\Controllers\FormsTrackingController::class, 'storeTemplate'])->name('forms.templates.store')->middleware('permission:manage_forms');
            Route::get('/forms/templates/{template}/edit', [\App\Http\Controllers\FormsTrackingController::class, 'editTemplate'])->name('forms.templates.edit')->middleware('permission:manage_forms');
            Route::put('/forms/templates/{template}', [\App\Http\Controllers\FormsTrackingController::class, 'updateTemplate'])->name('forms.templates.update')->middleware('permission:manage_forms');
            Route::post('/forms/templates/{template}/deactivate', [\App\Http\Controllers\FormsTrackingController::class, 'deactivateTemplate'])->name('forms.templates.deactivate')->middleware('permission:manage_forms');
            Route::get('/forms/templates/{template}/fill', [\App\Http\Controllers\FormsTrackingController::class, 'fill'])->name('forms.fill')->middleware('permission:manage_forms');
            Route::post('/forms/templates/{template}', [\App\Http\Controllers\FormsTrackingController::class, 'store'])->name('forms.store')->middleware('permission:manage_forms');
            Route::post('/forms/generate-drafts', [\App\Http\Controllers\FormsTrackingController::class, 'generateDrafts'])->name('forms.generate-drafts')->middleware('permission:manage_forms');
            Route::get('/forms/submissions/{submission}', [\App\Http\Controllers\FormsTrackingController::class, 'show'])->name('forms.submissions.show')->middleware('permission:view_forms');
            Route::get('/forms/submissions/{submission}/edit', [\App\Http\Controllers\FormsTrackingController::class, 'edit'])->name('forms.submissions.edit')->middleware('permission:manage_forms');
            Route::put('/forms/submissions/{submission}', [\App\Http\Controllers\FormsTrackingController::class, 'update'])->name('forms.submissions.update')->middleware('permission:manage_forms');
            Route::delete('/forms/submissions/{submission}', [\App\Http\Controllers\FormsTrackingController::class, 'destroy'])->name('forms.submissions.destroy')->middleware('permission:manage_forms');
            Route::post('/forms/submissions/{submission}/sign', [\App\Http\Controllers\FormsTrackingController::class, 'sign'])->name('forms.sign')->middleware('permission:manage_forms');
            Route::post('/forms/submissions/{submission}/void', [\App\Http\Controllers\FormsTrackingController::class, 'void'])->name('forms.submissions.void')->middleware('permission:manage_forms');
            Route::get('/forms/submissions/{submission}/download', [\App\Http\Controllers\FormsTrackingController::class, 'download'])->name('forms.download')->middleware('permission:view_forms');
            Route::get('/exploration', [\App\Http\Controllers\DataExplorationController::class, 'index'])->name('exploration')->middleware('permission:view_data_exploration');
            Route::get('/data-exploration', [\App\Http\Controllers\DataExplorationController::class, 'index'])->name('data-exploration')->middleware('permission:view_data_exploration');
            Route::post('/data-exploration/query', [\App\Http\Controllers\DataExplorationController::class, 'query'])->name('data-exploration.query')->middleware('permission:view_data_exploration');
            Route::post('/data-exploration/save-view', [\App\Http\Controllers\DataExplorationController::class, 'saveView'])->name('data-exploration.save-view')->middleware('permission:view_data_exploration');
            Route::delete('/data-exploration/views/{id}', [\App\Http\Controllers\DataExplorationController::class, 'deleteView'])->name('data-exploration.delete-view')->middleware('permission:view_data_exploration');
            Route::get('/data-exploration/export', [\App\Http\Controllers\DataExplorationController::class, 'export'])->name('data-exploration.export')->middleware('permission:view_data_exploration');
Route::post('/data-exploration/run', [\App\Http\Controllers\DataExplorationController::class, 'run'])->name('data-exploration.run')->middleware('permission:view_data_exploration');
Route::get('/data-exploration/x', [\App\Http\Controllers\DataExplorationController::class, 'x'])->name('data-exploration.x')->middleware('permission:view_data_exploration');
            Route::get('/efax', [\App\Http\Controllers\EfaxController::class, 'create'])->name('efax.compose')->middleware('permission:view_communications');
            Route::post('/efax', [\App\Http\Controllers\EfaxController::class, 'store'])->name('efax.send')->middleware('permission:send_communications');

            Route::get('/clients', [\App\Http\Controllers\ClientController::class, 'index'])->name('clients.index')->middleware('permission:view_clients');
            Route::get('/clients/export', [\App\Http\Controllers\ClientController::class, 'export'])->name('clients.export')->middleware('permission:view_clients');
            Route::post('/clients/sync/start', [\App\Http\Controllers\ClientDriveSyncController::class, 'start'])->name('clients.sync.start')->middleware('permission:edit_clients');
            Route::get('/clients/sync/active', [\App\Http\Controllers\ClientDriveSyncController::class, 'active'])->name('clients.sync.active')->middleware('permission:view_clients');
            Route::get('/clients/sync/{run}/progress', [\App\Http\Controllers\ClientDriveSyncController::class, 'progress'])->name('clients.sync.progress')->middleware('permission:view_clients')->whereNumber('run');
            Route::get('/clients/sync/{run}/documents/{document}/preview', [\App\Http\Controllers\ClientDriveSyncController::class, 'preview'])->name('clients.sync.document.preview')->middleware('permission:view_clients')->whereNumber('run')->whereNumber('document');
            Route::post('/clients/sync/{run}/confirm', [\App\Http\Controllers\ClientDriveSyncController::class, 'confirm'])->name('clients.sync.confirm')->middleware('permission:edit_clients')->whereNumber('run');
            Route::post('/clients/sync/{run}/abandon', [\App\Http\Controllers\ClientDriveSyncController::class, 'abandon'])->name('clients.sync.abandon')->middleware('permission:edit_clients')->whereNumber('run');
            Route::post('/clients/sync/{run}/stop', [\App\Http\Controllers\ClientDriveSyncController::class, 'stop'])->name('clients.sync.stop')->middleware('permission:edit_clients')->whereNumber('run');
            Route::post('/clients/sync/{run}/decide', [\App\Http\Controllers\ClientDriveSyncController::class, 'decide'])->name('clients.sync.decide')->middleware('permission:edit_clients')->whereNumber('run');
            Route::post('/clients', [\App\Http\Controllers\ClientController::class, 'store'])->name('clients.store')->middleware('permission:add_clients');
            
            // BRD Parity Helper Routes (Moved above {id} routes to prevent conflict)
            Route::get('/visit-reports', [\App\Http\Controllers\VisitReportsController::class, 'index'])->name('visit-reports')->middleware('permission:view_visit_reports');
            Route::get('/visit-reports/{id}', [\App\Http\Controllers\VisitReportsController::class, 'show'])->name('visit-reports.show')->whereNumber('id')->middleware('permission:view_visit_reports');
            Route::post('/visit-reports/{id}/propose-correction', [\App\Http\Controllers\VisitReportsController::class, 'proposeCorrection'])->name('visit-reports.propose-correction')->whereNumber('id')->middleware('permission:manage_visit_reports');
            Route::post('/visit-reports/{id}/approve-correction', [\App\Http\Controllers\VisitReportsController::class, 'approveCorrection'])->name('visit-reports.approve-correction')->whereNumber('id')->middleware('permission:manage_visit_reports');
            Route::post('/visit-reports/{id}/approve-location', [\App\Http\Controllers\VisitReportsController::class, 'approveLocation'])->name('visit-reports.approve-location')->whereNumber('id')->middleware('permission:manage_visit_reports');
            Route::post('/visit-reports/{id}/mark-missed', [\App\Http\Controllers\VisitReportsController::class, 'markMissed'])->name('visit-reports.mark-missed')->whereNumber('id')->middleware('permission:manage_visit_reports');
            Route::get('/dashboard/forms', fn () => redirect()->route('forms'))->name('dashboard.forms');
            Route::get('/tasks', [\App\Http\Controllers\TasksController::class, 'index'])->name('tasks')->middleware('permission:view_tasks');
            Route::get('/tasks/{id}', [\App\Http\Controllers\TasksController::class, 'show'])->name('tasks.show')->whereNumber('id')->middleware('permission:view_tasks');
            Route::get('/tasks/{id}/comments', [\App\Http\Controllers\TasksController::class, 'comments'])->name('tasks.comments.index')->whereNumber('id')->middleware('permission:view_tasks');
            Route::post('/tasks/{id}/comments', [\App\Http\Controllers\TasksController::class, 'storeComment'])->name('tasks.comments.store')->whereNumber('id')->middleware('permission:manage_tasks');
            Route::post('/tasks/{id}/submit-for-approval', [\App\Http\Controllers\TasksController::class, 'submitForApproval'])->name('tasks.submit-for-approval')->whereNumber('id')->middleware('permission:manage_tasks');
            Route::post('/tasks', [\App\Http\Controllers\TasksController::class, 'store'])->name('tasks.store')->middleware('permission:manage_tasks');
            Route::put('/tasks/{id}', [\App\Http\Controllers\TasksController::class, 'update'])->name('tasks.update')->whereNumber('id')->middleware('permission:manage_tasks');
            Route::post('/tasks/{id}/status', [\App\Http\Controllers\TasksController::class, 'updateStatus'])->name('tasks.update-status')->whereNumber('id')->middleware('permission:manage_tasks');
            Route::post('/tasks/board-statuses', [\App\Http\Controllers\TasksController::class, 'storeBoardStatus'])->name('tasks.board-statuses.store')->middleware('permission:manage_tasks');
            Route::post('/tasks/board-statuses/reorder', [\App\Http\Controllers\TasksController::class, 'reorderBoardStatuses'])->name('tasks.board-statuses.reorder')->middleware('permission:manage_tasks');
            Route::put('/tasks/board-statuses/{statusId}', [\App\Http\Controllers\TasksController::class, 'updateBoardStatus'])->name('tasks.board-statuses.update')->whereNumber('statusId')->middleware('permission:manage_tasks');
            Route::delete('/tasks/board-statuses/{statusId}', [\App\Http\Controllers\TasksController::class, 'destroyBoardStatus'])->name('tasks.board-statuses.destroy')->whereNumber('statusId')->middleware('permission:manage_tasks');
            Route::get('/work-shifts', fn () => redirect()->route('schedule.board'))->name('work-shifts')->middleware('permission:manage_schedules');
            Route::get('/caregivers', [\App\Http\Controllers\CaregiverController::class, 'index'])->name('caregivers');
            Route::get('/caregivers/export', [\App\Http\Controllers\CaregiverController::class, 'export'])->name('caregivers.export');
            Route::get('/caregivers/create', [\App\Http\Controllers\CaregiverController::class, 'create'])->name('caregivers.create');
            Route::post('/caregivers', [\App\Http\Controllers\CaregiverController::class, 'store'])->name('caregivers.store');
            Route::get('/caregivers/{id}/audit/export', [\App\Http\Controllers\CaregiverController::class, 'exportAudit'])->name('caregivers.audit.export');
            Route::get('/caregivers/{id}/audit/export-pdf', [\App\Http\Controllers\CaregiverController::class, 'exportAuditPdf'])->name('caregivers.audit.export-pdf');
            Route::post('/caregivers/{id}/scan-id', [\App\Http\Controllers\CaregiverController::class, 'scanId'])->name('caregivers.scan-id')->whereNumber('id');
            Route::post('/caregivers/{id}/application-scan', [\App\Http\Controllers\CaregiverController::class, 'scanApplication'])->name('caregivers.application.scan')->whereNumber('id');
            Route::get('/caregivers/{id}/photo', [\App\Http\Controllers\CaregiverController::class, 'photo'])->name('caregivers.photo')->whereNumber('id');
            Route::get('/caregivers/{id}/ssn', [\App\Http\Controllers\CaregiverController::class, 'revealSsn'])->name('caregivers.ssn.reveal')->whereNumber('id');
            Route::get('/caregivers/{id}/milogin-password', [\App\Http\Controllers\CaregiverController::class, 'revealMiloginPassword'])->name('caregivers.milogin.reveal')->whereNumber('id');
            Route::get('/caregivers/{id}', [\App\Http\Controllers\CaregiverController::class, 'show'])->name('caregivers.show');
            Route::post('/caregivers/{id}', [\App\Http\Controllers\CaregiverController::class, 'update'])->name('caregivers.update');
            Route::post('/caregivers/{id}/status', [\App\Http\Controllers\CaregiverController::class, 'updateStatus'])->name('caregivers.status.update')->whereNumber('id');
            Route::post('/caregivers/{id}/onboarding-steps', [\App\Http\Controllers\CaregiverController::class, 'updateOnboardingStep'])->name('caregivers.onboarding-steps.update')->whereNumber('id');
            Route::post('/caregivers/{id}/attestation', [\App\Http\Controllers\CaregiverController::class, 'recordAttestation'])->name('caregivers.attestation.record')->whereNumber('id');
            Route::post('/caregivers/{id}/assignments', [\App\Http\Controllers\CaregiverController::class, 'storeAssignment'])->name('caregivers.assignments.store');
            Route::post('/caregivers/{id}/assignments/{assignment}/end', [\App\Http\Controllers\CaregiverController::class, 'endAssignment'])->name('caregivers.assignments.end')->whereNumber('id')->whereNumber('assignment');
            Route::post('/caregivers/{id}/checks/record', [\App\Http\Controllers\CaregiverController::class, 'recordCheck'])->name('caregivers.checks.record')->whereNumber('id');
        Route::post('/caregivers/{id}/pay-stubs', [\App\Http\Controllers\CaregiverPayStubController::class, 'store'])->name('caregivers.pay-stubs.store')->whereNumber('id');
            Route::post('/caregivers/{id}/checks/runs/{run}', [\App\Http\Controllers\CaregiverController::class, 'updateCheckRun'])->name('caregivers.checks.runs.update')->whereNumber('id')->whereNumber('run');
            Route::post('/caregivers/{id}/checks/{type}/trigger', [\App\Http\Controllers\CaregiverController::class, 'triggerCheckRun'])->name('caregivers.checks.trigger')->whereNumber('id');
Route::post('/caregivers/{id}/checks/{type}/review-flag', [\App\Http\Controllers\CaregiverController::class, 'reviewFlag'])->name('caregivers.checks.review-flag')->whereNumber('id');
            Route::post('/caregivers/{id}/notes', [\App\Http\Controllers\CaregiverController::class, 'storeNote'])->name('caregivers.notes.store');
            Route::post('/caregivers/{id}/communications', [\App\Http\Controllers\CaregiverController::class, 'logCommunication'])->name('caregivers.communications.log')->whereNumber('id');
            Route::post('/caregivers/{id}/app-code', [\App\Http\Controllers\CaregiverController::class, 'generateAppCode'])->name('caregivers.app-code.generate')->whereNumber('id');
            Route::post('/caregivers/{id}/app-code/{code}/resend', [\App\Http\Controllers\CaregiverController::class, 'resendAppCode'])->name('caregivers.app-code.resend')->whereNumber('id');
            Route::post('/caregivers/{id}/app-code/{code}/revoke', [\App\Http\Controllers\CaregiverController::class, 'revokeAppCode'])->name('caregivers.app-code.revoke')->whereNumber('id');
            Route::post('/caregivers/{id}/pay/accept', [\App\Http\Controllers\CaregiverController::class, 'acceptPay'])->name('caregivers.pay.accept')->whereNumber('id')->middleware('permission:run_payroll');
            // Legacy leads list — primary intake workflow is /intakes (see SERVER_SETUP_GUIDE.md)
            Route::get('/leads', [\App\Http\Controllers\LeadController::class, 'index'])->name('leads.index');
            Route::post('/leads', [\App\Http\Controllers\LeadController::class, 'store'])->name('leads.store');
            Route::get('/leads/{id}', [\App\Http\Controllers\LeadController::class, 'show'])->name('leads.show');
            Route::post('/leads/{id}', [\App\Http\Controllers\LeadController::class, 'update'])->name('leads.update');
            Route::get('/contacts', fn () => redirect()->route('directory'))->name('contacts');
            
            // Clients Sub-nav placeholders & Main Routes
            Route::get('/clients/create', [\App\Http\Controllers\ClientController::class, 'create'])->name('clients.create')->middleware('permission:add_clients');
            Route::get('/clients/appointments', fn () => redirect()->route('schedule.board'))->name('clients.appointments');

            Route::get('/clients/{id}/pa-letter/download', [\App\Http\Controllers\ClientController::class, 'downloadPaLetter'])->name('clients.pa-letter.download');
            Route::get('/clients/{id}/authorizations/export', [\App\Http\Controllers\ClientController::class, 'exportAuthorizations'])->name('clients.authorizations.export');
            Route::get('/clients/{id}/documents/download-all', [\App\Http\Controllers\ClientController::class, 'downloadAllDocuments'])->name('clients.documents.download-all');
            Route::get('/clients/{id}/home-help-invoice', [\App\Http\Controllers\ClientController::class, 'homeHelpInvoice'])->name('clients.home-help-invoice');
            Route::post('/clients/{id}/home-help-invoice/email', [\App\Http\Controllers\ClientController::class, 'emailHomeHelpInvoice'])->name('clients.home-help-invoice.email');
            Route::get('/clients/{id}/mich-claim', [\App\Http\Controllers\ClientController::class, 'michClaim'])->name('clients.mich-claim');
            Route::get('/clients/{id}/mich-claim/837p', [\App\Http\Controllers\ClientController::class, 'michClaim837'])->name('clients.mich-claim.837p');
            Route::post('/clients/{id}/mich-claim/prepare', [\App\Http\Controllers\ClientController::class, 'prepareMichClaim'])->name('clients.mich-claim.prepare');
            Route::post('/clients/{id}/mich-claim/submit', [\App\Http\Controllers\ClientController::class, 'submitMichClaim'])->name('clients.mich-claim.submit');
            Route::get('/clients/{id}', [\App\Http\Controllers\ClientController::class, 'show'])->name('clients.show');
            Route::put('/clients/{id}', [\App\Http\Controllers\ClientController::class, 'update'])->name('clients.update');
            Route::delete('/clients/{id}', [\App\Http\Controllers\ClientController::class, 'destroy'])->name('clients.destroy');
            Route::post('/clients/{id}/change-status', [\App\Http\Controllers\ClientController::class, 'changeStatus'])->name('clients.change-status');
            Route::post('/clients/{id}/scan-id', [\App\Http\Controllers\ClientController::class, 'scanId'])->name('clients.scan-id')->whereNumber('id');
            Route::get('/clients/{id}/photo', [\App\Http\Controllers\ClientController::class, 'photo'])->name('clients.photo')->whereNumber('id');
            Route::post('/clients/{id}/parse-authorization', [\App\Http\Controllers\ClientController::class, 'parseAuthorization'])->name('clients.parse-authorization')->whereNumber('id');
            Route::post('/clients/{id}/care-details', [\App\Http\Controllers\ClientController::class, 'storeCareDetail'])->name('clients.care-details.store');
            Route::put('/clients/{id}/care-details/{careDetail}', [\App\Http\Controllers\ClientController::class, 'updateCareDetail'])->name('clients.care-details.update')->whereNumber(['id', 'careDetail']);
            Route::post('/clients/{id}/care-details/{careDetail}/status', [\App\Http\Controllers\ClientController::class, 'setAuthorizationStatus'])->name('clients.care-details.status')->whereNumber(['id', 'careDetail'])->middleware('permission:edit_clients');
            Route::post('/clients/{id}/assign-caregiver', [\App\Http\Controllers\ClientController::class, 'assignCaregiver'])->name('clients.assign-caregiver');
            Route::post('/clients/{id}/assignment/end', [\App\Http\Controllers\ClientController::class, 'endAssignment'])->name('clients.assignment.end')->whereNumber('id');
            Route::put('/clients/{id}/assignment/{assignment}', [\App\Http\Controllers\ClientController::class, 'updateAssignment'])->name('clients.assignment.update')->whereNumber(['id', 'assignment']);
            Route::post('/clients/{id}/wellness-call', [\App\Http\Controllers\ClientController::class, 'triggerWellnessCall'])->name('clients.wellness-call')->whereNumber('id')->middleware('permission:edit_clients');
            Route::post('/clients/{id}/visits', [\App\Http\Controllers\ClientController::class, 'storeManualVisit'])->name('clients.visits.store')->whereNumber('id')->middleware('permission:edit_clients');
            Route::post('/clients/{id}/eligibility', [\App\Http\Controllers\ClientController::class, 'recordEligibility'])->name('clients.eligibility.record')->whereNumber('id')->middleware('permission:edit_clients');
            Route::post('/clients/{id}/eligibility/verify', [\App\Http\Controllers\ClientController::class, 'verifyEligibility'])->name('clients.eligibility.verify')->whereNumber('id')->middleware('permission:edit_clients');
            Route::post('/clients/{id}/onboarding/request-pa', [\App\Http\Controllers\ClientController::class, 'requestPriorAuth'])->name('clients.onboarding.request-pa')->whereNumber('id')->middleware('permission:edit_clients');
            Route::post('/clients/{id}/request-reassessment', [\App\Http\Controllers\ClientController::class, 'requestReassessment'])->name('clients.request-reassessment')->whereNumber('id')->middleware('permission:edit_clients');
            Route::post('/clients/{id}/request-time-task', [\App\Http\Controllers\ClientController::class, 'requestTimeTaskSheet'])->name('clients.request-time-task')->whereNumber('id')->middleware('permission:edit_clients');
    Route::post('/clients/{id}/request-prior-auth', [\App\Http\Controllers\ClientController::class, 'requestPriorAuthEmail'])->name('clients.request-prior-auth')->whereNumber('id')->middleware('permission:edit_clients');
    Route::post('/clients/{id}/log-auth-update', [\App\Http\Controllers\ClientController::class, 'logAuthUpdate'])->name('clients.log-auth-update')->whereNumber('id')->middleware('permission:edit_clients');
            Route::post('/clients/{id}/change-program', [\App\Http\Controllers\ClientController::class, 'changeProgram'])->name('clients.change-program')->whereNumber('id')->middleware('permission:edit_clients');
            Route::post('/clients/{id}/onboarding/fax-medical-needs', [\App\Http\Controllers\ClientController::class, 'faxMedicalNeeds'])->name('clients.onboarding.fax-medical-needs')->whereNumber('id')->middleware('permission:edit_clients');
            Route::get('/clients/{id}/fax-cover-sheet', [\App\Http\Controllers\ClientController::class, 'faxCoverSheetPreview'])->name('clients.fax-cover-sheet')->whereNumber('id');
            Route::get('/forms/medical-needs-blank', [\App\Http\Controllers\ClientController::class, 'blankMedicalNeedsForm'])->name('forms.medical-needs-blank');
            Route::post('/clients/{id}/onboarding/fax-county', [\App\Http\Controllers\ClientController::class, 'faxToCounty'])->name('clients.onboarding.fax-county')->whereNumber('id')->middleware('permission:edit_clients');
            Route::post('/clients/{id}/background-check', [\App\Http\Controllers\ClientController::class, 'recordBackgroundCheck'])->name('clients.background-check.record')->whereNumber('id')->middleware('permission:edit_clients');
            Route::post('/clients/{id}/log-communication', [\App\Http\Controllers\ClientController::class, 'logCommunication'])->name('clients.communications.log')->whereNumber('id')->middleware('permission:edit_clients');
            Route::put('/clients/{id}/communications/{communication}', [\App\Http\Controllers\ClientController::class, 'updateCommunication'])->name('clients.communications.update')->whereNumber('id')->whereNumber('communication')->middleware('permission:edit_clients');
            Route::post('/clients/{id}/compliance/reverse', [\App\Http\Controllers\ClientController::class, 'reverseCompliance'])->name('clients.compliance.reverse')->whereNumber('id')->middleware('permission:edit_clients');
            Route::post('/clients/{id}/compliance/reopen', [\App\Http\Controllers\ClientController::class, 'reopenCompliance'])->name('clients.compliance.reopen')->whereNumber('id')->middleware('permission:edit_clients');

            // AI (Claude/LLM) automations — scan ID, recognize document, case summary
            Route::post('/ai/scan-id', [\App\Http\Controllers\AiController::class, 'scanId'])->name('ai.scan-id')->middleware('permission:view_clients');
            Route::post('/ai/recognize-document', [\App\Http\Controllers\AiController::class, 'recognizeDocument'])->name('ai.recognize-document')->middleware('permission:view_clients');
            Route::post('/clients/{id}/ai-summary', [\App\Http\Controllers\AiController::class, 'clientSummary'])->name('ai.client-summary')->whereNumber('id')->middleware('permission:view_clients');
            Route::post('/caregivers/{id}/ai-summary', [\App\Http\Controllers\AiController::class, 'caregiverSummary'])->name('ai.caregiver-summary')->whereNumber('id')->middleware('permission:view_staff');
            Route::post('/clients/{id}/requests', [\App\Http\Controllers\ClientController::class, 'storeRequest'])->name('requests.store')->middleware('permission:send_client_requests');
            Route::get('/clients/{id}/ssn', [\App\Http\Controllers\ClientController::class, 'revealSsn'])->name('clients.ssn.reveal')->middleware('permission:view_client_ssn');
            Route::post('/clients/{id}/onboarding-steps', [\App\Http\Controllers\ClientController::class, 'updateOnboardingStep'])->name('clients.onboarding-steps.update');
            Route::post('/clients/{id}/hra-date', [\App\Http\Controllers\ClientController::class, 'updateHraDate'])->name('clients.hra-date.update');
            Route::post('/clients/{id}/reassessment-date', [\App\Http\Controllers\ClientController::class, 'updateReassessmentDate'])->name('clients.reassessment-date.update');
            Route::get('/clients/{id}/live-in-form', [\App\Http\Controllers\ClientController::class, 'downloadLiveInForm'])->name('clients.live-in-form.download');
            // Compliance → Live-in exemptions (Sep 2026)
Route::post('/live-in/{assignment}/approve', [\App\Http\Controllers\LiveInExemptionController::class, 'approve'])->name('live-in.approve')->whereNumber('assignment')->middleware('permission:edit_clients');
Route::post('/live-in/{assignment}/deny', [\App\Http\Controllers\LiveInExemptionController::class, 'deny'])->name('live-in.deny')->whereNumber('assignment')->middleware('permission:edit_clients');
Route::post('/live-in/{assignment}/follow-up', [\App\Http\Controllers\LiveInExemptionController::class, 'followUp'])->name('live-in.follow-up')->whereNumber('assignment')->middleware('permission:edit_clients');
Route::post('/live-in/{assignment}/confirm', [\App\Http\Controllers\LiveInExemptionController::class, 'confirm'])->name('live-in.confirm')->whereNumber('assignment')->middleware('permission:edit_clients');
Route::post('/live-in/{assignment}/not-live-in', [\App\Http\Controllers\LiveInExemptionController::class, 'notLiveIn'])->name('live-in.not-live-in')->whereNumber('assignment')->middleware('permission:edit_clients');
Route::post('/clients/{id}/live-in-exemption/send', [\App\Http\Controllers\ClientController::class, 'sendLiveInExemption'])->name('clients.live-in-exemption.send');
            Route::delete('/clients/{id}/live-in-exemption/attachments/{document}', [\App\Http\Controllers\ClientController::class, 'removeExemptionAttachment'])->name('clients.live-in-exemption.attachment.remove')->whereNumber(['id', 'document']);
            Route::post('/clients/{id}/billings/{billing}/status', [\App\Http\Controllers\ClientController::class, 'updateBillingStatus'])->name('clients.billing.status')->whereNumber(['id', 'billing']);
            Route::post('/clients/{id}/billings/{billing}/eob', [\App\Http\Controllers\ClientController::class, 'recordEob'])->name('clients.billing.eob')->whereNumber(['id', 'billing']);
            Route::post('/clients/{id}/billings/{billing}/check-status', [\App\Http\Controllers\ClientController::class, 'checkClaimStatus'])->name('clients.billing.check-status')->whereNumber(['id', 'billing']);
            Route::post('/clients/{id}/billings/{billing}/request-status', [\App\Http\Controllers\ClientController::class, 'requestBillStatus'])->name('clients.billing.request-status')->whereNumber(['id', 'billing']);
            Route::post('/clients/{id}/document-checklist', [\App\Http\Controllers\ClientController::class, 'toggleDocumentChecklist'])->name('clients.document-checklist.toggle')->whereNumber('id');
            // Intake Tracker (Clients → Pending) — Sep 2026
    Route::post('/intake-tracker/{id}/note', [\App\Http\Controllers\IntakeTrackerController::class, 'note'])->whereNumber('id')->name('intake-tracker.note');
    Route::post('/intake-tracker/{id}/assessment', [\App\Http\Controllers\IntakeTrackerController::class, 'assessment'])->whereNumber('id')->name('intake-tracker.assessment');
            // Intake board (Clients → Pending) — Oct 2026
            Route::get('/intake-board/data', [\App\Http\Controllers\IntakeBoardController::class, 'data'])->name('intake-board.data');
            Route::post('/intake-board/{id}/act', [\App\Http\Controllers\IntakeBoardController::class, 'act'])->whereNumber('id')->name('intake-board.act');
// Forms & Signatures (Documents tab) — Sep 2026
Route::get('/forms-library/{type}/{id}/data', [\App\Http\Controllers\FormsLibraryController::class, 'data'])->whereIn('type', ['client', 'caregiver'])->whereNumber('id')->name('forms-library.data');
Route::post('/forms-library/{type}/{id}/esign', [\App\Http\Controllers\FormsLibraryController::class, 'esign'])
    ->whereIn('type', ['client', 'caregiver'])
    ->whereNumber('id')
    ->middleware('permission:manage_forms')
    ->name('forms-library.esign');
Route::get('/forms-library/blank/{code}', [\App\Http\Controllers\FormsLibraryController::class, 'blank'])->where('code', '[A-Za-z0-9\-]+')->name('forms-library.blank');
Route::get('/forms/templates/{template}/blank-pdf', [\App\Http\Controllers\FormsLibraryController::class, 'templateBlank'])->whereNumber('template')->name('forms.templates.blank');
Route::post('/clients/{id}/household', [\App\Http\Controllers\ClientHouseholdController::class, 'update'])->whereNumber('id')->name('clients.household.update')->middleware('permission:edit_clients');
Route::post('/caregivers/{id}/application', [\App\Http\Controllers\CaregiverApplicationController::class, 'update'])->whereNumber('id')->name('caregivers.application.update');
Route::get('/forms-library', [\App\Http\Controllers\FormsLibraryController::class, 'index'])->name('forms-library.index');
    Route::post('/clients/{id}/notes', [\App\Http\Controllers\ClientController::class, 'storeNote'])->name('clients.notes.store');
            Route::post('/clients/{id}/notes/{note}/pin', [\App\Http\Controllers\ClientController::class, 'toggleNotePin'])->name('clients.notes.pin');
            Route::post('/clients/{id}/communication-requests', [\App\Http\Controllers\Communication\CommunicationSendRequestController::class, 'store'])->name('communications.client-send')->middleware('permission:send_communications');

            // Inbox (Email + Fax) and Messages (caregiver app + texts) — Sep 30 2026
            Route::prefix('communications/inbox')->name('inbox.')->middleware('permission:view_communications')->group(function () {
                $ic = \App\Http\Controllers\Communication\InboxController::class;
                Route::get('/data', [$ic, 'data'])->name('data');
                Route::get('/threads/{thread}', [$ic, 'thread'])->whereNumber('thread')->name('thread');
                Route::post('/threads/{thread}/change', [$ic, 'change'])->whereNumber('thread')->name('change');
                Route::post('/threads/{thread}/meta', [$ic, 'meta'])->whereNumber('thread')->name('meta');
                Route::post('/bulk', [$ic, 'bulk'])->name('bulk');
                Route::post('/send', [$ic, 'send'])->name('send');
                Route::post('/drafts/{draft}/discard', [$ic, 'draftDiscard'])->whereNumber('draft')->name('draft-discard');
                Route::get('/attachments/{attachment}', [$ic, 'download'])->whereNumber('attachment')->name('attachment');
                Route::post('/attachments/{attachment}/file', [$ic, 'fileAttachment'])->whereNumber('attachment')->name('attachment-file');
                Route::get('/people', [$ic, 'people'])->name('people');
                Route::get('/person-docs', [$ic, 'personDocs'])->name('person-docs');
                Route::post('/labels', [$ic, 'createLabel'])->name('label');
                Route::post('/sync', [$ic, 'sync'])->name('sync');
                Route::post('/signature', [$ic, 'signature'])->name('signature');
                Route::get('/fax/data', [$ic, 'faxData'])->name('fax.data');
                Route::post('/fax/send', [$ic, 'faxSend'])->name('fax.send');
                Route::post('/fax/{communication}/open', [$ic, 'faxOpen'])->whereNumber('communication')->name('fax.open');
                Route::get('/fax/{communication}/pdf', [$ic, 'faxDownload'])->whereNumber('communication')->name('fax.pdf');
                Route::post('/fax/{communication}/file', [$ic, 'faxFile'])->whereNumber('communication')->name('fax.file');
                Route::post('/fax/{communication}/archive', [$ic, 'faxArchive'])->whereNumber('communication')->name('fax.archive');
                Route::post('/fax/{communication}/retry', [$ic, 'faxRetry'])->whereNumber('communication')->name('fax.retry');
            });
            Route::prefix('communications/messages')->name('msgs.')->middleware('permission:view_communications')->group(function () {
                $mc = \App\Http\Controllers\Communication\MessagesController::class;
                Route::get('/', [$mc, 'index'])->name('index');
                Route::get('/data', [$mc, 'data'])->name('data');
                Route::get('/people', [$mc, 'people'])->name('people');
                Route::post('/start', [$mc, 'start'])->name('start');
                Route::post('/rules', [$mc, 'rules'])->name('rules');
                Route::post('/drafts/{draft}/discard', [$mc, 'draftDiscard'])->whereNumber('draft')->name('draft-discard');
                Route::get('/{conversation}', [$mc, 'show'])->whereNumber('conversation')->name('show');
                Route::post('/{conversation}/send', [$mc, 'send'])->whereNumber('conversation')->name('send');
                Route::post('/{conversation}/status', [$mc, 'status'])->whereNumber('conversation')->name('status');
                Route::post('/{conversation}/link', [$mc, 'link'])->whereNumber('conversation')->name('link');
                Route::post('/calls/log', [$mc, 'logCall'])->name('calls.log');
                Route::post('/{conversation}/note', [$mc, 'note'])->whereNumber('conversation')->name('note');
            });

            Route::prefix('communications')->name('communications.')->middleware('permission:view_communications')->group(function () {
                // Old Communications tab → Reports › Communications (eFax → Inbox › Fax, wellness → Compliance). Old page: /communications/classic
Route::get('/', [\App\Http\Controllers\Reports\CommunicationsReportController::class, 'legacy'])->name('index');
Route::get('/classic', [\App\Http\Controllers\Communication\CommunicationController::class, 'index'])->name('classic');
                Route::get('/inbox', [\App\Http\Controllers\Communication\InboxController::class, 'index'])->name('inbox');
                Route::get('/inbox/classic', [\App\Http\Controllers\Communication\CommunicationController::class, 'inbox'])->name('inbox.classic');
                Route::post('/inbox/{communication}/reply', [\App\Http\Controllers\Communication\CommunicationController::class, 'inboxReply'])->name('inbox.reply')->whereNumber('communication')->middleware('permission:send_communications');
                Route::post('/inbox/compose', [\App\Http\Controllers\Communication\CommunicationController::class, 'inboxCompose'])->name('inbox.compose')->middleware('permission:send_communications');
                Route::post('/inbox/{communication}/star', [\App\Http\Controllers\Communication\CommunicationController::class, 'inboxStar'])->name('inbox.star')->whereNumber('communication')->middleware('permission:send_communications');
                Route::get('/export', [\App\Http\Controllers\Communication\CommunicationComposeController::class, 'export'])->name('export');
                Route::get('/directory-search', [\App\Http\Controllers\Communication\CommunicationComposeController::class, 'directorySearch'])->name('directory-search')->middleware('permission:send_communications');
                Route::get('/clients/{client}/documents', [\App\Http\Controllers\Communication\CommunicationComposeController::class, 'clientDocuments'])->name('client-documents')->middleware('permission:send_communications');
                Route::post('/compose/message', [\App\Http\Controllers\Communication\CommunicationComposeController::class, 'storeMessage'])->name('compose.message.store')->middleware('permission:send_communications');
                Route::post('/compose/efax', [\App\Http\Controllers\Communication\CommunicationComposeController::class, 'storeEfax'])->name('compose.efax.store')->middleware('permission:send_communications');
                Route::get('/send-request', [\App\Http\Controllers\Communication\CommunicationSendRequestController::class, 'create'])->name('send-request.create')->middleware('permission:send_communications');
                Route::post('/send-request', [\App\Http\Controllers\Communication\CommunicationSendRequestController::class, 'store'])->name('send-request.store')->middleware('permission:send_communications');
                Route::post('/send-request/preview', [\App\Http\Controllers\Communication\CommunicationSendRequestController::class, 'preview'])->name('send-request.preview')->middleware('permission:send_communications');
                Route::post('/manual', [\App\Http\Controllers\Communication\CommunicationController::class, 'storeManual'])->name('manual.store')->middleware('permission:send_communications');
                Route::post('/{communication}/reply', [\App\Http\Controllers\Communication\CommunicationController::class, 'reply'])->name('reply')->whereNumber('communication')->middleware('permission:send_communications');
                Route::post('/{communication}/mark-handled', [\App\Http\Controllers\Communication\CommunicationController::class, 'markHandled'])->name('mark-handled')->whereNumber('communication')->middleware('permission:send_communications');
                Route::get('/templates', [\App\Http\Controllers\Communication\CommunicationTemplateController::class, 'index'])->name('templates.index')->middleware('permission:manage_communication_templates');
                Route::post('/templates', [\App\Http\Controllers\Communication\CommunicationTemplateController::class, 'store'])->name('templates.store')->middleware('permission:manage_communication_templates');
                Route::put('/templates/{template}', [\App\Http\Controllers\Communication\CommunicationTemplateController::class, 'update'])->name('templates.update')->middleware('permission:manage_communication_templates');
                Route::delete('/templates/{template}', [\App\Http\Controllers\Communication\CommunicationTemplateController::class, 'destroy'])->name('templates.destroy')->middleware('permission:manage_communication_templates');
                Route::post('/templates/{template}/toggle', [\App\Http\Controllers\Communication\CommunicationTemplateController::class, 'toggle'])->name('templates.toggle')->middleware('permission:manage_communication_templates');
                Route::get('/secure-messages', [\App\Http\Controllers\Communication\SecureMessageThreadController::class, 'index'])->name('secure-messages.index');
                Route::post('/secure-messages', [\App\Http\Controllers\Communication\SecureMessageThreadController::class, 'store'])->name('secure-messages.store');
                Route::get('/secure-messages/{thread}', [\App\Http\Controllers\Communication\SecureMessageThreadController::class, 'show'])->name('secure-messages.show');
                Route::post('/secure-messages/{thread}/reply', [\App\Http\Controllers\Communication\SecureMessageThreadController::class, 'reply'])->name('secure-messages.reply');
                Route::get('/notifications', [\App\Http\Controllers\Communication\CommunicationNotificationController::class, 'index'])->name('notifications.index')->middleware('permission:view_notifications');
                Route::post('/notifications/read-all', [\App\Http\Controllers\Communication\CommunicationNotificationController::class, 'markAllRead'])->name('notifications.read-all')->middleware('permission:view_notifications');
                Route::post('/notifications/{notification}/read', [\App\Http\Controllers\Communication\CommunicationNotificationController::class, 'markRead'])->name('notifications.read')->middleware('permission:view_notifications');
                Route::get('/notifications/unread-count', [\App\Http\Controllers\Communication\CommunicationNotificationController::class, 'unreadCount'])->name('notifications.unread-count')->middleware('permission:view_notifications');
                Route::get('/notifications/recent', [\App\Http\Controllers\Communication\CommunicationNotificationController::class, 'recent'])->name('notifications.recent')->middleware('permission:view_notifications');
                Route::get('/attachments/{attachment}/download', [\App\Http\Controllers\Communication\CommunicationNotificationController::class, 'downloadAttachment'])->name('attachments.download');
                Route::get('/{communication}', [\App\Http\Controllers\Communication\CommunicationController::class, 'show'])->name('show');
            });

            Route::get('/request-templates', [\App\Http\Controllers\RequestTemplateController::class, 'index'])->name('request-templates.index')->middleware('permission:manage_request_templates');
            Route::post('/request-templates', [\App\Http\Controllers\RequestTemplateController::class, 'store'])->name('request-templates.store')->middleware('permission:manage_request_templates');
            Route::put('/request-templates/{id}', [\App\Http\Controllers\RequestTemplateController::class, 'update'])->name('request-templates.update')->middleware('permission:manage_request_templates');
            Route::post('/request-templates/{id}/toggle', [\App\Http\Controllers\RequestTemplateController::class, 'toggle'])->name('request-templates.toggle')->middleware('permission:manage_request_templates');

            Route::get('/employees', [\App\Http\Controllers\EmployeeController::class, 'index'])->name('employees.index');
            Route::post('/employees', [\App\Http\Controllers\EmployeeController::class, 'store'])->name('employees.store');
            Route::get('/employees/{id}', [\App\Http\Controllers\EmployeeController::class, 'show'])->name('employees.show');
            Route::put('/employees/{id}', [\App\Http\Controllers\EmployeeController::class, 'update'])->name('employees.update');
            Route::delete('/employees/{id}', [\App\Http\Controllers\EmployeeController::class, 'destroy'])->name('employees.destroy');

            Route::get('/intakes', [\App\Http\Controllers\IntakeController::class, 'index'])->name('intakes.index');
            Route::post('/intakes', [\App\Http\Controllers\IntakeController::class, 'store'])->name('intakes.store');
            Route::get('/intakes/wizard', [\App\Http\Controllers\IntakeController::class, 'wizard'])->name('intakes.wizard');
            Route::post('/intakes/check-eligibility', [\App\Http\Controllers\IntakeController::class, 'checkEligibility'])->name('intakes.check-eligibility');
            Route::get('/intakes/{id}', [\App\Http\Controllers\IntakeController::class, 'show'])->whereNumber('id')->name('intakes.show');
            Route::get('/intakes/{id}/print', [\App\Http\Controllers\IntakeController::class, 'print'])->name('intakes.print');
            Route::get('/intakes/{id}/download', [\App\Http\Controllers\IntakeController::class, 'download'])->name('intakes.download');
            Route::post('/intakes/{id}/convert', [\App\Http\Controllers\IntakeController::class, 'convert'])->name('intakes.convert');
            Route::put('/intakes/{id}', [\App\Http\Controllers\IntakeController::class, 'update'])->name('intakes.update');
            Route::delete('/intakes/{id}', [\App\Http\Controllers\IntakeController::class, 'destroy'])->name('intakes.destroy');
            Route::post('/intakes/{id}/log-call', [\App\Http\Controllers\IntakeController::class, 'logCall'])->name('intakes.log-call');
            Route::post('/intakes/{id}/schedule-assessment', [\App\Http\Controllers\IntakeController::class, 'scheduleAssessment'])->name('intakes.schedule-assessment');
            Route::post('/intakes/{id}/mark-ineligible', [\App\Http\Controllers\IntakeController::class, 'markIneligible'])->name('intakes.mark-ineligible');
            Route::post('/intakes/{id}/upload-document', [\App\Http\Controllers\IntakeController::class, 'uploadDocument'])->name('intakes.upload-document');

            // Additional Schedule Admin Routes
            Route::get('/schedule/create', [\App\Http\Controllers\ScheduleController::class, 'create'])->name('schedule.create')->middleware('permission:manage_schedules');
            Route::get('/schedule/{id}/edit', [\App\Http\Controllers\ScheduleController::class, 'edit'])->name('schedule.edit')->whereNumber('id')->middleware('permission:manage_schedules');
            Route::put('/schedule/{id}', [\App\Http\Controllers\ScheduleController::class, 'update'])->name('schedule.update')->whereNumber('id');
            Route::patch('/schedule/board/move/{id}', [\App\Http\Controllers\ScheduleController::class, 'moveVisit'])->name('schedule.board.move')->whereNumber('id')->middleware('permission:manage_schedules');
            Route::delete('/schedule/{id}', [\App\Http\Controllers\ScheduleController::class, 'destroy'])->name('schedule.destroy')->whereNumber('id');
            Route::post('/schedule/{id}/cancel', [\App\Http\Controllers\ScheduleController::class, 'cancel'])->name('schedule.cancel')->whereNumber('id');

            Route::get('/directory', [\App\Http\Controllers\DirectoryController::class, 'index'])->name('directory');
    Route::get('/directory/{id}/card', [\App\Http\Controllers\DirectoryController::class, 'card'])->name('directory.card')->whereNumber('id');
            Route::get('/directory/export', [\App\Http\Controllers\DirectoryController::class, 'export'])->name('directory.export');
            Route::get('/directory/create', [\App\Http\Controllers\DirectoryController::class, 'create'])->name('directory.create');
            Route::post('/directory', [\App\Http\Controllers\DirectoryController::class, 'store'])->name('directory.store');
            Route::get('/directory/{id}', [\App\Http\Controllers\DirectoryController::class, 'show'])->name('directory.show')->whereNumber('id');
            Route::get('/directory/{id}/edit', [\App\Http\Controllers\DirectoryController::class, 'edit'])->name('directory.edit')->whereNumber('id');
            Route::put('/directory/{id}', [\App\Http\Controllers\DirectoryController::class, 'update'])->name('directory.update')->whereNumber('id');
            Route::post('/directory/{id}/test-connection', [\App\Http\Controllers\DirectoryController::class, 'testConnection'])->name('directory.test-connection')->whereNumber('id');
            Route::delete('/directory/{id}', [\App\Http\Controllers\DirectoryController::class, 'destroy'])->name('directory.destroy')->whereNumber('id');

            // Billing & Claims board v2 (Sep 2026). The classic list stays reachable at /billing-claims-audit/classic.
Route::get('/billing-claims-audit', [\App\Http\Controllers\BillingBoardController::class, 'index'])->name('billing-claims-audit.index')->middleware('permission:view_billing_claims_audit');
Route::get('/billing-claims-audit/classic', [\App\Http\Controllers\BillingClaimsAuditController::class, 'index'])->name('billing-claims-audit.classic')->middleware('permission:view_billing_claims_audit');
Route::post('/billing-claims-audit/request-status-bulk', [\App\Http\Controllers\BillingBoardController::class, 'requestStatusBulk'])->name('billing-board.request-status-bulk')->middleware('permission:edit_billing_claims_audit');
Route::post('/billing-claims-audit/{billing_claims_audit}/request-status', [\App\Http\Controllers\BillingBoardController::class, 'requestStatus'])->name('billing-board.request-status')->middleware('permission:edit_billing_claims_audit');
Route::post('/billing-claims-audit/{billing_claims_audit}/set-status', [\App\Http\Controllers\BillingBoardController::class, 'setStatus'])->name('billing-board.set-status')->middleware('permission:edit_billing_claims_audit');
Route::post('/billing-claims-audit/{billing_claims_audit}/override-duplicate', [\App\Http\Controllers\BillingBoardController::class, 'overrideDuplicate'])->name('billing-board.override-duplicate')->middleware('permission:edit_billing_claims_audit');
Route::post('/billing-claims-audit/{billing_claims_audit}/settle-variance', [\App\Http\Controllers\BillingBoardController::class, 'settleVariance'])->name('billing-board.settle-variance')->middleware('permission:edit_billing_claims_audit');
Route::post('/billing-payment-reviews/{review}/link', [\App\Http\Controllers\BillingBoardController::class, 'reviewLink'])->name('billing-board.review-link')->middleware('permission:edit_billing_claims_audit');
Route::post('/billing-payment-reviews/{review}/dismiss', [\App\Http\Controllers\BillingBoardController::class, 'reviewDismiss'])->name('billing-board.review-dismiss')->middleware('permission:edit_billing_claims_audit');
Route::get('/billing-sigma-statements/{statement}/download', [\App\Http\Controllers\BillingBoardController::class, 'downloadSigmaStatement'])->name('billing-board.sigma-statement.download')->middleware('permission:view_billing_claims_audit')->whereNumber('statement');
Route::post('/billing-deposits/confirm', [\App\Http\Controllers\BillingBoardController::class, 'depositConfirm'])->name('billing-board.deposit-confirm')->middleware('permission:edit_billing_claims_audit');
Route::post('/billing-deposits/bank-import', [\App\Http\Controllers\BillingBoardController::class, 'bankImport'])->name('billing-board.bank-import')->middleware('permission:edit_billing_claims_audit');
Route::post('/billing-deposits/plaid/link-token', [\App\Http\Controllers\BillingBoardController::class, 'plaidLinkToken'])->name('billing-board.plaid-link-token')->middleware('permission:edit_billing_claims_audit');
Route::post('/billing-deposits/plaid/exchange', [\App\Http\Controllers\BillingBoardController::class, 'plaidExchange'])->name('billing-board.plaid-exchange')->middleware('permission:edit_billing_claims_audit');
Route::post('/billing-deposits/plaid/sync', [\App\Http\Controllers\BillingBoardController::class, 'plaidSync'])->name('billing-board.plaid-sync')->middleware('permission:edit_billing_claims_audit');
// Hours a caregiver owes back (underpaid / rejected bills) and EVV rule per authorization (Sep 2026).
Route::post('/caregiver-deductions/{deduction}/repaid', [\App\Http\Controllers\CaregiverDeductionController::class, 'repaid'])->name('caregiver-deductions.repaid')->middleware('permission:edit_billing_claims_audit');
Route::post('/caregiver-deductions/{deduction}/to-payroll', [\App\Http\Controllers\CaregiverDeductionController::class, 'toPayroll'])->name('caregiver-deductions.to-payroll')->middleware('permission:edit_billing_claims_audit');
Route::post('/caregiver-deductions/{deduction}/write-off', [\App\Http\Controllers\CaregiverDeductionController::class, 'writeOff'])->name('caregiver-deductions.write-off')->middleware('permission:edit_billing_claims_audit');
Route::post('/caregiver-deductions/{deduction}/cancel', [\App\Http\Controllers\CaregiverDeductionController::class, 'cancel'])->name('caregiver-deductions.cancel')->middleware('permission:edit_billing_claims_audit');
Route::post('/clients/{id}/care-details/{careDetail}/evv-rule', [\App\Http\Controllers\EvvRuleController::class, 'update'])->name('clients.evv-rule.update')->whereNumber(['id', 'careDetail'])->middleware('permission:edit_clients');
            Route::get('/billing-claims-audit/aging', [\App\Http\Controllers\BillingClaimsAuditController::class, 'aging'])->name('billing-claims-audit.aging')->middleware('permission:view_billing_claims_audit');
            Route::get('/billing-claims-audit/aging/export', [\App\Http\Controllers\BillingClaimsAuditController::class, 'exportAging'])->name('billing-claims-audit.aging.export')->middleware('permission:view_billing_claims_audit');
            Route::get('/billing-claims-audit/export', [\App\Http\Controllers\BillingClaimsAuditController::class, 'export'])->name('billing-claims-audit.export')->middleware('permission:view_billing_claims_audit');
            Route::post('/billing-claims-audit/generate-submit', [\App\Http\Controllers\BillingClaimsAuditController::class, 'generateSubmit'])->name('billing-claims-audit.generate-submit')->middleware('permission:edit_billing_claims_audit');
            Route::post('/billing-claims-audit/{billing_claims_audit}/submit', [\App\Http\Controllers\BillingClaimsAuditController::class, 'submitClaim'])->name('billing-claims-audit.submit')->middleware('permission:edit_billing_claims_audit');
            Route::get('/billing-claims-audit/{billing_claims_audit}/sigma-portal', [\App\Http\Controllers\BillingClaimsAuditController::class, 'sigmaPortal'])->name('billing-claims-audit.sigma-portal')->middleware('permission:view_billing_claims_audit');
            Route::post('/billing-claims-audit/refresh-availity-status', [\App\Http\Controllers\BillingClaimsAuditController::class, 'refreshAvailityStatusBatch'])->name('billing-claims-audit.refresh-availity-status')->middleware('permission:edit_billing_claims_audit');
            Route::post('/billing-claims-audit/refresh-claimmd-status', [\App\Http\Controllers\BillingClaimsAuditController::class, 'refreshClaimMdStatusBatch'])->name('billing-claims-audit.refresh-claimmd-status')->middleware('permission:edit_billing_claims_audit');
            Route::post('/billing-claims-audit/chase-overdue', [\App\Http\Controllers\BillingClaimsAuditController::class, 'chaseOverdue'])->name('billing-claims-audit.chase-overdue')->middleware('permission:edit_billing_claims_audit');
            Route::get('/billing-claims-audit/{billing_claims_audit}/pdf', [\App\Http\Controllers\BillingClaimsAuditController::class, 'downloadPdf'])->name('billing-claims-audit.pdf.download')->middleware('permission:view_billing_claims_audit');
            Route::get('/billing-claims-audit/{billing_claims_audit}/documents/{documentIndex}', [\App\Http\Controllers\BillingClaimsAuditController::class, 'downloadDocument'])->name('billing-claims-audit.documents.download')->middleware('permission:view_billing_claims_audit')->whereNumber('documentIndex');
            Route::get('/billing-claims-audit/{billing_claims_audit}/eob', [\App\Http\Controllers\BillingClaimsAuditController::class, 'downloadEob'])->name('billing-claims-audit.eob.download')->middleware('permission:view_billing_claims_audit');
            Route::post('/billing-claims-audit/{billing_claims_audit}/escalate', [\App\Http\Controllers\BillingClaimsAuditController::class, 'escalate'])->name('billing-claims-audit.escalate')->middleware('permission:edit_billing_claims_audit');
            Route::post('/billing-claims-audit/{billing_claims_audit}/refresh', [\App\Http\Controllers\BillingClaimsAuditController::class, 'refresh'])->name('billing-claims-audit.refresh')->middleware('permission:edit_billing_claims_audit');
            Route::post('/billing-claims-audit/{billing_claims_audit}/refresh-availity-status', [\App\Http\Controllers\BillingClaimsAuditController::class, 'refreshAvailityStatus'])->name('billing-claims-audit.refresh-availity-status.claim')->middleware('permission:edit_billing_claims_audit');
            Route::post('/billing-claims-audit/{billing_claims_audit}/refresh-claimmd-status', [\App\Http\Controllers\BillingClaimsAuditController::class, 'refreshClaimMdStatus'])->name('billing-claims-audit.refresh-claimmd-status.claim')->middleware('permission:edit_billing_claims_audit');
            Route::post('/billing-claims-audit/{billing_claims_audit}/record-eob', [\App\Http\Controllers\BillingClaimsAuditController::class, 'recordEob'])->name('billing-claims-audit.record-eob')->middleware('permission:edit_billing_claims_audit');
Route::post('/billing-claims-audit-bulk-import', [\App\Http\Controllers\BillingBulkImportController::class, 'store'])->name('billing-claims-audit.bulk-import')->middleware('permission:edit_billing_claims_audit');
            Route::post('/billing-claims-audit/sigma-import/start', [\App\Http\Controllers\Billing\SigmaImportRunController::class, 'start'])->name('billing-board.sigma-import.start')->middleware('permission:edit_billing_claims_audit');
            Route::get('/billing-claims-audit/sigma-import/{run}/progress', [\App\Http\Controllers\Billing\SigmaImportRunController::class, 'progress'])->name('billing-board.sigma-import.progress')->middleware('permission:edit_billing_claims_audit')->whereNumber('run');
            Route::post('/billing-claims-audit/sigma-import/{run}/stop', [\App\Http\Controllers\Billing\SigmaImportRunController::class, 'stop'])->name('billing-board.sigma-import.stop')->middleware('permission:edit_billing_claims_audit')->whereNumber('run');
            Route::post('/billing-claims-audit/{billing_claims_audit}/override', [\App\Http\Controllers\BillingClaimsAuditController::class, 'override'])->name('billing-claims-audit.override')->middleware('permission:override_billing_claims_audit');
            Route::get('/billing-claims-audit/{billing_claims_audit}', [\App\Http\Controllers\BillingClaimsAuditController::class, 'show'])->name('billing-claims-audit.show')->middleware('permission:view_billing_claims_audit');
            Route::patch('/billing-claims-audit/{billing_claims_audit}/rate', [\App\Http\Controllers\BillingClaimsAuditController::class, 'updateRate'])->name('billing-claims-audit.update-rate')->middleware('permission:edit_billing_claims_audit');
            Route::put('/billing-claims-audit/{billing_claims_audit}', [\App\Http\Controllers\BillingClaimsAuditController::class, 'update'])->name('billing-claims-audit.update')->middleware('permission:edit_billing_claims_audit');

            
Route::get('/payroll', [\App\Http\Controllers\PayrollDeskController::class, 'index'])->name('payroll')->middleware('permission:view_payroll');
Route::get('/payroll/classic', [\App\Http\Controllers\PayrollController::class, 'index'])->name('payroll.classic')->middleware('permission:view_payroll');
Route::get('/payroll/history', [\App\Http\Controllers\PayrollHistoryController::class, 'index'])->name('payroll.history')->middleware('permission:view_payroll');
Route::post('/payroll/history/import', [\App\Http\Controllers\PayrollHistoryController::class, 'import'])->name('payroll.history.import')->middleware('permission:run_payroll');
Route::post('/payroll/history/import/stage', [\App\Http\Controllers\PayrollHistoryController::class, 'stageImport'])->name('payroll.history.import.stage')->middleware('permission:run_payroll');
Route::post('/payroll/history/import/chunk', [\App\Http\Controllers\PayrollHistoryController::class, 'processImportChunk'])->name('payroll.history.import.chunk')->middleware('permission:run_payroll');
Route::post('/payroll/history', [\App\Http\Controllers\PayrollHistoryController::class, 'store'])->name('payroll.history.store')->middleware('permission:run_payroll');
Route::post('/payroll/history/stubs', [\App\Http\Controllers\PayrollHistoryController::class, 'stubs'])->name('payroll.history.stubs')->middleware('permission:edit_payroll');
Route::post('/payroll/history/stubs/from-imports', [\App\Http\Controllers\PayrollHistoryController::class, 'attachImportedStubs'])->name('payroll.history.stubs.from-imports')->middleware('permission:edit_payroll');
Route::post('/payroll/history/{payRecord}/stub', [\App\Http\Controllers\PayrollHistoryController::class, 'stub'])->name('payroll.history.stub')->whereNumber('payRecord')->middleware('permission:edit_payroll');
Route::delete('/payroll/history/{payRecord}', [\App\Http\Controllers\PayrollHistoryController::class, 'destroy'])->name('payroll.history.destroy')->whereNumber('payRecord')->middleware('permission:run_payroll');
Route::get('/payroll/desk/data', [\App\Http\Controllers\PayrollDeskController::class, 'json'])->name('payroll.desk.data')->middleware('permission:view_payroll');
Route::get('/payroll/desk/months/{pk}/batches', [\App\Http\Controllers\PayrollDeskController::class, 'monthBatches'])->name('payroll.desk.month')->middleware('permission:view_payroll');
Route::get('/payroll/desk/batches/{batch}', [\App\Http\Controllers\PayrollDeskController::class, 'batch'])->name('payroll.desk.batch')->whereNumber('batch')->middleware('permission:view_payroll');
Route::get('/payroll/desk/batches/{batch}/file', [\App\Http\Controllers\PayrollDeskController::class, 'file'])->name('payroll.desk.file')->whereNumber('batch')->middleware('permission:export_payroll');
Route::get('/payroll/desk/caregivers/{employee}', [\App\Http\Controllers\PayrollDeskController::class, 'caregiver'])->name('payroll.desk.caregiver')->whereNumber('employee')->middleware('permission:view_payroll');
Route::post('/payroll/desk/build', [\App\Http\Controllers\PayrollDeskController::class, 'build'])->name('payroll.desk.build')->middleware('permission:run_payroll');
Route::post('/payroll/desk/batches/{batch}/step', [\App\Http\Controllers\PayrollDeskController::class, 'step'])->name('payroll.desk.step')->whereNumber('batch')->middleware('permission:run_payroll');
Route::post('/payroll/desk/batches/{batch}/undo', [\App\Http\Controllers\PayrollDeskController::class, 'undo'])->name('payroll.desk.undo')->whereNumber('batch')->middleware('permission:run_payroll');
Route::post('/payroll/desk/batches/{batch}/register', [\App\Http\Controllers\PayrollDeskController::class, 'register'])->name('payroll.desk.register')->whereNumber('batch')->middleware('permission:run_payroll');
Route::post('/payroll/desk/batches/{batch}/stubs', [\App\Http\Controllers\PayrollDeskController::class, 'stubs'])->name('payroll.desk.stubs')->whereNumber('batch')->middleware('permission:run_payroll');
Route::post('/payroll/desk/lines/{payRecord}/reason', [\App\Http\Controllers\PayrollDeskController::class, 'reason'])->name('payroll.desk.reason')->whereNumber('payRecord')->middleware('permission:edit_payroll');
Route::post('/payroll/desk/lines/{payRecord}/override', [\App\Http\Controllers\PayrollDeskController::class, 'override'])->name('payroll.desk.override')->whereNumber('payRecord')->middleware('permission:edit_payroll');
Route::post('/payroll/desk/lines/{payRecord}/take-out', [\App\Http\Controllers\PayrollDeskController::class, 'takeOut'])->name('payroll.desk.takeout')->whereNumber('payRecord')->middleware('permission:edit_payroll');
Route::post('/payroll/desk/lines/{payRecord}/release', [\App\Http\Controllers\PayrollDeskController::class, 'release'])->name('payroll.desk.release')->whereNumber('payRecord')->middleware('permission:release_payroll_hold');
Route::post('/payroll/desk/lines/{payRecord}/stub', [\App\Http\Controllers\PayrollDeskController::class, 'stub'])->name('payroll.desk.stub')->whereNumber('payRecord')->middleware('permission:edit_payroll');
Route::post('/payroll/desk/deductions/{application}', [\App\Http\Controllers\PayrollDeskController::class, 'deduction'])->name('payroll.desk.deduction')->whereNumber('application')->middleware('permission:edit_payroll');
Route::post('/payroll/desk/owed/{deduction}', [\App\Http\Controllers\PayrollDeskController::class, 'settle'])->name('payroll.desk.settle')->whereNumber('deduction')->middleware('permission:edit_payroll');
Route::post('/payroll/desk/caregivers/{employee}/email', [\App\Http\Controllers\PayrollDeskController::class, 'email'])->name('payroll.desk.email')->whereNumber('employee')->middleware('permission:edit_payroll');
Route::post('/payroll/desk/caregivers/{employee}/setup-step', [\App\Http\Controllers\PayrollDeskController::class, 'setupStep'])->name('payroll.desk.setup-step')->whereNumber('employee')->middleware('permission:edit_payroll');
Route::post('/payroll/desk/caregivers/{employee}/setup-done', [\App\Http\Controllers\PayrollDeskController::class, 'setupDone'])->name('payroll.desk.setup-done')->whereNumber('employee')->middleware('permission:edit_payroll');
Route::post('/payroll/desk/caregivers/{employee}/setup-agent', [\App\Http\Controllers\PayrollDeskController::class, 'setupAgent'])->name('payroll.desk.setup-agent')->whereNumber('employee')->middleware('permission:edit_payroll');
            Route::get('/payroll/export', [\App\Http\Controllers\PayrollController::class, 'export'])->name('payroll.export')->middleware('permission:export_payroll');
            Route::post('/payroll/build-batch', [\App\Http\Controllers\PayrollController::class, 'buildBatch'])->name('payroll.build-batch')->middleware('permission:run_payroll');
            Route::get('/payroll/batch-queue', [\App\Http\Controllers\PayrollController::class, 'batchQueue'])->name('payroll.batch-queue')->middleware('permission:view_payroll');
            Route::post('/payroll/batches/{batch}/approve', [\App\Http\Controllers\PayrollController::class, 'approveBatch'])->name('payroll.batch.approve')->middleware('permission:run_payroll');
            Route::get('/payroll/batches/{batch}/export', [\App\Http\Controllers\PayrollController::class, 'exportBatch'])->name('payroll.batch.export')->middleware('permission:export_payroll');
            Route::post('/payroll/accountants-world/employee', [\App\Http\Controllers\PayrollController::class, 'createAccountantsWorldEmployee'])->name('payroll.aw.create-employee')->middleware('permission:run_payroll');
            Route::post('/payroll/accountants-world/employee/{employee}/retry', [\App\Http\Controllers\PayrollController::class, 'retryAccountantsWorldEmployee'])->name('payroll.aw.retry-employee')->middleware('permission:run_payroll');
            Route::post('/payroll/accountants-world/employee/{employee}/resolve', [\App\Http\Controllers\PayrollController::class, 'resolveAccountantsWorldEmployee'])->name('payroll.aw.resolve-employee')->middleware('permission:run_payroll');
            Route::get('/payroll/{payRecord}/stub', [\App\Http\Controllers\PayrollController::class, 'downloadStub'])->name('payroll.stub')->middleware('permission:view_payroll');
            Route::get('/payroll/{payRecord}', [\App\Http\Controllers\PayrollController::class, 'show'])->name('payroll.show')->middleware('permission:view_payroll');
            Route::patch('/payroll/{payRecord}/wage', [\App\Http\Controllers\PayrollController::class, 'updateWage'])->name('payroll.update-wage')->middleware('permission:edit_payroll');
            Route::post('/payroll/{payRecord}/mark-processed', [\App\Http\Controllers\PayrollController::class, 'markProcessed'])->name('payroll.mark-processed')->middleware('permission:edit_payroll');
            Route::post('/payroll/{payRecord}/pay-stub', [\App\Http\Controllers\PayrollController::class, 'savePayStub'])->name('payroll.pay-stub')->middleware('permission:edit_payroll');
            Route::post('/payroll/{payRecord}/hold', [\App\Http\Controllers\PayrollController::class, 'applyHold'])->name('payroll.apply-hold')->middleware('permission:edit_payroll');
            Route::post('/payroll/{payRecord}/correction', [\App\Http\Controllers\PayrollController::class, 'logCorrection'])->name('payroll.log-correction')->middleware('permission:edit_payroll');
            Route::post('/payroll/{payRecord}/release-hold', [\App\Http\Controllers\PayrollController::class, 'releaseHold'])->name('payroll.release-hold')->middleware('permission:release_payroll_hold');

            Route::get('/compliance', [\App\Http\Controllers\ComplianceController::class, 'index'])->name('compliance');
Route::post('/compliance/evv/visits/{schedule}/fix', [\App\Http\Controllers\EvvTrackerController::class, 'fix'])->name('compliance.evv.fix')->whereNumber('schedule')->middleware('permission:edit_clients');
Route::post('/compliance/evv/visits/{schedule}/cap', [\App\Http\Controllers\EvvTrackerController::class, 'cap'])->name('compliance.evv.cap')->whereNumber('schedule')->middleware('permission:edit_clients');
Route::post('/compliance/evv/pairs/{assignment}/remind', [\App\Http\Controllers\EvvTrackerController::class, 'remind'])->name('compliance.evv.remind')->whereNumber('assignment')->middleware('permission:edit_clients');
Route::get('/compliance/evv/visits', [\App\Http\Controllers\EvvTrackerController::class, 'visits'])->name('compliance.evv.visits');
            Route::get('/audit-view', [\App\Http\Controllers\ComplianceController::class, 'auditIndex'])->name('audit-view');

            // Staff & AI Agents
            Route::get('/staff', [\App\Http\Controllers\StaffAiAgentsController::class, 'index'])->name('staff.index')->middleware('permission:view_staff');
            // Valora ID Photo agent (not AWS) — catch-up + audit under the same module
            Route::get('/staff/id-photo-agent', [\App\Http\Controllers\IdPhotoAgentController::class, 'index'])->name('staff.id-photo-agent')->middleware('permission:view_staff');
            Route::post('/staff/id-photo-agent/run', [\App\Http\Controllers\IdPhotoAgentController::class, 'run'])->name('staff.id-photo-agent.run')->middleware('permission:view_staff');
            Route::get('/staff/id-photo-agent/history', [\App\Http\Controllers\IdPhotoAgentController::class, 'history'])->name('staff.id-photo-agent.history')->middleware('permission:view_staff');
            Route::get('/staff/id-photo-agent/runs/{run}', [\App\Http\Controllers\IdPhotoAgentController::class, 'showRun'])->name('staff.id-photo-agent.run.show')->whereNumber('run')->middleware('permission:view_staff');
            Route::get('/staff/agents/create', [\App\Http\Controllers\StaffAiAgentsController::class, 'createAgent'])->name('staff.agents.create')->middleware('permission:manage_ai_agents');
            Route::post('/staff/agents', [\App\Http\Controllers\StaffAiAgentsController::class, 'storeAgent'])->name('staff.agents.store')->middleware('permission:manage_ai_agents');
            Route::post('/staff/agents/import', [\App\Http\Controllers\StaffAiAgentsController::class, 'importAgents'])->name('staff.agents.import')->middleware('permission:manage_ai_agents');
            Route::get('/staff/agents/export', [\App\Http\Controllers\StaffAiAgentsController::class, 'exportAgents'])->name('staff.agents.export')->middleware('permission:view_staff');
            Route::get('/staff/operations/export', [\App\Http\Controllers\StaffAiAgentsController::class, 'exportOperations'])->name('staff.operations.export')->middleware('permission:view_staff');
            Route::get('/staff/agents/{slug}/export', [\App\Http\Controllers\StaffAiAgentsController::class, 'exportAgent'])->name('staff.agents.export.single')->middleware('permission:view_staff');
            Route::get('/staff/agents/{slug}', [\App\Http\Controllers\StaffAiAgentsController::class, 'showAgent'])->name('staff.agents.show')->middleware('permission:view_staff');
            Route::post('/staff/agents/{slug}', [\App\Http\Controllers\StaffAiAgentsController::class, 'updateAgent'])->name('staff.agents.update')->middleware('permission:edit_staff');
            Route::post('/staff/agents/{slug}/pause', [\App\Http\Controllers\StaffAiAgentsController::class, 'pauseAgent'])->name('staff.agents.pause')->middleware('permission:edit_staff');
            Route::post('/staff/agents/{slug}/enable', [\App\Http\Controllers\StaffAiAgentsController::class, 'toggleAgentEnabled'])->name('staff.agents.enable')->middleware('permission:manage_ai_agents');
            Route::post('/staff/agents/{slug}/token', [\App\Http\Controllers\StaffAiAgentsController::class, 'regenerateToken'])->name('staff.agents.token')->middleware('permission:manage_ai_agents');
            Route::delete('/staff/agents/{slug}', [\App\Http\Controllers\StaffAiAgentsController::class, 'destroyAgent'])->name('staff.agents.destroy')->middleware('permission:manage_ai_agents');
            // Agent activity: what the orchestrator wrote through the software API + approve/reject queue
            Route::get('/staff/agent-activity', [\App\Http\Controllers\AgentActionsController::class, 'index'])->name('staff.agents.activity')->middleware('permission:view_staff');
            Route::post('/staff/agent-activity/{action}/approve', [\App\Http\Controllers\AgentActionsController::class, 'approve'])->name('staff.agents.activity.approve')->middleware('permission:manage_ai_agents');
            Route::get('/staff/agent-activity/{action}/file', [\App\Http\Controllers\AgentActionsController::class, 'file'])->name('staff.agents.activity.file')->middleware('permission:view_staff');
            Route::post('/staff/agent-activity/{action}/reject', [\App\Http\Controllers\AgentActionsController::class, 'reject'])->name('staff.agents.activity.reject')->middleware('permission:manage_ai_agents');

            // Staff user management
            Route::post('/staff', [\App\Http\Controllers\StaffAccessController::class, 'store'])->name('staff.store')->middleware('permission:add_staff');
            Route::put('/staff/{id}', [\App\Http\Controllers\StaffAccessController::class, 'update'])->name('staff.update')->whereNumber('id')->middleware('permission:edit_staff');
            Route::post('/staff/{id}/toggle', [\App\Http\Controllers\StaffController::class, 'toggleStatus'])->name('staff.toggle')->whereNumber('id')->middleware('permission:edit_staff');
            Route::get('/staff/create', [\App\Http\Controllers\StaffAccessController::class, 'create'])->name('staff.create')->middleware('permission:add_staff');
            Route::get('/staff/{id}', [\App\Http\Controllers\StaffAccessController::class, 'show'])->name('staff.show')->whereNumber('id')->middleware('permission:view_staff');
            Route::get('/staff/{id}/permissions', [\App\Http\Controllers\StaffController::class, 'permissions'])->name('staff.permissions')->whereNumber('id')->middleware('permission:manage_permissions');
            Route::post('/roles/{id}/permissions', fn () => redirect()->route('staff.index', ['tab' => 'staff'])->with('warning', 'Staff types are edited on the Staff tab.'))->name('roles.permissions.update')->middleware('permission:manage_permissions');
            Route::post('/staff/{id}/reset-password', [\App\Http\Controllers\StaffController::class, 'resetPassword'])->name('staff.reset-password')->whereNumber('id')->middleware('permission:edit_staff');
            Route::post('/staff/{id}/revoke-sessions', [\App\Http\Controllers\StaffController::class, 'revokeSessions'])->name('staff.revoke-sessions')->whereNumber('id')->middleware('permission:edit_staff');
    Route::post('/staff/{id}/invite/resend', [\App\Http\Controllers\StaffAccessController::class, 'resendInvite'])->name('staff.invite.resend')->whereNumber('id')->middleware('permission:edit_staff');
    Route::post('/staff/{id}/invite/cancel', [\App\Http\Controllers\StaffAccessController::class, 'cancelInvite'])->name('staff.invite.cancel')->whereNumber('id')->middleware('permission:edit_staff');
    Route::post('/staff/{id}/reset-2fa', [\App\Http\Controllers\StaffAccessController::class, 'resetTwoFactor'])->name('staff.reset-2fa')->whereNumber('id')->middleware('permission:edit_staff');
    Route::post('/staff/types/{type}', [\App\Http\Controllers\StaffAccessController::class, 'updateTypeDefaults'])->name('staff.types.update')->middleware('permission:manage_permissions');
    Route::post('/staff/security', [\App\Http\Controllers\StaffAccessController::class, 'updateSecurity'])->name('staff.security')->middleware('permission:manage_settings');
    Route::post('/staff/away', [\App\Http\Controllers\StaffAccessController::class, 'updateAway'])->name('staff.away')->middleware('permission:manage_permissions');
    Route::post('/staff/agents-pause-all', [\App\Http\Controllers\StaffAccessController::class, 'pauseAll'])->name('staff.agents.pause-all')->middleware('permission:manage_ai_agents');
        });

        // 3. Shared Routes (Anyone including Caregivers)
        Route::middleware(['role:Super Administrator,Administrator,Operations Staff,Employee'])->group(function () {
            Route::get('/schedule/export', [\App\Http\Controllers\ScheduleController::class, 'export'])->name('schedule.export')->middleware('permission:view_calendar');
            Route::get('/schedule/ical', [\App\Http\Controllers\ScheduleController::class, 'ical'])->name('schedule.ical')->middleware('permission:view_calendar');
            Route::get('/schedule/board', [\App\Http\Controllers\ScheduleController::class, 'board'])->name('schedule.board')->middleware('permission:view_calendar');
            Route::get('/schedule', [\App\Http\Controllers\ScheduleController::class, 'index'])->name('schedule.index')->middleware('permission:view_calendar');
            Route::get('/schedule/{id}', [\App\Http\Controllers\ScheduleController::class, 'show'])->name('schedule.show')->whereNumber('id')->middleware('permission:view_calendar');
            Route::post('/schedule', [\App\Http\Controllers\ScheduleController::class, 'store'])->name('schedule.store')->middleware('permission:manage_schedules');
            Route::post('/schedule/{id}/clock-in', [\App\Http\Controllers\ScheduleController::class, 'clockIn'])->name('schedule.clock-in');
            Route::post('/schedule/{id}/clock-out', [\App\Http\Controllers\ScheduleController::class, 'clockOut'])->name('schedule.clock-out');
            Route::post('/schedule/{id}/no-show', [\App\Http\Controllers\ScheduleController::class, 'markNoShow'])->name('schedule.no-show')->whereNumber('id');

            Route::get('/messages', [\App\Http\Controllers\MessageController::class, 'index'])->name('messages.index');
            Route::get('/messages/{id}', [\App\Http\Controllers\MessageController::class, 'show'])->name('messages.show');
            Route::post('/messages', [\App\Http\Controllers\MessageController::class, 'store'])->name('messages.store');

            Route::get('/search', [\App\Http\Controllers\SearchController::class, 'globalSearch'])->name('search.global');
            Route::get('/calendar', [\App\Http\Controllers\CalendarController::class, 'index'])->name('calendar')->middleware('permission:view_calendar');
        // Office calendar (Sep 28 2026)
        Route::get('/calendar/events', [\App\Http\Controllers\CalendarController::class, 'events'])->name('calendar.events')->middleware('permission:view_calendar');
        Route::get('/calendar/ical', [\App\Http\Controllers\CalendarController::class, 'ical'])->name('calendar.ical')->middleware('permission:view_calendar');
        Route::post('/calendar/items', [\App\Http\Controllers\CalendarController::class, 'store'])->name('calendar.store')->middleware('permission:manage_schedules');
        Route::post('/calendar/items/{schedule}/move', [\App\Http\Controllers\CalendarController::class, 'move'])->name('calendar.move')->whereNumber('schedule')->middleware('permission:manage_schedules');
        Route::post('/calendar/items/{schedule}/done', [\App\Http\Controllers\CalendarController::class, 'done'])->name('calendar.done')->whereNumber('schedule')->middleware('permission:manage_schedules');
            Route::post('/documents', [\App\Http\Controllers\DocumentController::class, 'store'])->name('documents.store');
            Route::post('/documents/signature', [\App\Http\Controllers\DocumentController::class, 'storeSignature'])->name('documents.signature.store');
            Route::get('/documents/{id}/download', [\App\Http\Controllers\DocumentController::class, 'download'])->name('documents.download');
            Route::post('/documents/verify-bulk', [\App\Http\Controllers\DocumentController::class, 'verifyBulk'])->name('documents.verify-bulk');
Route::post('/documents/{id}/verify', [\App\Http\Controllers\DocumentController::class, 'verify'])->name('documents.verify');
            Route::post('/documents/{id}/move', [\App\Http\Controllers\DocumentController::class, 'move'])->name('documents.move');
            Route::post('/documents/{id}/archive', [\App\Http\Controllers\DocumentController::class, 'archive'])->name('documents.archive')->whereNumber('id');
            Route::post('/documents/{id}/restore', [\App\Http\Controllers\DocumentController::class, 'restore'])->name('documents.restore')->whereNumber('id');
        });

        Route::post('/settings/unlock', [\App\Http\Controllers\SettingsSecurityController::class, 'unlock'])->name('settings.unlock')->middleware('throttle:12,1');

    // Header search, bell, My account (Sep 30 2026)
    Route::get('/search/quick', [\App\Http\Controllers\SearchController::class, 'quick'])->name('search.quick')->middleware('throttle:90,1');
    Route::get('/bell', [\App\Http\Controllers\BellController::class, 'index'])->name('bell.index')->middleware('throttle:60,1');
    Route::post('/bell/read', [\App\Http\Controllers\BellController::class, 'read'])->name('bell.read');
    Route::post('/bell/read-all', [\App\Http\Controllers\BellController::class, 'readAll'])->name('bell.read-all');
    Route::get('/notifications', [\App\Http\Controllers\BellController::class, 'page'])->name('notifications.page');
    Route::post('/profile/email', [\App\Http\Controllers\ProfileController::class, 'email'])->name('profile.email')->middleware('throttle:10,1');
    Route::post('/profile/password', [\App\Http\Controllers\ProfileController::class, 'password'])->name('profile.password')->middleware('throttle:10,1');
    Route::post('/profile/2fa/codes', [\App\Http\Controllers\ProfileController::class, 'newCodes'])->name('profile.2fa.codes')->middleware('throttle:10,1');
    Route::post('/profile/2fa/move', [\App\Http\Controllers\ProfileController::class, 'movePhone'])->name('profile.2fa.move')->middleware('throttle:10,1');
    Route::post('/profile/devices/{id}/revoke', [\App\Http\Controllers\ProfileController::class, 'revokeDevice'])->name('profile.devices.revoke')->whereNumber('id');
    Route::post('/profile/devices/revoke-others', [\App\Http\Controllers\ProfileController::class, 'revokeOthers'])->name('profile.devices.revoke-others');
    Route::post('/profile/notices', [\App\Http\Controllers\ProfileController::class, 'notices'])->name('profile.notices');

    Route::get('/profile', [\App\Http\Controllers\ProfileController::class, 'index'])->name('profile');
        Route::put('/profile', [\App\Http\Controllers\ProfileController::class, 'update'])->name('profile.update');

        Route::middleware(['demo.routes'])->group(function () {
            require __DIR__.'/demo.php';
        });

        Route::post('/location/switch', [\App\Http\Controllers\LocationController::class, 'switch'])->name('location.switch');

    });

// Public maintenance page (used when global maintenance mode is enabled)
Route::get('/maintenance', function () {
    return view('pages.maintenance', ['title' => 'Maintenance']);
})->name('maintenance');

// authentication pages


Route::get('/signin', [AuthController::class, 'showLoginForm'])->name('signin');
Route::post('/signin', [AuthController::class, 'login'])->name('signin.store');

// Sep 2026: invite-only — public sign-up is closed.
Route::get('/signup', fn () => redirect()->route('signin'))->name('signup');
Route::post('/signup', fn () => abort(403, 'Sign-up is by invitation only.'))->name('signup.store');

Route::get('/setup-account', [AuthController::class, 'showSetupForm'])->name('setup-account');
Route::post('/setup-account', [AuthController::class, 'storeSetup'])->name('setup-account.store');

Route::post('/logout', [AuthController::class, 'logout'])->name('logout');



Route::get('/forgot-password', [PasswordResetController::class, 'showLinkRequestForm'])->name('password.request');
Route::post('/forgot-password', [PasswordResetController::class, 'sendResetLinkEmail'])->name('password.email');
Route::get('/reset-password/{token}', [PasswordResetController::class, 'showResetForm'])->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update');

Route::get('/reset-password', function () {
    return redirect()->route('password.request');
})->name('reset-password');

Route::get('/two-factor/choice', [\App\Http\Controllers\TwoFactorController::class, 'showChoice'])->name('two-factor.choice')->middleware('auth');
Route::post('/two-factor/send', [\App\Http\Controllers\TwoFactorController::class, 'sendOTP'])->name('two-factor.send')->middleware('auth');
Route::post('/two-factor/resend', [\App\Http\Controllers\TwoFactorController::class, 'resendOTP'])->name('two-factor.resend')->middleware('auth');
Route::get('/two-factor/verify', [\App\Http\Controllers\TwoFactorController::class, 'showVerify'])->name('two-factor.verify')->middleware('auth');
Route::post('/two-factor/verify', [\App\Http\Controllers\TwoFactorController::class, 'verify'])->name('two-factor.verify.post')->middleware('auth');
Route::middleware(['auth', 'throttle:20,1'])->group(function () {
    Route::get('/two-factor/app', [\App\Http\Controllers\TwoFactorAppController::class, 'show'])->name('two-factor.app');
    Route::post('/two-factor/app/confirm', [\App\Http\Controllers\TwoFactorAppController::class, 'confirm'])->name('two-factor.app.confirm');
    Route::post('/two-factor/app/verify', [\App\Http\Controllers\TwoFactorAppController::class, 'verify'])->name('two-factor.app.verify');
    Route::get('/two-factor/app/recovery', [\App\Http\Controllers\TwoFactorAppController::class, 'recovery'])->name('two-factor.app.recovery');
});

Route::get('/two-step-verification', function () {
    return redirect()->route('two-factor.verify');
})->name('two-step-verification');