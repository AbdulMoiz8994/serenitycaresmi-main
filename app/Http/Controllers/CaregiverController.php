<?php

namespace App\Http\Controllers;

use App\Http\Requests\Caregiver\StoreCaregiverRequest;
use App\Models\Employee;
use App\Models\Client;
use App\Models\BackgroundCheck;
use App\Models\CaregiverAssignment;
use App\Models\CaregiverNote;
use App\Models\CaregiverAuditLog;
use App\Services\RegistryMetricsService;
use App\Services\RegistryExportService;
use App\Support\CaregiverRegistryMetrics;
use App\Support\TabbedPageTitle;
use Illuminate\Http\Request;

class CaregiverController extends Controller
{
    public function __construct(
        protected RegistryMetricsService $registryMetrics,
        protected RegistryExportService $registryExport,
    ) {}

    /**
     * Caregiver Registry — Live Dashboard.
     */
    public function index(Request $request)
    {
        $caregivers = $this->registryMetrics->caregivers();
        $kpis = $this->registryMetrics->caregiverStats($caregivers);
        $rows = $caregivers->map(function (Employee $c) {
            // rowFlags carries the shared check status (label + tone), so the
            // registry column matches the Background Checks page exactly.
            $flags = CaregiverRegistryMetrics::rowFlags($c);
            $checkLabel = $flags['check_label'];
            $checkTone = $flags['check_tone'];

            $assignment = $c->assignments->firstWhere('status', 'Active') ?? $c->assignments->first();
            $served = $c->assignments->map(fn ($a) => optional($a->client)->first_name.' '.optional($a->client)->last_name)->filter()->unique()->implode(', ');
            $lastForm = $c->complianceForms->sortByDesc('period')
                ->first(fn ($form) => in_array($form->status, [\App\Models\ComplianceForm::STATUS_SUBMITTED, \App\Models\ComplianceForm::STATUS_VERIFIED], true));
            $dueForm = $c->complianceForms->firstWhere('status', 'Due') ?? $c->complianceForms->firstWhere('status', 'Awaiting');

            return array_merge($flags, [
                'id' => $c->id,
                'name' => $c->name,
                'photo' => $c->photoUrl(),
                'ssn' => $c->ssn_last4 ? 'SSN ••••'.$c->ssn_last4 : 'SSN ••••----',
                'dob' => $c->date_of_birth ? $c->date_of_birth->format('m/d/Y').' ('.$c->date_of_birth->age.')' : '—',
                'served' => $served ?: '—',
                'program' => $flags['program'],
                'checkLabel' => $checkLabel,
                'checkTone' => $checkTone,
                'liveIn' => $flags['live_in'],
                'evv' => $flags['live_in'] ? 'Live-in' : 'HHAeXchange',
                'lastComp' => ($lastForm->period_label ?? '—').($dueForm ? ' · '.str_replace(' 2026', '', $dueForm->period_label).' due' : ''),
                'status' => $flags['status'],
                'type' => $flags['type'],
                'dob_short' => $c->date_of_birth ? $c->date_of_birth->format('m/d/Y').' · '.$c->date_of_birth->age : null,
                'county' => $c->county,
                'phone' => $c->phone,
                'visits_expiring' => CaregiverRegistryMetrics::visitsExpiring($c),
                'clients' => $c->assignments->where('status', 'Active')->map(fn ($a) => trim(optional($a->client)->first_name.' '.optional($a->client)->last_name))->filter()->unique()->values()->all(),
                'hrs' => (float) ($c->total_weekly_hours ?? 0),
                'initials' => strtoupper(mb_substr((string) $c->first_name, 0, 1).mb_substr((string) $c->last_name, 0, 1)),
            ]);
        })->values();

        $startOfWeek = now()->copy()->startOfWeek();
        $startOfLastWeek = $startOfWeek->copy()->subWeek();
        $activeThisWeek = $caregivers->filter(function (Employee $c) use ($startOfWeek) {
            return CaregiverRegistryMetrics::rowFlags($c)['status'] === 'Active' && $c->created_at?->gte($startOfWeek);
        })->count();
        $activeLastWeek = $caregivers->filter(function (Employee $c) use ($startOfWeek, $startOfLastWeek) {
            return CaregiverRegistryMetrics::rowFlags($c)['status'] === 'Active'
                && $c->created_at
                && $c->created_at->gte($startOfLastWeek)
                && $c->created_at->lt($startOfWeek);
        })->count();
        $pendingThisWeek = $caregivers->filter(function (Employee $c) use ($startOfWeek) {
            return CaregiverRegistryMetrics::rowFlags($c)['status'] === 'Pending' && $c->created_at?->gte($startOfWeek);
        })->count();
        $pendingLastWeek = $caregivers->filter(function (Employee $c) use ($startOfWeek, $startOfLastWeek) {
            return CaregiverRegistryMetrics::rowFlags($c)['status'] === 'Pending'
                && $c->created_at
                && $c->created_at->gte($startOfLastWeek)
                && $c->created_at->lt($startOfWeek);
        })->count();

        $kpiTrends = [
            'active' => $this->caregiverKpiTrend($activeThisWeek, $activeLastWeek),
            'pending' => $this->caregiverKpiTrend($pendingThisWeek, $pendingLastWeek),
        ];

        return view('pages.caregivers.index', [
            'caregivers' => $caregivers,
            'rows' => $rows,
            'kpis' => $kpis,
            'kpiTrends' => $kpiTrends,
            'title' => 'Caregiver Registry',
        ]);
    }

    private function caregiverKpiTrend(int $current, int $previous): array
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

    /**
     * New Caregiver Onboarding wizard.
     */
    public function create(Request $request)
    {
        $clients = Client::orderBy('first_name')->get(['id', 'first_name', 'last_name', 'address', 'county', 'member_id']);
        $fromClient = $request->query('client_id') ? Client::find($request->query('client_id')) : null;

        return view('pages.caregivers.create', [
            'clients'    => $clients,
            'fromClient' => $fromClient,
            'title'      => 'New Caregiver Onboarding',
        ]);
    }

    /**
     * Persist a new caregiver from the wizard.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'first_name'  => 'required|string|max:255',
            'last_name'   => 'required|string|max:255',
            'email'       => 'nullable|email',
            'phone'       => 'nullable|string|max:30',
            'date_of_birth' => 'nullable|date',
            'gender'      => 'nullable|string|max:30',
            'ssn_last4'   => 'nullable|string|max:11',
            'address'     => 'nullable|string|max:255',
            'county'      => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:20',
            'zip_code' => 'nullable|string|max:20',
            'preferred_language' => 'nullable|string|max:100',
            'needs_accommodations' => 'nullable',
            'caregiver_type'  => 'nullable|string|max:50',
            'relationship_to_client' => 'nullable|string|max:100',
            'prior_experience' => 'nullable',
            'years_experience' => 'nullable|string|max:20',
            'notes'           => 'nullable|string',
            'services'        => 'nullable|array',
            'client_id'       => 'nullable|exists:clients,id',
            'lives_with_client' => 'nullable',
            'hourly_wage'     => 'nullable|numeric',
            'pay_type'        => 'nullable|string|max:50',
            'pay_schedule'    => 'nullable|string|max:60',
            'w4_filing_status'=> 'nullable|string|max:60',
            'insurance_coverage' => 'nullable|string|max:120',
            'emergency_contact_name' => 'nullable|string|max:255',
            'emergency_contact_phone' => 'nullable|string|max:30',
            'emergency_contact_relationship' => 'nullable|string|max:100',
            'is_18_plus' => 'nullable',
            'is_work_eligible' => 'nullable',
            'has_background_check' => 'nullable',
            'how_recruited' => 'nullable|string|max:120',
            'onboarded_by' => 'nullable|string|max:120',
            'id_scan_image' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:10240'],
        ]);

        $liveIn = $request->boolean('lives_with_client');
        unset($validated['id_scan_image']);

        // Stamp the active location so the new profile stays visible under the
        // location filter and is findable by show()/update() (LocationScope).
        // Without this the redirect to caregivers.show 404s when a location is selected.
        $locationId = session('selected_location_id');

        $caregiver = Employee::create(array_merge($validated, [
            'position'             => 'Caregiver',
            'status'               => 'Pending onboarding',
            'onboarding_status'    => 'Pending onboarding',
            'organization_id'      => auth()->user()->organization_id ?? 1,
            'location_id'          => $locationId,
            'needs_accommodations' => $request->boolean('needs_accommodations'),
            'prior_experience'     => $request->boolean('prior_experience'),
            // Derived from date of birth when provided (single source of truth).
            'is_18_plus'           => ! empty($validated['date_of_birth'])
                                        ? \Carbon\Carbon::parse($validated['date_of_birth'])->age >= 18
                                        : $request->boolean('is_18_plus'),
            'is_work_eligible'     => $request->boolean('is_work_eligible'),
            'has_background_check' => $request->boolean('has_background_check'),
            'lives_with_client'    => $liveIn,
            'live_in'              => $liveIn,
            'evv_exempt'           => $liveIn,
            'application_signed_at'=> now(),
            'onboarded_by'         => $validated['onboarded_by'] ?? (auth()->user()->first_name ?? 'Front desk'),
            // Employment defaults (admin-configurable in Settings) seed a new
            // profile when the intake form didn't supply a value.
            'pay_type'             => $validated['pay_type'] ?? \App\Support\CaregiverEmploymentDefaults::payType(),
            'pay_schedule'         => $validated['pay_schedule'] ?? \App\Support\CaregiverEmploymentDefaults::paySchedule(),
            'hourly_wage'          => $validated['hourly_wage'] ?? \App\Support\CaregiverEmploymentDefaults::hourlyWage(),
            // Worker classification is the chart's canonical W-2/1099 field.
            // Derive it from the Pay Type so it isn't blank on the chart.
            'classification'       => \Illuminate\Support\Str::contains($validated['pay_type'] ?? \App\Support\CaregiverEmploymentDefaults::payType(), '1099')
                                        ? '1099 contractor' : 'W-2 employee',
        ]));

        // Forms details from the wizard (I-9, MSA-204, W-4, work history, bank, waiver) — Sep 2026.
        // The wizard's SSN box takes the full number: keep it encrypted for the state forms, show last 4.
        $fdExtra = ['application_details' => \App\Support\CaregiverApplication::clean($request->input('application', []))];
        $fdSsn = preg_replace('/\D/', '', (string) $request->input('ssn_last4'));
        if (strlen($fdSsn) === 9 && empty($caregiver->ssn_encrypted)) {
            $fdExtra['ssn_encrypted'] = $fdSsn;
            $fdExtra['ssn_last4'] = substr($fdSsn, -4);
        }
        $caregiver->update($fdExtra);

        // Kick off the four background checks on consent
        if ($request->boolean('has_background_check')) {
            foreach (\App\Support\BackgroundCheckTypes::TYPES as $type => $meta) {
                BackgroundCheck::create([
                    'organization_id' => $caregiver->organization_id,
                    'employee_id'     => $caregiver->id,
                    'type'            => $type,
                    'label'           => $meta['label'],
                    'cadence'         => $meta['cadence'],
                    'status'          => 'Enrolling',
                ]);
            }
        }

        // Assign the client if chosen
        if (!empty($validated['client_id'])) {
            CaregiverAssignment::create([
                'organization_id'  => $caregiver->organization_id,
                'employee_id'      => $caregiver->id,
                'client_id'        => $validated['client_id'],
                'relationship'     => $validated['relationship_to_client'] ?? null,
                'live_in'          => $liveIn,
                'evv_status'       => $liveIn ? 'Exempt (live-in)' : 'Active',
                'status'           => 'Active',
                'assigned_since'   => now(),
            ]);
            $caregiver->clients()->syncWithoutDetaching([$validated['client_id']]);
        }

        CaregiverNote::create([
            'organization_id' => $caregiver->organization_id,
            'employee_id'     => $caregiver->id,
            'author_name'     => auth()->user()->first_name . ' ' . auth()->user()->last_name,
            'author_role'     => 'Front desk',
            'author_type'     => 'human',
            'tag'             => 'Activity',
            'body'            => 'Application & policies signed; caregiver profile created (status: Pending onboarding).',
            'noted_at'        => now(),
        ]);

        $this->audit($caregiver, 'Record created', 'Caregiver profile', null, null,
            'Application signed · checks consent · status Pending onboarding', 'App (web)');

        // ID Photo agent path: Scan ID during create keeps the image; file it + set avatar.
        if ($request->hasFile('id_scan_image')) {
            $fullName = trim($caregiver->first_name.' '.$caregiver->last_name);
            app(\App\Services\DocumentStorageService::class)->storeIdScan(
                $request->file('id_scan_image'),
                $caregiver,
                'Front ID — '.$fullName,
            );
        }

        return redirect()->route('caregivers.show', $caregiver->id)
            ->with('success', 'Caregiver profile created. Status: Pending onboarding.');
    }

    /**
     * The 11-tab Caregiver Profile.
     */
    public function show($id)
    {
        $caregiver = $this->findCaregiver($id, [
            'assignments.client.careDetails',
            'backgroundChecks',
            'backgroundCheckRuns',
            'complianceForms.client',
            'payRecords',
            'communications',
            'caregiverNotes',
            'auditLogs',
            'documents' => fn ($q) => $q->select([
                'id', 'documentable_type', 'documentable_id', 'name', 'path', 'disk',
                'original_filename', 'type', 'category', 'folder', 'archived_at',
                'created_at', 'mime_type', 'file_size', 'verification_status', 'is_signed', 'expires_at',
            ])->orderByDesc('created_at'),
            'schedules.client',
            'clients.careDetails',
        ]);

        $assignment = $caregiver->assignments->firstWhere('status', 'Active') ?? $caregiver->assignments->first();
        $servedClient = $assignment?->client;
        $documentChecklist = app(\App\Services\DocumentChecklistService::class)->forCaregiver($caregiver);

        // Compliance tab: mirror the client compliance view, one block per client
        // this caregiver serves. Same monthly EVV visit-log + hours-vs-authorized
        // engine the client chart uses, so the numbers match exactly.
        $complianceMonth = null;
        if ($mParam = request('complianceMonth')) {
            try {
                $parsed = \Carbon\Carbon::createFromFormat('!Y-m', $mParam)->startOfMonth();
                $complianceMonth = $parsed->greaterThan(\Carbon\Carbon::now()->startOfMonth())
                    ? \Carbon\Carbon::now()->startOfMonth()
                    : $parsed;
            } catch (\Throwable $e) {
                $complianceMonth = null;
            }
        }
        $complianceSvc = app(\App\Services\ClientComplianceService::class);
        $caregiverCompliance = $caregiver->assignments
            ->map(fn ($a) => $a->client)
            ->filter()
            ->unique('id')
            ->values()
            ->map(fn ($client) => [
                'client' => $client,
                'data' => $complianceSvc->forClient($client, $client->currentAuthorization(), $complianceMonth),
                // Wellness / compliance calls logged against this client — the same
                // Communication log the client's own Compliance tab reads, so the
                // wellness call log stays in sync across both charts.
                'communications' => app(\App\Services\Communication\CommunicationProfileService::class)
                    ->presentersForClient($client),
            ])
            ->values();

        return view('pages.caregivers.show', [
            'caregiver'    => $caregiver,
            'assignment'   => $assignment,
            'servedClient' => $servedClient,
            'documentChecklist' => $documentChecklist,
            'caregiverCompliance' => $caregiverCompliance,
            'title'        => TabbedPageTitle::caregiver($caregiver->name, request('tab')),
        ]);
    }

    /**
     * Inline edits from the profile (Personal & Employment, etc.).
     */
    public function update(Request $request, $id)
    {
        $caregiver = $this->findCaregiver($id);

        $validated = $request->validate([
            'first_name' => 'sometimes|required|string|max:255',
            'last_name'  => 'sometimes|required|string|max:255',
            'email'      => 'nullable|email',
            'phone'      => 'nullable|string|max:30',
            'gender'     => 'nullable|string|max:30',
            'date_of_birth' => 'nullable|date',
            'address'    => 'nullable|string|max:255',
            'city'       => 'nullable|string|max:120',
            'state'      => 'nullable|string|max:60',
            'zip_code'   => 'nullable|string|max:20',
            'county'     => 'nullable|string|max:100',
            'preferred_language' => 'nullable|string|max:100',
            'hourly_wage'=> 'nullable|numeric',
            'pay_type'   => 'nullable|string|max:50',
            'pay_schedule' => 'nullable|string|max:60',
            'champs_association_date' => 'nullable|date',
            'w4_filing_status' => 'nullable|string|max:60',
            'insurance_coverage' => 'nullable|string|max:120',
            'caregiver_type' => 'nullable|string|max:50',
            'champs_provider_id' => 'nullable|string|max:60',
            'champs_status' => 'nullable|string|max:120',
            'milogin_user_id' => 'nullable|string|max:60',
            'milogin_password' => 'nullable|string|max:120',
            'ssn' => 'nullable|string|max:11',
            'emergency_contact_name' => 'nullable|string|max:255',
            'emergency_contact_phone' => 'nullable|string|max:30',
            'emergency_contact_relationship' => 'nullable|string|max:100',
            'emergency_contact_email' => 'nullable|email|max:255',
            'services' => 'nullable|array',
            // HR / employment (Personal › Employment)
            'classification' => 'nullable|string|max:60',
            'hire_date' => 'nullable|date',
            'npi' => 'nullable|string|max:20',
            'taxonomy_code' => 'nullable|string|max:20',
            // Pay setup (Pay & Payroll › Pay Setup — the financial home)
            'direct_deposit_last4' => 'nullable|string|max:8',
            'payroll_system' => 'nullable|string|max:80',
            'pay_eligibility_start' => 'nullable|date',
            'aw_employee_id' => 'nullable|string|max:60',
            // Onboarding / eligibility (Application & Onboarding)
            'how_recruited' => 'nullable|string|max:120',
            'onboarded_by' => 'nullable|string|max:120',
            'application_signed_at' => 'nullable|date',
            'activated_at' => 'nullable|date',
            'is_18_plus' => 'nullable|boolean',
            'is_work_eligible' => 'nullable|boolean',
            'has_background_check' => 'nullable|boolean',
        ]);

        // SSN — store only the digits, derive last 4, keep full value encrypted
        // (mirrors the client profile). A blank field leaves the stored SSN as-is.
        if (! empty($validated['ssn'])) {
            $ssnDigits = preg_replace('/\D/', '', $validated['ssn']);
            $validated['ssn_last4']     = strlen($ssnDigits) >= 4 ? substr($ssnDigits, -4) : $ssnDigits;
            $validated['ssn_encrypted'] = $ssnDigits;
        }
        unset($validated['ssn']);

        // MILogin password — encrypted at rest, masked in the UI. A blank field on
        // save must NOT wipe the stored password (the field renders empty by design).
        // Note: Laravel's ConvertEmptyStringsToNull middleware turns a blank field
        // into null before we get here, so treat null and '' the same.
        if (array_key_exists('milogin_password', $validated) && blank($validated['milogin_password'])) {
            unset($validated['milogin_password']);
        }

        $original = $caregiver->getOriginal();
        $caregiver->update($validated);

        // Audit any wage change explicitly (mirrors the mockup)
        if (array_key_exists('hourly_wage', $validated) && (float) $original['hourly_wage'] !== (float) $caregiver->hourly_wage) {
            $this->audit($caregiver, 'Field edited', 'Pay & Payroll › Hourly wage',
                '$' . number_format((float) $original['hourly_wage'], 2) . ' / hr',
                '$' . number_format((float) $caregiver->hourly_wage, 2) . ' / hr', null, 'App (web)');
        }

        // Generic field-edit audit so every profile change lands in the trail (the
        // wage is logged above with its dollar values; sensitive fields are noted
        // by name only, never their values).
        $trackedFields = [
            'first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'phone' => 'Phone',
            'gender' => 'Gender', 'date_of_birth' => 'Date of birth', 'address' => 'Address', 'city' => 'City',
            'state' => 'State', 'zip_code' => 'ZIP', 'county' => 'County', 'preferred_language' => 'Language',
            'pay_type' => 'Pay type', 'pay_schedule' => 'Pay schedule', 'champs_association_date' => 'CHAMPS association date',
            'w4_filing_status' => 'W-4 filing status', 'insurance_coverage' => 'Insurance', 'caregiver_type' => 'Caregiver type',
            'champs_provider_id' => 'CHAMPS provider ID', 'champs_status' => 'CHAMPS status', 'milogin_user_id' => 'MiLogin user ID',
            'classification' => 'Classification', 'hire_date' => 'Hire date', 'npi' => 'NPI', 'taxonomy_code' => 'Taxonomy code',
            'direct_deposit_last4' => 'Direct deposit', 'payroll_system' => 'Payroll system', 'pay_eligibility_start' => 'Pay eligibility start',
            'aw_employee_id' => 'AccountantsWorld ID', 'how_recruited' => 'How recruited', 'onboarded_by' => 'Onboarded by',
            'application_signed_at' => 'Application signed', 'activated_at' => 'Activated',
            'emergency_contact_name' => 'Emergency contact', 'emergency_contact_phone' => 'Emergency contact phone',
            'emergency_contact_relationship' => 'Emergency contact relationship', 'emergency_contact_email' => 'Emergency contact email',
        ];
        $changed = [];
        foreach ($trackedFields as $field => $label) {
            if (! array_key_exists($field, $validated)) {
                continue;
            }
            $oldVal = $original[$field] ?? null;
            $newVal = $caregiver->{$field};
            $oldStr = $oldVal instanceof \Carbon\Carbon ? $oldVal->toDateString() : (string) $oldVal;
            $newStr = $newVal instanceof \Carbon\Carbon ? $newVal->toDateString() : (string) $newVal;
            if ($oldStr !== $newStr) {
                $changed[] = $label;
            }
        }
        if (! empty($validated['ssn_encrypted'] ?? null)) {
            $changed[] = 'SSN';
        }
        if (array_key_exists('milogin_password', $validated)) {
            $changed[] = 'MiLogin password';
        }
        if (! empty($changed)) {
            $section = $request->input('section');
            $entity = 'Profile'.($section ? ' › '.\Illuminate\Support\Str::headline((string) $section) : '');
            $this->audit($caregiver, 'Field edited', $entity, null, implode(', ', $changed),
                count($changed).' field'.(count($changed) === 1 ? '' : 's').' updated', 'App (web)');
        }

        if ($request->wantsJson()) {
            return response()->json(['ok' => true, 'caregiver' => $caregiver]);
        }

        return redirect()->back()->with('success', 'Caregiver profile updated.');
    }

    /**
     * Change a caregiver's employment status. "Inactive" is used when someone is
     * no longer a caregiver at the agency — they drop off the default registry
     * list but stay on file (viewable via the Inactive filter). Reactivating
     * sets them back to Active.
     */
    public function updateStatus(Request $request, $id)
    {
        $caregiver = $this->findCaregiver($id);

        $validated = $request->validate([
            'status' => ['required', 'string', 'in:Active,Inactive,On Hold,On Leave'],
        ]);

        $before = $caregiver->status;
        $caregiver->update(['status' => $validated['status']]);

        $this->audit($caregiver, 'Status changed', 'Employment status',
            $before ?: '—', $validated['status'], null, 'App (web)');

        return redirect()->back()->with('success', 'Caregiver marked '.$validated['status'].'.');
    }

    /**
     * Add a second client assignment (Client Assignments tab).
     */
    public function storeAssignment(Request $request, $id, \App\Services\CaregiverAssignmentService $assignmentService)
    {
        $caregiver = $this->findCaregiver($id);

        $data = $request->validate([
            'client_id'         => 'required|exists:clients,id',
            'relationship'      => 'nullable|string|max:100',
            // Live-in follows the same exemption workflow as the client's Caregiver
            // tab — EVV is only exempt once the state exemption is Approved.
            'live_in_exemption' => 'nullable|string|in:Not exempt,Applied — pending,Approved,Denied',
            'assigned_since'    => 'nullable|date|before_or_equal:today',
        ]);

        $client = Client::findOrFail($data['client_id']);
        $clientName = trim($client->first_name.' '.$client->last_name);

        // Already this client's active caregiver? Nothing to do — avoid a duplicate row.
        $existingSame = CaregiverAssignment::where('client_id', $client->id)
            ->where('status', 'Active')->whereNull('ended_at')
            ->where('employee_id', $caregiver->id)->exists();
        if ($existingSame) {
            return redirect()->route('caregivers.show', ['id' => $caregiver->id, 'tab' => 'assignments'])
                ->with('warning', $caregiver->name.' is already '.$clientName.'’s active caregiver — no change made.');
        }

        // Heads-up if this replaces a DIFFERENT active caregiver on the client.
        $prior = CaregiverAssignment::where('client_id', $client->id)
            ->where('status', 'Active')->whereNull('ended_at')
            ->where('employee_id', '!=', $caregiver->id)
            ->with('employee')->first();

        $exemption = $data['live_in_exemption'] ?? 'Not exempt';
        $liveIn = strcasecmp($exemption, 'Not exempt') !== 0;

        // The service ends the client's prior active caregiver, mirrors EVV /
        // lives-with-caregiver back onto the client, and syncs the pivot — so both
        // the caregiver tab and the client tab stay in agreement.
        $assignmentService->assignToClient(
            $client,
            $caregiver->id,
            $data['relationship'] ?? null,
            $liveIn,
            $data['assigned_since'] ?? null,
            $exemption,
        );

        $this->audit($caregiver, 'Assignment added', 'Client Assignments', null,
            $client->first_name, null, 'App (web)');

        $msg = 'Client assignment added.';
        if ($prior && $prior->employee) {
            $msg .= ' Replaced '.trim($prior->employee->first_name.' '.$prior->employee->last_name).' as '.$clientName.'’s active caregiver.';
        }

        $bgWarning = app(\App\Services\BackgroundCheckStatus::class)->assignmentWarning($caregiver, $client->id);

        return redirect()->route('caregivers.show', ['id' => $caregiver->id, 'tab' => 'assignments'])
            ->with('success', $msg)
            ->with('warning', $bgWarning);
    }

    /**
     * End an active client assignment. Keeps the row in history (status Ended,
     * ended_at set) rather than deleting it, so the served-client record is
     * preserved for audit and payroll.
     */
    public function endAssignment(Request $request, $id, $assignmentId, \App\Services\CaregiverAssignmentService $assignmentService)
    {
        $caregiver = $this->findCaregiver($id);

        $assignment = CaregiverAssignment::where('employee_id', $caregiver->id)
            ->findOrFail($assignmentId);

        $data = $request->validate([
            'ended_at' => ['nullable', 'date'],
            'reason'   => ['nullable', 'string', 'max:255'],
        ]);

        $client = $assignment->client;

        // Single shared path — ends the assignment and syncs the client profile,
        // both audit trails, and the EVV mirror. Same code the client side calls.
        $assignmentService->endAssignment($assignment, $data['ended_at'] ?? null, $data['reason'] ?? null);

        $endedAt = ! empty($data['ended_at']) ? \Carbon\Carbon::parse($data['ended_at']) : now();

        return redirect()->route('caregivers.show', ['id' => $caregiver->id, 'tab' => 'assignments'])
            ->with('success', 'Assignment ended '.$endedAt->format('M j, Y').($client ? ' — '.trim($client->first_name.' '.$client->last_name).'’s profile updated.' : '.'));
    }

    /**
     * Record or order a background check on this caregiver. Mirrors the
     * client-side recorder but scoped directly to the caregiver, and files any
     * uploaded result document under Background Checks.
     */
    /** Statuses that represent a finished result and therefore require a report on file. */
    private const CHECK_FINALIZED = ['Clear', 'Flagged', 'On file', 'Exempted'];

    public function recordCheck(Request $request, $id)
    {
        $caregiver = $this->findCaregiver($id);

        // CHAMPS passes on a Provider ID (Ali, Sep 2026), so a CHAMPS "Clear"
        // needs the ID, and with the ID the portal screenshot is optional.
        $isChamps = $request->input('type') === 'CHAMPS';
        $champsClear = $isChamps && $request->input('status') === 'Clear';
        $needsReport = in_array($request->input('status'), self::CHECK_FINALIZED, true)
            && ! ($isChamps && filled($request->input('provider_id')));
        $data = $request->validate([
            'type' => ['required', 'in:'.implode(',', \App\Support\BackgroundCheckTypes::keys())],
            'status' => ['required', 'string', 'in:Clear,Enrolling,Submitted,Flagged,Exempted,On file'],
            'last_run' => ['nullable', 'date'],
            'next_due' => ['nullable', 'date'],
            'result' => ['nullable', 'string', 'max:160'],
            'note' => ['nullable', 'string', 'max:255'],
            'provider_id' => [$champsClear ? 'required' : 'nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9-]+$/'],
            'association_date' => ['nullable', 'date', 'before_or_equal:today'],
            'report' => [$needsReport ? 'required' : 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'back' => ['nullable', 'in:bc'],
        ], [
            'report.required' => 'A report file is required for a finished result ('.implode(', ', self::CHECK_FINALIZED).'). In-progress checks (Enrolling, Submitted) can be saved without one.',
            'provider_id.required' => 'Enter the CHAMPS Provider ID. A caregiver passes CHAMPS once the Provider ID is on file.',
            'provider_id.regex' => 'The CHAMPS Provider ID can only contain letters, numbers and dashes.',
            'association_date.before_or_equal' => 'The CHAMPS association date can\'t be in the future.',
        ]);

        $run = app(\App\Services\BackgroundCheckRecorder::class)->record($caregiver, $data, $request->file('report'));

        $this->audit($caregiver, 'Background check recorded', 'Background Checks', null,
            $data['type'].' · '.$data['status'].(! empty($data['provider_id']) && $isChamps ? ' · Provider ID '.$data['provider_id'] : ''), null, 'App (web)');

        $msg = $data['type'].' result recorded'.($run->report_document_id ? ' with report filed.' : '.');
        if ($isChamps && ! empty($data['provider_id'])) {
            $msg = 'CHAMPS Provider ID '.$data['provider_id'].' saved for '.trim($caregiver->first_name.' '.$caregiver->last_name)
                .(! empty($data['association_date']) ? ' · associated '.\Carbon\Carbon::parse($data['association_date'])->format('M j, Y') : '').'.';
        }

        if (($data['back'] ?? null) === 'bc') {
            return back()->with('success', $msg);
        }

        return redirect()->route('caregivers.show', ['id' => $caregiver->id, 'tab' => 'checks'])
            ->with('success', $msg);
    }

    /**
     * Review an open flag (possible match). "Not the same person" clears it;
     * "Same person" keeps the flag and puts the caregiver On Hold. Nothing is
     * put on hold until someone reviews — the decision, reviewer and time are
     * logged to Check History.
     */
    public function reviewFlag(Request $request, $id, $type)
    {
        $caregiver = $this->findCaregiver($id);

        if (! in_array($type, \App\Support\BackgroundCheckTypes::keys(), true)) {
            abort(404);
        }
        $label = \App\Support\BackgroundCheckTypes::label($type);

        $check = $caregiver->backgroundChecks()->where('type', $type)->first();
        if (! $check || $check->status !== 'Flagged') {
            return back()->with('warning', 'There is no open '.$label.' flag for this caregiver.');
        }

        $data = $request->validate([
            'decision' => ['required', 'in:clear,same'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        $who = auth()->user()?->name ?: 'Staff';
        $clear = $data['decision'] === 'clear';

        app(\App\Services\BackgroundCheckRecorder::class)->record($caregiver, [
            'type' => $type,
            'status' => $clear ? 'Clear' : 'Flagged',
            'last_run' => now()->toDateString(),
            'result' => $clear ? 'Flag reviewed: not the same person' : 'Flag reviewed: same person confirmed',
            'note' => 'Reviewed by '.$who.(! empty($data['note']) ? ' · '.$data['note'] : ''),
            'report_document_id' => $check->report_document_id,
        ], null, 'Flag review');

        $name = trim($caregiver->first_name.' '.$caregiver->last_name);
        if (! $clear && $caregiver->status !== 'On Hold') {
            $caregiver->forceFill(['status' => 'On Hold'])->save();
        }

        $this->audit($caregiver, 'Background check flag reviewed', 'Background Checks', null,
            $label.' · '.($clear ? 'not the same person' : 'same person — On Hold'), null, 'App (web)');

        return back()->with('success', $clear
            ? $label.' flag cleared for '.$name.': not the same person.'
            : $label.' flag confirmed for '.$name.'. '.$name.' is now On Hold.');
    }

    /** Edit one past history run manually, then re-sync the summary status. */
    public function updateCheckRun(Request $request, $id, $run)
    {
        $caregiver = $this->findCaregiver($id);
        $runRow = \App\Models\BackgroundCheckRun::where('employee_id', $caregiver->id)->findOrFail($run);

        $needsReport = in_array($request->input('status'), self::CHECK_FINALIZED, true) && ! $runRow->report_document_id;
        $data = $request->validate([
            'status'   => ['required', 'string', 'in:Clear,Enrolling,Submitted,Flagged,Exempted,On file'],
            'result'   => ['nullable', 'string', 'max:160'],
            'run_date' => ['nullable', 'date'],
            'next_due' => ['nullable', 'date'],
            'note'     => ['nullable', 'string', 'max:255'],
            'report'   => [$needsReport ? 'required' : 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ], [
            'report.required' => 'A report file is required for a finished result ('.implode(', ', self::CHECK_FINALIZED).').',
        ]);

        $editRunDate = $data['run_date'] ?? optional($runRow->run_date)->toDateString();
        $attrs = [
            'status'   => $data['status'],
            'result'   => $data['result'] ?? null,
            'run_date' => $editRunDate,
            'next_due' => $data['next_due']
                ?? optional(\App\Support\BackgroundCheckTypes::nextDue($runRow->type, $editRunDate))?->toDateString(),
            'note'     => $data['note'] ?? null,
        ];
        if ($request->hasFile('report')) {
            $doc = app(\App\Services\DocumentStorageService::class)->storeUploadedFile(
                $request->file('report'),
                $caregiver,
                $runRow->type.' report — '.trim($caregiver->first_name.' '.$caregiver->last_name).' · '.($data['run_date'] ?? $runRow->run_date),
                'Background Check',
            );
            $attrs['report_document_id'] = $doc->id;
        }
        $runRow->update($attrs);

        $this->syncCheckSummary($caregiver, $runRow->type);

        $this->audit($caregiver, 'Background check edited', 'Background Checks', null,
            $runRow->type.' · '.$data['status'], null, 'App (web)');

        return redirect()->route('caregivers.show', ['id' => $caregiver->id, 'tab' => 'checks'])
            ->with('success', 'History entry updated.');
    }

    /**
     * Manually trigger a fresh run of one screening for this caregiver.
     * SAM.gov / OIG LEIE run live against their API when connected; CHAMPS / ICHAT
     * (and any screening whose connection isn't configured) are logged as a queued
     * "Submitted" run for a human or AI agent to complete. Either way the run is
     * appended to Check History and the summary is re-synced — which also refreshes
     * the caregiver's card on every client chart they're assigned to.
     */
    public function triggerCheckRun(Request $request, $id, $type)
    {
        $caregiver = $this->findCaregiver($id);

        if (! in_array($type, \App\Support\BackgroundCheckTypes::keys(), true)) {
            abort(404);
        }

        $label  = \App\Support\BackgroundCheckTypes::label($type);
        $status = $this->performCheckRun($caregiver, $type);

        $this->audit($caregiver, 'Background check run triggered', 'Background Checks', null,
            $label.' · '.$status, null, 'App (web)');

        $flash = $status === 'Clear'
            ? $label.' ran clear.'
            : ($status === 'Flagged'
                ? $label.' returned a possible match — review the result.'
                : $label.' run triggered — queued for completion.');

        if ($request->input('back') === 'bc') {
            return back()->with('success', $flash);
        }

        return redirect()->route('caregivers.show', ['id' => $caregiver->id, 'tab' => 'checks'])
            ->with('success', $flash);
    }

    /**
     * Run (or queue) one screening for a caregiver: SAM.gov / OIG LEIE run live
     * against their API when connected, otherwise the run is logged as a queued
     * "Submitted" entry for a human/AI agent. Appends to Check History and re-syncs
     * the standing summary. Shared by the single trigger and the bulk monthly batch.
     */
    private function performCheckRun(Employee $caregiver, string $type, string $source = 'Triggered run'): string
    {
        $first   = (string) $caregiver->first_name;
        $last    = (string) $caregiver->last_name;
        $actor   = auth()->user()?->name ?: 'Staff';
        $runDate = now()->toDateString();

        // Defaults for a queued run (CHAMPS / ICHAT, or any screening not connected).
        $status = 'Submitted';
        $result = 'Run queued — to be completed via '.(\App\Support\BackgroundCheckTypes::get($type)['method'] ?? 'portal').'.';
        $runBy  = 'AI agent (queued)';

        if ($type === 'SAM') {
            $sam = app(\App\Services\Screening\SamGovClient::class);
            if ($sam->isConfigured()) {
                $res   = $sam->screen($first, $last);
                $runBy = 'SAM.gov API';
                if ($res['ok']) {
                    $status = $res['excluded'] ? 'Flagged' : 'Clear';
                    $result = $res['message'];
                } else {
                    $status = 'Submitted';
                    $result = $res['message'];
                }
            } else {
                $result = 'SAM.gov not connected — queued for an AI agent to run.';
            }
        } elseif ($type === 'OIG') {
            $oig = app(\App\Services\Screening\OigLeieService::class);
            if ($oig->isEnabled()) {
                $res   = $oig->screen($first, $last);
                $runBy = 'OIG LEIE API';
                if ($res['ok']) {
                    $status = $res['excluded'] ? 'Flagged' : 'Clear';
                    $result = $res['message'];
                } else {
                    $status = 'Submitted';
                    $result = $res['message'];
                }
            } else {
                $result = 'OIG LEIE screening is off — queued for an AI agent to run.';
            }
        }

        // Next-due (expiration) only applies once a run actually clears.
        $nextDue = in_array($status, ['Clear', 'On file'], true)
            ? optional(\App\Support\BackgroundCheckTypes::nextDue($type, $runDate))?->toDateString()
            : null;

        \App\Models\BackgroundCheckRun::create([
            'organization_id' => $caregiver->organization_id,
            'employee_id'     => $caregiver->id,
            'type'            => $type,
            'status'          => $status,
            'result'          => $result,
            'run_date'        => $runDate,
            'next_due'        => $nextDue,
            'run_by'          => $runBy,
            'source'          => $source,
            'note'            => ($source === 'Bulk monthly batch' ? 'Bulk-triggered by ' : 'Triggered by ').$actor,
        ]);

        $this->syncCheckSummary($caregiver, $type);

        return $status;
    }

    /**
     * Bulk-run the free monthly SAM.gov + OIG LEIE batch for the selected caregivers
     * from the agency-wide Background Checks page. Runs live where connected, queues
     * otherwise — same per-caregiver logic, one action instead of many.
     */
    public function bulkRunChecks(Request $request)
    {
        $this->authorize('viewAny', Employee::class);

        $data = $request->validate([
            'employee_ids'   => ['required', 'array', 'min:1'],
            'employee_ids.*' => ['integer'],
        ]);

        $caregivers = Employee::whereIn('id', array_values(array_unique($data['employee_ids'])))->get();
        foreach ($caregivers as $caregiver) {
            foreach (['SAM', 'OIG', 'NSOPW'] as $type) {
                $this->performCheckRun($caregiver, $type, 'Bulk monthly batch');
            }
            $this->audit($caregiver, 'Background check run triggered', 'Background Checks', null,
                'SAM + OIG + sex-offender registry monthly batch', null, 'App (web)');
        }

        $count = $caregivers->count();

        return back()->with('success', "Ran the monthly SAM.gov, OIG and sex-offender registry screening for {$count} caregiver".($count === 1 ? '' : 's').'. Results post to each caregiver as the screening completes.');
    }

    /**
     * Point the BackgroundCheck summary row at the most recent COMPLETED run for a
     * type. A triggered run that's still pending (Submitted / Enrolling) is logged
     * to history but does NOT change the standing status — the check keeps its
     * current result until the run actually completes (a report/result comes back).
     */
    private function syncCheckSummary(Employee $caregiver, string $type): void
    {
        $runs = \App\Models\BackgroundCheckRun::where('employee_id', $caregiver->id)
            ->where('type', $type)
            ->orderByDesc('run_date')->orderByDesc('id')
            ->get();
        if ($runs->isEmpty()) {
            return;
        }

        // Statuses that mean the run finished (carry a real result). Anything else
        // (Submitted / Enrolling) is an in-flight run that shouldn't move the status.
        $completed = ['Clear', 'Flagged', 'On file', 'Exempted'];
        $base = $runs->first(fn ($r) => in_array($r->status, $completed, true)) ?? $runs->first();

        $attrs = [
            'organization_id' => $caregiver->organization_id,
            'status'          => $base->status,
            'is_exempt'       => $base->status === 'Exempted',
            'result'          => $base->result,
            'last_run'        => $base->run_date,
            'next_due'        => $base->next_due,
            'approved_by'     => $base->run_by,
            'approved_at'     => in_array($base->status, ['Clear', 'On file', 'Exempted'], true) ? ($base->run_date ?: now()->toDateString()) : null,
        ];
        if ($base->report_document_id) {
            $attrs['report_document_id'] = $base->report_document_id;
        }

        BackgroundCheck::updateOrCreate(
            ['employee_id' => $caregiver->id, 'type' => $type],
            $attrs,
        );
    }

    /**
     * Add a note (Notes & Activity tab).
     */
    public function storeNote(Request $request, $id)
    {
        $caregiver = $this->findCaregiver($id);

        $data = $request->validate([
            'body' => 'required|string',
            'tag'  => 'nullable|string|max:40',
        ]);

        CaregiverNote::create([
            'organization_id' => $caregiver->organization_id,
            'employee_id'     => $caregiver->id,
            'author_name'     => trim((auth()->user()->first_name ?? '') . ' ' . (auth()->user()->last_name ?? '')) ?: 'Staff',
            'author_role'     => auth()->user()->role ?? 'Staff',
            'author_type'     => 'human',
            'tag'             => $data['tag'] ?? 'General',
            'body'            => $data['body'],
            'noted_at'        => now(),
        ]);

        return redirect()->route('caregivers.show', $caregiver->id)->with('success', 'Note added.');
    }

    /** Log a communication (call / SMS / email / note) on the caregiver record. */
    public function logCommunication(Request $request, $id)
    {
        $caregiver = $this->findCaregiver($id);

        $data = $request->validate([
            'channel'     => ['required', 'string', 'in:Call,SMS,Email,Note'],
            'direction'   => ['nullable', 'string', 'in:Inbound,Outbound'],
            'title'       => ['required', 'string', 'max:160'],
            'body'        => ['nullable', 'string', 'max:5000'],
            'occurred_on' => ['nullable', 'date'],
        ]);

        $when = ! empty($data['occurred_on']) ? \Carbon\Carbon::parse($data['occurred_on']) : now();

        \App\Models\CaregiverCommunication::create([
            'organization_id' => $caregiver->organization_id,
            'employee_id'     => $caregiver->id,
            'channel'         => $data['channel'],
            'direction'       => $data['direction'] ?? 'Outbound',
            'title'           => $data['title'],
            'body'            => $data['body'] ?? '',
            'tag'             => 'Staff',
            'meta'            => 'Logged by '.(auth()->user()->name ?? 'Staff'),
            'occurred_at'     => $when,
        ]);

        return redirect()->route('caregivers.show', ['id' => $caregiver->id, 'tab' => 'communications'])
            ->with('success', 'Communication logged.');
    }

    /** Redirect helper back to a caregiver's Apps & Access tab. */
    protected function backToAccess(int $caregiverId)
    {
        return redirect()->route('caregivers.show', ['id' => $caregiverId, 'tab' => 'access']);
    }

    /** Issue a mobile-app activation (invite) code for this caregiver. */
    public function generateAppCode($id)
    {
        $caregiver = $this->findCaregiver($id);
        $org = \App\Models\Organization::find($caregiver->organization_id)
            ?? app(\App\Services\AgencyIdentityService::class)->primaryOrganization();

        try {
            $code = app(\App\Services\CaregiverActivationCodeService::class)
                ->generate($org, $caregiver->id, auth()->user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->backToAccess($caregiver->id)->with('warning', collect($e->errors())->flatten()->first());
        }

        return $this->backToAccess($caregiver->id)->with('success',
            'Mobile-app access code generated: '.$code->code.' — expires '.optional($code->expires_at)->format('M j, Y').
            ($caregiver->email ? ' · invite staged to '.$caregiver->email : '').'. It emails automatically once SMTP is configured.');
    }

    /**
     * Accept a caregiver's payable hours for a client this period and queue a
     * Ready pay record for the batch. Payable is capped at the client's
     * authorized hours (over-clock never pays more); accept is only allowed once
     * compliance is cleared for the month (no mistakes) — the same gate payroll reads.
     */
    public function acceptPay(\Illuminate\Http\Request $request, $id)
    {
        $caregiver = $this->findCaregiver($id);
        $data = $request->validate(['client_id' => ['required', 'integer']]);

        $back = redirect()->route('caregivers.show', ['id' => $caregiver->id, 'tab' => 'pay']);

        // CHAMPS association is what legally lets the caregiver collect hours. If they
        // aren't associated yet, payroll cannot be accepted — same rule the header
        // alert ("Not CHAMPS-associated — cannot collect hours") states.
        if (! $caregiver->is_champs_associated) {
            return $back->with('warning', "Cannot accept payroll — {$caregiver->first_name} is not CHAMPS-associated yet, so hours cannot be collected. Add the CHAMPS association date on the Personal & Employment tab first.");
        }

        $client = \App\Models\Client::find($data['client_id']);
        if (! $client) {
            return $back->with('warning', 'Client not found.');
        }

        // Pay can only be accepted for a client this caregiver is (or was) assigned to —
        // stops a pay record landing on the wrong client's name.
        if (! $caregiver->assignments()->where('client_id', $client->id)->exists()) {
            return $back->with('warning', "{$client->first_name} {$client->last_name} is not one of {$caregiver->first_name}'s clients — payroll can't be accepted for them.");
        }

        $period = now()->startOfMonth();
        $periodKey = $period->format('Y-m');
        $periodLabel = $period->format('F Y');

        // Re-check the compliance gate server-side — never trust the button.
        $cd = app(\App\Services\ClientComplianceService::class)
            ->forClient($client, $client->currentAuthorization(), $period);

        if (empty($cd['payrollReady'])) {
            return $back->with('warning', "Cannot accept — compliance for {$client->first_name} is not cleared for {$periodLabel}. Complete it on the Compliance tab first.");
        }

        $authorized = $cd['authorizedHours'] ?? null;
        if ($authorized === null || (float) $authorized <= 0) {
            return $back->with('warning', "No authorized hours on file for {$client->first_name}.");
        }

        $rate = (float) ($caregiver->hourly_wage ?? 0);
        $payable = round((float) $authorized, 2);
        $gross = round($payable * $rate, 2);

        $record = \App\Models\PayRecord::firstOrNew([
            'employee_id' => $caregiver->id,
            'client_id'   => $client->id,
            'period_key'  => $periodKey,
        ]);

        if ($record->exists && $record->status === \App\Models\PayRecord::STATUS_PAID) {
            return $back->with('warning', "{$periodLabel} for {$client->first_name} is already paid.");
        }

        $events = is_array($record->lifecycle_events) ? $record->lifecycle_events : [];
        $events[] = [
            'label' => 'Accepted — authorized hours confirmed after compliance',
            'state' => 'ready',
            'at' => now()->toIso8601String(),
            'by' => auth()->user()->name ?? 'Staff',
        ];

        $record->forceFill([
            'organization_id' => $caregiver->organization_id,
            'employee_id' => $caregiver->id,
            'client_id' => $client->id,
            'period' => $periodLabel,
            'period_key' => $periodKey,
            'program_tag' => $client->program_label,
            'hours_source' => 'Authorized (accepted)',
            'hours' => $payable,
            'rate' => $rate,
            'gross' => $gross,
            'status' => \App\Models\PayRecord::STATUS_READY,
            'verified_at' => now(),
            'lifecycle_events' => $events,
        ])->save();

        $this->audit($caregiver, 'Payroll accepted', 'Pay & Payroll › '.trim($client->first_name.' '.$client->last_name),
            null, $payable.' hrs · $'.number_format($gross, 2),
            $periodLabel.' — queued Ready for the payroll batch (authorized-capped)', 'App (web)');

        return $back->with('success', "Accepted {$payable} hrs for {$client->first_name} {$client->last_name} ({$periodLabel}) — \$".number_format($gross, 2).' queued in the payroll batch.');
    }

    /** Re-issue (refresh + re-notify) a pending activation code. */
    public function resendAppCode($id, $code)
    {
        $caregiver = $this->findCaregiver($id);
        $record = \App\Models\CaregiverActivationCode::where('employee_id', $caregiver->id)->findOrFail($code);

        try {
            app(\App\Services\CaregiverActivationCodeService::class)->resend($record, auth()->user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->backToAccess($caregiver->id)->with('warning', collect($e->errors())->flatten()->first());
        }

        return $this->backToAccess($caregiver->id)->with('success',
            'Activation code re-issued'.($caregiver->email ? ' (staged to '.$caregiver->email.')' : '').'.');
    }

    /** Revoke a caregiver's app access code. */
    public function revokeAppCode($id, $code)
    {
        $caregiver = $this->findCaregiver($id);
        $record = \App\Models\CaregiverActivationCode::where('employee_id', $caregiver->id)->findOrFail($code);

        try {
            app(\App\Services\CaregiverActivationCodeService::class)->revoke($record, auth()->user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return $this->backToAccess($caregiver->id)->with('warning', collect($e->errors())->flatten()->first());
        }

        return $this->backToAccess($caregiver->id)->with('warning', 'Mobile-app access revoked for this caregiver.');
    }

    public function export()
    {
        $this->authorize('viewAny', Employee::class);

        return $this->registryExport->exportCaregivers();
    }

    public function exportAudit($id)
    {
        $caregiver = $this->findCaregiver($id);
        $this->authorize('view', $caregiver);

        return $this->registryExport->exportCaregiverAudit($caregiver);
    }

    public function exportAuditPdf($id)
    {
        $caregiver = $this->findCaregiver($id);
        $this->authorize('view', $caregiver);

        return $this->registryExport->exportCaregiverAuditPdf($caregiver);
    }

    private function audit($caregiver, $action, $entity, $before = null, $after = null, $detail = null, $source = 'App (web)')
    {
        CaregiverAuditLog::create([
            'organization_id' => $caregiver->organization_id,
            'employee_id'     => $caregiver->id,
            'actor_name'      => trim((auth()->user()->first_name ?? '') . ' ' . (auth()->user()->last_name ?? '')) ?: 'System',
            'actor_role'      => auth()->user()->role ?? 'Owner',
            'actor_type'      => 'human',
            'action'          => $action,
            'entity'          => $entity,
            'value_before'    => $before,
            'value_after'     => $after,
            'detail'          => $detail,
            'source'          => $source,
            'occurred_at'     => now(),
        ]);
    }

    /**
     * Resolve a caregiver by id without the session location filter (same pattern as ClientController).
     * Workflow-queue and cross-location links must still open the profile.
     */
    /**
     * Reveal the caregiver's full SSN (decrypted) for an authorized user.
     * Mirrors ClientController::revealSsn — gated by the viewCaregiver policy.
     */
    public function revealSsn($id)
    {
        $caregiver = $this->findCaregiver($id);

        try {
            $raw = (string) $caregiver->ssn_encrypted;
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

    /**
     * Reveal the caregiver's stored MILogin password (decrypted) for an
     * authorized user. Gated by the viewCaregiver policy.
     */
    public function revealMiloginPassword($id)
    {
        $caregiver = $this->findCaregiver($id);

        try {
            $pw = (string) $caregiver->milogin_password;
        } catch (\Throwable $e) {
            $pw = '';
        }

        return response()->json(['password' => $pw !== '' ? $pw : null]);
    }

    private function findCaregiver(int|string $id, array $with = []): Employee
    {
        $query = Employee::withoutGlobalScopes()
            ->where('position', 'Caregiver');

        if ($with !== []) {
            $query->with($with);
        }

        $caregiver = $query->findOrFail($id);

        $this->authorize('viewCaregiver', $caregiver);

        return $caregiver;
    }

    /**
     * Record the caregiver's monthly compliance / anti-fraud attestation.
     * Captures typed initials + explicit consent and stores a real, dated
     * signature. Works for an office user recording on the caregiver's behalf
     * today and, later, for the caregiver signing in-app (same endpoint).
     */
    public function recordAttestation(Request $request, $id)
    {
        $caregiver = $this->findCaregiver($id);

        $validated = $request->validate([
            'initials' => ['required', 'string', 'regex:/^[A-Za-z]{2,4}$/'],
            'consent'  => ['required', 'accepted'],
            'method'   => ['nullable', 'string', 'in:office,caregiver_app'],
        ], [
            'initials.regex' => 'Enter 2–4 letters for the initials.',
            'consent.accepted' => 'The attestation must be confirmed before it can be recorded.',
        ]);

        $initials = strtoupper($validated['initials']);

        $caregiver->update([
            'compliance_attestation' => [
                'signed_at' => now()->toIso8601String(),
                'initials'  => $initials,
                'signed_by' => optional($request->user())->name ?: 'Office',
                'method'    => $validated['method'] ?? 'office',
                'acks'      => $caregiver->complianceAttestationList(),
            ],
        ]);

        $this->audit($caregiver, 'Attestation signed', 'Compliance › Acknowledgments',
            'Awaiting signature', 'Signed · '.$initials, null, 'App (web)');

        return redirect()->back()->with('success', 'Attestation recorded — initialed '.$initials.'.');
    }

    /**
     * Scan a caregiver's ID: files it in their Documents (Intake & Identity) and,
     * when it's an image, sets it as their profile photo (item 1).
     */
    public function scanId(\Illuminate\Http\Request $request, $id)
    {
        $caregiver = $this->findCaregiver($id);

        $maxKb = (int) config('uploads.max_kilobytes', 10240);
        $request->validate([
            'first_name'        => 'nullable|string|max:255',
            'last_name'         => 'nullable|string|max:255',
            'front_id'          => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.$maxKb],
            'back_id'           => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.$maxKb],
            'existing_front_id' => 'nullable|integer',
            'existing_back_id'  => 'nullable|integer',
        ]);

        // Require at least one side (uploaded/photographed or picked from Documents).
        if (! $request->hasFile('front_id') && ! $request->hasFile('back_id')
            && ! $request->filled('existing_front_id') && ! $request->filled('existing_back_id')) {
            return redirect()->back()->with('error', 'Add a front or back ID — upload, take a photo, or pick from Documents.');
        }

        // Confirm/set the caregiver's name from the ID capture.
        $nameUpdate = [];
        if ($request->filled('first_name')) { $nameUpdate['first_name'] = $request->string('first_name'); }
        if ($request->filled('last_name'))  { $nameUpdate['last_name']  = $request->string('last_name'); }
        if ($nameUpdate) { $caregiver->update($nameUpdate); }
        $caregiver->refresh();

        $fullName = trim(($caregiver->first_name ?? '').' '.($caregiver->last_name ?? '')) ?: 'Caregiver';
        $svc = app(\App\Services\DocumentStorageService::class);
        $frontPhotoPath = null;

        // FRONT ID — upload/photo files a new document; otherwise tag an existing one
        // and derive the chart avatar from that file (image or PDF).
        if ($request->hasFile('front_id')) {
            [, $frontPhotoPath] = $svc->storeIdScan($request->file('front_id'), $caregiver, 'Front ID — '.$fullName);
        } elseif ($request->filled('existing_front_id')) {
            $doc = $caregiver->documents()->whereKey((int) $request->existing_front_id)->first();
            if ($doc) {
                $doc->update(['name' => 'Front ID — '.$fullName, 'type' => 'ID', 'category' => 'Intake & Identity']);
                $frontPhotoPath = $svc->applyProfilePhotoFromDocument($caregiver, $doc, overwrite: true);
            }
        }

        // BACK ID (filed only — never used as the profile photo).
        if ($request->hasFile('back_id')) {
            $svc->storeIdScan($request->file('back_id'), $caregiver, 'Back ID — '.$fullName, asProfilePhoto: false);
        } elseif ($request->filled('existing_back_id')) {
            $doc = $caregiver->documents()->whereKey((int) $request->existing_back_id)->first();
            if ($doc) {
                $doc->update(['name' => 'Back ID — '.$fullName, 'type' => 'ID', 'category' => 'Intake & Identity']);
            }
        }

        return redirect()->back()->with('success', 'ID saved to Documents'.($frontPhotoPath ? ' — profile photo updated.' : '.'));
    }

    /**
     * Update one onboarding/enrollment step's status (Pending / In progress /
     * Complete / N/A). Mirrors the client onboarding-step flow — per-step state
     * plus an append-only history log, both kept in the caregiver's metadata.
     */
    public function updateOnboardingStep(Request $request, $id)
    {
        $caregiver = $this->findCaregiver($id);

        $validated = $request->validate([
            'step_index' => 'required|integer|min:0|max:30',
            'status'     => 'required|in:pending,in_progress,complete,n_a',
            'note'       => 'nullable|string|max:255',
        ]);

        $labels = \App\Support\CaregiverOnboardingSteps::labels();
        $meta   = $caregiver->metadata ?? [];
        $steps  = $meta['onboarding_steps'] ?? [];
        $existing   = $steps[$validated['step_index']] ?? [];
        $fromStatus = $existing['status'] ?? null;

        $steps[$validated['step_index']] = [
            'status'     => $validated['status'],
            'note'       => $validated['note'] ?? ($existing['note'] ?? null),
            'date'       => now()->toDateString(),
            'changed_by' => auth()->user()?->name,
            'changed_at' => now()->toDateTimeString(),
        ];
        $meta['onboarding_steps'] = $steps;

        // Append-only history (newest first), so the panel shows what changed.
        if ($fromStatus !== $validated['status']) {
            $log = $meta['onboarding_step_log'] ?? [];
            array_unshift($log, [
                'step_label' => $labels[$validated['step_index']] ?? ('Step '.($validated['step_index'] + 1)),
                'from'       => $fromStatus,
                'to'         => $validated['status'],
                'by'         => auth()->user()?->name ?: 'Staff',
                'at'         => now()->format('M j, g:ia'),
            ]);
            $meta['onboarding_step_log'] = array_slice($log, 0, 60);
        }

        $caregiver->metadata = $meta;
        $caregiver->save();

        if ($fromStatus !== $validated['status']) {
            $stepLabel = $labels[$validated['step_index']] ?? ('Step '.($validated['step_index'] + 1));
            $this->audit($caregiver, 'Onboarding step updated', 'Application & Onboarding › '.$stepLabel,
                $fromStatus, $validated['status'], null, 'App (web)');
        }

        return response()->json([
            'success' => true,
            'steps'   => $steps,
            'log'     => $meta['onboarding_step_log'] ?? [],
        ]);
    }

    /**
     * File the signed Application & Policies. This is how "Application Signed"
     * gets set — scanning/uploading the document stamps the signed date, records
     * background-check consent (given via the signed application; overridable),
     * and marks the "Full Application & Policies Signed" onboarding step complete.
     */
    public function scanApplication(Request $request, $id)
    {
        $caregiver = $this->findCaregiver($id);

        $request->validate([
            'application' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:'.((int) config('uploads.max_kilobytes', 10240))],
            'signed_at'   => ['nullable', 'date'],
        ]);

        $signedAt = $request->input('signed_at') ?: now()->toDateString();

        app(\App\Services\DocumentStorageService::class)->storeUploadedFile(
            $request->file('application'),
            $caregiver,
            'Signed Application & Policies — '.trim($caregiver->first_name.' '.$caregiver->last_name),
            'Intake & Identity',
        );

        $caregiver->update([
            'application_signed_at' => $signedAt,
            // Consent is captured on the signed application; still overridable on
            // the Eligibility & Disclosures card.
            'has_background_check'  => true,
        ]);

        // Auto-complete the "Full Application & Policies Signed" onboarding step.
        $meta  = $caregiver->metadata ?? [];
        $steps = $meta['onboarding_steps'] ?? [];
        $labels = \App\Support\CaregiverOnboardingSteps::labels();
        $appStepIdx = array_search('Full Application & Policies Signed', $labels, true);
        if ($appStepIdx !== false && (($steps[$appStepIdx]['status'] ?? null) !== 'complete')) {
            $steps[$appStepIdx] = [
                'status'     => 'complete',
                'note'       => $steps[$appStepIdx]['note'] ?? null,
                'date'       => $signedAt,
                'changed_by' => auth()->user()?->name,
                'changed_at' => now()->toDateTimeString(),
            ];
            $meta['onboarding_steps'] = $steps;
            $log = $meta['onboarding_step_log'] ?? [];
            array_unshift($log, [
                'step_label' => 'Full Application & Policies Signed',
                'from'       => null,
                'to'         => 'complete',
                'by'         => auth()->user()?->name ?: 'Staff',
                'at'         => now()->format('M j, g:ia'),
            ]);
            $meta['onboarding_step_log'] = array_slice($log, 0, 60);
            $caregiver->metadata = $meta;
            $caregiver->save();
        }

        $this->audit($caregiver, 'Application scanned', 'Application & Onboarding', null,
            'Signed application filed · '.$signedAt, null, 'App (web)');

        return redirect()->route('caregivers.show', ['id' => $caregiver->id, 'tab' => 'onboarding'])
            ->with('success', 'Signed application filed — application marked signed and background-check consent recorded.');
    }

    /** Stream the caregiver's profile photo (authenticated; private to the agency). */
    public function photo($id)
    {
        $caregiver = $this->findCaregiver($id);

        $path = str_replace('\\', '/', (string) $caregiver->photo_path);
        abort_unless($path !== '' && \Illuminate\Support\Facades\Storage::disk('local')->exists($path), 404);

        return \Illuminate\Support\Facades\Storage::disk('local')->response($path);
    }
}