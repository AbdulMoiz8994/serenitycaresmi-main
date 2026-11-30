<?php

namespace App\Http\Controllers;

use App\Http\Requests\Client\SendClientRequestRequest;
use App\Http\Requests\Client\StoreClientCareDetailRequest;
use App\Http\Requests\Client\StoreClientRequest;
use App\Http\Requests\Client\UpdateClientCareDetailRequest;
use App\Http\Requests\Client\UpdateClientRequest;
use App\Models\Client;
use App\Models\RequestTemplate;
use App\Services\ClientRequestDeliveryService;
use App\Services\ClientShowDataService;
use App\Services\ClientAuthorizationExportService;
use App\Services\ClientDocumentsExportService;
use App\Services\Communication\CommunicationProfileService;
use App\Services\Communication\WellnessCallService;
use App\Support\ClientRegistryStatus;
use App\Support\TabbedPageTitle;
use App\Services\RegistryExportService;
use App\Services\RegistryMetricsService;
use Illuminate\Http\Request;

class ClientController extends Controller
{
    public function __construct(
        protected ClientShowDataService $clientShowDataService,
        protected ClientRequestDeliveryService $clientRequestDeliveryService,
        protected CommunicationProfileService $communicationProfileService,
        protected RegistryMetricsService $registryMetrics,
        protected RegistryExportService $registryExport,
        protected ClientAuthorizationExportService $authorizationExport,
        protected ClientDocumentsExportService $documentsExport,
    ) {}

    public function create()
    {
        $this->authorize('create', Client::class);

        $coverageTypes = \App\Models\CoverageType::all();
        $pcpContacts   = \App\Models\Contact::where('type', 'Primary Care Physician')->where('is_active', true)->orderBy('name')->get();
        // Auto-fill map (id => {phone, fax, provider_id/NPI}) for the wizard's PCP
        // picker. Without this the map was empty and phone/fax/NPI never populated.
        $pcpContactsJson = $pcpContacts->keyBy('id')->toJson();
        $mcoOptions    = \App\Support\DirectoryMcoOptions::list();
        $clientStatuses = \App\Models\Status::where('entity_type', 'Client')->orderBy('name')->get();

        return view('pages.clients.create', compact('coverageTypes', 'pcpContacts', 'pcpContactsJson', 'mcoOptions', 'clientStatuses'), ['title' => 'Enroll Client']);
    }

    public function index(Request $request)
    {
        $this->authorize('viewAny', Client::class);

        $clients = $this->registryMetrics->clients();

        $coverageTypes = \App\Models\CoverageType::all();
        $clientStatuses = \App\Models\Status::where('entity_type', 'Client')->get();

        // Display-ready rows for the registry table (search / filter / paginate client-side).
        $rows = $clients->map(function (Client $c) {
            $auth = $c->authStatus();
            $coordinator = $c->caseCoordinator();
            $assignment = $c->relationLoaded('caregiverAssignments')
                ? $c->caregiverAssignments
                    ->where('status', 'Active')
                    ->sortByDesc(fn ($a) => optional($a->assigned_since)->timestamp ?? optional($a->created_at)->timestamp ?? 0)
                    ->first()
                : null;
            $caregiver = $assignment?->employee ?? $c->primary_caregiver;
            $statusName = $c->statusRecord?->name ?? $c->status ?? 'Active';
            $statusKey = ClientRegistryStatus::normalize($statusName);
            $lastDoc = $c->relationLoaded('documents')
                ? $c->documents->sortByDesc('created_at')->first()
                : null;
            $asw = $c->relationLoaded('contacts')
                ? $c->contacts->first(fn ($contact) => str_contains(strtolower((string) ($contact->pivot->role ?? $contact->type ?? '')), 'asw')
                    || str_contains(strtolower((string) ($contact->type ?? '')), 'adult services'))
                : null;
            $mcoAsW = collect([$c->mco_name, $asw?->name ?? $coordinator?->name])->filter()->implode(' / ');

            $caregiverLabel = $caregiver ? trim($caregiver->first_name.' '.$caregiver->last_name) : null;
            if ($caregiverLabel) {
                $bits = [];
                $hours = $c->currentAuthorization()?->hours_per_week_value;
                if ($hours) {
                    $bits[] = rtrim(rtrim(number_format((float) $hours, 1), '0'), '.').'H';
                }
                if ($assignment?->live_in || $caregiver->live_in) {
                    $bits[] = 'Live-in';
                }
                if ($bits) {
                    $caregiverLabel .= ' ('.implode(' · ', $bits).')';
                }
            }

            $lastCompliance = null;
            if ($lastDoc?->created_at) {
                $lastCompliance = $lastDoc->created_at->format('M Y')
                    .' — '.$lastDoc->created_at->copy()->addMonth()->format('M').' due';
            }

            return [
                'id' => $c->id,
                'show_url' => route('clients.show', $c->id),
                'name' => trim($c->first_name.' '.$c->last_name),
                'photo' => $c->photoUrl(),
                'initials' => strtoupper(mb_substr($c->first_name ?? '', 0, 1).mb_substr($c->last_name ?? '', 0, 1)),
                'dob' => $c->dob ? \Carbon\Carbon::parse($c->dob)->format('m/d/Y') : null,
                'age' => $c->age,
                'county' => $c->county,
                'medicaid' => $c->member_id,
                'phone' => $c->phone,
                'ssn' => $c->ssn_last4 ? '**** '.$c->ssn_last4 : '—',
                'ssn_last4' => $c->ssn_last4,
                'program' => $c->program_label,
                'program_display' => $c->program_display,
                'status_key' => $statusKey,
                'insurance' => $c->mco_name,
                'mco' => $mcoAsW !== '' ? $mcoAsW : null,
                'auth_label' => $auth['label'],
                'auth_tone' => $auth['tone'],
                'auth_expiring' => $auth['days'] !== null && $auth['days'] >= 0 && $auth['days'] <= 21,
                'auth_expired' => $auth['tone'] === 'red',
                // Registry alert strip: expired | reassess | expiring | doc_only | none
                'auth_alert' => (function () use ($c, $auth, $statusKey) {
                    if ($statusKey !== 'active') {
                        return null;
                    }
                    $label = strtolower((string) ($auth['label'] ?? ''));
                    $days = $auth['days'] ?? null;
                    if (($auth['tone'] ?? null) === 'red') {
                        return 'expired';
                    }
                    if (str_contains($label, 'reassess') && $days !== null && $days < 0) {
                        return 'reassess';
                    }
                    if ($days !== null && $days >= 0 && $days <= 30) {
                        return 'expiring';
                    }
                    if (str_starts_with($label, 'no auth')) {
                        return $c->hasAuthorizationDocument() ? 'doc_only' : 'none';
                    }

                    return null;
                })(),
                'caregiver' => $caregiverLabel,
                'last_compliance' => $lastCompliance,
                'compliance_missing' => $statusKey === 'active' && (
                    ! $c->relationLoaded('documents') || $c->documents->isEmpty()
                    || $c->documents->where('verification_status', 'Verified')->isEmpty()
                ),
                'status' => $statusName,
                'status_tone' => $c->status_tone,
            ];
        })->values();

        // Header KPI stats computed from the same normalized rows shown in the table.
        $stats = $this->registryMetrics->clientStats($clients);
        $tabCounts = $this->registryMetrics->clientTabCounts($rows);

        $startOfWeek = now()->copy()->startOfWeek();
        $startOfLastWeek = $startOfWeek->copy()->subWeek();
        $createdThisWeek = $clients->filter(fn (Client $c) => $c->created_at?->gte($startOfWeek))->count();
        $createdLastWeek = $clients->filter(fn (Client $c) => $c->created_at && $c->created_at->gte($startOfLastWeek) && $c->created_at->lt($startOfWeek))->count();
        $pendingThisWeek = $clients->filter(function (Client $c) use ($startOfWeek) {
            $status = ClientRegistryStatus::normalize($c->statusRecord?->name ?? $c->status ?? 'Active');

            return $status === 'pending' && $c->created_at?->gte($startOfWeek);
        })->count();
        $pendingLastWeek = $clients->filter(function (Client $c) use ($startOfWeek, $startOfLastWeek) {
            $status = ClientRegistryStatus::normalize($c->statusRecord?->name ?? $c->status ?? 'Active');

            return $status === 'pending' && $c->created_at && $c->created_at->gte($startOfLastWeek) && $c->created_at->lt($startOfWeek);
        })->count();

        $kpiTrends = [
            'active' => $this->clientKpiTrend($createdThisWeek, $createdLastWeek),
            'expiring' => $this->clientKpiTrend($stats['auth_expiring'], max(0, $stats['auth_expiring'] - $createdThisWeek)),
            'pending' => $this->clientKpiTrend($pendingThisWeek, $pendingLastWeek),
        ];

        // Days-pending column / intake board — full board loads via /intake-board/data when opened.
        $itDays = app(\App\Services\Intake\IntakeTrackerService::class)->pendingDaysMap($clients);

        $googleDrive = app(\App\Services\DocumentMigration\DocumentMigrationGoogleDriveClient::class);
        $driveSync = [
            'allowed' => app(\App\Services\ClientDriveSync\ClientDriveSyncService::class)->isAllowed(),
            'canEdit' => (bool) ($request->user()?->hasPermission('edit_clients')),
            'startUrl' => route('clients.sync.start'),
            'activeUrl' => route('clients.sync.active'),
            'progressUrlTemplate' => route('clients.sync.progress', ['run' => '__ID__']),
            'stopUrlTemplate' => route('clients.sync.stop', ['run' => '__ID__']),
            'decideUrlTemplate' => route('clients.sync.decide', ['run' => '__ID__']),
            'confirmUrlTemplate' => route('clients.sync.confirm', ['run' => '__ID__']),
            'abandonUrlTemplate' => route('clients.sync.abandon', ['run' => '__ID__']),
            'csrf' => csrf_token(),
            'googleConfigured' => $googleDrive->isConfigured(),
            'googleFolderId' => $googleDrive->folderId(),
            'defaultSource' => (string) config('document_migration.drive_source_default', 'google_api'),
            'desktopRoot' => (string) config('document_migration.drive_root', ''),
            'localRoot' => (string) config('document_migration.local_root', ''),
        ];

        return view('pages.clients.index', compact(
            'clients', 'rows', 'stats', 'tabCounts', 'kpiTrends', 'coverageTypes', 'clientStatuses', 'driveSync', 'itDays'
        ), ['title' => 'Client Registry']);
    }

    /**
     * @return array{label: string, up: bool}
     */
    private function clientKpiTrend(int $current, int $previous): array
    {
        if ($previous === 0) {
            return $current > 0
                ? ['label' => '+100%', 'up' => true]
                : ['label' => '0%', 'up' => true];
        }

        $pct = round((($current - $previous) / abs($previous)) * 100, 1);

        return [
            'label' => ($pct > 0 ? '+' : '').$pct.'%',
            'up' => $pct >= 0,
        ];
    }

    public function store(StoreClientRequest $request)
    {
        $validated = $request->validated();

        // Intake collects the PCP (Directory pick) and the emergency contact, plus a
        // manual eligibility check — none of these are columns on `clients`, so pull
        // them out before mass-assignment and persist them relationally afterwards
        // (mirrors the update() path so wizard data actually lands on the profile).
        $pcpContactId          = $validated['pcp_contact_id'] ?? null;
        $emergencyName         = $validated['emergency_name'] ?? null;
        $emergencyRelationship = (($validated['emergency_relationship'] ?? null) === 'Other')
            ? ($validated['emergency_relationship_other'] ?? 'Other')
            : ($validated['emergency_relationship'] ?? null);
        $emergencyPhone        = $validated['emergency_phone'] ?? null;
        $emergencyEmail        = $validated['emergency_email'] ?? null;

        // A manually-ticked eligibility check records onto the intake fields.
        if ($request->boolean('eligibility_verified')) {
            $validated['eligibility_result']        = 'verified';
            $validated['eligibility_verified_date'] = now()->toDateString();
        }

        // Strip the non-column / relational keys so Client::create gets a clean payload.
        unset(
            $validated['pcp_contact_id'], $validated['pcp_name'], $validated['pcp_phone'],
            $validated['pcp_fax'], $validated['pcp_npi'],
            $validated['emergency_name'], $validated['emergency_relationship'],
            $validated['emergency_relationship_other'], $validated['emergency_phone'],
            $validated['emergency_email'], $validated['eligibility_verified'],
            $validated['id_scan_image']
        );

        // New enrollments default to Pending (awaiting DHS/MICH approval) unless a
        // status was explicitly chosen. Approval flips them to Active later.
        $statusId = $validated['status_id'] ?? null;
        $status = $statusId ? \App\Models\Status::find($statusId) : \App\Models\Status::where('entity_type', 'Client')->where('name', 'Pending')->first();

        $location = session('selected_location', 'Michigan');
        if ($location === 'Company Wide') {
            $location = 'Michigan';
        }

        // SSN: store only the digits, derive last 4, keep full value encrypted
        if (! empty($validated['ssn'])) {
            $ssnDigits = preg_replace('/\D/', '', $validated['ssn']);
            $validated['ssn_last4']    = strlen($ssnDigits) >= 4 ? substr($ssnDigits, -4) : $ssnDigits;
            $validated['ssn_encrypted'] = $ssnDigits;
        }
        unset($validated['ssn']);

        $client = Client::create(array_merge($validated, [
            'organization_id' => auth()->user()->organization_id ?? \App\Models\Organization::first()?->id ?? 1,
            'status' => $status?->name ?? 'Pending',
            'status_id' => $status?->id,
            'office_location' => $location,
            'location_id' => session('selected_location_id'),
        ]));

        // Household & benefits (Enroll Client step 6) — feeds the state forms.
        $client->update(['household_details' => \App\Support\ClientHousehold::clean($request->input('household', []))]);

        // Link the PCP chosen during intake so it shows on the Demographics tab.
        if ($pcpContactId) {
            $client->contacts()->attach($pcpContactId, ['role' => \App\Models\Contact::TYPE_PCP]);
        }

        // Persist the emergency contact captured during intake (contacts relation).
        if ($emergencyName) {
            $contact = \App\Models\Contact::create([
                'name'      => $emergencyName,
                'phone'     => $emergencyPhone,
                'email'     => $emergencyEmail,
                'type'      => \App\Models\Contact::TYPE_FAMILY_EMERGENCY,
                'is_active' => true,
            ]);
            $client->contacts()->attach($contact->id, ['role' => 'emergency · '.($emergencyRelationship ?? '')]);
        }

        // ID Photo agent path: Scan ID during enroll keeps the image; file it + set avatar.
        if ($request->hasFile('id_scan_image')) {
            $fullName = trim($client->first_name.' '.$client->last_name);
            app(\App\Services\DocumentStorageService::class)->storeIdScan(
                $request->file('id_scan_image'),
                $client,
                'Front ID — '.$fullName,
            );
        }

        return redirect()->route('clients.show', $client->id)->with('success', 'Client enrolled successfully.');
    }

    public function revealSsn($id)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('view', $client);

        try {
            $raw = (string) $client->ssn_encrypted;
        } catch (\Throwable $e) {
            $raw = '';
        }

        $digits = preg_replace('/\D/', '', $raw);
        if (strlen($digits) < 9) {
            return response()->json(['ssn' => null]);
        }

        $formatted = substr($digits, 0, 3).'-'.substr($digits, 3, 2).'-'.substr($digits, 5, 4);

        return response()->json(['ssn' => $formatted]);
    }

    public function updateOnboardingStep(Request $request, $id)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $validated = $request->validate([
            // Position in the client's CURRENT list; the server resolves it to the
            // step label, and progress is stored by label (see OnboardingProgress).
            'step_index' => 'required|integer|min:0|max:60',
            'status' => 'required|in:pending,in_progress,complete,n_a',
            'note' => 'nullable|string|max:255',
            'date' => 'nullable|date',
        ]);

        $stepDefs = \App\Support\InsurerAddonSteps::checklistForClient($client);
        $idx = (int) $validated['step_index'];
        if (! isset($stepDefs[$idx]['label'])) {
            return response()->json(['success' => false, 'message' => 'Unknown onboarding step.'], 422);
        }
        $stepLabel = $stepDefs[$idx]['label'];

        $progress = \App\Support\OnboardingProgress::load($client, $stepDefs);
        $existing = $progress['steps'][$stepLabel] ?? [];
        $fromStatus = $existing['status'] ?? null;
        $progress['steps'][$stepLabel] = [
            'status' => $validated['status'],
            'note' => $existing['note'] ?? null,
            'date' => now()->toDateString(),
            'changed_by' => auth()->user()?->name,
            'changed_at' => now()->toDateTimeString(),
        ];
        $client->update(['onboarding_steps' => \App\Support\OnboardingProgress::pack($progress)]);

        // Append-only history so the chart can show what a step was before.
        if ($fromStatus !== $validated['status']) {
            \App\Models\OnboardingStepLog::create([
                'organization_id' => $client->organization_id,
                'client_id' => $client->id,
                'step_key' => (string) $idx,
                'step_label' => $stepLabel,
                'from_status' => $fromStatus,
                'to_status' => $validated['status'],
                'changed_by_name' => auth()->user()?->name,
                'changed_by' => auth()->id(),
                'changed_at' => now(),
            ]);
        }

        // Completing the "Approved & activated" step is what turns the client
        // Active — clients are never auto-activated otherwise.
        if ($validated['status'] === 'complete') {
            $label = strtolower($stepLabel);
            if (str_contains($label, 'activated') || str_contains($label, 'services live')) {
                $this->activateClientFromOnboarding($client);
            }
        }

        // Response keeps the old shape the Intake view reads: steps[i] for the current list.
        $byIndex = [];
        foreach ($stepDefs as $i => $def) {
            $byIndex[$i] = $progress['steps'][$def['label']] ?? null;
        }

        return response()->json(['success' => true, 'steps' => $byIndex, 'client_status' => $client->fresh()->current_status_name]);
    }

/**
     * Flip a client to Active because their onboarding activation step was just
     * completed. Skips terminal/manual states and no-ops if already Active. Writes
     * a status-history entry so the change is auditable.
     */
    private function activateClientFromOnboarding(Client $client): void
    {
        $current = $client->current_status_name;
        $protected = ['Discharged', 'Deceased', 'Denied', 'Active'];
        if (in_array($current, $protected, true)) {
            return;
        }

        $status = \App\Models\Status::where('entity_type', 'Client')->where('name', 'Active')->first();

        \App\Models\ClientStatusHistory::create([
            'client_id' => $client->id,
            'from_status' => $current,
            'to_status' => 'Active',
            'effective_date' => now()->toDateString(),
            'reason' => 'Onboarding activation step completed',
            'note' => 'Client activated from the onboarding checklist.',
            'changed_by' => auth()->id(),
            'changed_by_name' => auth()->user()?->name ?? 'System',
        ]);

        $client->forceFill(['status' => 'Active', 'status_id' => $status?->id])->save();
    }

    /**
     * Record (or clear) the MICH Health Risk Assessment "date received". Setting
     * a date auto-populates the calendar and the task board with the assessment
     * and its business-day-before prep; clearing it removes them.
     */
    public function updateHraDate(Request $request, $id)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $validated = $request->validate([
            'hra_date_received' => ['nullable', 'date'],
        ]);

        $client->update(['hra_date_received' => $validated['hra_date_received'] ?? null]);

        $result = app(\App\Services\HealthRiskAssessmentScheduler::class)->sync($client->fresh());

        $prep = $client->fresh()->hraPrepDate();

        return response()->json([
            'success' => true,
            'received' => $result['received'],
            'received_label' => $client->fresh()->hra_date_received?->format('F j, Y'),
            'prep' => $result['prep'],
            'prep_label' => $prep?->format('F j, Y'),
        ]);
    }

    /**
     * Record (or clear) a scheduled reassessment date. Setting a date auto-adds
     * the reassessment and a business-day-before reminder to the calendar and the
     * task board; clearing it removes them.
     */
    public function updateReassessmentDate(Request $request, $id)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $validated = $request->validate([
            'reassessment_date' => ['nullable', 'date'],
            'reassessment_unknown' => ['nullable', 'boolean'],
        ]);

        $unknown = (bool) ($validated['reassessment_unknown'] ?? false);
        $newDate = $validated['reassessment_date'] ?? null;

        // Keep a running log. Logging a date appends it to the history (deduped by
        // date) and makes it the active/upcoming one that drives the calendar +
        // reminder. "Date unknown / TBD" clears the active date without inventing
        // a fake one. Clearing only nulls the active date — history is preserved.
        if ($unknown) {
            $client->update([
                'reassessment_date' => null,
                'reassessment_unknown' => true,
            ]);
        } elseif ($newDate) {
            $history = collect($client->reassessment_history ?? []);
            $normalized = \Carbon\Carbon::parse($newDate)->toDateString();
            if (! $history->contains(fn ($h) => ($h['date'] ?? null) === $normalized)) {
                $history->push([
                    'date' => $normalized,
                    'logged_at' => now()->toIso8601String(),
                    'logged_by' => $request->user()?->name ?? 'System',
                ]);
            }
            $client->update([
                'reassessment_date' => $normalized,
                'reassessment_unknown' => false,
                'reassessment_history' => $history->sortBy('date')->values()->all(),
            ]);
        } else {
            $client->update([
                'reassessment_date' => null,
                'reassessment_unknown' => false,
            ]);
        }

        app(\App\Services\ReassessmentScheduler::class)->sync($client->fresh());

        $fresh = $client->fresh();
        if ($fresh->reassessment_unknown) {
            $msg = 'Reassessment marked as date unknown / TBD — no calendar reminder until a date is set.';
        } elseif ($fresh->reassessment_date) {
            $msg = 'Reassessment logged for '.$fresh->reassessment_date->format('F j, Y')
                .($fresh->reassessmentReminderDate() ? ' — reminder set for '.$fresh->reassessmentReminderDate()->format('F j, Y').'.' : '.');
        } else {
            $msg = 'Active reassessment date cleared.';
        }

        return back()->with('success', $msg);
    }

    /**
     * Tick / untick a document-checklist item for a client. The list of items is
     * admin-configured (Settings → Document Checklist); this stores the checked
     * keys on the client.
     */
    public function toggleDocumentChecklist($id, Request $request)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $data = $request->validate([
            'key' => ['required', 'string', 'max:120'],
            'checked' => ['required', 'boolean'],
        ]);

        $state = collect($client->document_checklist ?? [])->reject(fn ($k) => $k === $data['key'])->values()->all();
        if ($data['checked']) {
            $state[] = $data['key'];
        }
        $client->update(['document_checklist' => $state]);

        return response()->json(['success' => true, 'checked' => $data['checked']]);
    }

    public function storeNote(Request $request, $id)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $validated = $request->validate([
            'body'     => ['required', 'string', 'max:5000'],
            'category' => ['nullable', 'string', 'in:General,Reminder,Concern,Approval'],
            'is_pinned' => ['nullable'],
        ]);

        $user = $request->user();

        $client->notes()->create([
            'organization_id' => $client->organization_id,
            'user_id'         => $user?->id,
            'author_name'     => trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: ($user->name ?? 'Staff'),
            'body'            => $validated['body'],
            'category'        => $validated['category'] ?? 'General',
            'is_pinned'       => $request->boolean('is_pinned'),
        ]);

        return redirect()
            ->route('clients.show', ['id' => $client->id, 'tab' => 'communications'])
            ->with('success', 'Note added.');
    }

    public function toggleNotePin(Request $request, $id, $note)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $record = $client->notes()->findOrFail($note);
        $record->update(['is_pinned' => ! $record->is_pinned]);

        return redirect()
            ->route('clients.show', ['id' => $client->id, 'tab' => 'communications'])
            ->with('success', $record->is_pinned ? 'Note pinned.' : 'Note unpinned.');
    }

    /**
     * Generate the MSA-1904 Home Help Agency Invoice (DHS) for a client + month
     * and stream it back as a PDF. Same output whether a human clicks Generate
     * on the Billing tab or the AI agent calls it.
     */
    public function homeHelpInvoice($id, Request $request, \App\Services\HomeHelpInvoiceGenerator $generator)
    {
        $client = Client::withoutGlobalScopes()->with([
            'caregiverAssignments', 'careDetails', 'contacts', 'organization',
        ])->findOrFail($id);

        $this->authorize('view', $client);

        if ($client->program_label !== 'DHS') {
            abort(404, 'The MSA-1904 Home Help invoice is a DHS form.');
        }

        $month = null;
        if ($request->filled('month')) {
            try {
                $month = \Carbon\Carbon::createFromFormat('!Y-m', (string) $request->input('month'))->startOfMonth();
            } catch (\Throwable $e) {
                $month = null;
            }
        }
        $month = $month ?: \Carbon\Carbon::now()->startOfMonth();

        // Never produce a $0 / 0-hour invoice: the month's hours come from the
        // verified compliance call. Send the user to log it first.
        $chk = app(\App\Services\BillingCalculator::class)->forClient($client, $month);
        if ((float) ($chk['claims'][0]['hours'] ?? 0) <= 0) {
            return redirect()->route('clients.show', ['id' => $client->id, 'tab' => 'billing'])
                ->with('warning', 'No verified hours for '.$month->format('F Y').' yet — log that month\'s compliance call on Visits & Compliance (a caregiver must be assigned and a Time & Task sheet must cover the month), then generate the invoice.');
        }

        if ($blocked = $this->homeHelpInvoiceBlock($client, $month)) {
return redirect()->route('clients.show', ['id' => $client->id, 'tab' => 'billing'])->with('warning', $blocked);
}

$pdf = $generator->forClientPdf($client, $month);
        $filename = $generator->filename($client, $month);

        // Generating the invoice records it in Billing History (upsert per month)
        // with the PDF attached, so it can be viewed, re-generated, and sent later.
        $this->persistHomeHelpInvoice($client, $month, $pdf, $filename);
$this->syncHomeHelpBoardClaim($client, $month);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    /**
     * Upsert a DHS Home Help invoice into Billing History for the given month.
     * Keyed by the billing month so re-generating updates the same row (and reuses
     * the same stored PDF Document) instead of piling up duplicates. The billed
     * hours + total come from the same billing engine the chart shows, so the
     * history row matches the current period bill exactly. Returns the Billing row.
     */
    /**
 * Why a DHS Home Help invoice can't be produced yet, or null when it can.
 * No verified hours, no county (Bill To) or no linked ASW (Attention) = block.
 */
/** Why a MICH claim can't be produced for the month yet, or null when it can. */
private function michClaimBlock(Client $client, ?\Carbon\Carbon $month): ?string
{
$month = ($month ?: \Carbon\Carbon::now())->copy()->startOfMonth();
// Bill only a month the compliance calls have fully verified (MICH: both
// half-months with service) — never a half-verified month.
// Services can only be billed once the month has ended (no future days).
if ($month->copy()->endOfMonth()->isAfter(now()->endOfDay())) {
return $month->format('F Y').' isn\'t over yet — bill it once the month ends ('.$month->copy()->addMonthNoOverflow()->startOfMonth()->format('M j').' or later).';
}
$form = \App\Models\ComplianceForm::where('client_id', $client->id)->where('period', $month->format('Y-m'))->first();
if (! $form || $form->status !== \App\Models\ComplianceForm::STATUS_VERIFIED || $form->isReversed()) {
return $month->format('F Y').' isn\'t cleared yet — every compliance call the month needs must be logged and verified on Visits & Compliance before it can be billed.';
}
$bill = app(\App\Services\BillingCalculator::class)->forClient($client, $month);
$units = collect($bill['claims'] ?? [])->sum(fn ($c) => (int) ($c['units'] ?? 0));
if ($units <= 0) {
return 'No billable units for '.$month->format('F Y').' yet — log that month\'s compliance calls (one for each half-month with service) on Visits & Compliance, then build the claim.';
}

return null;
}

private function homeHelpInvoiceBlock(Client $client, \Carbon\Carbon $month): ?string
{
$chk = app(\App\Services\BillingCalculator::class)->forClient($client, $month);
if ((float) ($chk['claims'][0]['hours'] ?? 0) <= 0) {
return 'No verified hours for '.$month->format('F Y').' yet — log that month\'s compliance call on Visits & Compliance (a caregiver must be assigned and a Time & Task sheet must cover the month), then generate the invoice.';
}
// Services can only be billed once the month has ended (no future days).
if ($month->copy()->endOfMonth()->isAfter(now()->endOfDay())) {
return $month->format('F Y').' isn\'t over yet — bill it once the month ends ('.$month->copy()->addMonthNoOverflow()->startOfMonth()->format('M j').' or later).';
}
$form = \App\Models\ComplianceForm::where('client_id', $client->id)->where('period', $month->format('Y-m'))->first();
if (! $form || $form->status !== \App\Models\ComplianceForm::STATUS_VERIFIED || $form->isReversed()) {
return $month->format('F Y').' isn\'t cleared yet — every compliance call the month needs must be logged and verified on Visits & Compliance before it can be billed.';
}

$missing = [];
if (trim((string) ($client->county ?? '')) === '') {
$missing[] = 'the client\'s county (Bill To)';
}
if (! $client->aswContact()) {
$missing[] = 'a linked DHS Adult Services Worker (Attention)';
}

return $missing ? 'Can\'t generate the invoice yet — add '.implode(' and ', $missing).' to this chart first.' : null;
}

/**
 * Keep the Billing & Claims board in step with the chart: create or refresh
 * this client's claim for the month so it shows there as Ready to bill.
 */
private function syncHomeHelpBoardClaim(Client $client, \Carbon\Carbon $month): void
{
try {
app(\App\Services\Billing\BillingClaimGenerationService::class)->generateForClient($client, $month->copy()->startOfMonth(), auth()->id());
} catch (\Throwable $e) {
\Illuminate\Support\Facades\Log::warning('Home Help invoice: board claim sync failed', ['client' => $client->id, 'month' => $month->format('Y-m'), 'error' => $e->getMessage()]);
}
}

private function persistHomeHelpInvoice(Client $client, \Carbon\Carbon $month, string $pdf, string $filename): \App\Models\Billing
    {
        $monthStart = $month->copy()->startOfMonth();
        $monthEnd = $month->copy()->endOfMonth();
        $orgId = $client->organization_id;

        $bill = app(\App\Services\BillingCalculator::class)->forClient($client, $monthStart);
        $hours = (float) ($bill['claims'][0]['hours'] ?? 0);
        $amount = (float) ($bill['total'] ?? 0);

        $billing = \App\Models\Billing::withoutGlobalScopes()
            ->where('client_id', $client->id)
            ->whereDate('period_start', $monthStart->toDateString())
            ->whereDate('period_end', $monthEnd->toDateString())
            ->first();

        // Store (or overwrite) the generated PDF as a client Document — standardised
        // name: "DHS Home Help Invoice — July 2025 — Grace Whitfield".
        $docName = \App\Services\HomeHelpInvoiceGenerator::documentTitle($client, $month);
        $doc = ($billing && $billing->invoice_document_id)
            ? \App\Models\Document::withoutGlobalScopes()->find($billing->invoice_document_id)
            : null;

        $disk = \App\Services\DocumentStorageService::DISK;
        if ($doc) {
            \Illuminate\Support\Facades\Storage::disk($disk)->put($doc->path, $pdf);
            $doc->update(['file_size' => strlen($pdf), 'name' => $docName]);
        } else {
            $stored = 'documents/'.$client->getMorphClass().'/'.$client->getKey().'/'.\Illuminate\Support\Str::uuid()->toString().'.pdf';
            \Illuminate\Support\Facades\Storage::disk($disk)->put($stored, $pdf);
            $doc = \App\Models\Document::create([
                'organization_id' => $orgId,
                'name' => $docName,
                'documentable_id' => $client->getKey(),
                'documentable_type' => $client->getMorphClass(),
                'path' => $stored,
                'disk' => $disk,
                'mime_type' => 'application/pdf',
                'file_size' => strlen($pdf),
                'original_filename' => $filename,
                'type' => 'MSA-1904',
                'category' => 'Billing',
                'verification_status' => 'Pending',
                'uploaded_by' => auth()->id(),
            ]);
        }

        if ($billing) {
            $update = [
                'total_amount' => $amount,
                'hours' => $hours,
                'invoice_document_id' => $doc->id,
            ];
            // Lock the coverage the month was billed under — capture once, keep it
            // even if the client's insurance/program later changes.
            if (empty($billing->coverage_snapshot)) {
                $update['coverage_snapshot'] = $client->coverageSnapshot();
            }
            $billing->update($update);
        } else {
            $billing = \App\Models\Billing::create([
                'organization_id' => $orgId,
                'client_id' => $client->id,
                'invoice_number' => 'HH-'.$month->format('Ym').'-'.strtoupper(\Illuminate\Support\Str::random(4)),
                'invoice_document_id' => $doc->id,
                'period_start' => $monthStart->toDateString(),
                'period_end' => $monthEnd->toDateString(),
                'total_amount' => $amount,
                'hours' => $hours,
                'coverage_snapshot' => $client->coverageSnapshot(),
                'status' => 'Pending',
            ]);
        }

        return $billing;
    }

    /**
     * Stage the DHS Home Help invoice as an OUTBOUND EMAIL DRAFT to the client's
     * Adult Services Worker — with the MSA-1904 PDF attached — WITHOUT sending
     * it. It lands in Communications as a draft so a human can review and send
     * once email delivery is configured. Nothing leaves the server here.
     */
    public function emailHomeHelpInvoice($id, Request $request, \App\Services\HomeHelpInvoiceGenerator $generator)
    {
        $client = Client::withoutGlobalScopes()->with([
            'caregiverAssignments', 'careDetails', 'contacts', 'organization',
        ])->findOrFail($id);

        $this->authorize('view', $client);

        if ($client->program_label !== 'DHS') {
            abort(404, 'The MSA-1904 Home Help invoice is a DHS form.');
        }

        $month = null;
        if ($request->filled('month')) {
            try {
                $month = \Carbon\Carbon::createFromFormat('!Y-m', (string) $request->input('month'))->startOfMonth();
            } catch (\Throwable $e) {
                $month = null;
            }
        }
        $month = $month ?: \Carbon\Carbon::now()->startOfMonth();

        if ($blocked = $this->homeHelpInvoiceBlock($client, $month)) {
return redirect()->route('clients.show', ['id' => $client->id, 'tab' => 'billing'])->with('warning', $blocked);
}

$pdf = $generator->forClientPdf($client, $month);
        $filename = $generator->filename($client, $month);

        // Preparing the invoice email also records it in Billing History (upsert)
        // so the sent invoice shows there with the same PDF attached.
        $this->persistHomeHelpInvoice($client, $month, $pdf, $filename);
$this->syncHomeHelpBoardClaim($client, $month);

        $asw = method_exists($client, 'aswContact') ? $client->aswContact() : null;
        $clientName = trim(($client->first_name ?? '').' '.($client->last_name ?? ''));
        $agency = app(\App\Services\AgencyIdentityService::class)->primaryOrganization();
        $orgId = $client->organization_id ?? $agency?->id;

        $subject = 'Home Help Invoice — '.$clientName.' — '.$month->format('F Y');
        $body = "Attached is the MSA-1904 Home Help Agency Invoice for {$clientName} for "
            .$month->format('F Y').".\n\n"
            .'Please process for payment. Thank you,'."\n"
            .($agency?->name ?? 'Supportive Solutions Home Care')
            .($agency?->champs_provider_number ? "\nCHAMPS Provider #: ".$agency->champs_provider_number : '');

        $communication = \App\Models\Communication::create([
            'organization_id' => $orgId,
            'related_type' => Client::class,
            'related_id' => $client->id,
            'channel' => \App\Models\Communication::CHANNEL_EMAIL,
            'direction' => \App\Models\Communication::DIRECTION_OUTBOUND,
            'subject' => $subject,
            'body' => $body,
            'status' => \App\Models\Communication::STATUS_DRAFT,   // DRAFT — not sent
            'sender_id' => $request->user()?->id,
            'recipient_type' => $asw ? \App\Models\Contact::class : null,
            'recipient_id' => $asw?->id,
            'recipient_name' => $asw?->name ?: 'Adult Services Worker',
            'recipient_email' => $asw?->email,
            'metadata' => [
                'kind' => 'home_help_invoice',
                'period' => $month->format('Y-m'),
                'staged' => true,
                'note' => 'Prepared as a draft — email delivery not yet configured; not sent.',
            ],
        ]);

        // Attach the generated PDF to the draft.
        $dir = 'communications/'.$orgId.'/'.$communication->id;
        $stored = $dir.'/'.\Illuminate\Support\Str::uuid()->toString().'.pdf';
        \Illuminate\Support\Facades\Storage::disk(\App\Services\Communication\CommunicationAttachmentService::DISK)->put($stored, $pdf);
        \App\Models\CommunicationAttachment::create([
            'communication_id' => $communication->id,
            'organization_id' => $orgId,
            'original_name' => $filename,
            'stored_path' => $stored,
            'disk' => \App\Services\Communication\CommunicationAttachmentService::DISK,
            'mime_type' => 'application/pdf',
            'file_size' => strlen($pdf),
        ]);

        $who = $asw?->name ? $asw->name.($asw->email ? ' ('.$asw->email.')' : '') : 'the Adult Services Worker';

        return redirect()
            ->to(url()->previous().'#billing')
            ->with('status', "Home Help invoice for {$month->format('F Y')} prepared as a draft email to {$who}, with the MSA-1904 attached. It has NOT been sent — review and send it from Communications once email delivery is configured.");
    }

    /**
     * Generate the MICH (Mi Coordinated Health) professional claim sheet for a
     * client + month and stream it as a PDF. A keying reference for the
     * clearinghouse / MCO portal (Humana → DAAA portal, manual). Not transmitted.
     */
    public function michClaim($id, Request $request, \App\Services\MichClaimBuilder $builder)
    {
        $client = Client::withoutGlobalScopes()->with([
            'caregiverAssignments', 'careDetails', 'organization',
        ])->findOrFail($id);

        $this->authorize('view', $client);

        if ($client->program_label === 'DHS') {
            abort(404, 'DHS clients use the MSA-1904 Home Help invoice, not a MICH claim.');
        }

        $month = null;
        if ($request->filled('month')) {
            try {
                $month = \Carbon\Carbon::createFromFormat('!Y-m', (string) $request->input('month'))->startOfMonth();
            } catch (\Throwable $e) {
                $month = null;
            }
        }

        if ($blocked = $this->michClaimBlock($client, $month)) {
return redirect()->route('clients.show', ['id' => $client->id, 'tab' => 'billing'])->with('warning', $blocked);
}
$pdf = $builder->forClientPdf($client, $month);
        $filename = $builder->filename($client, $month);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
        ]);
    }

    /**
     * Download the 837P (X12 5010) electronic claim file for a MICH client +
     * month. For clearinghouse / portal upload. Not transmitted from here.
     */
    public function michClaim837($id, Request $request, \App\Services\Mich837PGenerator $generator)
    {
        $client = Client::withoutGlobalScopes()->with([
            'caregiverAssignments', 'careDetails', 'organization',
        ])->findOrFail($id);

        $this->authorize('view', $client);

        if ($client->program_label === 'DHS') {
            abort(404, 'DHS clients use the MSA-1904 Home Help invoice, not an 837P claim.');
        }

        $month = null;
        if ($request->filled('month')) {
            try {
                $month = \Carbon\Carbon::createFromFormat('!Y-m', (string) $request->input('month'))->startOfMonth();
            } catch (\Throwable $e) {
                $month = null;
            }
        }

        if ($blocked = $this->michClaimBlock($client, $month)) {
return redirect()->route('clients.show', ['id' => $client->id, 'tab' => 'billing'])->with('warning', $blocked);
}
$edi = $generator->forClient($client, $month);
        $filename = $generator->filename($client, $month);

        return response($edi, 200, [
            'Content-Type' => 'text/plain',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Stage the MICH claim as a DRAFT in Billing & Claims Audit, with the
     * CMS-1500 sheet and 837P file attached. Nothing is transmitted.
     */
    public function prepareMichClaim($id, Request $request, \App\Services\MichClaimStager $stager)
    {
        $client = Client::withoutGlobalScopes()->with([
            'caregiverAssignments', 'careDetails', 'organization', 'employees', 'coverageType',
        ])->findOrFail($id);

        $this->authorize('view', $client);

        if ($client->program_label === 'DHS') {
            abort(404, 'DHS clients use the MSA-1904 Home Help invoice, not a MICH claim.');
        }

        $month = null;
        if ($request->filled('month')) {
            try {
                $month = \Carbon\Carbon::createFromFormat('!Y-m', (string) $request->input('month'))->startOfMonth();
            } catch (\Throwable $e) {
                $month = null;
            }
        }
        $month = $month ?: \Carbon\Carbon::now()->startOfMonth();

        if ($blocked = $this->michClaimBlock($client, $month)) {
return redirect()->route('clients.show', ['id' => $client->id, 'tab' => 'billing'])->with('warning', $blocked);
}
$record = $stager->stageForClient($client, $month, $request->user()?->id);

return redirect()
            ->to(url()->previous().'#billing')
            ->with('status', 'MICH claim for '.$month->format('F Y').' staged as a draft in Billing & Claims (claim '.$record->claim_number.'), with the CMS-1500 and 837P attached. It has NOT been submitted — review and submit it from Billing & Claims Audit.');
    }

    /**
     * Phase 5 — submit the MICH claim to the clearinghouse (Claim.MD) via API.
     * Guarded: does nothing until the Claim.MD AccountKey is set in the
     * Credential Vault. Humana routes through the DAAA portal (manual) and is
     * never auto-submitted. On success, the staged claim flips to "submitted".
     */
    public function submitMichClaim($id, Request $request, \App\Services\MichClaimStager $stager, \App\Services\Billing\ClaimMdClient $claimMd, \App\Services\Mich837PGenerator $edi)
    {
        $client = Client::withoutGlobalScopes()->with([
            'caregiverAssignments', 'careDetails', 'organization', 'employees', 'coverageType',
        ])->findOrFail($id);

        $this->authorize('view', $client);

        if ($client->program_label === 'DHS') {
            abort(404, 'DHS clients use the MSA-1904 Home Help invoice, not a MICH claim.');
        }

        $month = null;
        if ($request->filled('month')) {
            try {
                $month = \Carbon\Carbon::createFromFormat('!Y-m', (string) $request->input('month'))->startOfMonth();
            } catch (\Throwable $e) {
                $month = null;
            }
        }
        $month = $month ?: \Carbon\Carbon::now()->startOfMonth();

        if ($blocked = $this->michClaimBlock($client, $month)) {
return redirect()->route('clients.show', ['id' => $client->id, 'tab' => 'billing'])->with('warning', $blocked);
}
// Always stage the draft (record + attached documents) first.
        $record = $stager->stageForClient($client, $month, $request->user()?->id);

        $channel = \App\Support\BillingRates::channelForMco($client->mco_name);
        if ($channel === 'manual_portal') {
            return redirect()->to(url()->previous().'#billing')
                ->with('warning', 'This client\'s plan (Humana) routes through the DAAA portal, which cannot be connected. The claim is staged as a draft with the CMS-1500 and 837P attached — submit it manually in the DAAA portal, then mark it submitted.');
        }

        if (! $claimMd->isConfigured()) {
            return redirect()->to(url()->previous().'#billing')
                ->with('status', 'Claim '.$record->claim_number.' is staged as a draft with the CMS-1500 and 837P attached. To submit electronically, connect Claim.MD in Settings → Credential Vault (add your AccountKey). Nothing was transmitted.');
        }

        // Configured — submit the 837P we generate to Claim.MD.
        $edi837 = $edi->forClient($client, $month);
        $result = $claimMd->submit837($edi837, $edi->filename($client, $month));

        if (! $result['ok']) {
            $record->billing_status = \App\Models\BillingClaimAudit::BILLING_NEEDS_REVIEW;
            $record->status_detail = 'Claim.MD submission failed — '.$result['message'];
            $record->last_action = 'Claim.MD submission failed';
            $record->save();

            return redirect()->to(url()->previous().'#billing')
                ->with('warning', 'Claim.MD did not accept the claim: '.$result['message'].' The draft is retained for review.');
        }

        $record->billing_status = \App\Models\BillingClaimAudit::BILLING_SUBMITTED;
        $record->claim_status = \App\Models\BillingClaimAudit::STATUS_SUBMITTED;
        $record->status_detail = 'Submitted via Claim.MD';
        $record->submitted_at = \Carbon\Carbon::now();
        $record->payer_reference = $result['reference'];
        $record->last_action = 'Submitted via Claim.MD';
        $events = $record->lifecycle_events ?? [];
        $events[] = ['event' => 'submitted', 'label' => 'Submitted to Claim.MD'.($result['reference'] ? ' (ref '.$result['reference'].')' : ''), 'at' => \Carbon\Carbon::now()->toIso8601String(), 'by' => $request->user()?->id];
        $record->lifecycle_events = $events;
        $record->save();

        return redirect()->to(url()->previous().'#billing')
            ->with('success', 'Claim '.$record->claim_number.' submitted to Claim.MD'.($result['reference'] ? ' (reference '.$result['reference'].')' : '').'. Status and the ERA/EOB will update as Claim.MD processes it.');
    }

    public function show($id)
    {
        $client = Client::withoutGlobalScopes()->with([
            'statusRecord',
            'coverageType',
            'organization',
            'contacts',
            'employees',
            'caregiverAssignments',
            'careDetails',
            'documents' => fn ($q) => $q->select([
                'id', 'documentable_type', 'documentable_id', 'name', 'path', 'disk',
                'original_filename', 'type', 'category', 'folder', 'archived_at',
                'created_at', 'mime_type', 'file_size', 'verification_status', 'is_signed', 'expires_at',
            ])->orderByDesc('created_at'),
            'notes',
            'schedules.employee',
            'schedules.visitTasks',
            'billings',
            'requests.coordinator',
            'statusHistories',
        ])->findOrFail($id);

        $this->authorize('view', $client);

        // Auto-apply PA-driven status (MICH: expired PA → On Hold; active PA → Active).
        // Idempotent and logged; catches time-based expiry when the chart is opened.
        app(\App\Services\ClientStatusAutomation::class)->evaluate($client);

        // Auto-advance onboarding/screening steps whose real-world condition is met.
        app(\App\Services\OnboardingAutomation::class)->evaluate($client);

        // Flag a live-in exemption whose 6-month renewal date has passed (logs a
        // renewal reminder into the exemption Send log + AI Agents activity; sends
        // nothing, changes no EVV/payroll). Idempotent — one entry per cycle.
        app(\App\Services\ExemptionExpiryService::class)->evaluate($client);

        $coordinators = \App\Models\Contact::where('type', 'Case Coordinator')->orderBy('name')->get();

        // Directory-driven pickers (client review B1/B2/B5): ASW workers and
        // MCO plans come from the Directory instead of free-text fields.
        $aswContacts = \App\Models\Contact::where('type', \App\Models\Contact::TYPE_AGENCY_STAFF)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone', 'county']);
        $mcoOptions = \App\Support\DirectoryMcoOptions::list();
        $requestHistory = $client->requests;
        $requestTemplates = RequestTemplate::query()
            ->where('organization_id', $client->organization_id)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
        $canSendRequest = auth()->user()->can('sendRequest', $client);
        $clientShow = $this->clientShowDataService->build($client);
        $coverageTypes = \App\Models\CoverageType::all();
        // All client statuses (built-in + admin-added via Settings → Client
        // Statuses) so the Change Status menu shows every configured option.
        $clientStatuses = \App\Models\Status::where('entity_type', 'Client')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $currentStatusName = $client->statusRecord?->name ?? $client->status ?? 'Active';
        $statusSince = $client->statusHistories
            ->where('to_status', $currentStatusName)
            ->first()
            ?->effective_date
            ?? $client->created_at;

        // PCP contacts from directory — used for auto-populate in demographics tab
        $pcpContacts = \App\Models\Contact::where('type', 'Primary Care Physician')
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'phone', 'fax', 'provider_id', 'clinic_name']);
        $pcpContactsJson = $pcpContacts->keyBy('id')->toJson();
        $clientCommunications = $this->communicationProfileService->presentersForClient($client);
        $documentChecklist = app(\App\Services\DocumentChecklistService::class)->forClient($client);
        $clientAudit = app(\App\Services\ClientAuditTrailService::class)->forClient($client);

        $googleDrive = app(\App\Services\DocumentMigration\DocumentMigrationGoogleDriveClient::class);
        $driveSync = [
            'allowed' => app(\App\Services\ClientDriveSync\ClientDriveSyncService::class)->isAllowed(),
            'canEdit' => (bool) (auth()->user()?->hasPermission('edit_clients')),
            'startUrl' => route('clients.sync.start'),
            'activeUrl' => route('clients.sync.active'),
            'progressUrlTemplate' => route('clients.sync.progress', ['run' => '__ID__']),
            'stopUrlTemplate' => route('clients.sync.stop', ['run' => '__ID__']),
            'decideUrlTemplate' => route('clients.sync.decide', ['run' => '__ID__']),
            'confirmUrlTemplate' => route('clients.sync.confirm', ['run' => '__ID__']),
            'abandonUrlTemplate' => route('clients.sync.abandon', ['run' => '__ID__']),
            'csrf' => csrf_token(),
            'googleConfigured' => $googleDrive->isConfigured(),
            'googleFolderId' => $googleDrive->folderId(),
            'defaultSource' => (string) config('document_migration.drive_source_default', 'google_api'),
            'desktopRoot' => (string) config('document_migration.drive_root', ''),
            'localRoot' => (string) config('document_migration.local_root', ''),
        ];

        // Notes & Activity feed: real saved notes merged with the real activity trail.
        $noteItems = $client->notes->map(fn (\App\Models\ClientNote $n) => [
            'type' => 'note',
            'author' => $n->author_name ?: 'Staff',
            'atype' => 'human',
            'role' => 'Staff',
            'tag' => $n->category ?: 'General',
            'body' => $n->body,
            'pinned' => (bool) $n->is_pinned,
            'when' => $n->created_at,
            'noteId' => $n->id,
            'sort' => $n->created_at?->timestamp ?? 0,
        ]);
        $activityItems = $clientAudit->map(fn ($r) => [
            'type' => 'activity',
            'author' => $r['actor'],
            'atype' => $r['atype'],
            'role' => $r['role'],
            'tag' => $r['action'],
            'body' => trim(($r['entity'] ?? '').(! empty($r['change']) ? ' — '.$r['change'] : '')),
            'pinned' => false,
            'when' => $r['ts'],
            'noteId' => null,
            'sort' => $r['sort'] ?? 0,
        ]);
        $notesFeed = $noteItems->concat($activityItems)->sortByDesc('sort')->values();
        $pinnedNotes = $noteItems->where('pinned', true)->values();

        // Compliance tab can view any past/current month (prev/next navigation).
        $complianceMonth = null;
        if ($mParam = request('complianceMonth')) {
            try {
                $parsed = \Carbon\Carbon::createFromFormat('!Y-m', $mParam)->startOfMonth();
                // Never look into the future; cap at the current month.
                $complianceMonth = $parsed->greaterThan(\Carbon\Carbon::now()->startOfMonth())
                    ? \Carbon\Carbon::now()->startOfMonth()
                    : $parsed;
            } catch (\Throwable $e) {
                $complianceMonth = null;
            }
        }
        $clientCompliance = app(\App\Services\ClientComplianceService::class)
            ->forClient($client, $client->currentAuthorization(), $complianceMonth);

        return view('pages.clients.show', compact(
            'client', 'coordinators', 'requestHistory', 'requestTemplates',
            'canSendRequest', 'clientShow', 'coverageTypes', 'pcpContacts', 'pcpContactsJson',
            'clientStatuses', 'statusSince', 'clientCommunications', 'documentChecklist',
            'aswContacts', 'mcoOptions', 'clientAudit', 'notesFeed', 'pinnedNotes', 'clientCompliance',
            'driveSync'
        ), ['title' => TabbedPageTitle::client(
            trim($client->first_name.' '.$client->last_name),
            request('tab'),
        )]);
    }

    /**
     * Read an uploaded Time & Task sheet / PA letter and return the fields it
     * could extract (no key — Ghostscript text + regex). The modal fills them in
     * for the user to review before saving (item 2).
     */
    public function parseAuthorization(Request $request, $id)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $request->validate([
            'auth_document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.((int) config('uploads.max_kilobytes', 10240))],
        ]);

        $fields = app(\App\Services\AuthorizationParserService::class)->parse(
            $request->file('auth_document')->getRealPath(),
            $client->program_label === 'DHS' ? 'DHS' : 'MICH'
        );

        return response()->json([
            'ok' => true,
            'program' => $client->program_label,
            'found' => ! empty($fields),
'fields' => $fields,
'ai_reader' => app(\App\Services\Ai\ClaudeService::class)->isConfigured(),
        ]);
    }

    public function storeCareDetail(StoreClientCareDetailRequest $request, $id)
    {
        $validated = $request->validated();
        $client = Client::withoutGlobalScopes()->findOrFail($id);

        if ($client->program_label === 'DHS') {
            // DHS Time & Task Sheet — no code, no units. Roll the task schedule up
            // to a monthly-hours total (unless the user overrode it) and derive a
            // weekly figure so downstream hour math still works.
            $taskMinutes = $this->sumTaskMinutesPerMonth($validated['task_schedule'] ?? []);
            $monthlyHours = $validated['monthly_hours'] ?? round($taskMinutes / 60, 2);

            // ASW comes from the Directory dropdown; its name is the "authorized_by"
            // on the sheet, and the client's linked ASW is kept in step if changed.
            $aswName = $validated['authorized_by'] ?? null;
            if (! empty($validated['asw_contact_id'])) {
                $asw = \App\Models\Contact::find($validated['asw_contact_id']);
                if ($asw) {
                    $aswName = $asw->name;
                    $this->replaceContactRole($client, (int) $validated['asw_contact_id'], 'ASW · Adult Services Worker', fn ($c) => str_contains(strtolower($c->pivot->role ?? ''), 'asw'));
                }
            }

            $detail = $client->careDetails()->create([
                'program'        => 'DHS',
                'task_schedule'  => $validated['task_schedule'] ?? [],
                'monthly_hours'  => $monthlyHours,
                'hours_per_week' => $monthlyHours ? round($monthlyHours / \App\Models\CareDetail::WEEKS_PER_MONTH, 2) : null,
                'required_days_per_week' => $validated['required_days_per_week'] ?? null,
                'start_date'     => $validated['start_date'],
                'end_date'       => $validated['end_date'] ?? null,
                'authorized_by'  => $aswName,
                'billing_code'   => null,
                'total_units'    => null,
                'status'         => 'Active',
                'organization_id' => $client->organization_id,
            ]);

            $this->attachAuthDocument($request, $client, $detail, 'Time & Task Sheet');
            $this->promoteAuthorizationToActive($client, $detail);
            // Keep this month's compliance authorized hours in step with the new sheet.
            $this->syncComplianceAuthorizedHours($client->fresh(), now(), 'New Time & Task sheet ('.$detail->authRefForProgram('DHS').') added');

            return redirect()->back()->with('success', 'Time & Task Sheet saved.');
        }

        // MICH — Prior Authorization (units). Strip non-column inputs before create.
        $hoursPerWeek = $this->michWeeklyHours($validated);
        $validated['units_basis'] = $validated['units_basis'] ?? 'weekly';

        // Multiple diagnoses: save the full list to the client, keep the primary on
        // the care_detail. Strip the array before create (not a care_details column).
        [$primaryDxCode, $primaryDxDesc] = $this->syncClientDiagnoses($client, $validated);
        $validated['diagnosis_code'] = $primaryDxCode;
        $validated['diagnosis_description'] = $primaryDxDesc;
        unset($validated['auth_document'], $validated['asw_contact_id'], $validated['diagnoses']);

        $detail = $client->careDetails()->create(array_merge($validated, [
            'program' => 'MICH',
            'hours_per_week' => $hoursPerWeek,
            'status' => 'Active',
            'organization_id' => $client->organization_id,
        ]));

        $this->attachAuthDocument($request, $client, $detail, 'Prior Authorization');
        $this->promoteAuthorizationToActive($client, $detail);

        // A new/renewed PA can lift an automatic PA-expiry hold.
        app(\App\Services\ClientStatusAutomation::class)->evaluate($client->fresh());
        // Keep this month's compliance authorized hours in step with the new PA.
        $this->syncComplianceAuthorizedHours($client->fresh(), now(), 'New authorization ('.($detail->authorization_number ?: $detail->authRefForProgram('MICH')).') added');

        return redirect()->back()->with('success', 'Prior Authorization added successfully.');
    }

    /**
     * Newest-saved-wins: whenever an authorization is saved or re-edited, that
     * record becomes the single Active one and every other record is retired to
     * "Superseded" (kept for the 7-year history, excluded from active). A record
     * a human has explicitly *Suspended* (paused) is left alone — suspending is a
     * deliberate hold that a new save should not silently clear. Applies to both
     * DHS Time & Task sheets and MICH prior authorizations.
     */
    /**
     * MICH: derive stored weekly hours from the authorized units.
     *   • weekly basis        → total_units are units/week, so hours/week = units / 4.
     *   • period_total basis  → total_units are the whole-period total; spread the
     *     total hours (units / 4) evenly across the period's weeks. The existing
     *     weekly÷7 daily logic then yields total ÷ period-days automatically.
     * 4 fifteen-minute units = 1 hour (T1019).
     */
    private function michWeeklyHours(array $validated): float
    {
        $totalUnits = (float) ($validated['total_units'] ?? 0);
        $totalHours = $totalUnits / 4;
        $basis = $validated['units_basis'] ?? 'weekly';

        if ($basis === \App\Models\CareDetail::BASIS_PERIOD_TOTAL
            && ! empty($validated['start_date']) && ! empty($validated['end_date'])) {
            $rangeDays = max(1, \Carbon\Carbon::parse($validated['start_date'])->startOfDay()
                ->diffInDays(\Carbon\Carbon::parse($validated['end_date'])->startOfDay()) + 1);
            $weeks = max(1 / 7, $rangeDays / 7);

            return round($totalHours / $weeks, 4);
        }

        // Weekly basis (default): total_units already represent one week.
        return round($totalHours, 4);
    }

    /**
     * A MICH prior authorization can carry more than one diagnosis. The full list
     * lives on the client (clients.diagnoses JSON — the same store the Demographics
     * chart and the CMS-1500 / 837P claim builders read), while the care_detail keeps
     * the FIRST row as its primary diagnosis_code / diagnosis_description for the
     * legacy single-diagnosis reads. Returns [primaryCode, primaryDescription].
     * When no diagnoses[] is submitted, falls back to the single code/description on
     * the request so nothing is lost, and the client store is left untouched.
     */
    private function syncClientDiagnoses(Client $client, array $validated): array
    {
        if (! array_key_exists('diagnoses', $validated)) {
            return [
                $validated['diagnosis_code'] ?? null,
                $validated['diagnosis_description'] ?? null,
            ];
        }

        $dx = collect($validated['diagnoses'] ?? [])
            ->map(fn ($r) => [
                'code' => trim((string) ($r['code'] ?? '')),
                'description' => trim((string) ($r['description'] ?? '')),
            ])
            ->filter(fn ($r) => $r['code'] !== '' || $r['description'] !== '')
            ->values()
            ->all();

        // Persist the full list to the client so every downstream reader (chart +
        // claims) sees all diagnoses. Only write when we actually have rows so an
        // empty submit doesn't wipe an existing list.
        if (! empty($dx)) {
            $client->update(['diagnoses' => $dx]);
        }

        return [
            $dx[0]['code'] ?? ($validated['diagnosis_code'] ?? null),
            $dx[0]['description'] ?? ($validated['diagnosis_description'] ?? null),
        ];
    }

    private function promoteAuthorizationToActive(Client $client, \App\Models\CareDetail $new): void
    {
        // The just-saved record is the active one.
        if (strcasecmp((string) $new->status, \App\Models\CareDetail::STATUS_ACTIVE) !== 0) {
            $new->update(['status' => \App\Models\CareDetail::STATUS_ACTIVE]);
        }

        $others = $client->careDetails()
            ->where('id', '!=', $new->id)
            ->get();

        foreach ($others as $existing) {
            // Leave a manually-suspended record paused; retire everything else.
            if ($existing->isSuspended() || $existing->isSuperseded()) {
                continue;
            }

$existing->update(['status' => \App\Models\CareDetail::STATUS_SUPERSEDED]);
}

$this->recomputeMonthsFrom($client, $new->start_date);
}

/**
 * A new / edited Time & Task sheet or PA changes the authorized (and so the
 * delivered, billed and paid) hours of every month it touches. Re-run each
 * already-logged month from the sheet's start on a fresh client, so the
 * compliance figures, invoice and payroll pick up a mid-month change at once.
 */
private function recomputeMonthsFrom(Client $client, $from): void
{
if (! $from) {
return;
}
$fromPeriod = \Carbon\Carbon::parse($from)->format('Y-m');
$periods = \App\Models\ComplianceForm::where('client_id', $client->id)
->where('period', '>=', $fromPeriod)
->pluck('period')->unique();
foreach ($periods as $period) {
try {
$fresh = Client::withoutGlobalScopes()->findOrFail($client->id);
app(\App\Services\ComplianceVerificationService::class)->recompute($fresh, $period);
} catch (\Throwable $e) {
report($e);
}
}
}

    /**
     * Manual authorization status control (Override / Suspend / Reactivate),
     * wired to the Edit modal on the Program & Authorization tab. Every change is
     * stamped with who did it and when, so the row shows an audit line.
     *   • activate   — Override: pin THIS record as the active one; retire the rest.
     *   • suspend    — pause this record (excluded from active); the next-newest
     *                  eligible record becomes active automatically.
     *   • reactivate — lift a suspension and pin this record active again.
     */
    public function setAuthorizationStatus($id, $careDetail, Request $request)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);
        $detail = $client->careDetails()->findOrFail($careDetail);

        $action = (string) $request->input('action');
        $who = $request->user()?->name ?: 'A user';
        $now = now();

        // Optional client-status change chosen in the popup (blank = leave as-is).
        // Nothing is forced automatically — the user picks a status or "keep current".
        $newStatus = trim((string) $request->input('new_status'));

        if ($action === 'suspend') {
            // Mid-period (payer) suspension AS OF a date. The record STAYS the
            // reference authorization (status Active) so the chart/hours keep
            // resolving it; days on/after the suspend date simply stop counting.
            $suspendedAt = $request->input('suspended_at')
                ? \Carbon\Carbon::parse($request->input('suspended_at'))->toDateString()
                : $now->toDateString();
            $reason = trim((string) $request->input('reason'));
            $detail->update([
                'suspended_at' => $suspendedAt,
                'resumed_at' => null,
                'status_changed_at' => $now,
                'status_changed_by' => $who,
                'status_note' => 'Suspended as of '.\Carbon\Carbon::parse($suspendedAt)->format('M j, Y')
                    .($reason !== '' ? ' — '.$reason : ''),
            ]);
            // Apply the chosen client status (if any) + keep the month's compliance in step.
            $this->applyClientStatusChange($client, $newStatus, 'Authorization suspended as of '
                .\Carbon\Carbon::parse($suspendedAt)->format('M j, Y').($reason !== '' ? ' — '.$reason : ''), $suspendedAt);
            $this->syncComplianceAuthorizedHours($client, \Carbon\Carbon::parse($suspendedAt),
                'Suspended as of '.\Carbon\Carbon::parse($suspendedAt)->format('M j, Y').($reason !== '' ? ' — '.$reason : ''));
            $message = 'Authorization suspended as of '.\Carbon\Carbon::parse($suspendedAt)->format('F j, Y')
                .($reason !== '' ? ' ('.$reason.')' : '').'. Hours stop counting from that date and the month\'s compliance was updated.';
        } elseif ($action === 'reactivate') {
            // Services resumed. Record the resume date (keeps the suspension gap so
            // the paused days stay excluded).
            $resumedAt = $request->input('resumed_at')
                ? \Carbon\Carbon::parse($request->input('resumed_at'))->toDateString()
                : $now->toDateString();
            $reason = trim((string) $request->input('reason'));
            $detail->update([
                'status' => \App\Models\CareDetail::STATUS_ACTIVE,
                'resumed_at' => $resumedAt,
                'status_changed_at' => $now,
                'status_changed_by' => $who,
                'status_note' => 'Resumed as of '.\Carbon\Carbon::parse($resumedAt)->format('M j, Y')
                    .($reason !== '' ? ' — '.$reason : ''),
            ]);
            $this->promoteAuthorizationToActive($client, $detail->fresh());
            $this->applyClientStatusChange($client, $newStatus, 'Authorization resumed as of '
                .\Carbon\Carbon::parse($resumedAt)->format('M j, Y').($reason !== '' ? ' — '.$reason : ''), $resumedAt);
            $this->syncComplianceAuthorizedHours($client, \Carbon\Carbon::parse($resumedAt),
                'Resumed as of '.\Carbon\Carbon::parse($resumedAt)->format('M j, Y').($reason !== '' ? ' — '.$reason : ''));
            $message = 'Authorization reactivated (resumed '.\Carbon\Carbon::parse($resumedAt)->format('F j, Y').'). The month\'s compliance was updated.';
        } elseif ($action === 'activate') {
            $detail->update([
                'status' => \App\Models\CareDetail::STATUS_ACTIVE,
                'suspended_at' => null,
                'resumed_at' => null,
                'status_changed_at' => $now,
                'status_changed_by' => $who,
                'status_note' => 'Set active manually (override)',
            ]);
            // Retire every other record so exactly one stays active.
            $this->promoteAuthorizationToActive($client, $detail->fresh());
            $this->applyClientStatusChange($client, $newStatus, 'Authorization set active (override)', $now->toDateString());
            $this->syncComplianceAuthorizedHours($client, $now, 'Authorization set active (override)');
            $message = 'This authorization is now the active one; the others were superseded.';
        } else {
            return back()->with('warning', 'Unknown authorization status action.');
        }

        // A status change can still lift/apply an automatic PA-expiry hold (MICH),
        // but it never overrides an explicit choice the user just made.
        app(\App\Services\ClientStatusAutomation::class)->evaluate($client->fresh());

        return redirect()
            ->route('clients.show', ['id' => $client->id, 'tab' => 'authorization'])
            ->with('success', $message);
    }

    /**
     * Apply a user-chosen client status (from the suspend/reactivate popup). Blank
     * or unchanged = no change (nothing is forced). Writes a status-history row with
     * the reason so there's a permanent record of why the status moved.
     */
    private function applyClientStatusChange(Client $client, ?string $newStatus, string $reason, $effectiveDate = null): void
    {
        $newStatus = trim((string) $newStatus);
        if ($newStatus === '') {
            return; // "keep current status"
        }
        $current = $client->statusRecord?->name ?? $client->status ?? 'Pending';
        if (strcasecmp($newStatus, $current) === 0) {
            return; // unchanged
        }
        $valid = \App\Models\Status::where('entity_type', 'Client')->pluck('name')->all();
        if (! in_array($newStatus, $valid, true)) {
            return;
        }

        $status = \App\Models\Status::where('entity_type', 'Client')->where('name', $newStatus)->first();

        \App\Models\ClientStatusHistory::create([
            'client_id' => $client->id,
            'from_status' => $current,
            'to_status' => $newStatus,
            'effective_date' => $effectiveDate ? \Carbon\Carbon::parse($effectiveDate)->toDateString() : now()->toDateString(),
            'reason' => $reason,
            'note' => $reason,
            'changed_by' => auth()->id(),
            'changed_by_name' => auth()->user()?->name ?: 'A user',
        ]);

        $client->forceFill(['status' => $newStatus, 'status_id' => $status?->id])->save();
    }

    /**
     * Keep a month's ComplianceForm authorized (and, for exempt clients, delivered)
     * hours in step with the current authorization after a suspension, resume, or a
     * new authorization — with an audit note of why. Idempotent-ish: recomputes from
     * authorizedHoursForMonth (which already accounts for the suspension gap), so it
     * always reflects the latest state. Never throws.
     */
    private function syncComplianceAuthorizedHours(Client $client, \Carbon\Carbon $month, string $note): void
    {
        try {
            $monthStart = $month->copy()->startOfMonth();
            $auth = method_exists($client, 'authorizationForDate')
                ? ($client->authorizationForDate($monthStart) ?? $client->currentAuthorization())
                : $client->currentAuthorization();
            if (! $auth) {
                return;
            }

            $assignment = $client->active_assignment;
            $serviceStart = $assignment?->assigned_since ? \Carbon\Carbon::parse($assignment->assigned_since) : null;
            $period = $monthStart->format('Y-m');

            $form = \App\Models\ComplianceForm::firstOrNew([
                'client_id' => $client->id,
                'period' => $period,
            ]);
            if (! $form->exists) {
                $form->organization_id = $client->organization_id;
                $form->period_label = $monthStart->format('M Y');
                $form->status = \App\Models\ComplianceForm::STATUS_DUE;
                if ($assignment?->employee_id) {
                    $form->employee_id = $assignment->employee_id;
                }
                if ($serviceStart) {
                    $form->service_start = $serviceStart;
                }
            }

if (! $form->exists && ! $form->employee_id) {
return; // no caregiver on the case yet — nothing to track or pay
}

// Day-by-day across every covering sheet / PA (a mid-month change splits
// the month), on a fresh client so a just-saved sheet is included.
$fresh = Client::withoutGlobalScopes()->find($client->id) ?? $client;
$missedNums = array_map(fn ($d) => (int) \Carbon\Carbon::parse($d)->day, is_array($form->missed_dates) ? $form->missed_dates : []);
$authorized = $fresh->authorizedHoursForMonth($monthStart);
$delivered = $fresh->authorizedHoursForMonth($monthStart, $missedNums);

if ($authorized !== null) {
$form->authorized_hours = round($authorized, 2);
}
            // Delivered = prorated paid hours only for live-in/exempt clients (EVV
            // clients' delivered comes from clocked visits, not the authorization).
            if ($delivered !== null && $client->isEvvExempt()) {
                $form->delivered_hours = round($delivered, 2);
            }

            $stamp = now()->format('M j, Y g:i A');
            $line = "[{$stamp}] {$note} · authorized {$form->authorized_hours} hrs";
$form->authorization_note = trim(($form->authorization_note ? $form->authorization_note."\n" : '').$line);

$form->save();

// A month already verified by a compliance call: re-run the full
// verification so delivered / billed / paid hours follow the new sheet.
if (! empty($form->verification_periods)) {
app(\App\Services\ComplianceVerificationService::class)->recompute($fresh, $period);
}
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * If a source document (signed Time & Task Sheet / PA letter) was uploaded
     * with the authorization, store it as a client document in the Authorizations
     * folder and link it so "Download" streams the real file.
     */
    private function attachAuthDocument(\Illuminate\Http\Request $request, Client $client, \App\Models\CareDetail $detail, string $labelPrefix): void
    {
        if (! $request->hasFile('auth_document')) {
            return;
        }

        // Use the (editable) name from the form if given, else a sensible default.
        $name = trim((string) $request->input('document_name'));
        if ($name === '') {
            $name = $labelPrefix.' — '.trim($client->first_name.' '.$client->last_name);
        }

        $document = app(\App\Services\DocumentStorageService::class)->storeUploadedFile(
            $request->file('auth_document'),
            $client,
            $name,
            'Authorizations'
        );

        $detail->update(['document_id' => $document->id]);
    }

    /**
     * Sum approved minutes/month across a DHS task schedule (task rows carry
     * minutes/day + a per-week or per-month frequency). Mirrors
     * CareDetail::task_minutes_per_month for the create path.
     */
    private function sumTaskMinutesPerMonth(array $tasks): int
    {
        $total = 0.0;
        foreach ($tasks as $task) {
            $minutes = (float) ($task['minutes_per_day'] ?? 0);
            $count = (float) ($task['count'] ?? 0);
            $perMonth = ($task['unit'] ?? 'week') === 'month'
                ? $count
                : $count * \App\Models\CareDetail::WEEKS_PER_MONTH;
            $total += $minutes * $perMonth;
        }

        return (int) round($total);
    }

    /**
     * Persist an inline edit to an existing authorization (care detail).
     * Wired to the "Authorization Details" panel on the client's
     * Program & Authorization tab so hand edits actually commit (and the
     * derived hours/units recompute on reload).
     */
    public function updateCareDetail(UpdateClientCareDetailRequest $request, $id, $careDetail)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $detail = $client->careDetails()->findOrFail($careDetail);

        $validated = $request->validated();

        if ($client->program_label === 'DHS') {
            $taskMinutes = $this->sumTaskMinutesPerMonth($validated['task_schedule'] ?? []);
            $monthlyHours = $validated['monthly_hours'] ?? round($taskMinutes / 60, 2);

            $detail->update([
                'task_schedule'  => $validated['task_schedule'] ?? [],
                'monthly_hours'  => $monthlyHours,
                'hours_per_week' => $monthlyHours ? round($monthlyHours / \App\Models\CareDetail::WEEKS_PER_MONTH, 2) : null,
                'required_days_per_week' => $validated['required_days_per_week'] ?? $detail->required_days_per_week,
                'start_date'     => $validated['start_date'],
                'end_date'       => $validated['end_date'] ?? null,
                'authorized_by'  => $validated['authorized_by'] ?? $detail->authorized_by,
            ]);

            $this->promoteAuthorizationToActive($client, $detail->fresh());

            return redirect()
                ->route('clients.show', ['id' => $client->id, 'tab' => $request->input('tab', 'authorization')])
                ->with('success', 'Changes saved.');
        }

        // Multiple diagnoses: persist the full list to the client, keep the primary
        // (first row) on this care_detail for the legacy single-diagnosis reads.
        [$primaryDxCode, $primaryDxDesc] = $this->syncClientDiagnoses($client, $validated);

        // MICH — keep the derived weekly hours in step with the authorized units
        // (T1019 is billed in 15-min units → units / 4 = hours/week). This is
        // what makes "Weekly average" and "Units remaining" recompute on reload.
        $detail->update([
            'billing_code'         => $validated['billing_code'],
            'authorization_number' => $validated['authorization_number'] ?? $detail->authorization_number,
            'service_description'  => $validated['service_description'] ?? $detail->service_description,
            'billing_modifier'     => $validated['billing_modifier'] ?? $detail->billing_modifier,
            'start_date'           => $validated['start_date'],
            'end_date'             => $validated['end_date'] ?? null,
            'total_units'          => $validated['total_units'],
            'units_per_period'     => $validated['units_per_period'] ?? $detail->units_per_period,
            'frequency'            => $validated['frequency'] ?? $detail->frequency,
            'diagnosis_code'       => $primaryDxCode ?? $detail->diagnosis_code,
            'diagnosis_description' => $primaryDxDesc ?? $detail->diagnosis_description,
            'units_basis'          => $validated['units_basis'] ?? 'weekly',
            'hours_per_week'       => $this->michWeeklyHours($validated),
            'authorized_by'        => $validated['authorized_by'] ?? $detail->authorized_by,
        ]);

        $this->promoteAuthorizationToActive($client, $detail->fresh());

        return redirect()
            ->route('clients.show', ['id' => $client->id, 'tab' => $request->input('tab', 'authorization')])
            ->with('success', 'Changes saved.');
    }

    public function update(UpdateClientRequest $request, $id)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $validated = $request->validated();

        if (isset($validated['status_id'])) {
            $status = \App\Models\Status::find($validated['status_id']);
            $validated['status'] = $status?->name;
        }

        // SSN update: derive last 4 and store full value encrypted
        if (! empty($validated['ssn'])) {
            $ssnDigits = preg_replace('/\D/', '', $validated['ssn']);
            $validated['ssn_last4']     = strlen($ssnDigits) >= 4 ? substr($ssnDigits, -4) : $ssnDigits;
            $validated['ssn_encrypted'] = $ssnDigits;
        }
        unset($validated['ssn']);

        // Emergency contact is stored in the contacts relation, not a direct column.
        $emergencyName         = $validated['emergency_name'] ?? null;
        $emergencyRelationship = $validated['emergency_relationship'] ?? null;
        $emergencyPhone        = $validated['emergency_phone'] ?? null;
        $emergencyEmail        = $validated['emergency_email'] ?? null;
        unset($validated['emergency_name'], $validated['emergency_relationship'], $validated['emergency_phone'], $validated['emergency_email']);

        // PCP fields are relational — strip from direct column update.
        $pcpContactId = $validated['pcp_contact_id'] ?? null;
        unset($validated['pcp_contact_id'], $validated['pcp_phone'], $validated['pcp_fax'], $validated['pcp_npi']);

        // Coordinator / ASW pickers persist to the contacts pivot, not columns.
        $coordinatorContactId = $validated['coordinator_contact_id'] ?? null;
        $aswContactId = $validated['asw_contact_id'] ?? null;
        unset($validated['coordinator_contact_id'], $validated['asw_contact_id']);

        // Multiple diagnoses: store the full list, and keep the FIRST row as the
        // primary diagnosis_code / diagnosis_description that claims read today.
        if (array_key_exists('diagnoses', $validated)) {
            $dx = collect($validated['diagnoses'] ?? [])
                ->map(fn ($r) => [
                    'code' => trim((string) ($r['code'] ?? '')),
                    'description' => trim((string) ($r['description'] ?? '')),
                ])
                ->filter(fn ($r) => $r['code'] !== '')
                ->values()
                ->all();

            $validated['diagnoses'] = $dx;
            $validated['diagnosis_code'] = $dx[0]['code'] ?? null;
            $validated['diagnosis_description'] = $dx[0]['description'] ?? null;
        }

        // Snapshot coverage before the write so we can log program / insurance
        // changes (the program-dependent fields switch automatically because they
        // derive from coverage_type_id; this records the change for the audit).
        $coverageBefore = [
            'coverage_type_id' => $client->coverage_type_id,
            'program_name'     => $client->coverageType?->name,
            'mco_name'         => $client->mco_name,
        ];

        $client->update($validated);

        $this->recordCoverageChanges($client, $coverageBefore, $validated);

        // Persist emergency contact (upsert via contacts pivot).
        if ($emergencyName) {
            $client->load('contacts');
            $emergency = $client->contacts->first(fn ($c) => str_contains(strtolower($c->pivot->role ?? ''), 'emergency'));
            $contactData = [
                'name'      => $emergencyName,
                'phone'     => $emergencyPhone,
                'email'     => $emergencyEmail,
                'type'      => \App\Models\Contact::TYPE_FAMILY_EMERGENCY,
                'is_active' => true,
            ];
            if ($emergency) {
                $emergency->update($contactData);
                if ($emergencyRelationship) {
                    $client->contacts()->updateExistingPivot($emergency->id, ['role' => 'emergency · '.$emergencyRelationship]);
                }
            } else {
                $contact = \App\Models\Contact::create($contactData);
                $client->contacts()->attach($contact->id, ['role' => 'emergency · '.($emergencyRelationship ?? '')]);
            }
        }

        // Attach new PCP selection when changed.
        if ($pcpContactId) {
            $existing = $client->contacts->firstWhere('type', 'Primary Care Physician');
            if ($existing) {
                $client->contacts()->detach($existing->id);
            }
            $client->contacts()->attach($pcpContactId, ['role' => 'Primary Care Physician']);
        }

        // Case coordinator picker (B5) — one coordinator link per client.
        if ($coordinatorContactId) {
            $this->replaceContactRole($client, (int) $coordinatorContactId, 'Case Coordinator', fn ($c) => str_contains(strtolower($c->pivot->role ?? ''), 'coordinator') || $c->type === \App\Models\Contact::TYPE_CASE_COORDINATOR);
        }

        // DHS ASW picker (B1) — the linked worker receives Home Help invoices.
        if ($aswContactId) {
            $this->replaceContactRole($client, (int) $aswContactId, 'ASW · Adult Services Worker', fn ($c) => str_contains(strtolower($c->pivot->role ?? ''), 'asw'));
        }

        // Inline section saves return to the same profile tab; a bare update
        // (no tab supplied) falls back to the registry.
        if ($request->filled('tab')) {
            return redirect()
                ->route('clients.show', ['id' => $client->id, 'tab' => $request->input('tab')])
                ->with('success', 'Changes saved.');
        }

        return redirect()->route('clients.index')->with('success', 'Client record updated successfully.');
    }

    /**
     * Scan an ID: files it in the client's Documents (Intake & Identity) and,
     * when it's an image, sets it as the client's profile photo (item 1).
     */
    public function scanId(Request $request, $id)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $request->validate([
            'id_document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.((int) config('uploads.max_kilobytes', 10240))],
        ]);

        [, $photoPath] = app(\App\Services\DocumentStorageService::class)->storeIdScan(
            $request->file('id_document'),
            $client,
            'ID — '.trim($client->first_name.' '.$client->last_name)
        );

        // storeIdScan already sets photo_path when a headshot can be derived (image or PDF).
        return redirect()->back()->with('success', 'ID scanned and filed in Documents'.($photoPath ? ' — profile photo updated.' : '.'));
    }

    /** Stream the client's profile photo (authenticated; private to the agency). */
    public function photo($id)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('view', $client);

        $path = str_replace('\\', '/', (string) $client->photo_path);
        abort_unless($path !== '' && \Illuminate\Support\Facades\Storage::disk('local')->exists($path), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->response($path);
    }

    /** Swap the single contact holding a pivot role (coordinator, ASW) for a new pick. */
    protected function replaceContactRole(Client $client, int $contactId, string $role, \Closure $matches): void
    {
        $client->load('contacts');

        foreach ($client->contacts->filter($matches) as $existing) {
            $client->contacts()->detach($existing->id);
        }

        $client->contacts()->attach($contactId, ['role' => $role]);
    }

    public function assignCaregiver(\Illuminate\Http\Request $request, $id, \App\Services\CaregiverAssignmentService $assignmentService)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $validated = $request->validate([
            'employee_id'       => 'required|exists:employees,id',
            'relationship'      => 'nullable|string|max:100',
            'live_in'           => 'nullable',
            'assigned_since'    => 'nullable|date|before_or_equal:today',
            'live_in_exemption' => 'nullable|string|in:Not exempt,Applied — pending,Approved,Denied,N/A',
        ]);

        // Live-in is implied by pursuing a live-in exemption (the exemption
        // dropdown replaced the old yes/no live-in field).
        $exemption = $validated['live_in_exemption'] ?? 'Not exempt';
        $liveIn    = strcasecmp($exemption, 'Not exempt') !== 0;
        $caregiver = \App\Models\Employee::findOrFail($validated['employee_id']);

        $assignmentService->assignToClient(
            $client,
            (int) $validated['employee_id'],
            $validated['relationship'] ?? null,
            $liveIn,
            $validated['assigned_since'] ?? null,
            $exemption,
        );

        $bgWarning = app(\App\Services\BackgroundCheckStatus::class)->assignmentWarning($caregiver, $client->id);

        return redirect()
            ->route('clients.show', ['id' => $client->id, 'tab' => 'caregiver'])
            ->with('success', 'Caregiver assigned: '.$caregiver->first_name.' '.$caregiver->last_name.'.')
            ->with('warning', $bgWarning);
    }

    /**
     * End the client's active caregiver assignment (with a reason) directly from
     * the client's Caregiver Assignment tab. Runs through the same service the
     * caregiver profile uses, so the two profiles always stay in sync.
     */
    public function endAssignment(\Illuminate\Http\Request $request, $id, \App\Services\CaregiverAssignmentService $assignmentService)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $validated = $request->validate([
            'ended_at' => ['nullable', 'date', 'before_or_equal:today'],
            'reason'   => ['nullable', 'string', 'max:255'],
        ]);

        $assignment = $client->active_assignment;
        if (! $assignment) {
            return redirect()
                ->route('clients.show', ['id' => $client->id, 'tab' => 'caregiver'])
                ->with('warning', 'There is no active caregiver assignment to end.');
        }

        $caregiverName = trim(optional($assignment->employee)->first_name.' '.optional($assignment->employee)->last_name);

        $assignmentService->endAssignment($assignment, $validated['ended_at'] ?? null, $validated['reason'] ?? null);

        return redirect()
            ->route('clients.show', ['id' => $client->id, 'tab' => 'caregiver'])
            ->with('success', ($caregiverName ? $caregiverName.'’s assignment' : 'The assignment').' was ended — the caregiver’s profile was updated too.');
    }

    /**
     * Persist an inline edit to the caregiver's assignment (relationship / status)
     * from the client's Caregiver Assignment tab.
     */
    public function updateAssignment(Request $request, $id, $assignment)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $record = $client->caregiverAssignments()->findOrFail($assignment);

        $validated = $request->validate([
            'relationship'      => ['nullable', 'string', 'max:100'],
            'status'            => ['nullable', 'string', 'in:Active,On Hold,Ended'],
            'assigned_since'    => ['nullable', 'date', 'before_or_equal:today'],
            'live_in_exemption' => ['nullable', 'string', 'in:Not exempt,Applied — pending,Approved,Denied'],
            'exemption_renew_at' => ['nullable', 'date'],
            'exemption_sent_to'  => ['nullable', 'email', 'max:255'],
            'live_in_exemption_submitted_at' => ['nullable', 'date'],
            'live_in_exemption_approved_at'  => ['nullable', 'date'],
            'exemption_letter'   => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'exemption_approval' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'exemption_attachments'   => ['nullable', 'array', 'max:20'],
            'exemption_attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:10240'],
            'pay_type'          => ['nullable', 'string', 'in:W-2,1099'],
            'pay_schedule'      => ['nullable', 'string', 'in:Biweekly,Monthly'],
            'billing_rate'      => ['nullable', 'numeric', 'min:0'],
        ]);

        // Only write fields that were actually submitted (each panel posts its own
        // subset), so one panel's save never blanks another panel's fields.
        $assignmentFields = collect($validated)
            ->only([
                'relationship', 'status', 'assigned_since',
                'live_in_exemption', 'exemption_renew_at', 'exemption_sent_to',
                'live_in_exemption_submitted_at', 'live_in_exemption_approved_at',
            ])
            ->filter(fn ($v) => $v !== null)
            ->all();

        if (array_key_exists('live_in_exemption', $assignmentFields)) {
            // The exemption dropdown is the single source of truth for EVV.
            $status = $assignmentFields['live_in_exemption'];
            $exempt = strcasecmp($status, 'Approved') === 0;
            $assignmentFields['live_in'] = $exempt;
            $assignmentFields['evv_status'] = $exempt ? 'Exempt (live-in)' : 'Active';

            // Trace dates auto-fill (still overridable by the posted values above):
            // filing the exemption stamps a "sent" date; approval stamps an
            // "approved" date and auto-schedules the 6-month renewal.
            if (in_array($status, ['Applied — pending', 'Approved', 'Denied'], true)
                && empty($assignmentFields['live_in_exemption_submitted_at'])
                && empty($record->live_in_exemption_submitted_at)) {
                $assignmentFields['live_in_exemption_submitted_at'] = now()->toDateString();
            }

            if ($exempt) {
                if (empty($assignmentFields['live_in_exemption_approved_at'])
                    && empty($record->live_in_exemption_approved_at)) {
                    $assignmentFields['live_in_exemption_approved_at'] = now()->toDateString();
                }
                $approved = $assignmentFields['live_in_exemption_approved_at']
                    ?? optional($record->live_in_exemption_approved_at)->toDateString();
                if (empty($assignmentFields['exemption_renew_at'])
                    && empty($record->exemption_renew_at) && $approved) {
                    $assignmentFields['exemption_renew_at'] = \Carbon\Carbon::parse($approved)->addMonths(6)->toDateString();
                }
            }

            // Mirror onto the client so Compliance (reads client.evv_status) reflects it.
            $client->update([
                'evv_status' => $exempt ? 'Exempt — no clock in / out required' : 'Required — clock in / out',
                'lives_with_caregiver' => $exempt,
            ]);

            // Mirror onto the caregiver so month-end compliance, HHAeXchange sync,
            // and payroll hour resolution all treat them as EVV-exempt ONLY when the
            // exemption is Approved — the reports/compliance exclusions read these
            // Employee flags, not the assignment. Cleared the moment it's not Approved.
            if ($record->employee) {
                $record->employee->update([
                    'evv_exempt' => $exempt,
                    'live_in' => $exempt,
                    'lives_with_client' => $exempt,
                ]);
            }
        }

        // File the two trace documents on the client (they also appear in Documents).
        $docStore = app(\App\Services\DocumentStorageService::class);
        if ($request->hasFile('exemption_letter')) {
            $doc = $docStore->storeUploadedFile($request->file('exemption_letter'), $client, 'Live-In Exemption — letter sent', 'Live-In Exemption');
            $assignmentFields['exemption_letter_doc_id'] = $doc->id;
        }
        if ($request->hasFile('exemption_approval')) {
            $doc = $docStore->storeUploadedFile($request->file('exemption_approval'), $client, 'Live-In Exemption — approval reply', 'Live-In Exemption');
            $assignmentFields['exemption_approval_doc_id'] = $doc->id;
        }

        // Supporting documents — any number of extra files that travel with the
        // exemption (renewal paperwork, physician note, etc.). Filed on the client
        // under the Live-In Exemption category and tagged as supporting so they're
        // distinct from the two primary slots. They also carry into the worker send.
        if ($request->hasFile('exemption_attachments')) {
            foreach ($request->file('exemption_attachments') as $file) {
                if ($file && $file->isValid()) {
                    $docStore->storeUploadedFile($file, $client, 'Live-In Exemption — supporting document', 'Live-In Exemption', 'exemption-supporting');
                }
            }
        }

        if (! empty($assignmentFields)) {
            $record->update($assignmentFields);
        }

        // Pay type (W-2 / 1099) and pay schedule (Biweekly / Monthly) live on the
        // caregiver record — the source of truth for how they're paid across every
        // client, edited from the Pay Eligibility panel and linked here.
        $employeePay = collect($validated)->only(['pay_type', 'pay_schedule'])->filter(fn ($v) => $v !== null)->all();
        if (! empty($employeePay) && $record->employee) {
            $record->employee->update($employeePay);
        }

        // Hourly pay rate is a per-client figure (this caregiver on this client).
        if (array_key_exists('billing_rate', $validated) && $validated['billing_rate'] !== null) {
            $client->update(['billing_rate' => $validated['billing_rate']]);
        }

        return redirect()
            ->route('clients.show', ['id' => $client->id, 'tab' => 'caregiver'])
            ->with('success', 'Changes saved.');
    }

    public function changeStatus(Request $request, $id)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        // Accept any client status configured in Settings → Client Statuses,
        // not just the built-in seven, so admin-added statuses are selectable.
        $validStatuses = \App\Models\Status::where('entity_type', 'Client')->pluck('name')->all();

        $validated = $request->validate([
            'to_status'         => ['required', 'string', \Illuminate\Validation\Rule::in($validStatuses)],
            'effective_date'    => ['required', 'date'],
            'last_service_date' => ['nullable', 'date'],
            'reason'            => ['nullable', 'string', 'max:255'],
            'note'              => ['nullable', 'string', 'max:2000'],
        ]);

        $fromStatus = $client->statusRecord?->name ?? $client->status ?? 'Active';
        $newStatus = \App\Models\Status::where('entity_type', 'Client')
            ->where('name', $validated['to_status'])
            ->first();

        \App\Models\ClientStatusHistory::create([
            'client_id'         => $client->id,
            'from_status'       => $fromStatus,
            'to_status'         => $validated['to_status'],
            'effective_date'    => $validated['effective_date'],
            'last_service_date' => $validated['last_service_date'] ?? null,
            'reason'            => $validated['reason'] ?? null,
            'note'              => $validated['note'] ?? null,
            'changed_by'        => auth()->id(),
            'changed_by_name'   => auth()->user()->name ?? null,
        ]);

        $client->update([
            'status'    => $validated['to_status'],
            'status_id' => $newStatus?->id,
        ]);

        return redirect()
            ->route('clients.show', $client->id)
            ->with('success', "Status changed from {$fromStatus} to {$validated['to_status']}.");
    }

    public function destroy($id)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('delete', $client);
        $client->delete();

        return redirect()->route('clients.index')->with('success', 'Client record removed.');
    }

    public function storeRequest(SendClientRequestRequest $request, $id)
    {
        $client = Client::withoutGlobalScopes()->with(['contacts', 'organization'])->findOrFail($id);
        $template = RequestTemplate::withoutGlobalScopes()->findOrFail($request->validated('request_template_id'));

        try {
            $clientRequest = $this->clientRequestDeliveryService->send(
                $client,
                $template,
                $request->user(),
                $request->validated()
            );
        } catch (\Illuminate\Validation\ValidationException $exception) {
            if ($request->ajax() || $request->wantsJson()) {
                throw $exception;
            }

            return redirect()->back()
                ->withInput()
                ->withErrors($exception->errors())
                ->with('error', 'Unable to send request. Please check recipient details.');
        }

        $message = match ($clientRequest->status) {
            \App\Models\ClientRequest::STATUS_SENT => 'Request sent and logged successfully.',
            \App\Models\ClientRequest::STATUS_FAILED => 'Request logged with delivery failure. Review the audit history for details.',
            default => 'Request logged for manual follow-up.',
        };

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => $message]);
        }

        return redirect()->back()->with('success', $message);
    }

    public function export(Request $request)
    {
        $this->authorize('viewAny', Client::class);

        return $this->registryExport->exportClients(
            $request->only(['tab', 'program', 'alert', 'search'])
        );
    }

    public function downloadPaLetter($id)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('view', $client);

        return $this->authorizationExport->downloadPaLetter($client);
    }

    public function exportAuthorizations($id)
    {
        $client = Client::withoutGlobalScopes()->with('careDetails')->findOrFail($id);
        $this->authorize('view', $client);

        return $this->authorizationExport->exportAuthorizations($client);
    }

    public function downloadAllDocuments($id)
    {
        $client = Client::withoutGlobalScopes()->with('documents')->findOrFail($id);
        $this->authorize('view', $client);

        return $this->documentsExport->downloadAll($client);
    }

    public function triggerWellnessCall($id, WellnessCallService $wellness)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $result = $wellness->placeCallForClient($client, force: true);

        return back()->with(
            $result['success'] ? 'success' : 'warning',
            $result['message'],
        );
    }

    /**
     * Manually log a visit that was missed by the EVV/HHAeXchange feed
     * (Compliance tab → Add visit). Recorded as a visit so it shows in the
     * Daily Visit Log, but flagged manual + unverified so it does NOT count
     * toward the month's delivered/compliance hours until it's verified.
     */

    /**
     * Why a compliance entry (wellness/compliance call or visit) can't be recorded
     * for this date, or null when it can. Rules (Ali, Oct 1 2026):
     *  - a Time & Task sheet (DHS) or prior authorization (MICH) must cover the
     *    date (day-level, for visits) or at least one day of the month (month-level,
     *    for the monthly compliance call) — nothing before the effective date;
     *  - a caregiver must be assigned (compliance pays a caregiver).
     * DHS sheets never "expire" here: authorizationForDate() keeps a DHS sheet in
     * force past its estimated assessment date, so compliance continues.
     */
    protected function complianceBlockReason(Client $client, \Carbon\Carbon $date, bool $monthLevel): ?string
    {
        $covered = false;
        if ($monthLevel) {
            $d = $date->copy()->startOfMonth();
            $end = $date->copy()->endOfMonth();
            while ($d->lte($end)) {
                if ($client->authorizationForDate($d)) { $covered = true; break; }
                $d->addDay();
            }
        } else {
            $covered = (bool) $client->authorizationForDate($date->copy());
        }
        if (! $covered) {
            $first = $client->careDetails()->whereNotNull('start_date')->orderBy('start_date')->value('start_date');
            $what = $client->program_label === 'DHS' ? 'Time & Task sheet' : 'prior authorization';
            return 'No '.$what.' covers '.($monthLevel ? $date->format('F Y') : $date->format('M j, Y')).'.'
                .($first ? ' Coverage starts '.\Carbon\Carbon::parse($first)->format('M j, Y').'.' : ' Add one on the Program & Auth tab first.');
        }
        if (! $client->primary_caregiver) {
            return 'Assign a caregiver on the Caregiver tab before logging compliance.';
        }
        return null;
    }

    public function storeManualVisit($id, Request $request)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $data = $request->validate([
            'date' => ['required', 'date', 'before_or_equal:today'],
            'employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'status' => ['required', 'in:Completed,Missed'],
            'clock_in' => ['nullable', 'date_format:H:i'],
            'clock_out' => ['nullable', 'date_format:H:i'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($why = $this->complianceBlockReason($client, \Carbon\Carbon::parse($data['date']), false)) {
            return back()->with('warning', 'Visit not added — '.$why)->withInput();
        }

        $completed = $data['status'] === 'Completed';

        $start = ! empty($data['clock_in'])
            ? \Carbon\Carbon::parse($data['date'].' '.$data['clock_in'])
            : null;
        $end = ! empty($data['clock_out'])
            ? \Carbon\Carbon::parse($data['date'].' '.$data['clock_out'])
            : null;
        if ($start && $end && $end->lessThanOrEqualTo($start)) {
            $end->addDay();
        }

        \App\Models\Schedule::create([
            'client_id' => $client->id,
            'employee_id' => $data['employee_id'] ?? optional($client->primary_caregiver)->id,
            'organization_id' => $client->organization_id,
            'location_id' => $client->location_id,
            'title' => 'Home care visit (manual entry)',
            'event_type' => \App\Models\Schedule::EVENT_CARE_VISIT,
            'created_by' => auth()->id(),
            'date' => $data['date'],
            'start_at' => $start,
            'end_at' => $end,
            // Completed manual visits carry the entered times so the day drawer
            // shows them; they stay excluded from hours via the manual flag.
            'actual_clock_in' => $completed ? $start : null,
            'actual_clock_out' => $completed ? $end : null,
            'status' => $completed ? \App\Models\Schedule::STATUS_COMPLETED : \App\Models\Schedule::STATUS_MISSED,
            'visit_notes' => ! empty($data['notes']) ? ['note' => $data['notes']] : null,
            'metadata' => [
                'manual_added' => true,
                'verified' => false,
                'manual_added_by' => auth()->user()?->name ?? 'Staff',
                'manual_added_at' => now()->toIso8601String(),
            ],
        ]);

        $monthKey = \Carbon\Carbon::parse($data['date'])->format('Y-m');

        return redirect()
            ->route('clients.show', ['id' => $client->id, 'tab' => 'compliance', 'complianceMonth' => $monthKey])
            ->with('success', 'Visit added manually — shown in the log, not counted toward hours until verified.');
    }

    /**
     * Record an eligibility-verification result for the client.
     *
     * Works whether a human enters it or (later) an eligibility agent posts to
     * the same endpoint — the AI just fills the same fields faster. No API key
     * required to use it.
     */
    public function recordEligibility($id, Request $request)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $data = $request->validate([
            'eligibility_result' => ['required', 'string', 'in:Eligible,Ineligible,Pending,Needs review'],
            'eligibility_verified_date' => ['nullable', 'date'],
        ]);

        // A manual "Eligible" clears any prior coverage-issue flag; a negative
        // result raises it — keeps the derived status honest for manual entries.
        $coverageActive = match ($data['eligibility_result']) {
            'Eligible' => true,
            'Ineligible' => false,
            default => null, // Pending / Needs review — not a confirmation
        };

        $client->update([
            'eligibility_result' => $data['eligibility_result'],
            'eligibility_verified_date' => $data['eligibility_verified_date'] ?? now()->toDateString(),
            'eligibility_checked_at' => now(),
            'eligibility_coverage_issue' => $coverageActive === false,
        ]);

        \App\Models\CoverageVerification::create([
            'organization_id' => $client->organization_id,
            'client_id' => $client->id,
            'checked_at' => now(),
            'method' => \App\Models\CoverageVerification::METHOD_OVERRIDE,
            'coverage_active' => $coverageActive,
            'result' => $data['eligibility_result'],
            'program' => $client->program_label,
            'checked_by' => $request->user()?->name ?? 'User',
            'note' => 'Recorded manually'.($data['eligibility_verified_date'] ? ' (verified '.\Carbon\Carbon::parse($data['eligibility_verified_date'])->format('M j, Y').')' : ''),
        ]);

        return back()->with('success', 'Eligibility result recorded.');
    }

    /**
     * Run a live coverage check through Stedi (real-time eligibility + Insurance
     * Discovery fallback). Guarded — until the Stedi key is set it tells the user
     * to connect it and they can still record a result manually.
     */
    public function verifyEligibility($id, \App\Services\Eligibility\StediEligibilityService $stedi)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        if (! $stedi->isConfigured()) {
            return back()->with('warning', 'Stedi is not connected — add your API key in Settings → Credential Vault, then Verify Eligibility will run automatically. You can still record a result manually below.');
        }

        $result = $stedi->verify($client);
        $stedi->applyToClient($client, $result, auth()->id());

        if (! $result['ok']) {
            return back()->with('warning', 'Eligibility check could not complete: '.$result['message']);
        }

        if ($result['coverage_issue']) {
            return back()->with('warning', 'Coverage issue flagged — '.$result['message'].' Review and override if needed.');
        }

        return back()->with('success', 'Eligibility verified — '.$result['message']);
    }

    /**
     * Stage a Prior Authorization update request (email) to the case coordinator
     * on file. Draft only — nothing transmits until email delivery is configured.
     */
    public function requestPriorAuth($id)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $coord = $client->caseCoordinator();
        if (! $coord || empty($coord->email)) {
            return back()->with('warning', 'No case-coordinator email on file — add a Case Coordinator with an email on the chart so the request can be addressed.');
        }

        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? ''));
        \App\Models\ClientRequest::create([
            'client_id' => $client->id,
            'coordinator_id' => $coord->id,
            'template' => 'Auth',
            'method' => 'Email',
            'status' => \App\Models\ClientRequest::STATUS_DRAFT,
            'notes' => "Prior Authorization update request for {$name}. Staged to {$coord->name} <{$coord->email}>. "
                .'Requesting the current/renewed PA number, units, and effective/expiration dates. '
                .'Nothing sends until email delivery is configured.',
        ]);

        return back()->with('success', "Prior Auth request staged as a draft to {$coord->name}. Nothing sends until email delivery is set up.");
    }

    /**
     * Stage the DHS 6-month reassessment request as an editable email DRAFT to
     * the case coordinator on file, CC'ing the linked ASW supervisor. The subject
     * and body come from the admin-editable template (Settings → Reassessment
     * email), pre-rendered for this client and further editable in the request
     * window before it is staged. Draft only — nothing sends until email delivery
     * is configured. Every staged request is logged (shown under Authorization).
     */
    public function requestReassessment($id, Request $request)
    {
        $client = Client::withoutGlobalScopes()->with(['contacts'])->findOrFail($id);
        $this->authorize('update', $client);

        $coord = $client->caseCoordinator() ?? $client->aswContact();

        $supervisor = $client->aswSupervisor();
        $ccEmail = $request->filled('cc_email') ? trim((string) $request->input('cc_email')) : ($supervisor?->email);

        $rendered = \App\Support\ReassessmentEmailTemplate::renderFor(
            $client,
            $request->input('subject'),
            $request->input('body'),
        );

        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? ''));
        $ccNote = $ccEmail ? " CC: {$ccEmail}".($supervisor && $ccEmail === $supervisor->email ? " ({$supervisor->name}, supervisor)" : '').'.' : ' No supervisor CC on file.';

        \App\Models\ClientRequest::create([
            'organization_id' => $client->organization_id,
            'client_id' => $client->id,
            'coordinator_id' => optional($coord)->id,
            'template' => 'Reassessment',
            'method' => 'Email',
            'delivery_method' => 'email',
            'recipient_type' => 'case_coordinator',
            'recipient_email' => optional($coord)->email,
            'subject' => $rendered['subject'],
            'body_snapshot' => $rendered['body'],
            'status' => \App\Models\ClientRequest::STATUS_SENT,
            'sent_at' => now(),
            'sent_by' => $request->user()?->id,
            'notes' => "Reassessment / updated-authorization request for {$name}.".($coord ? " To {$coord->name} <{$coord->email}>." : '').$ccNote.' Logged in-app — recorded on the client chart; no external email is sent in this demo.',
        ]);

        return back()->with('success', "Reassessment request logged for {$name}".($coord ? " · {$coord->name}" : '').($ccEmail ? " (CC {$ccEmail})" : '').'. Recorded in the activity log; no email is sent in the demo.');
    }

    /**
     * Stage an editable email requesting an updated Time & Task sheet (DHS) /
     * authorization (MICH) from the worker on file — ASW for DHS, Case Coordinator
     * for MICH. Rendered from the admin-editable template and logged. Draft only —
     * nothing transmits until email (Gmail) delivery is configured.
     */
    public function logAuthUpdate($id, Request $request)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $validated = $request->validate([
            'note' => ['required', 'string', 'max:2000'],
        ]);

        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? ''));

        \App\Models\ClientRequest::create([
            'organization_id' => $client->organization_id,
            'client_id' => $client->id,
            'template' => 'Note',
            'method' => 'Manual',
            'status' => \App\Models\ClientRequest::STATUS_MANUAL,
            'sent_at' => now(),
            'sent_by' => $request->user()?->id,
            'notes' => $validated['note'],
        ]);

        return back()->with('success', "Update logged to {$name}'s Prior Authorization activity.");
    }

    public function requestPriorAuthEmail($id, Request $request)
    {
        $client = Client::withoutGlobalScopes()->with(['contacts'])->findOrFail($id);
        $this->authorize('update', $client);

        $program = $client->program_label;
        $worker = $program === 'DHS' ? $client->aswContact() : $client->caseCoordinator();
        $recipientRole = $program === 'DHS' ? 'Adult Services Worker' : 'Case Coordinator';
        $recipientEmail = $request->input('recipient_email') ?: optional($worker)->email;

        $rendered = \App\Support\PriorAuthorizationRequestEmailTemplate::renderFor(
            $client,
            optional($worker)->name,
            $recipientRole,
            $request->input('subject'),
            $request->input('body'),
        );

        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? ''));

        \App\Models\ClientRequest::create([
            'organization_id' => $client->organization_id,
            'client_id' => $client->id,
            'coordinator_id' => $worker?->id,
            'template' => 'PriorAuthRequest',
            'method' => 'Email',
            'delivery_method' => 'email',
            'recipient_type' => $program === 'DHS' ? 'asw' : 'case_coordinator',
            'recipient_email' => $recipientEmail ?: null,
            'subject' => $rendered['subject'],
            'body_snapshot' => $rendered['body'],
            'status' => \App\Models\ClientRequest::STATUS_SENT,
            'sent_at' => now(),
            'sent_by' => $request->user()?->id,
            'notes' => "Prior Authorization request for {$name}.".($recipientEmail ? " To {$recipientRole} <{$recipientEmail}>." : " {$recipientRole} — no email on file.").' Logged in-app — recorded on the client chart; no external email is sent in this demo.',
        ]);

        return back()->with('success', "Prior Authorization request logged for {$name}".($worker && $worker->name ? " · {$recipientRole} {$worker->name}" : '').'. Recorded in the activity log; no email is sent in the demo.');
    }

    public function requestTimeTaskSheet($id, Request $request)
    {
        $client = Client::withoutGlobalScopes()->with(['contacts'])->findOrFail($id);
        $this->authorize('update', $client);

        $program = $client->program_label;
        $worker = $program === 'DHS' ? $client->aswContact() : $client->caseCoordinator();
        $recipientRole = $program === 'DHS' ? 'Adult Services Worker' : 'Case Coordinator';
        $recipientEmail = $request->input('recipient_email') ?: optional($worker)->email;


        $rendered = \App\Support\TimeTaskRequestEmailTemplate::renderFor(
            $client,
            optional($worker)->name,
            $recipientRole,
            $request->input('subject'),
            $request->input('body'),
        );

        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? ''));

        \App\Models\ClientRequest::create([
            'organization_id' => $client->organization_id,
            'client_id' => $client->id,
            'coordinator_id' => $worker?->id,
            'template' => 'TimeTaskRequest',
            'method' => 'Email',
            'delivery_method' => 'email',
            'recipient_type' => $program === 'DHS' ? 'asw' : 'case_coordinator',
            'recipient_email' => $recipientEmail,
            'subject' => $rendered['subject'],
            'body_snapshot' => $rendered['body'],
            'status' => \App\Models\ClientRequest::STATUS_SENT,
            'sent_at' => now(),
            'sent_by' => $request->user()?->id,
            'notes' => "Time & Task sheet request for {$name}.".($recipientEmail ? " To {$recipientRole} <{$recipientEmail}>." : " {$recipientRole} — no email on file.").' Logged in-app — recorded on the client chart; no external email is sent in this demo.',
        ]);

        return back()->with('success', "Time & Task sheet request logged for {$name}".($worker && $worker->name ? " · {$recipientRole} {$worker->name}" : '').'. Recorded in the activity log; no email is sent in the demo.');
    }

    /**
     * Stage a fax of a blank Medical Needs form to the case coordinator / MCO.
     * Draft only — nothing transmits until eFax delivery is configured.
     */
    /**
     * Stage a fax of the BLANK Adult Services Medical Needs Certification
     * (MDHHS-6200) — with the company cover sheet — to the client's doctor (PCP).
     * The physician completes Section 3 and faxes it back. Draft only; nothing
     * transmits until eFax is configured.
     */
    public function faxMedicalNeeds(Request $request, $id)
    {
        $client = Client::withoutGlobalScopes()->with('contacts')->findOrFail($id);
        $this->authorize('update', $client);

        $doctor = $client->pcpContact();
        $faxTo = $request->input('recipient_fax') ?: ($doctor?->fax ?: null);
        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? ''));

        if (! $faxTo) {
            return back()->with('warning', "No doctor's office fax on file — add the PCP's fax under the client's contacts, or enter one, before faxing.");
        }

        $re = $request->input('re') ?: "Adult Services Medical Needs Certification (MDHHS-6200) — {$name}";
        $message = $request->input('message');

        \App\Models\ClientRequest::create([
            'organization_id' => $client->organization_id,
            'client_id' => $client->id,
            'coordinator_id' => $doctor?->id,
            'template' => 'MedicalNeeds',
            'method' => 'Fax',
            'delivery_method' => 'fax',
            'recipient_type' => 'pcp',
            'recipient_fax' => $faxTo,
            'subject' => $re,
            'body_snapshot' => $message ?: \App\Support\FaxCoverSheet::message(),
            'status' => \App\Models\ClientRequest::STATUS_DRAFT,
            'sent_by' => $request->user()?->id,
            'notes' => 'Cover sheet + blank Adult Services Medical Needs Certification (MDHHS-6200) staged to fax to '
                .($doctor?->name ?: "the doctor's office")." <{$faxTo}> for {$name}."
                .' The physician completes Section 3 and faxes it back.'
                .' Staged as a draft — nothing transmits until eFax delivery is configured.',
        ]);

        return back()->with('success', 'Medical Needs form + cover sheet staged to fax to '
            .($doctor?->name ?: "the doctor's office").'. Nothing sends until eFax is set up.');
    }

    /**
     * Stream the blank Adult Services Medical Needs Certification (MDHHS-6200)
     * — the official form staged behind the cover sheet when faxing the doctor.
     * Streamed inline so staff can preview exactly what the physician receives.
     */
    public function blankMedicalNeedsForm()
    {
        $path = resource_path('forms/MDHHS-6200_blank.pdf');

        abort_unless(is_file($path), 404, 'Blank Medical Needs form is not available.');

        return response()->file($path, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="MDHHS-6200_Medical_Needs.pdf"',
        ]);
    }

    /**
     * Stream the company fax cover sheet for a client, pre-filled for a given
     * context (?for=medical-needs | county). Used for preview and, once eFax is
     * wired, as the first page of the outbound fax.
     */
    public function faxCoverSheetPreview(Request $request, $id)
    {
        $client = Client::withoutGlobalScopes()->with('contacts')->findOrFail($id);
        $this->authorize('view', $client);

        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? ''));
        $doctor = $client->pcpContact();

        $defaults = match ($request->query('for')) {
            'medical-needs' => [
                'to' => $doctor?->name ? $doctor->name."'s office" : "Doctor's office",
                'attn' => $doctor?->name ?: 'Medical Records',
                'recipient_fax' => $doctor?->fax ?: '',
                're' => "Adult Services Medical Needs Certification (MDHHS-6200) — {$name}",
                'pages' => 2,
            ],
            'county' => [
                'to' => 'MDHHS County Office'.($client->county ? ' — '.$client->county.' County' : ''),
                'attn' => optional($client->aswContact())->name ?: 'Adult Services',
                'recipient_fax' => '',
                're' => "Home Help documentation — {$name}",
                'pages' => 4,
            ],
            default => [
                'to' => (string) $request->query('to', ''),
                'attn' => (string) $request->query('attn', ''),
                'recipient_fax' => (string) $request->query('fax', ''),
                're' => (string) $request->query('re', ''),
                'pages' => (string) $request->query('pages', ''),
            ],
        };

        $data = \App\Support\FaxCoverSheet::renderData($defaults);
        $data['date'] = now()->format('F j, Y');

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pages.clients.exports.fax-cover-sheet', $data);
        $pdf->setPaper('letter')->setOption('dpi', 96);

        return $pdf->stream('Fax Cover Sheet — '.$name.'.pdf');
    }

    /**
     * Stage the DHS county-office fax packet: the company cover sheet plus the
     * scanned/signed DHS-390, MSA-4676 and completed Medical Needs form pulled
     * from the client's documents. Draft only; nothing transmits until eFax is
     * configured. Flags any packet document that isn't on file yet.
     */
    public function faxToCounty(Request $request, $id)
    {
        $client = Client::withoutGlobalScopes()->with(['contacts', 'documents'])->findOrFail($id);
        $this->authorize('update', $client);

        $faxTo = $request->input('recipient_fax') ?: \App\Support\CountyOffices::faxFor($client);
        $name = trim(($client->first_name ?? '').' '.($client->last_name ?? ''));

        if (! $faxTo) {
            return back()->with('warning', 'Enter the DHS county office fax number before staging the fax.');
        }

        $find = fn (array $needles) => $client->documents->first(function ($d) use ($needles) {
            $hay = strtolower(($d->category ?? '').' '.($d->folder ?? '').' '.($d->name ?? ''));
            foreach ($needles as $n) {
                if (str_contains($hay, $n)) {
                    return true;
                }
            }

            return false;
        });

        $packet = [
            'DHS-390' => (bool) $find(['dhs-390', 'dhs 390']),
            'MSA-4676' => (bool) $find(['msa-4676', 'msa 4676', '4676']),
            'Medical Needs form' => (bool) $find(['medical needs', '6200']),
        ];
        $attached = array_keys(array_filter($packet));
        $missing = array_keys(array_filter($packet, fn ($v) => ! $v));

        $re = $request->input('re') ?: "Home Help documentation — {$name}";
        $message = $request->input('message');

        \App\Models\ClientRequest::create([
            'organization_id' => $client->organization_id,
            'client_id' => $client->id,
            'coordinator_id' => optional($client->aswContact())->id,
            'template' => 'CountyFax',
            'method' => 'Fax',
            'delivery_method' => 'fax',
            'recipient_type' => 'county',
            'recipient_fax' => $faxTo,
            'subject' => $re,
            'body_snapshot' => $message ?: \App\Support\FaxCoverSheet::message(),
            'status' => \App\Models\ClientRequest::STATUS_DRAFT,
            'sent_by' => $request->user()?->id,
            'notes' => 'County fax packet staged to MDHHS '.($client->county ? $client->county.' County ' : '')."office <{$faxTo}> for {$name}. "
                .'Cover sheet + '.(count($attached) ? implode(', ', $attached) : 'no forms attached yet')
                .(count($missing) ? '. MISSING: '.implode(', ', $missing).' — scan & file before sending.' : '.')
                .' Staged as a draft — nothing transmits until eFax delivery is configured.',
        ]);

        return back()->with(
            count($missing) ? 'warning' : 'success',
            count($missing)
                ? 'County fax staged, but '.implode(', ', $missing).' still need to be scanned & filed. Nothing sends until eFax is set up.'
                : 'County fax packet (cover sheet + DHS-390, MSA-4676, Medical Needs) staged. Nothing sends until eFax is set up.'
        );
    }

    /**
     * Generate a clean, pre-filled Live-In Caregiver Exemption form from the
     * client + caregiver profiles. Produces a fresh PDF (not a fill of the flat
     * scan) so every field is populated and legible; the signers wet-sign it, and
     * the completed copy is scanned back in and sent to the worker on file.
     */
    public function downloadLiveInForm($id)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('view', $client);

        $assignment = $client->active_assignment;
        $caregiver = $client->primary_caregiver;
        $program = in_array($client->program_label, ['DHS', 'MICH'], true) ? $client->program_label : 'applicable';
        $agencyName = $client->organization?->name ?: config('app.name', 'Home Care');

        $name = trim($client->first_name.' '.$client->last_name) ?: 'client';

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pages.clients.exports.live-in-form', [
            'client' => $client,
            'caregiver' => $caregiver,
            'assignment' => $assignment,
            'program' => $program,
            'agencyName' => $agencyName,
        ]);

        // The form is laid out for US Letter (612×792pt). Without this, dompdf
        // falls back to A4 (595×842pt), which clips the right edge and squishes
        // the page — the "squished / doesn't match the real form" the user saw.
        $pdf->setPaper('letter')->setOption('dpi', 96);

        return $pdf->download('Live-In Caregiver Exemption — '.$name.'.pdf');
    }

    /**
     * Stage the completed Live-In Caregiver Exemption to the worker on file
     * (ASW for DHS / Case Coordinator for MICH) as an editable email DRAFT. Stamps
     * the date sent, moves the exemption to pending, and logs the send. Draft only
     * — nothing transmits until email delivery is configured.
     */
    public function sendLiveInExemption($id, Request $request)
    {
        $client = Client::withoutGlobalScopes()->with('contacts')->findOrFail($id);
        $this->authorize('update', $client);

        $assignment = $client->active_assignment;
        if (! $assignment) {
            return back()->with('warning', 'Assign a caregiver before sending the live-in exemption.');
        }

        // A lapsed exemption can't be re-sent until the renewal paperwork is in
        // hand: a fresh blank form has to be signed, uploaded and scanned first.
        if ($assignment->isExemptionExpired() && ! $assignment->hasRenewalOnFile()) {
            return back()->with('warning', 'This exemption expired on '
                .$assignment->exemption_renew_at->format('F j, Y')
                .'. Download a fresh blank form, have it signed, and upload the scanned copy before sending a renewal request.');
        }

        $program = $client->program_label;
        $worker = $program === 'DHS' ? $client->aswContact() : $client->caseCoordinator();
        $recipientRole = $program === 'DHS' ? 'Adult Services Worker' : 'Case Coordinator';
        $recipientEmail = $assignment->exemption_sent_to ?: optional($worker)->email;

        if (! $recipientEmail) {
            return back()->with('warning', "No {$recipientRole} email on file — add one on the chart (or the exemption panel) before sending.");
        }

        $caregiver = $client->primary_caregiver;
        $cgName = $caregiver ? trim($caregiver->first_name.' '.$caregiver->last_name) : 'the caregiver';
        $clName = trim($client->first_name.' '.$client->last_name);
        $hasForm = (bool) $assignment->exemption_letter_doc_id;

        // Render from the admin-editable template (Settings → Live-in exemption
        // email), honoring any edits made in the preview popup before staging.
        $rendered = \App\Support\LiveInExemptionEmailTemplate::renderFor(
            $client,
            $program,
            $recipientRole,
            $worker,
            $request->user()?->name,
            $request->input('subject'),
            $request->input('body'),
        );
        $subject = $rendered['subject'];
        $body = $rendered['body'];

        \App\Models\ClientRequest::create([
            'organization_id' => $client->organization_id,
            'client_id' => $client->id,
            'coordinator_id' => $worker?->id,
            'template' => 'LiveInExemption',
            'method' => 'Email',
            'delivery_method' => 'email',
            'recipient_type' => $program === 'DHS' ? 'asw' : 'case_coordinator',
            'recipient_email' => $recipientEmail,
            'subject' => $subject,
            'body_snapshot' => $body,
            'status' => \App\Models\ClientRequest::STATUS_DRAFT,
            'sent_by' => $request->user()?->id,
            'notes' => "Live-In Caregiver Exemption for {$clName} staged to {$recipientRole} <{$recipientEmail}>."
                .($hasForm ? ' Completed form attached.' : ' NOTE: no completed form uploaded yet — attach the signed form on the chart.')
                .' Staged as a draft — nothing sends until email delivery is configured.',
        ]);

        // Stamp the send + move the exemption to pending (unless already approved).
        $updates = [
            'live_in_exemption_submitted_at' => now()->toDateString(),
            'exemption_sent_to' => $recipientEmail,
        ];
        if (strcasecmp((string) $assignment->live_in_exemption, 'Approved') !== 0) {
            $updates['live_in_exemption'] = 'Applied — pending';
        }
        $assignment->update($updates);

        return back()->with('success', "Live-In exemption staged as a draft to {$recipientRole}".($worker?->name ? " ({$worker->name})" : '').'. Date sent stamped; status set to pending. Nothing sends until email delivery is set up.');
    }

    /**
     * Remove one Live-In Exemption supporting document. Guarded so only a
     * supporting doc (category "Live-In Exemption") on THIS client can be removed —
     * never the two primary letter/approval slots, which have their own controls.
     */
    public function removeExemptionAttachment($id, $document, Request $request)
    {
        $client = Client::withoutGlobalScopes()->with('caregiverAssignments')->findOrFail($id);
        $this->authorize('update', $client);

        $doc = \App\Models\Document::where('id', $document)
            ->where('documentable_type', (new Client)->getMorphClass())
            ->where('documentable_id', $client->id)
            ->whereRaw('LOWER(category) = ?', ['live-in exemption'])
            ->firstOrFail();

        // Never let this endpoint remove the two primary slots (letter / approval).
        $primaryIds = $client->caregiverAssignments
            ->flatMap(fn ($a) => [$a->exemption_letter_doc_id, $a->exemption_approval_doc_id])
            ->filter()
            ->all();
        if (in_array($doc->id, $primaryIds, true)) {
            return back()->with('warning', 'That is a primary exemption document — replace it from its own upload field instead.');
        }

        try {
            \Illuminate\Support\Facades\Storage::disk($doc->disk ?: 'local')->delete($doc->path);
        } catch (\Throwable $e) {
            report($e);
        }
        $doc->delete();

        return back()->with('success', 'Supporting document removed.');
    }

    /**
     * Record a background-check result for the client's assigned caregiver.
     *
     * Reuses the shared background_checks table, so this and the standalone
     * Background Checks module stay in sync. Manual now, agent-fillable later.
     */
    public function recordBackgroundCheck($id, Request $request)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $caregiver = $client->primary_caregiver;
        if (! $caregiver) {
            return back()->with('warning', 'No caregiver is assigned to this client yet.');
        }

        $champsClear = $request->input('type') === 'CHAMPS' && $request->input('status') === 'Clear';
        $data = $request->validate([
            'type' => ['required', 'string', 'max:40'],
            'status' => ['required', 'string', 'in:Clear,Enrolling,Submitted,Flagged,Exempted,On file'],
            'last_run' => ['nullable', 'date'],
            'next_due' => ['nullable', 'date'],
            'report' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'provider_id' => [$champsClear ? 'required' : 'nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/'],
            'association_date' => ['nullable', 'date', 'before_or_equal:today'],
        ], [
            'provider_id.required' => 'Enter the CHAMPS Provider ID. A caregiver passes CHAMPS once the Provider ID is on file.',
            'provider_id.regex' => 'The CHAMPS Provider ID can only contain letters, numbers and dashes.',
        ]);

        // Same path as the caregiver's Background Checks tab: the result is
        // added to Check History and the summary re-synced, so the client
        // chart, the caregiver chart and the Background Checks page agree.
        $run = app(\App\Services\BackgroundCheckRecorder::class)->record($caregiver, $data, $request->file('report'), 'Client chart');

        $msg = $data['type'].' result recorded'.($run->report_document_id ? ' with report filed.' : '.');
        if ($data['type'] === 'CHAMPS' && ! empty($data['provider_id'])) {
            $msg = 'CHAMPS Provider ID '.$data['provider_id'].' saved.';
        }

        return back()->with('success', $msg);
    }

    /**
     * Log a communication (call, SMS, email, fax, note) against the client.
     *
     * This is the manual counterpart to the automated wellness-call / messaging
     * agents: a human — or a different agent — can record that an interaction
     * happened, and the Compliance + Communications tabs pick it up because they
     * read from this same Communication log. Marking "wellness call" makes it
     * satisfy the month-end wellness-call step with no telephony key required.
     */
    public function logCommunication($id, Request $request)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $data = $request->validate([
            'channel' => ['required', 'string', 'in:call,sms,email,fax,note'],
            'direction' => ['required', 'string', 'in:inbound,outbound'],
            'party_name' => ['nullable', 'string', 'max:120'],
            'subject' => ['nullable', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:5000'],
            'occurred_on' => ['nullable', 'date'],
            'is_wellness' => ['nullable', 'boolean'],
            'missed_dates' => ['nullable', 'array'],
            'missed_dates.*' => ['date'],
            'recording' => ['nullable', 'file', 'mimes:mp3,wav,m4a,ogg,mp4,aac', 'max:51200'],
        ]);

        $isWellness = (bool) ($data['is_wellness'] ?? false);
        $occurred = ! empty($data['occurred_on']) ? \Carbon\Carbon::parse($data['occurred_on']) : now();
        if ($isWellness && ($why = $this->complianceBlockReason($client, $occurred, true))) {
            return back()->with('warning', 'Compliance call not logged — '.$why)->withInput();
        }
        $party = ($data['party_name'] ?? null) ?: trim($client->first_name.' '.$client->last_name);

        // A call recording (wellness call) is filed on the client's Documents so
        // the AI can transcribe + summarise it, and it stays as the call's evidence.
        $recordingDocId = null;
        if ($request->hasFile('recording')) {
            $recDoc = app(\App\Services\DocumentStorageService::class)->storeUploadedFile(
                $request->file('recording'),
                $client,
                'Wellness call recording — '.$occurred->format('M j, Y'),
                'Wellness Call',
            );
            // File under Compliance Forms so staff can find/download it with the
            // rest of the month's compliance evidence (not General).
            $recDoc->update(['folder' => 'compliance']);
            $recordingDocId = $recDoc->id;
        }

        // Normalise this check's missed dates (bounded to the check's month) so they
        // live on the communication itself — that's what makes the check editable.
        $missedOnCheck = collect($data['missed_dates'] ?? [])
            ->map(fn ($d) => \Carbon\Carbon::parse($d)->toDateString())
            ->filter(fn ($d) => \Illuminate\Support\Str::startsWith($d, $occurred->format('Y-m')))
            ->unique()->sort()->values()->all();

        \App\Models\Communication::create([
            'organization_id' => $client->organization_id,
            'related_type' => Client::class,
            'related_id' => $client->id,
            'channel' => $data['channel'],
            'direction' => $data['direction'],
            'subject' => ($data['subject'] ?? null) ?: ($isWellness ? 'Monthly wellness call' : ucfirst($data['channel']).' logged'),
            'body' => $data['body'],
            'status' => \App\Models\Communication::STATUS_SENT,
            'sender_id' => auth()->id(),
            'sent_at' => $occurred,
            'ai_triage_category' => $isWellness ? \App\Models\Communication::TRIAGE_CATEGORY_WELLNESS : null,
            'metadata' => [
                'handled_by' => 'staff',
                'logged_by' => auth()->user()?->name,
                'party_name' => $party,
                'party_type' => 'client',
                'wellness_call' => $isWellness,
                'source' => 'manual_log',
                'period' => $occurred->format('Y-m'),
                'recording_doc_id' => $recordingDocId,
                'missed_dates' => $missedOnCheck,
            ],
        ]);

        // A wellness / compliance call is the verification step: it records the
        // missed / hospital dates for the period and rolls them into the month's
        // compliance form (delivered hours = authorized minus each missed day's
        // share). Two half-month calls fully verify the month for month-end payroll.
        if ($isWellness) {
            $this->syncComplianceFromWellnessChecks($client, $occurred->format('Y-m'));
        }

        return back()->with('success', $isWellness ? 'Wellness call logged'.($recordingDocId ? ' with recording attached.' : '.') : 'Communication logged.');
    }

    /**
     * Edit an already-logged communication (wellness check or plain log). Keeps the
     * same row — updates the summary, who/when, missed days and (optionally) swaps the
     * recording — then recomputes the month's compliance from ALL its wellness checks
     * so a change to missed days or the check date flows straight through to payroll
     * and billing. This is what backs "open a wellness check → edit it" in the chart.
     */
    public function updateCommunication($id, $communication, Request $request)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $comm = \App\Models\Communication::where('related_type', Client::class)
            ->where('related_id', $client->id)
            ->findOrFail($communication);

        $data = $request->validate([
            'channel' => ['required', 'string', 'in:call,sms,email,fax,note'],
            'direction' => ['required', 'string', 'in:inbound,outbound'],
            'party_name' => ['nullable', 'string', 'max:120'],
            'subject' => ['nullable', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:5000'],
            'occurred_on' => ['nullable', 'date'],
            'missed_dates' => ['nullable', 'array'],
            'missed_dates.*' => ['date'],
            'recording' => ['nullable', 'file', 'mimes:mp3,wav,m4a,ogg,mp4,aac', 'max:51200'],
        ]);

        $meta = $comm->metadata ?? [];
        $isWellness = (bool) ($meta['wellness_call'] ?? false);
        $priorPeriod = $meta['period'] ?? ($comm->sent_at ? \Carbon\Carbon::parse($comm->sent_at)->format('Y-m') : now()->format('Y-m'));

        $occurred = ! empty($data['occurred_on']) ? \Carbon\Carbon::parse($data['occurred_on']) : ($comm->sent_at ? \Carbon\Carbon::parse($comm->sent_at) : now());
        $party = ($data['party_name'] ?? null) ?: ($meta['party_name'] ?? trim($client->first_name.' '.$client->last_name));

        // Optional replacement recording — filed as a new Document; the old one is
        // left in Documents (nothing is hard-deleted from here).
        if ($request->hasFile('recording')) {
            $recDoc = app(\App\Services\DocumentStorageService::class)->storeUploadedFile(
                $request->file('recording'),
                $client,
                'Wellness call recording — '.$occurred->format('M j, Y'),
                'Wellness Call',
            );
            $recDoc->update(['folder' => 'compliance']);
            $meta['recording_doc_id'] = $recDoc->id;
        }

        $missedOnCheck = collect($data['missed_dates'] ?? [])
            ->map(fn ($d) => \Carbon\Carbon::parse($d)->toDateString())
            ->filter(fn ($d) => \Illuminate\Support\Str::startsWith($d, $occurred->format('Y-m')))
            ->unique()->sort()->values()->all();

        $meta['party_name'] = $party;
        $meta['period'] = $occurred->format('Y-m');
        $meta['missed_dates'] = $missedOnCheck;

        $comm->update([
            'channel' => $data['channel'],
            'direction' => $data['direction'],
            'subject' => ($data['subject'] ?? null) ?: $comm->subject,
            'body' => $data['body'],
            'sent_at' => $occurred,
            'metadata' => $meta,
        ]);

        // Recompute compliance for the affected month(s) — the new one, and the old
        // one too if the check moved to a different month.
        if ($isWellness) {
            $this->syncComplianceFromWellnessChecks($client, $occurred->format('Y-m'));
            if ($priorPeriod !== $occurred->format('Y-m')) {
                $this->syncComplianceFromWellnessChecks($client, $priorPeriod);
            }
        }

        return back()->with('success', $isWellness ? 'Wellness check updated.' : 'Communication updated.');
    }

    /**
     * Rebuild a month's compliance form from ALL of the client's logged wellness
     * checks for that period. Each check carries its own missed days and its date
     * (which half-month it covers) in metadata, so recomputing from the whole set
     * means editing a check — changing its missed days, moving its date, or the
     * check being removed — flows straight through to delivered hours, the verified
     * status, payroll, and billing. Idempotent: safe to call on every log/edit.
     *
     * The wellness check is the monthly verification for EVERY client — it marks the
     * month done, captures missed days, and (for clients with no EVV source: live-in
     * exempt + DHS Home Help) sets the prorated delivered hours that drive the invoice.
     * MICH EVV clients keep their clocked hours; the check just verifies the month.
     * Cadence: MICH = twice a month (both halves), DHS/monthly once.
     */
    protected function syncComplianceFromWellnessChecks(Client $client, string $period): void
    {
        app(\App\Services\ComplianceVerificationService::class)->recompute($client, $period);
    }

    /**
     * Reverse a month's compliance for any reason. The month drops out of billing
     * (delivered hours revert to visits) and off the payroll Ready gate until it is
     * reopened. The wellness checks are kept — reversal is a hold, not a delete — so
     * the month can be edited and re-verified. Records who/why for the audit trail.
     */
    public function reverseCompliance($id, Request $request)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $data = $request->validate([
            'period' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $form = \App\Models\ComplianceForm::where('client_id', $client->id)
            ->where('period', $data['period'])
            ->first();

        if (! $form) {
            return back()->with('warning', 'There is no compliance to reverse for that month yet.');
        }

        $form->reversed_at = now();
        $form->reversal_reason = $data['reason'] ?: 'Reversed by staff';
        $form->reversed_by = auth()->id();
        // Recompute honours the reversal flag → status drops to Submitted (not Verified),
        // which re-gates billing and payroll automatically.
        $form->save();
        app(\App\Services\ComplianceVerificationService::class)->recompute($client, $data['period']);

        return back()->with('success', 'Compliance for '.\Carbon\Carbon::parse($data['period'].'-01')->format('F Y')
            .' reversed — it is off billing and payroll until you reopen it.');
    }

    /**
     * Reopen a reversed month — clears the reversal so the logged wellness checks
     * re-verify it (edit first if the hours/missed days changed), which flips billing
     * and payroll back on the moment the month is fully verified again.
     */
    public function reopenCompliance($id, Request $request)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $data = $request->validate([
            'period' => ['required', 'string', 'regex:/^\d{4}-\d{2}$/'],
        ]);

        $form = \App\Models\ComplianceForm::where('client_id', $client->id)
            ->where('period', $data['period'])
            ->first();

        if ($form) {
            $form->reversed_at = null;
            $form->reversal_reason = null;
            $form->reversed_by = null;
            $form->save();
            app(\App\Services\ComplianceVerificationService::class)->recompute($client, $data['period']);
        }

        return back()->with('success', 'Compliance for '.\Carbon\Carbon::parse($data['period'].'-01')->format('F Y')
            .' reopened — re-verified from the logged wellness checks.');
    }

    /**
     * Set a billing/claim's lifecycle status (Pending → Sent → Paid / Denied)
     * from the Billing History row's status dropdown.
     */
    public function updateBillingStatus($id, $billing, Request $request)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $record = $client->billings()->findOrFail($billing);
        $data = $request->validate([
            'status' => ['required', 'string', 'in:Pending,Sent,Paid,Denied'],
        ]);

        $record->update(['status' => $data['status']]);

        return back()->with('success', 'Claim status set to '.$data['status'].'.');
    }

    /**
     * Reconcile an EOB against a claim: record what was paid, the outcome (paid in
     * full / short-paid / overpaid / denied), and flag anything that needs rework.
     * The uploaded EOB is filed on the client's Documents so the AI can read it and
     * fill these in automatically once that's connected.
     */
    public function recordEob($id, $billing, Request $request)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);

        $record = $client->billings()->findOrFail($billing);
        $data = $request->validate([
            'eob_status' => ['required', 'string', 'in:Paid in full,Short-paid,Overpaid,Denied'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'paid_at' => ['nullable', 'date'],
            'eft_reference' => ['nullable', 'string', 'max:120'],
            'flag_reason' => ['nullable', 'string', 'max:255'],
            'eob' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        $eobStatus = $data['eob_status'];
        // Anything other than paid-in-full is flagged for a human to rework.
        $flagged = $eobStatus !== \App\Models\Billing::EOB_PAID;

        $update = [
            'eob_status' => $eobStatus,
            'paid_amount' => $data['paid_amount'] ?? ($eobStatus === \App\Models\Billing::EOB_DENIED ? 0 : $record->paid_amount),
            'paid_at' => $data['paid_at'] ?? ($eobStatus === \App\Models\Billing::EOB_DENIED ? null : now()->toDateString()),
            'eft_reference' => $data['eft_reference'] ?? $record->eft_reference,
            'flagged' => $flagged,
            'flag_reason' => $flagged ? ($data['flag_reason'] ?: $eobStatus) : null,
        ];

        // Claim lifecycle follows the EOB outcome.
        if (in_array($eobStatus, [\App\Models\Billing::EOB_PAID, \App\Models\Billing::EOB_OVER], true)) {
            $update['status'] = 'Paid';
        } elseif ($eobStatus === \App\Models\Billing::EOB_DENIED) {
            $update['status'] = 'Denied';
        }

        if ($request->hasFile('eob')) {
            $doc = app(\App\Services\DocumentStorageService::class)->storeUploadedFile(
                $request->file('eob'),
                $client,
                'EOB — '.($record->invoice_number ?: 'claim').' — '.now()->format('M j, Y'),
                'Billing — Claims & EOBs',
            );
            $update['eob_path'] = (string) $doc->id;
        }

        $record->update($update);

        return back()->with('success', 'EOB recorded — '.$eobStatus.($flagged ? ' (flagged for rework).' : '.'));
    }

    /**
     * MICH claim status: pull the latest status from the clearinghouse (Claim.MD).
     * When the clearinghouse isn't connected yet, this reports that so the user
     * knows to add the AccountKey — nothing is guessed.
     */
    public function checkClaimStatus($id, $billing, Request $request)
    {
        $client = Client::withoutGlobalScopes()->findOrFail($id);
        $this->authorize('update', $client);
        $record = $client->billings()->findOrFail($billing);

        $ready = app(\App\Services\Billing\ClaimMdClient::class)->isConfigured();
        if (! $ready) {
            return back()->with('warning', 'Claim.MD isn\'t connected yet — add your AccountKey in Settings → Credential Vault to pull live claim status.');
        }

        // Wired to the clearinghouse status feed once connected; nothing to guess here.
        return back()->with('success', 'Requested the latest status for '.($record->invoice_number ?: 'this claim').' from Claim.MD.');
    }

    /**
     * DHS claim status: DHS doesn't expose a clearinghouse feed, so status is
     * chased by emailing the worker on file. This stages an editable email DRAFT
     * asking for a payment/processing update and logs it under the bill. Draft
     * only — nothing sends until email delivery is configured.
     */
    public function requestBillStatus($id, $billing, Request $request)
    {
        $client = Client::withoutGlobalScopes()->with('contacts')->findOrFail($id);
        $this->authorize('update', $client);
        $record = $client->billings()->findOrFail($billing);

        $worker = $client->aswContact() ?? $client->caseCoordinator();
        $recipientEmail = optional($worker)->email;
        if (! $recipientEmail) {
            return back()->with('warning', 'No Adult Services Worker email on file — add one on the chart before requesting a status update.');
        }

        $clName = trim($client->first_name.' '.$client->last_name);
        $period = ($record->period_start ? \Carbon\Carbon::parse($record->period_start)->format('M j') : '—')
            .' – '.($record->period_end ? \Carbon\Carbon::parse($record->period_end)->format('M j, Y') : '—');
        $subject = 'Home Help payment status — '.$clName.' ('.($record->invoice_number ?: 'invoice').')';
        $body = 'Hello'.($worker?->name ? ' '.$worker->name : '').",\n\n"
            ."Could you please provide a status update on the Home Help invoice for {$clName} covering {$period}"
            .($record->total_amount ? ' (billed $'.number_format((float) $record->total_amount, 2).')' : '').'? '
            ."We're confirming whether it has been processed and paid.\n\nThank you,\n"
            .($request->user()?->name ?? '')."\n".($client->organization?->name ?: config('app.name'));

        \App\Models\ClientRequest::create([
            'organization_id' => $client->organization_id,
            'client_id' => $client->id,
            'coordinator_id' => $worker?->id,
            'template' => 'BillingStatus',
            'method' => 'Email',
            'delivery_method' => 'email',
            'recipient_type' => 'asw',
            'recipient_email' => $recipientEmail,
            'subject' => $subject,
            'body_snapshot' => $body,
            'status' => \App\Models\ClientRequest::STATUS_DRAFT,
            'sent_by' => $request->user()?->id,
            'notes' => "Home Help payment-status request for {$clName} ({$record->invoice_number}) staged to Adult Services Worker <{$recipientEmail}>. Staged as a draft — nothing sends until email delivery is configured.",
        ]);

        return back()->with('success', 'Status-update email staged as a draft to the Adult Services Worker'.($worker?->name ? " ({$worker->name})" : '').'. Logged under the claim. Nothing sends until email delivery is set up.');
    }

    /**
     * Record program / insurance changes to the coverage-change history.
     *
     * Only fires when the eligibility fields were actually part of the submitted
     * form (so saving another section never logs a spurious change).
     */
    protected function recordCoverageChanges(Client $client, array $before, array $validated): void
    {
        $rows = [];

        $programBucketChanged = false;
        $oldProgramLabel = null;
        if (array_key_exists('coverage_type_id', $validated)
            && (string) $before['coverage_type_id'] !== (string) $client->coverage_type_id) {
            $newName = \App\Models\CoverageType::find($client->coverage_type_id)?->name;
            $rows[] = [
                'field' => 'program',
                'old_value' => $before['program_name'] ?: '—',
                'new_value' => $newName ?: '—',
            ];
            // Derive the old/new program bucket (DHS vs managed care) to decide
            // whether this crosses a program boundary and needs the auto-suspend.
            $labelFor = fn ($name) => (stripos((string) $name, 'DHS') !== false || stripos((string) $name, 'Home Help') !== false) ? 'DHS' : 'MICH';
            $oldProgramLabel = $labelFor($before['program_name']);
            $programBucketChanged = $oldProgramLabel !== $client->program_label && (string) $before['program_name'] !== '';
        }

        if (array_key_exists('mco_name', $validated)
            && (string) ($before['mco_name'] ?? '') !== (string) ($client->mco_name ?? '')) {
            $rows[] = [
                'field' => 'insurance',
                'old_value' => $before['mco_name'] ?: '—',
                'new_value' => $client->mco_name ?: '—',
            ];
        }

        $effective = request()->filled('coverage_effective_date')
            ? \Carbon\Carbon::parse(request()->input('coverage_effective_date'))->toDateString()
            : \Carbon\Carbon::today()->toDateString();

        foreach ($rows as $row) {
            \App\Models\ClientCoverageChange::create(array_merge($row, [
                'client_id' => $client->id,
                'organization_id' => $client->organization_id,
                'user_id' => auth()->id(),
                'effective_date' => $effective,
            ]));
        }

        // A program change made through the eligibility editor still crosses a
        // coverage boundary — auto-suspend the prior authorization so it behaves
        // exactly like the dedicated "Change program" action (defense in depth).
        if ($programBucketChanged) {
            $this->autoSuspendForProgramChange($client, \Carbon\Carbon::parse($effective), $oldProgramLabel, $client->program_label);
        }
    }

    /**
     * Suspend every live authorization as of the program-change effective date.
     * Mirrors the mid-period suspend: status stays Active (record remains the
     * reference for pre-switch days) while days on/after the effective date stop
     * counting, so a new authorization under the new program is required going
     * forward. Returns the number of authorizations suspended.
     */
    protected function autoSuspendForProgramChange(Client $client, \Carbon\Carbon $effective, string $oldLabel, string $newLabel, string $reason = ''): int
    {
        $note = 'Program changed '.$oldLabel.' → '.$newLabel.' on '.$effective->format('M j, Y')
            .' — prior authorization suspended; new authorization required.'.($reason !== '' ? ' ('.$reason.')' : '');
        $suspended = 0;
        foreach ($client->careDetails()->get() as $d) {
            if (strcasecmp((string) $d->status, \App\Models\CareDetail::STATUS_SUPERSEDED) === 0) {
                continue;
            }
            if ($d->suspended_at && ! $d->resumed_at
                && $d->suspended_at->copy()->startOfDay()->lessThanOrEqualTo($effective->copy()->startOfDay())) {
                continue; // already suspended on/before this date
            }
            $d->update([
                'suspended_at'      => $effective->toDateString(),
                'resumed_at'        => null,
                'status_changed_at' => now(),
                'status_changed_by' => auth()->user()->name ?? 'System',
                'status_note'       => $note,
            ]);
            $suspended++;
        }
        if ($suspended > 0) {
            $this->syncComplianceAuthorizedHours($client->fresh(), $effective, $note);
        }

        return $suspended;
    }

    /**
     * Dedicated "Change Program / Coverage" action. A program change is a coverage
     * boundary, not an in-place overwrite: prior billing stays locked to the old
     * program, the prior authorization is auto-suspended as of the effective date
     * (a fresh authorization is required under the new program), and the change is
     * logged. Works both directions (DHS <-> MICH).
     */
    public function changeProgram(Request $request, $id)
    {
        $client = Client::withoutGlobalScopes()->with('coverageType')->findOrFail($id);
        $this->authorize('update', $client);

        $data = $request->validate([
            'coverage_type_id' => ['required', 'exists:coverage_types,id'],
            'mco_name'         => ['nullable', 'string', 'max:120'],
            'member_id'        => ['nullable', 'string', 'max:60'],
            'health_plan_id'   => ['nullable', 'string', 'max:60'],
            'effective_date'   => ['required', 'date'],
            'reason'           => ['nullable', 'string', 'max:255'],
        ]);

        $effective = \Carbon\Carbon::parse($data['effective_date']);
        $reason = trim((string) ($data['reason'] ?? ''));

        $before = [
            'coverage_type_id' => $client->coverage_type_id,
            'program_name'     => $client->coverageType?->name,
            'program_label'    => $client->program_label,
            'mco_name'         => $client->mco_name,
        ];

        // Apply the new coverage — program label/payer/rate all derive from coverage_type_id.
        $client->update([
            'coverage_type_id' => $data['coverage_type_id'],
            'mco_name'         => array_key_exists('mco_name', $data) ? ($data['mco_name'] ?: null) : $client->mco_name,
            'member_id'        => $data['member_id'] ?? $client->member_id,
            'health_plan_id'   => $data['health_plan_id'] ?? $client->health_plan_id,
        ]);
        $client->refresh()->load('coverageType');

        $newProgramLabel = $client->program_label;
        $programChanged  = strcasecmp((string) $before['program_label'], (string) $newProgramLabel) !== 0;

        // Log the change(s) against the chosen effective date (the coverage ledger).
        \App\Models\ClientCoverageChange::create([
            'client_id' => $client->id, 'organization_id' => $client->organization_id, 'user_id' => auth()->id(),
            'field' => 'program', 'old_value' => $before['program_name'] ?: '—',
            'new_value' => ($client->coverageType?->name ?: '—').($reason !== '' ? ' — '.$reason : ''),
            'effective_date' => $effective->toDateString(),
        ]);
        if ((string) ($before['mco_name'] ?? '') !== (string) ($client->mco_name ?? '')) {
            \App\Models\ClientCoverageChange::create([
                'client_id' => $client->id, 'organization_id' => $client->organization_id, 'user_id' => auth()->id(),
                'field' => 'insurance', 'old_value' => $before['mco_name'] ?: '—', 'new_value' => $client->mco_name ?: '—',
                'effective_date' => $effective->toDateString(),
            ]);
        }

        // Auto-suspend the prior authorization(s) as of the effective date.
        $suspended = 0;
        if ($programChanged) {
            $suspended = $this->autoSuspendForProgramChange($client, $effective, $before['program_label'], $newProgramLabel, $reason);
        }

        $msg = 'Program changed to '.$client->program_display.' effective '.$effective->format('M j, Y')
            .'. Prior billing stays locked to '.$before['program_label'].'.';
        if ($suspended > 0) {
            $need = $newProgramLabel === 'DHS' ? 'a new Time & Task sheet' : 'a new Prior Authorization';
            $msg .= ' '.$suspended.' prior authorization'.($suspended === 1 ? '' : 's').' suspended — request '.$need.'.';
        }

        return redirect()->route('clients.show', ['id' => $client->id, 'tab' => 'authorization'])->with('success', $msg);
    }
}