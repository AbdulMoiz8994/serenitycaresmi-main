<?php

/**
 * End-to-end coverage for Staff Feedback on the New Program + incomplete
 * migration walkthrough. Each test names the client requirement it locks in.
 */

use App\Models\CareDetail;
use App\Models\CaregiverAssignment;
use App\Models\Client;
use App\Models\Communication;
use App\Models\CoverageType;
use App\Models\Document;
use App\Models\Status;
use App\Models\User;
use App\Services\Intake\IntakeBoardService;
use App\Services\Intake\IntakeTrackerService;
use App\Support\DocumentChecklistItems;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Storage::fake('local');
});

function staffFeedbackOrgAdmin(): array
{
    $org = test()->createOrganization();
    $admin = test()->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);

    return [$org, $admin];
}

function pendingStatusId(): ?int
{
    return Status::firstOrCreate(
        ['entity_type' => 'Client', 'name' => 'Pending'],
        ['color' => '#94a3b8', 'sort_order' => 1]
    )->id;
}

// ─── 3. Reassessment Date unknown / TBD ──────────────────────────────────────

test('reassessment can be marked date unknown TBD without inventing a date', function () {
    [$org, $admin] = staffFeedbackOrgAdmin();
    $client = $this->createClient($org->id, ['reassessment_date' => now()->addMonths(2)->toDateString()]);

    $this->actingAsWithTwoFactor($admin)
        ->post(route('clients.reassessment-date.update', $client->id), [
            'reassessment_unknown' => '1',
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $client->refresh();
    expect($client->reassessment_unknown)->toBeTrue()
        ->and($client->reassessment_date)->toBeNull();
});

test('setting an exact reassessment date clears the TBD flag', function () {
    [$org, $admin] = staffFeedbackOrgAdmin();
    $client = $this->createClient($org->id, [
        'reassessment_date' => null,
        'reassessment_unknown' => true,
    ]);
    // ReassessmentScheduler writes calendar rows that require an employee_id.
    $employee = $this->createEmployee($org->id, ['position' => 'Caregiver']);
    CaregiverAssignment::create([
        'organization_id' => $org->id,
        'client_id' => $client->id,
        'employee_id' => $employee->id,
        'status' => 'Active',
        'assigned_since' => now()->subMonth(),
    ]);
    $date = now()->addMonths(3)->toDateString();

    $this->actingAsWithTwoFactor($admin)
        ->post(route('clients.reassessment-date.update', $client->id), [
            'reassessment_date' => $date,
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $client->refresh();
    expect($client->reassessment_unknown)->toBeFalse()
        ->and($client->reassessment_date?->toDateString())->toBe($date)
        ->and($client->reassessment_history)->not->toBeEmpty();
});

// ─── 2. Compliance recording upload + download ───────────────────────────────

test('logging a compliance call stores recording under Compliance Forms with downloadable doc id', function () {
    [$org, $admin] = staffFeedbackOrgAdmin();
    $dhs = CoverageType::firstOrCreate(['name' => 'DHS Home Help']);
    $client = $this->createClient($org->id, ['coverage_type_id' => $dhs->id]);
    $employee = $this->createEmployee($org->id, ['position' => 'Caregiver']);

    // Caregiver + covering auth so complianceBlockReason allows the log.
    CaregiverAssignment::create([
        'organization_id' => $org->id,
        'client_id' => $client->id,
        'employee_id' => $employee->id,
        'status' => 'Active',
        'assigned_since' => now()->subMonth(),
    ]);
    CareDetail::create([
        'organization_id' => $org->id,
        'client_id' => $client->id,
        'start_date' => now()->startOfMonth()->toDateString(),
        'end_date' => now()->addMonths(5)->toDateString(),
        'status' => CareDetail::STATUS_ACTIVE,
        'monthly_hours' => 40,
    ]);

    $audio = UploadedFile::fake()->create('call.mp3', 200, 'audio/mpeg');

    $this->actingAsWithTwoFactor($admin)
        ->post(route('clients.communications.log', $client->id), [
            'channel' => 'call',
            'direction' => 'outbound',
            'body' => 'Monthly compliance / wellness check completed. Client reports services received.',
            'occurred_on' => now()->toDateString(),
            'is_wellness' => 1,
            'recording' => $audio,
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $comm = Communication::where('related_type', Client::class)
        ->where('related_id', $client->id)
        ->latest('id')
        ->first();

    expect($comm)->not->toBeNull();
    $recId = $comm->metadata['recording_doc_id'] ?? null;
    expect($recId)->not->toBeNull();

    $doc = Document::findOrFail($recId);
    expect($doc->folder)->toBe('compliance')
        ->and($doc->category)->toBe('Wellness Call');

    Storage::disk('local')->assertExists($doc->path);

    $this->actingAsWithTwoFactor($admin)
        ->get(route('documents.download', $doc->id))
        ->assertOk();
});

// ─── 4. File uploads — archive wrong slot + auto On file ─────────────────────

test('staff can archive a wrong-slot upload and restore it', function () {
    [$org, $admin] = staffFeedbackOrgAdmin();
    $client = $this->createClient($org->id);
    $doc = $this->createDocument($org->id, $client, [
        'name' => 'Uploaded to wrong folder',
        'folder' => 'billing',
    ]);

    $this->actingAsWithTwoFactor($admin)
        ->post(route('documents.archive', $doc->id))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($doc->fresh()->archived_at)->not->toBeNull();

    $this->actingAsWithTwoFactor($admin)
        ->post(route('documents.restore', $doc->id))
        ->assertRedirect();

    expect($doc->fresh()->archived_at)->toBeNull();
});

test('uploading Client ID into Intake auto-ticks the ID checklist item', function () {
    [$org, $admin] = staffFeedbackOrgAdmin();
    $client = $this->createClient($org->id, ['document_checklist' => []]);

    $file = UploadedFile::fake()->create('Client-ID.pdf', 80, 'application/pdf');

    $this->actingAsWithTwoFactor($admin)
        ->post(route('documents.store'), [
            'documentable_type' => 'Client',
            'documentable_id' => $client->id,
            'name' => 'Client ID — Test Client',
            'category' => 'Intake & Identity',
            'type' => 'identity',
            'file' => $file,
        ])
        ->assertRedirect();

    $client->refresh();
    $key = DocumentChecklistItems::keyForDocument('Client ID — Test Client', 'identity', 'Intake & Identity');
    expect($key)->toBe('id')
        ->and(collect($client->document_checklist))->toContain('id');
});

test('uploading into Authorizations folder auto-ticks prior authorization checklist', function () {
    [$org, $admin] = staffFeedbackOrgAdmin();
    $client = $this->createClient($org->id, ['document_checklist' => []]);

    $file = UploadedFile::fake()->create('scan.pdf', 80, 'application/pdf');

    $this->actingAsWithTwoFactor($admin)
        ->post(route('documents.store'), [
            'documentable_type' => 'Client',
            'documentable_id' => $client->id,
            'name' => 'Scan upload',
            'category' => 'Authorizations',
            'file' => $file,
        ])
        ->assertRedirect();

    $client->refresh();
    expect(collect($client->document_checklist))->toContain('prior-authorization-letter');
});

test('uploading Time and Task into Authorizations ticks time-and-task checklist not prior auth', function () {
    [$org, $admin] = staffFeedbackOrgAdmin();
    $client = $this->createClient($org->id, ['document_checklist' => []]);

    $file = UploadedFile::fake()->create('sheet.pdf', 80, 'application/pdf');

    $this->actingAsWithTwoFactor($admin)
        ->post(route('documents.store'), [
            'documentable_type' => 'Client',
            'documentable_id' => $client->id,
            'name' => 'Abdul Time and Task Sheet',
            'category' => 'Authorizations',
            'file' => $file,
        ])
        ->assertRedirect();

    $client->refresh();
    expect(collect($client->document_checklist))->toContain('time-and-task-sheet')
        ->and(collect($client->document_checklist))->not->toContain('prior-authorization-letter');
});

// ─── 5. SSN last-4 on pending / call surfaces ────────────────────────────────

test('clients index payload includes ssn last4 next to pending clients', function () {
    [$org, $admin] = staffFeedbackOrgAdmin();
    $statusId = pendingStatusId();
    $this->createClient($org->id, [
        'first_name' => 'Pending',
        'last_name' => 'Caller',
        'status' => 'Pending',
        'status_id' => $statusId,
        'ssn_last4' => '2564',
    ]);

    // List is Alpine-driven from embedded JSON rows (Js::from HTML-escapes quotes).
    $html = $this->actingAsWithTwoFactor($admin)
        ->get(route('clients.index'))
        ->assertOk()
        ->getContent();

    // @js() HTML-escapes quotes as \u0022, so the payload looks like
    // \u0022ssn_last4\u0022:\u00222564\u0022 rather than "ssn_last4":"2564".
    expect($html)->toContain("SSN •••-••-' + r.ssn_last4")
        ->and($html)->toContain('ssn_last4')
        ->and($html)->toContain('2564');
});

test('intake board card exposes ssn last4 for DHS phone ID', function () {
    [$org] = staffFeedbackOrgAdmin();
    $statusId = pendingStatusId();
    $dhs = CoverageType::firstOrCreate(['name' => 'DHS Home Help']);
    $client = $this->createClient($org->id, [
        'first_name' => 'Dhs',
        'last_name' => 'Pending',
        'status' => 'Pending',
        'status_id' => $statusId,
        'coverage_type_id' => $dhs->id,
        'ssn_last4' => '7788',
        'county' => 'Wayne',
    ]);

    $card = app(IntakeBoardService::class)->cardFor($client);

    expect($card['ssn_last4'])->toBe('7788')
        ->and($card['name'])->toBe('Dhs Pending');
});

test('intake tracker rows expose ssn last4', function () {
    [$org] = staffFeedbackOrgAdmin();
    $statusId = pendingStatusId();
    $client = $this->createClient($org->id, [
        'first_name' => 'Track',
        'last_name' => 'Me',
        'status' => 'Pending',
        'status_id' => $statusId,
        'ssn_last4' => '1122',
    ]);

    $row = app(IntakeTrackerService::class)->rows(collect([$client]))->first();

    expect($row['ssn_last4'])->toBe('1122');
});

// ─── 6. Auth gap: PA on file but CareDetail missing ──────────────────────────

test('client chart shows Authorization not entered when PA PDF exists without CareDetail', function () {
    [$org, $admin] = staffFeedbackOrgAdmin();
    $client = $this->createClient($org->id, ['status' => 'Active']);
    $this->createDocument($org->id, $client, [
        'name' => 'Prior Authorization Letter — Test Client',
        'folder' => 'authorizations',
        'category' => 'Authorizations',
    ]);

    $this->actingAsWithTwoFactor($admin)
        ->get(route('clients.show', $client->id))
        ->assertOk()
        ->assertSee('Authorization not entered')
        ->assertSee('PA / Time & Task uploaded — open Program & Auth to create the care detail')
        ->assertSee('PDF uploaded — enter Care Detail')
        ->assertDontSee('No authorization on file');
});

test('client chart shows No authorization on file when neither CareDetail nor PA doc exists', function () {
    [$org, $admin] = staffFeedbackOrgAdmin();
    $client = $this->createClient($org->id, ['status' => 'Active']);

    $this->actingAsWithTwoFactor($admin)
        ->get(route('clients.show', $client->id))
        ->assertOk()
        ->assertSee('No authorization on file')
        ->assertDontSee('Authorization not entered');
});

// ─── 1. Time & Task parse endpoint ───────────────────────────────────────────

test('parse authorization endpoint accepts a DHS upload and reports AI reader status', function () {
    [$org, $admin] = staffFeedbackOrgAdmin();
    $dhs = CoverageType::firstOrCreate(['name' => 'DHS Home Help']);
    $client = $this->createClient($org->id, ['coverage_type_id' => $dhs->id]);

    // Mime validation requires a real PDF content-type; field extraction of
    // text-layer sheets is covered in Unit\StaffFeedback (parseDhs fixture).
    $upload = UploadedFile::fake()->create('time-and-task.pdf', 120, 'application/pdf');

    $this->actingAsWithTwoFactor($admin)
        ->postJson(route('clients.parse-authorization', $client->id), [
            'auth_document' => $upload,
        ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('program', 'DHS')
        ->assertJsonStructure(['ok', 'program', 'found', 'fields', 'ai_reader']);
});

// ─── Compliance UX copy on Visits & Compliance tab ───────────────────────────

test('compliance tab explains where to upload call recordings', function () {
    [$org, $admin] = staffFeedbackOrgAdmin();
    $client = $this->createClient($org->id);

    $this->actingAsWithTwoFactor($admin)
        ->get(route('clients.show', ['id' => $client->id, 'tab' => 'compliance']))
        ->assertOk()
        ->assertSee('Log compliance call')
        ->assertSee('Compliance Forms');
});

// ─── Reassessment UI exposes TBD control ─────────────────────────────────────

test('authorization tab exposes Date unknown TBD control', function () {
    [$org, $admin] = staffFeedbackOrgAdmin();
    $client = $this->createClient($org->id);

    $this->actingAsWithTwoFactor($admin)
        ->get(route('clients.show', ['id' => $client->id, 'tab' => 'authorization']))
        ->assertOk()
        ->assertSee('Date unknown / TBD');
});
