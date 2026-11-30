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
    Sanctum::actingAs($this->agent, [EnsureAgentApiAccess::ABILITY_READ, EnsureAgentApiAccess::ABILITY_WRITE]);
});

function enrollable(array $attrs = [])
{
    return champsCaregiver(test()->org->id, 'Eva', 'Ready', array_merge([
        'email' => 'eva@example.com', 'phone' => '(313) 555-0188', 'address' => '12 Oak St, Detroit MI', 'zip_code' => '48212-1234',
        'date_of_birth' => '1990-03-14', 'county' => 'Wayne', 'milogin_user_id' => 'eva.milogin', 'milogin_password' => 'pw-eva',
    ], $attrs));
}

function withMsa($employee): void
{
    test()->createDocument(test()->org->id, $employee, ['name' => 'MSA-204 signed', 'type' => 'MSA-204']);
}

test('champs_enrollments is ready only with the signed MSA-204 and every field, and only ready rows carry personal details', function () {
    $ready = enrollable();
    withMsa($ready);
    $client = $this->createClient($this->org->id, ['first_name' => 'John', 'last_name' => 'Client']);
    CaregiverAssignment::create(['organization_id' => $this->org->id, 'employee_id' => $ready->id, 'client_id' => $client->id, 'status' => 'Active']);

    enrollable(['first_name' => 'Nora', 'last_name' => 'NoMsa', 'email' => 'nora@example.com']);
    $noZip = champsCaregiver($this->org->id, 'Zed', 'NoZip', ['email' => 'z@example.com', 'phone' => '3135550100', 'address' => '1 A St', 'date_of_birth' => '1980-01-01', 'milogin_user_id' => 'zed.m', 'milogin_password' => 'pw-zed']);
    withMsa($noZip);
    $badEmail = enrollable(['first_name' => 'Bea', 'last_name' => 'BadEmail', 'email' => 'not-an-email']);
    withMsa($badEmail);

    $rows = champsRows('champs_enrollments')->keyBy('caregiver_name');

    expect($rows['Eva Ready'])->toMatchArray([
        'ready' => 'yes', 'missing' => '', 'first_name' => 'Eva', 'last_name' => 'Ready', 'dob' => '03/14/1990', 'email' => 'eva@example.com',
        'address' => '12 Oak St', 'zip' => '48212', 'phone' => '3135550188', 'county' => 'Wayne', 'client_name' => 'John Client', 'msa_204' => 'yes', 'has_login' => 'yes',
    ]);
    expect($rows['Nora NoMsa']['ready'])->toBe('no')->and($rows['Nora NoMsa']['missing'])->toBe('msa_204');
    expect($rows['Zed NoZip']['missing'])->toBe('zip');
    $noLogin = champsCaregiver($this->org->id, 'Lena', 'NoLogin', ['email' => 'l@example.com', 'phone' => '3135550111', 'address' => '2 B St', 'zip_code' => '48201', 'date_of_birth' => '1985-05-05']);
    withMsa($noLogin);
    $row = champsRows('champs_enrollments')->firstWhere('caregiver_name', 'Lena NoLogin');
    expect($row['ready'])->toBe('no')->and($row['has_login'])->toBe('no')->and($row['missing'])->toBe('champs_login');
    expect($rows['Bea BadEmail']['missing'])->toBe('valid_email');

    foreach (['Nora NoMsa', 'Zed NoZip', 'Bea BadEmail'] as $name) {
        expect($rows[$name]['dob'])->toBe('')->and($rows[$name]['email'])->toBe('')->and($rows[$name]['address'])->toBe('')->and($rows[$name]['phone'])->toBe('');
    }
});

test('champs_enrollments leaves out anyone already started, enrolled, or gone — so a caregiver is never enrolled twice', function () {
    foreach ([
        ['Has', 'ProviderId', ['champs_provider_id' => '6163203']],
        ['Has', 'Application', ['champs_application_id' => 'A-9']],
        ['Was', 'Submitted', ['champs_submitted_at' => '2026-10-01']],
        ['Has', 'Status', ['champs_status' => 'In review']],
        ['Was', 'Terminated', ['status' => 'Terminated']],
    ] as [$first, $last, $attrs]) {
        withMsa(enrollable(array_merge(['first_name' => $first, 'last_name' => $last], $attrs)));
    }
    withMsa(enrollable(['first_name' => 'Fresh', 'last_name' => 'Start', 'champs_status' => 'Pending']));
    $flagged = enrollable(['first_name' => 'Fay', 'last_name' => 'Flagged']);
    withMsa($flagged);
    BackgroundCheck::create(['organization_id' => $this->org->id, 'employee_id' => $flagged->id, 'type' => 'CHAMPS', 'status' => 'Flagged']);

    expect(champsRows('champs_enrollments')->pluck('caregiver_name')->all())->toBe(['Fresh Start']);
});

test('champs_enrollments never serves a CHAMPS login, an SSN, or another organization', function () {
    withMsa(enrollable(['milogin_password' => 'hunter2', 'champs_username' => 'eva.login', 'milogin_user_id' => 'eva.milogin', 'ssn_last4' => '4321']));
    $other = $this->createOrganization(['name' => 'Other Org']);
    $this->createEmployee($other->id, ['first_name' => 'Not', 'last_name' => 'Mine', 'position' => 'Caregiver', 'email' => 'x@y.com']);

    $response = $this->getJson('/api/software/v1/champs_enrollments')->assertOk();

    expect($response->json('rows'))->toHaveCount(1);
    expect($response->getContent())->not->toContain('hunter2')->not->toContain('eva.login')->not->toContain('eva.milogin')->not->toContain('4321');
});

