<?php

use App\Http\Middleware\EnsureAgentApiAccess;
use App\Models\AgentAction;
use App\Models\BackgroundCheck;
use App\Models\CaregiverAssignment;
use App\Models\CaregiverNote;
use App\Models\CoverageType;
use App\Models\User;
use App\Services\AgentApi\AgentActionApplier;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/ChampsTestHelpers.php';

// CHAMPS for the agents: DH-07 (champs_status) and DH-03 (provider_linkage) read real data, and the
// CHAMPS portal agent's reports become approval-gated proposals or notes — never a silent change.

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->org = $this->createOrganization();
    $this->agent = $this->createUser(User::ROLE_AI_AGENT, ['organization_id' => $this->org->id]);
    $this->dhs = CoverageType::create(['name' => 'DHS Home Help']);
    Sanctum::actingAs($this->agent, [EnsureAgentApiAccess::ABILITY_READ, EnsureAgentApiAccess::ABILITY_WRITE]);
});

test('champs_status maps each caregiver onto the values DH-07 branches on', function () {
    champsCaregiver($this->org->id, 'Jane', 'Done', ['champs_provider_id' => '6163203']);
    champsCaregiver($this->org->id, 'Tom', 'New');
    champsCaregiver($this->org->id, 'Sue', 'Pending', ['champs_application_id' => 'A-1001', 'champs_submitted_at' => '2026-09-20']);
    champsCaregiver($this->org->id, 'Deb', 'Denied', ['champs_status' => 'Denied']);
    $viaCheck = champsCaregiver($this->org->id, 'Rita', 'Review');
    BackgroundCheck::create(['organization_id' => $this->org->id, 'employee_id' => $viaCheck->id, 'type' => 'CHAMPS', 'status' => 'Submitted', 'last_run' => '2026-09-01']);
    $flagged = champsCaregiver($this->org->id, 'Fay', 'Flagged');
    BackgroundCheck::create(['organization_id' => $this->org->id, 'employee_id' => $flagged->id, 'type' => 'CHAMPS', 'status' => 'Flagged']);
    champsCaregiver($this->org->id, 'Gone', 'Away', ['status' => 'Terminated']);

    $rows = champsRows()->keyBy('caregiver_name');

    expect($rows)->toHaveCount(6)->and($rows->has('Gone Away'))->toBeFalse();
    expect($rows['Jane Done']['champs_status'])->toBe('active')->and($rows['Jane Done']['provider_id'])->toBe('6163203');
    expect($rows['Tom New']['champs_status'])->toBe('none')->and($rows['Tom New']['provider_id'])->toBe('');
    expect($rows['Sue Pending']['champs_status'])->toBe('submitted')
        ->and($rows['Sue Pending']['submitted_date'])->toBe('2026-09-20')
        ->and($rows['Sue Pending']['application_id'])->toBe('A-1001');
    expect($rows['Deb Denied']['champs_status'])->toBe('denied');
    expect($rows['Rita Review']['champs_status'])->toBe('submitted')->and($rows['Rita Review']['submitted_date'])->toBe('2026-09-01');
    expect($rows['Fay Flagged']['champs_status'])->toBe('denied');
});

test('champs_status stays inside the token organization and carries no credentials', function () {
    champsCaregiver($this->org->id, 'Mine', 'Own', ['milogin_password' => 'hunter2', 'champs_username' => 'mine.own', 'milogin_user_id' => 'mine.own']);
    $other = $this->createOrganization(['name' => 'Other Org']);
    champsCaregiver($other->id, 'Not', 'Mine');

    $response = $this->getJson('/api/software/v1/champs_status')->assertOk();

    expect($response->json('rows'))->toHaveCount(1);
    expect($response->getContent())->not->toContain('hunter2')->not->toContain('mine.own');
});

test('provider_linkage has one row per active assignment with both dates DH-03 needs', function () {
    $cg = champsCaregiver($this->org->id, 'Jane', 'Aide', ['champs_provider_id' => '6163203', 'champs_association_date' => '2026-06-01']);
    $client = $this->createClient($this->org->id, ['first_name' => 'John', 'last_name' => 'Client', 'coverage_type_id' => $this->dhs->id]);
    $ended = $this->createClient($this->org->id, ['first_name' => 'Old', 'last_name' => 'Case']);
    CaregiverAssignment::create(['organization_id' => $this->org->id, 'employee_id' => $cg->id, 'client_id' => $client->id, 'status' => 'Active', 'assigned_since' => '2026-05-15']);
    CaregiverAssignment::create(['organization_id' => $this->org->id, 'employee_id' => $cg->id, 'client_id' => $ended->id, 'status' => 'Ended', 'assigned_since' => '2025-01-01']);

    $rows = champsRows('provider_linkage');

    expect($rows)->toHaveCount(1);
    expect($rows[0])->toMatchArray([
        'caregiver_name' => 'Jane Aide', 'client_name' => 'John Client', 'program' => 'DHS Home Help',
        'provider_id' => '6163203', 'champs_association_date' => '2026-06-01', 'case_start_date' => '2026-05-15',
    ]);
});

test('a Provider ID report waits for approval, then updates the caregiver and the CHAMPS check', function () {
    $cg = champsCaregiver($this->org->id, 'Sue', 'Pending', ['champs_application_id' => 'A-1001', 'champs_status' => 'Submitted']);
    $check = BackgroundCheck::create(['organization_id' => $this->org->id, 'employee_id' => $cg->id, 'type' => 'CHAMPS', 'status' => 'Enrolling']);

    $this->postJson('/api/software/v1/champs_status', [
        'key' => 'Sue Pending', 'agent' => 'DH-06', 'provider_id' => '6163203', 'association_date' => '2026-10-02',
    ])->assertCreated()->assertJsonPath('outcome', 'pending_review');

    // Nothing is paid or billed on a Provider ID nobody approved.
    expect($cg->refresh()->champs_provider_id)->toBeNull();

    $reviewer = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $this->org->id, 'name' => 'Rae Viewer']);
    $result = app(AgentActionApplier::class)->approve(AgentAction::first(), $reviewer);

    expect($result->outcome)->toBe('applied')->and($result->reviewed_by)->toBe($reviewer->id);
    $cg->refresh();
    expect($cg->champs_provider_id)->toBe('6163203')
        ->and($cg->champs_status)->toBe('Active')
        ->and($cg->champs_association_date->toDateString())->toBe('2026-10-02');
    expect($check->refresh()->provider_id)->toBe('6163203')->and($check->status)->toBe('Clear');

    $note = CaregiverNote::where('employee_id', $cg->id)->latest('id')->first();
    expect($note->author_name)->toBe('Rae Viewer')
        ->and($note->body)->toContain('CHAMPS details updated after approval by Rae Viewer')->toContain('provider_id — → 6163203');
});

test('a report that changes nothing is only logged, and a malformed Provider ID is never proposed', function () {
    champsCaregiver($this->org->id, 'Jane', 'Done', ['champs_provider_id' => '6163203', 'champs_status' => 'Active']);

    $this->postJson('/api/software/v1/champs_status', ['key' => 'Jane Done', 'provider_id' => '6163203', 'champs_status' => 'active'])
        ->assertCreated()->assertJsonPath('outcome', 'recorded');

    $this->postJson('/api/software/v1/champs_status', ['key' => 'Jane Done', 'provider_id' => 'see screenshot'])
        ->assertCreated()->assertJsonPath('outcome', 'recorded');
    expect(AgentAction::latest('id')->first()->apply_error)->toContain('not a CHAMPS Provider ID');
});

test('a problem the agent cannot fix becomes a note on the caregiver', function () {
    $cg = champsCaregiver($this->org->id, 'Ann', 'Stuck');

    $this->postJson('/api/software/v1/champs_status', [
        'key' => 'Ann Stuck', 'agent' => 'DH-06', 'issue' => 'additional_information_required',
        'message' => 'Application requires additional information. Check the caregiver email.',
    ])->assertCreated()->assertJsonPath('outcome', 'applied');

    $note = CaregiverNote::where('employee_id', $cg->id)->first();
    expect($note->author_type)->toBe('agent')->and($note->tag)->toBe('Concern')
        ->and($note->body)->toBe('CHAMPS needs a person: additional information required — Application requires additional information. Check the caregiver email.');
});

test('an issue and a new application id give two notes, and the application id is kept at once', function () {
    $cg = champsCaregiver($this->org->id, 'Ann', 'Stuck');

    $this->postJson('/api/software/v1/champs_status', [
        'key' => 'Ann Stuck', 'issue' => 'ssn_already_registered', 'application_id' => 'A-2002', 'champs_status' => 'in_progress',
    ])->assertCreated()->assertJsonPath('outcome', 'applied');

    $cg->refresh();
    expect($cg->champs_application_id)->toBe('A-2002')->and($cg->champs_status)->toBe('In progress');
    expect(CaregiverNote::where('employee_id', $cg->id)->count())->toBe(2);
});

test('tracking details apply immediately but a Provider ID in the same report still waits for approval', function () {
    $cg = champsCaregiver($this->org->id, 'Sue', 'Pending');

    $this->postJson('/api/software/v1/champs_status', [
        'key' => 'Sue Pending', 'application_id' => 'A-1001', 'submitted_date' => '2026-10-02', 'provider_id' => '6163203',
    ])->assertCreated()->assertJsonPath('outcome', 'pending_review');

    $cg->refresh();
    expect($cg->champs_application_id)->toBe('A-1001')->and($cg->champs_submitted_at->toDateString())->toBe('2026-10-02');
    expect($cg->champs_provider_id)->toBeNull()->and($cg->champs_status)->not->toBe('Active');

    $reviewer = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $this->org->id]);
    $result = app(AgentActionApplier::class)->approve(AgentAction::first(), $reviewer);
    expect($result->outcome)->toBe('applied');
    expect($cg->refresh()->champs_provider_id)->toBe('6163203')->and($cg->champs_status)->toBe('Active');
});

test('re-sending the same tracking details changes nothing the second time', function () {
    $cg = champsCaregiver($this->org->id, 'Sue', 'Pending');
    $body = ['key' => 'Sue Pending', 'application_id' => 'A-1001', 'champs_status' => 'in_progress'];

    $this->postJson('/api/software/v1/champs_status', $body)->assertCreated()->assertJsonPath('outcome', 'applied');
    $this->postJson('/api/software/v1/champs_status', $body)->assertOk()->assertJsonPath('duplicate', true);
    expect(CaregiverNote::where('employee_id', $cg->id)->count())->toBe(1);
});

test('an application without a submitted date is in_progress, and the defaults mean not started', function () {
    champsCaregiver($this->org->id, 'Ina', 'Progress', ['champs_application_id' => 'A-1']);
    champsCaregiver($this->org->id, 'Pat', 'Default', ['champs_status' => 'Pending']);
    $enrolling = champsCaregiver($this->org->id, 'Ena', 'Enrolling');
    BackgroundCheck::create(['organization_id' => $this->org->id, 'employee_id' => $enrolling->id, 'type' => 'CHAMPS', 'status' => 'Enrolling']);

    $rows = champsRows()->keyBy('caregiver_name');

    expect($rows['Ina Progress']['champs_status'])->toBe('in_progress');
    expect($rows['Pat Default']['champs_status'])->toBe('none')->and($rows['Ena Enrolling']['champs_status'])->toBe('none');
});

test('an unknown or ambiguous caregiver name is never matched', function () {
    champsCaregiver($this->org->id, 'Sam', 'Lee');
    champsCaregiver($this->org->id, 'Sam', 'Lee');

    foreach (['Sam Lee', 'Nobody Here'] as $name) {
        $this->postJson('/api/software/v1/champs_status', ['key' => $name, 'provider_id' => '6163203'])
            ->assertCreated()->assertJsonPath('outcome', 'recorded');
    }
    expect(AgentAction::whereNotNull('apply_error')->count())->toBe(2);
});

test('approving a proposal that is already in the record fails safely', function () {
    $cg = champsCaregiver($this->org->id, 'Sue', 'Pending');
    $this->postJson('/api/software/v1/champs_status', ['key' => 'Sue Pending', 'provider_id' => '6163203'])->assertCreated();

    // Someone typed the same Provider ID in by hand before the proposal was reviewed.
    $cg->update(['champs_provider_id' => '6163203', 'champs_status' => 'Active']);

    $reviewer = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $this->org->id]);
    $failed = app(AgentActionApplier::class)->approve(AgentAction::first(), $reviewer);

    expect($failed->outcome)->toBe('failed')->and($failed->apply_error)->toContain('Nothing to change');
});
