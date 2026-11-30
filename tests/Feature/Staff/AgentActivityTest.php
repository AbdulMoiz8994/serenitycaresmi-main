<?php

use App\Models\AgentAction;
use App\Models\CareDetail;
use App\Models\User;

beforeEach(fn () => seedModuleBasics());

function proposal(object $unused, int $orgId): AgentAction
{
    $client = test()->createClient($orgId, ['first_name' => 'Paul', 'last_name' => 'Ford']);
    CareDetail::withoutGlobalScopes()->create([
        'organization_id' => $orgId, 'client_id' => $client->id,
        'start_date' => '2026-01-01', 'end_date' => '2026-06-30', 'status' => 'Active',
    ]);

    return AgentAction::create([
        'organization_id' => $orgId, 'table_name' => 'authorizations', 'record_key' => 'Paul Ford', 'agent' => 'EN-05',
        'subject_type' => 'client', 'subject_id' => $client->id, 'outcome' => AgentAction::OUTCOME_PENDING_REVIEW,
        'fields' => ['pa_end' => '2026-12-31'], 'idempotency_hash' => str_repeat('a', 64),
    ]);
}

test('guests and users without staff access cannot open Agent activity', function () {
    $this->get(route('staff.agents.activity'))->assertRedirect(route('signin'));

    $employee = $this->createUser(User::ROLE_EMPLOYEE);
    $this->actingAsWithTwoFactor($employee)->get(route('staff.agents.activity'))->assertForbidden();
});

test('an admin sees the pending proposals with who and what', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
    proposal($this, $org->id);

    $this->actingAsWithTwoFactor($admin)
        ->get(route('staff.agents.activity'))
        ->assertOk()
        ->assertSee('Agent activity')
        ->assertSee('Paul Ford')
        ->assertSee('EN-05')
        ->assertSee('Needs approval')
        ->assertSee('Approve');
});

test('an admin can approve a proposal and the change is applied', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
    $action = proposal($this, $org->id);

    $this->actingAsWithTwoFactor($admin)
        ->post(route('staff.agents.activity.approve', $action))
        ->assertRedirect();

    expect($action->fresh()->outcome)->toBe('applied');
    expect(CareDetail::withoutGlobalScopes()->first()->end_date->toDateString())->toBe('2026-12-31');
});

test('an admin can reject a proposal and nothing changes', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
    $action = proposal($this, $org->id);

    $this->actingAsWithTwoFactor($admin)
        ->post(route('staff.agents.activity.reject', $action), ['note' => 'not right'])
        ->assertRedirect();

    expect($action->fresh()->outcome)->toBe('rejected');
    expect(CareDetail::withoutGlobalScopes()->first()->end_date->toDateString())->toBe('2026-06-30');
});

test('another organization cannot see or decide this proposal', function () {
    $org = $this->createOrganization();
    $action = proposal($this, $org->id);
    $otherOrg = $this->createOrganization(['name' => 'Other']);
    $outsider = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $otherOrg->id]);

    $this->actingAsWithTwoFactor($outsider)->post(route('staff.agents.activity.approve', $action))->assertNotFound();
    $this->actingAsWithTwoFactor($outsider)->get(route('staff.agents.activity'))->assertOk()->assertDontSee('Paul Ford');
    expect($action->fresh()->outcome)->toBe('pending_review');
});

test('a proposal that is no longer pending cannot be approved twice', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
    $action = proposal($this, $org->id);
    $action->update(['outcome' => AgentAction::OUTCOME_REJECTED]);

    $this->actingAsWithTwoFactor($admin)->post(route('staff.agents.activity.approve', $action))->assertStatus(409);
});
