<?php

use App\Http\Middleware\EnsureAgentApiAccess;
use App\Models\ActivityLog;
use App\Models\AgentAction;
use App\Models\CareDetail;
use App\Models\CaregiverNote;
use App\Models\Client;
use App\Models\User;
use App\Services\AgentApi\AgentActionApplier;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

// What an agent's write actually does inside the app (notes, tasks, approval-gated changes).

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->org = $this->createOrganization();
    $this->agent = $this->createUser(User::ROLE_AI_AGENT, ['organization_id' => $this->org->id]);
    Sanctum::actingAs($this->agent, [EnsureAgentApiAccess::ABILITY_READ, EnsureAgentApiAccess::ABILITY_WRITE]);
});

function person(int $orgId, string $first, string $last, array $attrs = []): Client
{
    return test()->createClient($orgId, array_merge(['first_name' => $first, 'last_name' => $last], $attrs));
}

test('the agent code is stored as its own field, not as data', function () {
    $this->postJson('/api/software/v1/coverage_checks', ['key' => 'John Client', 'agent' => 'IN-10', 'coverage' => 'ACTIVE'])->assertCreated();

    $action = AgentAction::first();
    expect($action->agent)->toBe('IN-10')->and($action->fields)->toBe(['coverage' => 'ACTIVE']);
});

test('a renewal alert becomes a note on the client, attributed to the agent', function () {
    $client = person($this->org->id, 'Paul', 'Ford');

    $this->postJson('/api/software/v1/authorizations', [
        'key' => 'Paul Ford', 'agent' => 'EN-06', 'renewal_state' => 'RENEW_NOW', 'days_to_expiry' => 9, 'checked' => '2026-10-01',
    ])->assertCreated()->assertJsonPath('outcome', 'applied');

    $log = ActivityLog::where('subject_type', Client::class)->where('subject_id', $client->id)->where('action', 'Agent finding')->first();
    expect($log)->not->toBeNull();
    expect($log->action)->toBe('Agent finding')
        ->and($log->description)->toBe('Agent EN-06 · Authorization renewal: RENEW NOW (9 days to expiry)')
        ->and($log->user_id)->toBe($this->agent->id);
    expect(AgentAction::first()->subject_type)->toBe('client');
    expect(AgentAction::first()->subject_id)->toBe($client->id);

    // A healthy state is not worth a note.
    $this->postJson('/api/software/v1/authorizations', ['key' => 'Paul Ford', 'renewal_state' => 'OK', 'checked' => '2026-10-02'])
        ->assertCreated()->assertJsonPath('outcome', 'recorded');
    expect(ActivityLog::where('action', 'Agent finding')->count())->toBe(1);
});

test('an unknown or ambiguous name is never attached to anyone', function () {
    person($this->org->id, 'Sam', 'Lee');
    person($this->org->id, 'Sam', 'Lee');   // two clients with the same name

    foreach (['Sam Lee', 'Nobody Here'] as $name) {
        $this->postJson('/api/software/v1/authorizations', ['key' => $name, 'renewal_state' => 'LAPSED'])
            ->assertCreated()->assertJsonPath('outcome', 'recorded');
    }

    expect(ActivityLog::where('action', 'Agent finding')->count())->toBe(0);
    expect(AgentAction::whereNotNull('apply_error')->count())->toBe(2);
});

test('a name from another organization is never matched', function () {
    $other = $this->createOrganization(['name' => 'Other Org']);
    person($other->id, 'Pat', 'Other');

    $this->postJson('/api/software/v1/authorizations', ['key' => 'Pat Other', 'renewal_state' => 'LAPSED'])
        ->assertCreated()->assertJsonPath('outcome', 'recorded');
    expect(ActivityLog::where('action', 'Agent finding')->count())->toBe(0);
});

test('failing quality and applications become client notes, passing ones are only logged', function () {
    $client = person($this->org->id, 'John', 'Client');

    $this->postJson('/api/software/v1/client_quality_scores', ['key' => 'John Client', 'agent' => 'AD-06', 'score' => 60, 'passed' => false, 'gaps' => 'eligibility,docs'])
        ->assertCreated()->assertJsonPath('outcome', 'applied');
    $this->postJson('/api/software/v1/client_quality_scores', ['key' => 'John Client', 'score' => 100, 'passed' => true, 'gaps' => ''])
        ->assertCreated()->assertJsonPath('outcome', 'recorded');
    $this->postJson('/api/software/v1/applications', ['key' => 'John Client', 'agent' => 'IN-06', 'qa_outcome' => 'NOT_READY', 'qa_missing' => 'DHS-390', 'qa_issues' => ''])
        ->assertCreated()->assertJsonPath('outcome', 'applied');

    $descriptions = ActivityLog::where('subject_id', $client->id)->orderBy('id')->pluck('description')->all();
    expect($descriptions)->toContain('Agent AD-06 · Quality check not passed — gaps: eligibility,docs')
        ->toContain('Agent IN-06 · Application not ready — missing: DHS-390');
});

test('caregiver follow-ups become notes on the caregiver profile', function () {
    $cg = $this->createEmployee($this->org->id, ['first_name' => 'Cara', 'last_name' => 'Aide', 'position' => 'Caregiver']);

    $this->postJson('/api/software/v1/evv_weekly_actions', ['key' => 'Cara Aide', 'agent' => 'EV-01', 'week' => '2026-W39', 'missed' => 3, 'outcome' => 'CALL'])
        ->assertCreated()->assertJsonPath('outcome', 'applied');
    $this->postJson('/api/software/v1/evv_weekly_actions', ['key' => 'Cara Aide', 'week' => '2026-W40', 'missed' => 0, 'outcome' => 'OK'])
        ->assertCreated()->assertJsonPath('outcome', 'recorded');
    $this->postJson('/api/software/v1/month_close_readiness', ['key' => 'Cara Aide', 'month' => '2026-09', 'clean' => false, 'gaps' => 'missing clock-out'])
        ->assertCreated()->assertJsonPath('outcome', 'applied');

    $notes = CaregiverNote::where('employee_id', $cg->id)->orderBy('id')->get();
    expect($notes)->toHaveCount(2);
    expect($notes[0]->author_type)->toBe('agent');
    expect($notes[0]->author_name)->toBe('SSHC Agent EV-01');
    expect($notes[0]->body)->toBe('Weekly EVV follow-up: CALL (3 missed, week 2026-W39)');
    expect($notes[1]->body)->toBe('Month-close not clean (2026-09) — gaps: missing clock-out');
});

test('captured authorization data waits for approval and only then changes the record', function () {
    $client = person($this->org->id, 'Paul', 'Ford');
    $detail = CareDetail::withoutGlobalScopes()->create([
        'organization_id' => $this->org->id, 'client_id' => $client->id,
        'start_date' => '2026-01-01', 'end_date' => '2026-06-30', 'hours_per_week' => 20, 'status' => 'Active',
    ]);

    $this->postJson('/api/software/v1/authorizations', [
        'key' => 'Paul Ford', 'agent' => 'EN-05', 'pa_start' => '2026-07-01', 'pa_end' => '2026-12-31', 'hours_per_week' => 25,
    ])->assertCreated()->assertJsonPath('outcome', 'pending_review');

    // Nothing has changed yet.
    $detail->refresh();
    expect($detail->end_date->toDateString())->toBe('2026-06-30');
    expect((float) $detail->hours_per_week)->toBe(20.0);

    $reviewer = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $this->org->id]);
    $result = app(AgentActionApplier::class)->approve(AgentAction::first(), $reviewer);

    expect($result->outcome)->toBe('applied');
    expect($result->reviewed_by)->toBe($reviewer->id);
    expect($result->applied_type)->toBe(CareDetail::class);

    $detail->refresh();
    expect($detail->start_date->toDateString())->toBe('2026-07-01');
    expect($detail->end_date->toDateString())->toBe('2026-12-31');
    expect((float) $detail->hours_per_week)->toBe(25.0);

    $log = ActivityLog::where('action', 'Agent change approved')->first();
    expect($log->user_id)->toBe($reviewer->id);
    expect($log->properties['new']['end_date'])->toBe('2026-12-31');
});

test('a rejected proposal changes nothing, and a bad proposal fails safely', function () {
    $client = person($this->org->id, 'Paul', 'Ford');
    $detail = CareDetail::withoutGlobalScopes()->create([
        'organization_id' => $this->org->id, 'client_id' => $client->id,
        'start_date' => '2026-01-01', 'end_date' => '2026-06-30', 'status' => 'Active',
    ]);
    $reviewer = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $this->org->id]);
    $applier = app(AgentActionApplier::class);

    $this->postJson('/api/software/v1/authorizations', ['key' => 'Paul Ford', 'pa_end' => '2026-12-31'])->assertCreated();
    $rejected = $applier->reject(AgentAction::latest('id')->first(), $reviewer, 'wrong dates');
    expect($rejected->outcome)->toBe('rejected');
    expect($rejected->review_note)->toBe('wrong dates');

    // An end date before the start date must not be applied.
    $this->postJson('/api/software/v1/authorizations', ['key' => 'Paul Ford', 'pa_end' => '2025-01-01'])->assertCreated();
    $failed = $applier->approve(AgentAction::latest('id')->first(), $reviewer);
    expect($failed->outcome)->toBe('failed');
    expect($failed->apply_error)->toContain('before the start date');

    expect($detail->refresh()->end_date->toDateString())->toBe('2026-06-30');
});

test('a proposal for a client with no authorization on file is not offered for approval', function () {
    person($this->org->id, 'Paul', 'Ford');

    $this->postJson('/api/software/v1/authorizations', ['key' => 'Paul Ford', 'pa_end' => '2026-12-31'])
        ->assertCreated()->assertJsonPath('outcome', 'recorded');
    expect(AgentAction::first()->apply_error)->toContain('no authorization');
});
