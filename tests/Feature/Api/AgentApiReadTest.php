<?php

use App\Http\Middleware\EnsureAgentApiAccess;
use App\Models\AiAgent;
use App\Models\CareDetail;
use App\Models\Client;
use App\Models\ClientStatusHistory;
use App\Models\ComplianceForm;
use App\Models\CoverageType;
use App\Models\Schedule;
use App\Models\Status;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->org = $this->createOrganization();
    $this->agent = $this->createUser(User::ROLE_AI_AGENT, ['organization_id' => $this->org->id]);
    $this->dhs = CoverageType::create(['name' => 'DHS Home Help']);
    $this->mich = CoverageType::create(['name' => 'MICH ICO']);

    $this->asAgent = function (array $abilities = [EnsureAgentApiAccess::ABILITY_READ], ?User $user = null) {
        Sanctum::actingAs($user ?? $this->agent, $abilities);

        return $this;
    };
});

function agentClient(int $orgId, string $first, string $last, array $attrs = []): Client
{
    return test()->createClient($orgId, array_merge(['first_name' => $first, 'last_name' => $last], $attrs));
}

test('agent endpoints require authentication', function () {
    $this->getJson('/api/software/v1/clients')->assertUnauthorized();
});

test('only AI agent accounts can read the feed', function () {
    $caregiver = $this->createUser(User::ROLE_EMPLOYEE, ['organization_id' => $this->org->id]);
    Sanctum::actingAs($caregiver, ['*']);

    $this->getJson('/api/software/v1/clients')->assertForbidden();
});

test('a token without the read ability is refused', function () {
    ($this->asAgent)(['something-else']);

    $this->getJson('/api/software/v1/clients')->assertForbidden();
});

test('a paused agent record shuts the feed off', function () {
    AiAgent::create([
        'organization_id' => $this->org->id, 'slug' => 'orchestrator', 'name' => 'Orchestrator',
        'user_id' => $this->agent->id, 'is_enabled' => true, 'is_paused' => true,
    ]);
    ($this->asAgent)();

    $this->getJson('/api/software/v1/clients')->assertForbidden();
});

test('index lists the served tables with their columns', function () {
    ($this->asAgent)();

    $this->getJson('/api/software/v1')
        ->assertOk()
        ->assertJsonPath('tables.clients.1', 'client_name')
        ->assertJsonStructure(['tables' => ['authorizations', 'billing_periods', 'caregivers', 'caregivers_champs',
            'caregivers_ichat', 'champs_status', 'clients', 'compliance_forms', 'credentials', 'evv_visits', 'onhold', 'provider_linkage', 'reassessments']]);
});

test('unknown tables return 404 so the orchestrator falls back to its sample data', function () {
    ($this->asAgent)();

    $this->getJson('/api/software/v1/invoices')->assertNotFound();
});

test('an empty organization returns an empty row list, not an error', function () {
    ($this->asAgent)();

    $this->getJson('/api/software/v1/clients')
        ->assertOk()
        ->assertJsonPath('rows', [])
        ->assertJsonPath('meta.count', 0);
});

test('clients table matches the orchestrator contract and stays inside the organization', function () {
    $john = agentClient($this->org->id, 'John', 'Client', [
        'coverage_type_id' => $this->dhs->id, 'status' => 'Approved', 'eligibility_verified_date' => '2026-06-01',
        'ssn_last4' => '1234', 'dob' => '1950-01-01',
    ]);
    agentClient($this->org->id, 'Lisa', 'Client', ['status' => 'Active']);
    $other = $this->createOrganization(['name' => 'Other Org']);
    agentClient($other->id, 'Leaked', 'Person', ['coverage_type_id' => $this->dhs->id]);

    ($this->asAgent)();
    $res = $this->getJson('/api/software/v1/clients')->assertOk();

    $res->assertJsonCount(2, 'rows')
        ->assertJsonPath('meta.count', 2)
        ->assertJsonPath('rows.0.client_id', $john->id)
        ->assertJsonPath('rows.0.client_name', 'John Client')
        ->assertJsonPath('rows.0.status', 'Approved')
        ->assertJsonPath('rows.0.program', 'DHS Home Help')
        ->assertJsonPath('rows.0.eligibility_verified', 'yes')
        ->assertJsonPath('rows.0.intake_docs_complete', 'no')
        ->assertJsonPath('rows.1.eligibility_verified', 'no')
        ->assertJsonPath('rows.1.program', '');

    expect($res->getContent())->not->toContain('Leaked')->not->toContain('1234')->not->toContain('1950');
});

test('onhold returns only clients on hold, with the date and reason they went on hold', function () {
    $onHold = Status::create(['name' => 'On Hold', 'entity_type' => 'client']);
    $held = agentClient($this->org->id, 'Mary', 'Client', ['coverage_type_id' => $this->mich->id, 'status_id' => $onHold->id]);
    ClientStatusHistory::create([
        'client_id' => $held->id, 'from_status' => 'Active', 'to_status' => 'On Hold',
        'effective_date' => '2026-06-05', 'reason' => 'missing medical needs form',
    ]);
    agentClient($this->org->id, 'Robert', 'Client', ['status' => 'Active']);

    ($this->asAgent)();
    $this->getJson('/api/software/v1/onhold')
        ->assertOk()
        ->assertJsonCount(1, 'rows')
        ->assertJsonPath('rows.0.client_name', 'Mary Client')
        ->assertJsonPath('rows.0.program', 'MICH ICO')
        ->assertJsonPath('rows.0.status', 'On Hold')
        ->assertJsonPath('rows.0.on_hold_since', '2026-06-05')
        ->assertJsonPath('rows.0.reason', 'missing medical needs form');
});

test('authorizations carry dates, units and the plan', function () {
    $paul = agentClient($this->org->id, 'Paul', 'Ford', [
        'coverage_type_id' => $this->mich->id, 'member_id' => 'M-77', 'mco_name' => 'Meridian',
    ]);
    CareDetail::withoutGlobalScopes()->create([
        'organization_id' => $this->org->id, 'client_id' => $paul->id, 'billing_code' => 'T1019',
        'start_date' => '2026-06-15', 'end_date' => '2026-12-15', 'total_units' => 480, 'units_used' => 120, 'status' => 'Active',
    ]);

    ($this->asAgent)();
    $this->getJson('/api/software/v1/authorizations')
        ->assertOk()
        ->assertJsonCount(1, 'rows')
        ->assertJsonPath('rows.0.client_name', 'Paul Ford')
        ->assertJsonPath('rows.0.program', 'MICH ICO')
        ->assertJsonPath('rows.0.pa_start', '2026-06-15')
        ->assertJsonPath('rows.0.pa_end', '2026-12-15')
        ->assertJsonPath('rows.0.service_code', 'T1019')
        ->assertJsonPath('rows.0.member_id', 'M-77')
        ->assertJsonPath('rows.0.health_plan', 'Meridian')
        ->assertJsonPath('rows.0.units_authorized', 480)
        ->assertJsonPath('rows.0.units_used', 120);
});

test('DHS authorizations carry no PA dates and the 6-month reassessment is served separately', function () {
    $george = agentClient($this->org->id, 'George', 'Haddad', ['coverage_type_id' => $this->dhs->id]);
    CareDetail::withoutGlobalScopes()->create([
        'organization_id' => $this->org->id, 'client_id' => $george->id, 'billing_code' => 'T1019',
        'start_date' => '2026-01-01', 'end_date' => '2026-06-30', 'status' => 'Active',
    ]);
    // An older authorization for the same client must not produce a second reassessment row.
    CareDetail::withoutGlobalScopes()->create([
        'organization_id' => $this->org->id, 'client_id' => $george->id,
        'start_date' => '2025-07-01', 'end_date' => '2025-12-31', 'status' => 'Expired',
    ]);
    $paul = agentClient($this->org->id, 'Paul', 'Ford', ['coverage_type_id' => $this->mich->id]);
    CareDetail::withoutGlobalScopes()->create([
        'organization_id' => $this->org->id, 'client_id' => $paul->id,
        'start_date' => '2026-06-15', 'end_date' => '2026-12-15', 'status' => 'Active',
    ]);

    ($this->asAgent)();
    $rows = collect($this->getJson('/api/software/v1/authorizations')->assertOk()->json('rows'))->keyBy('client_name');

    // Past 6-month date must not be readable as an expired PA (agents: past pa_end => URGENT + billing HOLD).
    expect($rows['George Haddad']['pa_start'])->toBe('')
        ->and($rows['George Haddad']['pa_end'])->toBe('')
        ->and($rows['George Haddad']['approval_date'])->not->toBe('')
        ->and($rows['Paul Ford']['pa_end'])->toBe('2026-12-15');

    $this->getJson('/api/software/v1/reassessments')
        ->assertOk()
        ->assertJsonCount(1, 'rows')
        ->assertJsonPath('rows.0.client_name', 'George Haddad')
        ->assertJsonPath('rows.0.last_assessment_date', '2026-01-01')
        ->assertJsonPath('rows.0.reassessment_due', '2026-06-30');
});

test('caregivers_champs and caregivers_ichat come from background checks and documents', function () {
    $cg = $this->createEmployee($this->org->id, ['first_name' => 'Alex', 'last_name' => 'Carter', 'position' => 'Caregiver', 'champs_provider_id' => 'PRV-9']);
    $new = $this->createEmployee($this->org->id, ['first_name' => 'New', 'last_name' => 'Hire', 'position' => 'Caregiver']);
    \App\Models\BackgroundCheck::create(['organization_id' => $this->org->id, 'employee_id' => $cg->id, 'type' => 'CHAMPS', 'provider_id' => 'PRV-1', 'last_run' => '2026-05-10']);
    \App\Models\BackgroundCheck::create(['organization_id' => $this->org->id, 'employee_id' => $cg->id, 'type' => 'ICHAT', 'last_run' => '2026-04-01']);
    $this->createDocument($this->org->id, $cg, ['name' => 'ICHAT result']);

    ($this->asAgent)();
    $champs = collect($this->getJson('/api/software/v1/caregivers_champs')->assertOk()->assertJsonCount(2, 'rows')->json('rows'))->keyBy('caregiver_name');
    expect($champs['Alex Carter']['champs_provider_id'])->toBe('PRV-1')   // the check row wins over the profile field
        ->and($champs['Alex Carter']['champs_checked_date'])->toBe('2026-05-10')
        ->and($champs['New Hire']['champs_provider_id'])->toBe('');

    $ichat = collect($this->getJson('/api/software/v1/caregivers_ichat')->assertOk()->json('rows'))->keyBy('caregiver_name');
    expect($ichat['Alex Carter'])->toMatchArray(['active' => 'yes', 'ichat_last_date' => '2026-04-01', 'ichat_pdf_on_file' => 'yes'])
        ->and($ichat['New Hire'])->toMatchArray(['ichat_last_date' => '', 'ichat_pdf_on_file' => 'no']);
});

test('compliance_forms only reports a received date once the form is submitted', function () {
    $client = agentClient($this->org->id, 'John', 'Client', ['coverage_type_id' => $this->dhs->id]);
    $cg = $this->createEmployee($this->org->id, ['position' => 'Caregiver']);
    $period = now()->subMonth()->format('Y-m');

    ComplianceForm::create([
        'organization_id' => $this->org->id, 'employee_id' => $cg->id, 'client_id' => $client->id,
        'period' => $period, 'status' => ComplianceForm::STATUS_SUBMITTED, 'submitted_at' => now()->subMonth()->startOfMonth()->addDays(7),
    ]);
    $lisa = agentClient($this->org->id, 'Lisa', 'Client', ['coverage_type_id' => $this->dhs->id]);
    ComplianceForm::create([
        'organization_id' => $this->org->id, 'employee_id' => $cg->id, 'client_id' => $lisa->id,
        'period' => $period, 'status' => ComplianceForm::STATUS_DUE,
    ]);

    ($this->asAgent)();
    $res = $this->getJson('/api/software/v1/compliance_forms')->assertOk()->assertJsonCount(2, 'rows');

    $rows = collect($res->json('rows'))->keyBy('client_name');
    expect($rows['John Client']['form_received_date'])->toBe(now()->subMonth()->startOfMonth()->addDays(7)->toDateString())
        ->and($rows['John Client']['due_day'])->toBe(10)
        ->and($rows['John Client']['period'])->toBe($period)
        ->and($rows['Lisa Client']['form_received_date'])->toBe('');
});

test('caregivers lists only caregivers with their active client', function () {
    $client = agentClient($this->org->id, 'John', 'Client');
    $cg = $this->createEmployee($this->org->id, ['first_name' => 'Alex', 'last_name' => 'Carter', 'position' => 'Caregiver', 'hire_date' => '2025-07-01']);
    $this->createEmployee($this->org->id, ['first_name' => 'Office', 'last_name' => 'Admin', 'position' => 'Administrator']);
    \App\Models\CaregiverAssignment::create(['organization_id' => $this->org->id, 'employee_id' => $cg->id, 'client_id' => $client->id, 'status' => 'Active', 'assigned_since' => '2025-07-01']);

    ($this->asAgent)();
    $this->getJson('/api/software/v1/caregivers')
        ->assertOk()
        ->assertJsonCount(1, 'rows')
        ->assertJsonPath('rows.0.caregiver_name', 'Alex Carter')
        ->assertJsonPath('rows.0.active', 'yes')
        ->assertJsonPath('rows.0.assigned_client', 'John Client')
        ->assertJsonPath('rows.0.start_date', '2025-07-01');
});

test('credentials derive expiry dates and onboarding flags from uploaded documents', function () {
    $cg = $this->createEmployee($this->org->id, ['first_name' => 'Jane', 'last_name' => 'Testcaregiver', 'position' => 'Caregiver']);
    $this->createDocument($this->org->id, $cg, ['name' => 'TB test result', 'expires_at' => '2026-05-01']);
    $this->createDocument($this->org->id, $cg, ['name' => 'TB test 2026', 'expires_at' => '2027-05-01']);
    $this->createDocument($this->org->id, $cg, ['name' => 'CPR card', 'expires_at' => '2026-07-15']);
    $this->createDocument($this->org->id, $cg, ['name' => 'I-9 form']);
    $this->createDocument($this->org->id, $cg, ['name' => 'Outbound letter', 'expires_at' => '2030-01-01']);

    ($this->asAgent)();
    $this->getJson('/api/software/v1/credentials')
        ->assertOk()
        ->assertJsonCount(1, 'rows')
        ->assertJsonPath('rows.0.first_name', 'Jane')
        ->assertJsonPath('rows.0.last_name', 'Testcaregiver')
        ->assertJsonPath('rows.0.tb_test_expiry', '2027-05-01')   // latest TB document wins
        ->assertJsonPath('rows.0.cpr_expiry', '2026-07-15')
        ->assertJsonPath('rows.0.annual_training_expiry', '')
        ->assertJsonPath('rows.0.license_expiry', '')             // "Outbound" must not match TB
        ->assertJsonPath('rows.0.onboarding_i9', 'yes')
        ->assertJsonPath('rows.0.onboarding_direct_deposit', 'no');
});

test('evv_visits reports clock times, live-in exemption and failed EVV checks', function () {
    $client = agentClient($this->org->id, 'John', 'Client', ['coverage_type_id' => $this->dhs->id]);
    $liveIn = agentClient($this->org->id, 'Liv', 'Lane', [
        'coverage_type_id' => $this->dhs->id, 'lives_with_caregiver' => true, 'live_in_exemption_status' => 'Approved',
    ]);
    $cg = $this->createEmployee($this->org->id, ['first_name' => 'Cara', 'last_name' => 'Aide', 'position' => 'Caregiver']);
    $day = now()->subDays(2)->toDateString();

    $this->createSchedule($this->org->id, $client->id, $cg->id, [
        'date' => $day, 'start_time' => '08:00:00', 'end_time' => '12:00:00',
        'actual_clock_in' => "$day 08:01:00", 'actual_clock_out' => "$day 12:00:00",
        'status' => Schedule::STATUS_COMPLETED, 'evv_status' => false,
    ]);
    $this->createSchedule($this->org->id, $client->id, $cg->id, [
        'date' => now()->subDay()->toDateString(), 'actual_clock_in' => now()->subDay()->toDateString().' 09:00:00',
        'status' => Schedule::STATUS_CLOCKED_IN,
    ]);
    $this->createSchedule($this->org->id, $liveIn->id, $cg->id, ['date' => $day]);
    $this->createSchedule($this->org->id, $client->id, $cg->id, ['date' => $day, 'status' => Schedule::STATUS_CANCELLED]);
    $this->createSchedule($this->org->id, $client->id, $cg->id, ['date' => now()->subDays(90)->toDateString()]);

    ($this->asAgent)();
    $res = $this->getJson('/api/software/v1/evv_visits')->assertOk()->assertJsonCount(3, 'rows');
    $rows = collect($res->json('rows'));

    $done = $rows->firstWhere('clock_out', '12:00');
    expect($done)->toMatchArray([
        'caregiver_name' => 'Cara Aide', 'client_name' => 'John Client', 'program' => 'DHS Home Help',
        'visit_date' => $day, 'scheduled_hours' => 4, 'clock_in' => '08:01', 'exception_type' => 'schedule_mismatch',
        'live_in' => 'no',
    ]);

    $open = $rows->firstWhere('clock_in', '09:00');
    expect($open['clock_out'])->toBe('')->and($open['exception_type'])->toBe('');

    $live = $rows->firstWhere('client_name', 'Liv Lane');
    expect($live['live_in'])->toBe('yes')->and($live['exemption_approved'])->toBe('yes');
});

test('billing_periods rolls visits up per client and month', function () {
    $client = agentClient($this->org->id, 'John', 'Client', [
        'coverage_type_id' => $this->dhs->id, 'billing_rate' => 27, 'mco_name' => 'DHS',
    ]);
    $cg = $this->createEmployee($this->org->id, ['position' => 'Caregiver']);
    $month = now()->subMonth();
    $period = $month->format('Y-m');

    foreach ([[1, true, 4.0], [2, true, 4.0], [3, false, 2.0]] as [$d, $evv, $hours]) {
        $this->createSchedule($this->org->id, $client->id, $cg->id, [
            'date' => $month->copy()->startOfMonth()->addDays($d)->toDateString(),
            'status' => Schedule::STATUS_COMPLETED, 'total_hours' => $hours, 'evv_status' => $evv,
        ]);
    }
    ComplianceForm::create([
        'organization_id' => $this->org->id, 'employee_id' => $cg->id, 'client_id' => $client->id,
        'period' => $period, 'status' => ComplianceForm::STATUS_VERIFIED,
    ]);

    ($this->asAgent)();
    $this->getJson('/api/software/v1/billing_periods')
        ->assertOk()
        ->assertJsonCount(1, 'rows')
        ->assertJsonPath('rows.0.client_name', 'John Client')
        ->assertJsonPath('rows.0.program', 'DHS Home Help')
        ->assertJsonPath('rows.0.period', $period)
        ->assertJsonPath('rows.0.services_provided', 'yes')
        ->assertJsonPath('rows.0.compliance_call_verified', 'yes')
        ->assertJsonPath('rows.0.evv_pct', 67)
        ->assertJsonPath('rows.0.verified_hours', fn ($v) => (float) $v === 10.0)
        ->assertJsonPath('rows.0.payer', 'DHS');
});

test('the agent record scope narrows what the token can see', function () {
    $dhsClient = agentClient($this->org->id, 'John', 'Client', ['coverage_type_id' => $this->dhs->id]);
    $michClient = agentClient($this->org->id, 'Mary', 'Client', ['coverage_type_id' => $this->mich->id]);
    CareDetail::withoutGlobalScopes()->create(['organization_id' => $this->org->id, 'client_id' => $michClient->id, 'start_date' => '2026-06-01', 'end_date' => '2026-12-01']);

    AiAgent::create([
        'organization_id' => $this->org->id, 'slug' => 'orchestrator', 'name' => 'Orchestrator', 'user_id' => $this->agent->id,
        'is_enabled' => true, 'is_paused' => false, 'scope_programs' => ['DHS'],
    ]);

    ($this->asAgent)();
    $this->getJson('/api/software/v1/clients')->assertOk()->assertJsonCount(1, 'rows')->assertJsonPath('rows.0.client_id', $dhsClient->id);
    $this->getJson('/api/software/v1/authorizations')->assertOk()->assertJsonCount(0, 'rows');
});

// ───────────────────────── write-back ─────────────────────────

test('a read-only token cannot write', function () {
    ($this->asAgent)([EnsureAgentApiAccess::ABILITY_READ]);

    $this->postJson('/api/software/v1/authorizations', ['key' => 'C-1'])->assertForbidden();
});

test('writes to unknown tables are refused and need a key', function () {
    ($this->asAgent)([EnsureAgentApiAccess::ABILITY_WRITE]);

    $this->postJson('/api/software/v1/payroll_batch', ['key' => 'x'])->assertNotFound();
    $this->postJson('/api/software/v1/authorizations', ['status' => 'EXPIRING'])->assertStatus(422);
});

test('a plain write is only logged and never touches the client record', function () {
    $client = agentClient($this->org->id, 'John', 'Client', ['status' => 'Active']);
    ($this->asAgent)([EnsureAgentApiAccess::ABILITY_WRITE]);

    $this->postJson('/api/software/v1/clients', ['key' => (string) $client->id, 'status' => 'Closed', 'next_action' => 'call family'])
        ->assertCreated()
        ->assertJsonPath('outcome', 'recorded')
        ->assertJsonPath('duplicate', false);

    expect(\App\Models\AgentAction::count())->toBe(1);
    $action = \App\Models\AgentAction::first();
    expect($action->table_name)->toBe('clients')
        ->and($action->record_key)->toBe((string) $client->id)
        ->and($action->organization_id)->toBe($this->org->id)
        ->and($action->user_id)->toBe($this->agent->id)
        ->and($action->fields)->toMatchArray(['status' => 'Closed', 'next_action' => 'call family']);
    // The agent's "Closed" is only a recommendation; the real client is untouched.
    expect(Client::withoutGlobalScopes()->find($client->id)->status)->toBe('Active');
});

test('repeating the same write is accepted but recorded once', function () {
    ($this->asAgent)([EnsureAgentApiAccess::ABILITY_WRITE]);
    $body = ['key' => 'C-1', 'status' => 'EXPIRING', 'checked_at' => '2026-10-01'];

    $this->postJson('/api/software/v1/authorizations', $body)->assertCreated();
    $this->postJson('/api/software/v1/authorizations', $body)->assertOk()->assertJsonPath('duplicate', true);
    // A changed result for the same key is a new entry.
    $this->postJson('/api/software/v1/authorizations', array_merge($body, ['status' => 'EXPIRED']))->assertCreated();

    expect(\App\Models\AgentAction::count())->toBe(2);
});

test('a tasks write creates an office task that awaits human approval', function () {
    ($this->asAgent)([EnsureAgentApiAccess::ABILITY_WRITE]);

    $this->postJson('/api/software/v1/tasks', [
        'key' => 'VM-6006', 'source' => 'voicemail', 'from' => 'MDHHS', 'category' => 'dhs', 'urgent' => true,
    ])->assertCreated()->assertJsonPath('outcome', 'applied');

    $task = \App\Models\Task::withoutGlobalScopes()->first();
    expect($task->title)->toBe('Agent task: voicemail from MDHHS')
        ->and($task->priority)->toBe('high')
        ->and($task->awaiting_approval)->toBeTrue()
        ->and($task->source)->toBe('agent')
        ->and($task->organization_id)->toBe($this->org->id)
        ->and($task->description)->toContain('VM-6006');
    expect(\App\Models\AgentAction::first()->applied_id)->toBe($task->id);

    // Replaying it must not create a second task.
    $this->postJson('/api/software/v1/tasks', [
        'key' => 'VM-6006', 'source' => 'voicemail', 'from' => 'MDHHS', 'category' => 'dhs', 'urgent' => true,
    ])->assertOk();
    expect(\App\Models\Task::withoutGlobalScopes()->count())->toBe(1);
});

test('sensitive field names are never stored', function () {
    ($this->asAgent)([EnsureAgentApiAccess::ABILITY_WRITE]);

    $this->postJson('/api/software/v1/caregivers', ['key' => '1', 'ssn_full' => '123-45-6789', 'routing_number' => '021000021', 'note' => 'ok'])
        ->assertCreated();

    $stored = \App\Models\AgentAction::first()->fields;
    expect($stored['ssn_full'])->toBe('[redacted]')
        ->and($stored['routing_number'])->toBe('[redacted]')
        ->and($stored['note'])->toBe('ok');
});

test('a key longer than the indexed column is rejected, not truncated by the database', function () {
    ($this->asAgent)([EnsureAgentApiAccess::ABILITY_WRITE]);

    $this->postJson('/api/software/v1/authorizations', ['key' => str_repeat('k', 101)])->assertStatus(422);
    $this->postJson('/api/software/v1/authorizations', ['key' => str_repeat('k', 100)])->assertCreated();
});
