<?php

use App\Http\Middleware\EnsureAgentApiAccess;
use App\Models\CaregiverAuditLog;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/ChampsTestHelpers.php';

// The ICHAT agent fetches ONE caregiver's legal name, date of birth and gender at a time, through an audited endpoint
// behind its own ability. The normal read tables never carry a date of birth.

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->org = $this->createOrganization();
    $this->agent = $this->createUser(User::ROLE_AI_AGENT, ['organization_id' => $this->org->id]);
});

function asIdentityAgent(array $abilities): void
{
    Sanctum::actingAs(test()->agent, $abilities);
}

function ichatCaregiver(array $attrs = [])
{
    return champsCaregiver(test()->org->id, 'Ida', 'Subject', array_merge(['date_of_birth' => '1990-04-05', 'gender' => 'Female'], $attrs));
}

test('the subject is served only with the identity ability, and is never cached', function () {
    $ida = ichatCaregiver();

    asIdentityAgent([EnsureAgentApiAccess::ABILITY_READ, EnsureAgentApiAccess::ABILITY_WRITE, EnsureAgentApiAccess::ABILITY_CREDENTIALS]);
    $this->getJson("/api/software/v1/ichat-subject/{$ida->id}")->assertForbidden();

    asIdentityAgent([EnsureAgentApiAccess::ABILITY_READ, EnsureAgentApiAccess::ABILITY_IDENTITY]);
    $response = $this->getJson("/api/software/v1/ichat-subject/{$ida->id}")->assertOk()
        ->assertExactJson(['caregiver_id' => $ida->id, 'first_name' => 'Ida', 'last_name' => 'Subject', 'dob' => '1990-04-05', 'gender' => 'Female']);
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('another organization, a caregiver who left, a non-caregiver or one without a date of birth is a 404', function () {
    $other = $this->createOrganization(['name' => 'Other Org']);
    $theirs = $this->createEmployee($other->id, ['first_name' => 'Not', 'last_name' => 'Mine', 'position' => 'Caregiver', 'date_of_birth' => '1980-01-01']);
    $gone = ichatCaregiver(['status' => 'Terminated']);
    $noDob = ichatCaregiver(['date_of_birth' => null, 'last_name' => 'NoDob']);
    $office = $this->createEmployee($this->org->id, ['first_name' => 'Office', 'last_name' => 'Staff', 'position' => 'Scheduler', 'date_of_birth' => '1985-02-02']);

    asIdentityAgent([EnsureAgentApiAccess::ABILITY_READ, EnsureAgentApiAccess::ABILITY_IDENTITY]);
    foreach ([$theirs, $gone, $noDob, $office] as $e) {
        $this->getJson("/api/software/v1/ichat-subject/{$e->id}")->assertNotFound()->assertJsonMissingPath('dob');
    }
    $this->getJson('/api/software/v1/ichat-subject/999999')->assertNotFound();
});

test('a missing gender is served as null, never guessed', function () {
    $ida = ichatCaregiver(['gender' => null]);

    asIdentityAgent([EnsureAgentApiAccess::ABILITY_READ, EnsureAgentApiAccess::ABILITY_IDENTITY]);
    $this->getJson("/api/software/v1/ichat-subject/{$ida->id}")->assertOk()->assertJsonPath('gender', null)->assertJsonMissingPath('race');
});

test('every use is written to the caregiver audit trail without the date of birth', function () {
    $ida = ichatCaregiver();
    asIdentityAgent([EnsureAgentApiAccess::ABILITY_READ, EnsureAgentApiAccess::ABILITY_IDENTITY]);

    $this->getJson("/api/software/v1/ichat-subject/{$ida->id}")->assertOk();

    $log = CaregiverAuditLog::where('employee_id', $ida->id)->where('action', 'Identity used')->sole();
    expect($log->actor_type)->toBe('agent')->and($log->source)->toBe('Agent API');
    expect(json_encode($log->toArray()))->not->toContain('1990');
});

test('the read tables still never carry a date of birth', function () {
    ichatCaregiver();
    asIdentityAgent([EnsureAgentApiAccess::ABILITY_READ, EnsureAgentApiAccess::ABILITY_IDENTITY]);

    foreach (['caregivers', 'caregivers_ichat', 'champs_status'] as $table) {
        expect($this->getJson("/api/software/v1/{$table}")->assertOk()->getContent())->not->toContain('1990-04-05');
    }
});
