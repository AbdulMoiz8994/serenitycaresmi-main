<?php

use App\Http\Controllers\Api\AssignmentController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CallController;
use App\Http\Controllers\Api\ComplianceFormController;
use App\Http\Controllers\Api\ConversationController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\EarningsController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PayController;
use App\Http\Controllers\Api\PayrollImportController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\SigmaImportController;
use App\Http\Controllers\Api\RealtimeController;
use App\Http\Controllers\Api\ScheduleController;
use App\Http\Controllers\Api\VisitController;
use App\Http\Controllers\Api\VisitTaskController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Mobile API (caregiver app)
|--------------------------------------------------------------------------
| Token auth via Laravel Sanctum. Flow:
|   1. POST /api/login            -> returns { token }
|   2. send header on every call: Authorization: Bearer <token>
|
| All authenticated endpoints below act on the LOGGED-IN caregiver only.
| See docs/MOBILE_API.md for the full contract.
*/

Route::post('/login', [AuthController::class, 'login']);

Route::post('/webhooks/ringcentral', [\App\Http\Controllers\Api\CommunicationWebhookController::class, 'ringCentral'])
    ->name('webhooks.ringcentral');

Route::post('/webhooks/retell', [\App\Http\Controllers\Api\CommunicationWebhookController::class, 'retell'])
    ->name('webhooks.retell');

/*
| Agent "software API" — data feed + write-back for the SSHC AI-agent orchestrator
| (Python, AWS us-east-1). SOFTWARE_API_URL = https://<host>/api/software/v1.
| (Not /agent/v1 — that prefix belongs to the Staff & AI Agents runtime API below.)
| AI-agent token only (agent-api:read for GET, agent-api:write for POST); see docs/SOFTWARE_API.md.
*/
Route::prefix('software/v1')
    ->middleware(['auth:sanctum', \App\Http\Middleware\EnsureAgentApiAccess::class])
    ->group(function () {
        Route::middleware('throttle:120,1,agent-read')->group(function () {
            Route::get('/', [\App\Http\Controllers\Api\Agent\AgentTableController::class, 'index'])->name('api.agent.index');
            Route::get('/{table}', [\App\Http\Controllers\Api\Agent\AgentTableController::class, 'show'])
                ->where('table', '[a-z_]+')->name('api.agent.table');
        });
        // ONE caregiver's CHAMPS login: audited, separate `agent-api:credentials` ability, low rate limit.
        Route::get('/champs-login/{caregiver}', [\App\Http\Controllers\Api\Agent\AgentChampsLoginController::class, 'show'])
            ->whereNumber('caregiver')->middleware('throttle:30,1,agent-credentials')->name('api.agent.champs-login');
        // ONE caregiver's legal name + date of birth + gender for the ICHAT search form: audited, own ability, low rate limit.
        Route::get('/ichat-subject/{caregiver}', [\App\Http\Controllers\Api\Agent\AgentIchatSubjectController::class, 'show'])
            ->whereNumber('caregiver')->middleware('throttle:30,1,agent-identity')->name('api.agent.ichat-subject');
        // Files the agent downloaded from a portal (DAAA Compass) — before the generic /{table} route.
        Route::post('/files', [\App\Http\Controllers\Api\Agent\AgentFileController::class, 'store'])
            ->middleware('throttle:120,1,agent-files')->name('api.agent.files');
        // The orchestrator POSTs one record per request, so writes get a roomier limit.
        Route::post('/{table}', [\App\Http\Controllers\Api\Agent\AgentTableController::class, 'store'])
            ->where('table', '[a-z_]+')->middleware('throttle:600,1,agent-write')->name('api.agent.write');
    });

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/refresh', [AuthController::class, 'refresh'])->name('api.refresh');

    Route::get('/user', fn (Request $request) => $request->user());
    Route::get('/me', [ProfileController::class, 'show'])->name('api.me');

    // Home screen ("Welcome Back") aggregate
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('api.dashboard');

    // Assigned clients (pick-list for clocking in)
    Route::get('/assignments', [AssignmentController::class, 'index'])->name('api.assignments');

    // Schedule / shifts (Day list + Week view)
    Route::get('/schedule', [ScheduleController::class, 'index'])->name('api.schedule');
    Route::get('/schedule/week', [ScheduleController::class, 'week'])->name('api.schedule.week');

    // Clock in / clock out (visits) — this platform is the source of truth
    Route::get('/visits/active', [VisitController::class, 'active'])->name('api.visits.active');
    Route::post('/visits/clock-in', [VisitController::class, 'clockIn'])->name('api.visits.clock-in');
    Route::post('/visits/clock-out', [VisitController::class, 'clockOut'])->name('api.visits.clock-out');
    Route::get('/visits', [VisitController::class, 'index'])->name('api.visits.index');

    // Care-task checklist on a visit
    Route::get('/visits/{schedule}/tasks', [VisitTaskController::class, 'index'])->name('api.visits.tasks.index');
    Route::post('/visits/{schedule}/tasks', [VisitTaskController::class, 'store'])->name('api.visits.tasks.store');
    Route::post('/visits/{schedule}/tasks/{task}/toggle', [VisitTaskController::class, 'toggle'])->name('api.visits.tasks.toggle');

    // Pay history + detail + stub download
    Route::get('/pay', [PayController::class, 'index'])->name('api.pay.index');
    Route::get('/pay/{payRecord}/stub', [PayController::class, 'stub'])->name('api.pay.stub');
    Route::get('/pay/{payRecord}', [PayController::class, 'show'])->name('api.pay.show');

    // Earnings & hours (Payroll screen graphs + YTD)
    Route::get('/earnings/summary', [EarningsController::class, 'summary'])->name('api.earnings.summary');

    // Monthly compliance certification
    Route::get('/compliance-forms', [ComplianceFormController::class, 'index'])->name('api.compliance.index');
    Route::get('/compliance-forms/history', [ComplianceFormController::class, 'history'])->name('api.compliance.history');
    Route::get('/compliance-forms/{complianceForm}', [ComplianceFormController::class, 'show'])->name('api.compliance.show');
    Route::post('/compliance-forms/{complianceForm}/submit', [ComplianceFormController::class, 'submit'])->name('api.compliance.submit');

    // Document capture → EMR
    Route::get('/documents', [DocumentController::class, 'index'])->name('api.documents.index');
    Route::post('/documents', [DocumentController::class, 'store'])->name('api.documents.store');

    // Click-to-call ("Call Now" on My Clients) + call history
    Route::get('/calls', [CallController::class, 'index'])->name('api.calls.index');
    Route::post('/calls', [CallController::class, 'store'])->name('api.calls.store');

    // Notifications (in-app alert feed)
    Route::get('/notifications', [NotificationController::class, 'index'])->name('api.notifications.index');
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('api.notifications.unread-count');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead'])->name('api.notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead'])->name('api.notifications.read');
    Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->name('api.notifications.destroy');

    // Real-time socket diagnostics (verify Reverb key/host match — fixes the 4001 connect/disconnect loop)
    Route::get('/realtime/config', [RealtimeController::class, 'config'])->name('api.realtime.config');

    // Chat / messaging (secure message threads)
    Route::get('/conversations', [ConversationController::class, 'index'])->name('api.conversations.index');
    Route::post('/conversations', [ConversationController::class, 'store'])->name('api.conversations.store');
    Route::get('/conversations/unread-count', [ConversationController::class, 'unreadCount'])->name('api.conversations.unread-count');
    Route::get('/conversations/{thread}', [ConversationController::class, 'show'])->name('api.conversations.show');
    Route::post('/conversations/{thread}/messages', [ConversationController::class, 'sendMessage'])->name('api.conversations.messages.store');
});

/*
|--------------------------------------------------------------------------
| AI agent runtime API (AWS orchestrator → Velora)
|--------------------------------------------------------------------------
| Token: Staff & AI Agents → agent → Regenerate API token.
| Header: Authorization: Bearer <token>. Paused/disabled agents get 423.
*/
Route::prefix('agent/v1')
    ->middleware(['auth:sanctum', \App\Http\Middleware\AgentApiAuth::class, 'throttle:240,1'])
    ->name('api.agent.')
    ->group(function () {
        $c = \App\Http\Controllers\Api\AgentApiController::class;
        Route::get('/me', [$c, 'me'])->name('me');
        Route::post('/heartbeat', [$c, 'heartbeat'])->name('heartbeat');
        Route::post('/activity', [$c, 'activity'])->name('activity');
        Route::post('/queue-items', [$c, 'storeQueueItem'])->name('queue-items.store');
        Route::get('/queue-items/{id}', [$c, 'showQueueItem'])->whereNumber('id')->name('queue-items.show');
        Route::post('/queue-items/{id}/withdraw', [$c, 'withdrawQueueItem'])->whereNumber('id')->name('queue-items.withdraw');
        Route::get('/decisions', [$c, 'decisions'])->name('decisions');
        Route::get('/tasks', [$c, 'tasks'])->name('tasks');
        Route::post('/tasks/{id}/claim', [$c, 'claimTask'])->whereNumber('id')->name('tasks.claim');
        Route::post('/tasks/{id}/complete', [$c, 'completeTask'])->whereNumber('id')->name('tasks.complete');
        // Inbox + Messages (Sep 30 2026)
        $ia = \App\Http\Controllers\Api\InboxAgentApiController::class;
        Route::get('/inbox/threads', [$ia, 'threads'])->name('inbox.threads');
        Route::post('/inbox/threads/{thread}', [$ia, 'act'])->whereNumber('thread')->name('inbox.act');
        Route::post('/inbox/threads/{thread}/draft', [$ia, 'emailDraft'])->whereNumber('thread')->name('inbox.draft');
        Route::get('/messages/conversations', [$ia, 'conversations'])->name('messages.index');
        Route::get('/messages/conversations/{conversation}', [$ia, 'conversation'])->whereNumber('conversation')->name('messages.show');
        Route::post('/messages/conversations/{conversation}/reply', [$ia, 'reply'])->whereNumber('conversation')->name('messages.reply');
        Route::post('/messages/conversations/{conversation}/draft', [$ia, 'messageDraft'])->whereNumber('conversation')->name('messages.draft');
        Route::post('/messages/conversations/{conversation}/escalate', [$ia, 'escalate'])->whereNumber('conversation')->name('messages.escalate');
        Route::post('/fax/{communication}/suggest', [$ia, 'faxSuggest'])->whereNumber('communication')->name('fax.suggest');

        // Sigma DHS remittance (Wednesday Checks/EFT → match payments + PDF statement)
        Route::post('/billing/sigma/import', [SigmaImportController::class, 'storeFile'])->name('billing.sigma.import');
        Route::post('/billing/sigma/import/lines', [SigmaImportController::class, 'storeLines'])->name('billing.sigma.import.lines');
        Route::post('/billing/sigma/statement', [SigmaImportController::class, 'storeStatement'])->name('billing.sigma.statement');
        Route::get('/billing/sigma/statements', [SigmaImportController::class, 'indexStatements'])->name('billing.sigma.statements.index');
        Route::get('/billing/sigma/statements/{statement}/download', [SigmaImportController::class, 'downloadStatement'])->name('billing.sigma.statements.download');
    });

// Slack Approve / Reject buttons for agent items (signed by Slack; off until SLACK_SIGNING_SECRET is set)
Route::post('/slack/interactions', [\App\Http\Controllers\Api\SlackInteractionsController::class, 'handle'])
    ->middleware('throttle:120,1')
    ->name('api.slack.interactions');

/*
|--------------------------------------------------------------------------
| Partner e-sign API (Valora native and/or DocuSign)
|--------------------------------------------------------------------------
| Auth: org-scoped API key with scope "esign" (X-Api-Key or Bearer).
| Issue: php artisan esign-api:token {organization}
| See docs/ESIGN_API.md
*/
Route::prefix('esign/v1')
    ->name('api.esign.')
    ->group(function () {
        // OpenAPI + Swagger UI (no auth — contract only, no secrets)
        Route::get('/openapi.yaml', [\App\Http\Controllers\Api\Esign\EsignDocsController::class, 'openapi'])
            ->name('openapi');
        Route::get('/docs', [\App\Http\Controllers\Api\Esign\EsignDocsController::class, 'swagger'])
            ->name('docs');

        Route::get('/sandbox/status', [\App\Http\Controllers\Api\Esign\EsignSandboxController::class, 'status'])
            ->name('sandbox.status');
        // Public when testing mode is Enabled — no login (sandbox only)
        Route::post('/sandbox/generate-key', [\App\Http\Controllers\Api\Esign\EsignSandboxController::class, 'generateKey'])
            ->middleware('throttle:20,1')
            ->name('sandbox.generate-key');

        Route::middleware(['esign.api', 'throttle:60,1'])->group(function () {
            Route::post('/sandbox/testing-mode', [\App\Http\Controllers\Api\Esign\EsignSandboxController::class, 'updateTestingMode'])
                ->name('sandbox.testing-mode');
            Route::post('/sandbox/setup', [\App\Http\Controllers\Api\Esign\EsignSandboxController::class, 'setup'])
                ->name('sandbox.setup');
            Route::post('/send', [\App\Http\Controllers\Api\Esign\EsignApiController::class, 'send'])->name('send');
            // Send forms by library code (e.g. SSHC-CA). Alias /packet kept for older clients.
            Route::post('/library/send', [\App\Http\Controllers\Api\Esign\EsignApiController::class, 'sendLibrary'])
                ->name('library.send');
            Route::post('/packet', [\App\Http\Controllers\Api\Esign\EsignApiController::class, 'sendLibrary'])
                ->name('packet');
            Route::get('/submissions/{id}', [\App\Http\Controllers\Api\Esign\EsignApiController::class, 'show'])
                ->whereNumber('id')->name('show');
            Route::post('/submissions/{id}/resend', [\App\Http\Controllers\Api\Esign\EsignApiController::class, 'resend'])
                ->whereNumber('id')->name('resend');
        });
    });

/*
|--------------------------------------------------------------------------
| Staff payroll import API (CSV + JSON → PayrollImportService → PayRecord)
|--------------------------------------------------------------------------
| Auth: Sanctum bearer token for a user with run_payroll.
| Always prefer preview=true first.
*/
Route::prefix('payroll')
    ->middleware(['auth:sanctum', 'throttle:60,1'])
    ->name('api.payroll.')
    ->group(function () {
        Route::post('/import', [PayrollImportController::class, 'store'])->name('import');
        Route::post('/import/file', [PayrollImportController::class, 'storeFile'])->name('import.file');
        Route::post('/import/stub', [PayrollImportController::class, 'storeStub'])->name('import.stub');
        Route::post('/import/stubs', [PayrollImportController::class, 'storeStubs'])->name('import.stubs');
        Route::post('/import/stub-library', [PayrollImportController::class, 'storeStubLibrary'])->name('import.stub-library');
    });

/*
|--------------------------------------------------------------------------
| Sigma DHS remittance import API (CSV/Excel or JSON lines + PDF statement)
|--------------------------------------------------------------------------
| Auth: Sanctum bearer token for a user/agent with edit_billing_claims_audit.
| Same matcher as Billing & Claims → Import Sigma report.
| See docs/SIGMA_IMPORT_API.md
*/
Route::prefix('billing/sigma')
    ->middleware(['auth:sanctum', 'throttle:60,1'])
    ->name('api.billing.sigma.')
    ->group(function () {
        Route::post('/import', [SigmaImportController::class, 'storeFile'])->name('import');
        Route::post('/import/lines', [SigmaImportController::class, 'storeLines'])->name('import.lines');
        Route::post('/statement', [SigmaImportController::class, 'storeStatement'])->name('statement');
        Route::get('/statements', [SigmaImportController::class, 'indexStatements'])->name('statements.index');
        Route::get('/statements/{statement}/download', [SigmaImportController::class, 'downloadStatement'])->name('statements.download');
    });
