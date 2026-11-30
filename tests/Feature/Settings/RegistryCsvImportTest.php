<?php

use App\Models\CaregiverAssignment;
use App\Models\Client;
use App\Models\ComplianceForm;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    $this->org = $this->createOrganization();
    $this->admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $this->org->id]);
});

function csvUpload(string $name, string $contents): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $contents);
}

test('admin can open registry import settings page', function () {
    $this->actingAsWithTwoFactor($this->admin)
        ->get(route('settings.registry-import'))
        ->assertOk()
        ->assertSee('CSV Import / Export');
});

test('admin can download a clients import template', function () {
    $response = $this->actingAsWithTwoFactor($this->admin)
        ->get(route('settings.registry-import.template', ['type' => 'clients']));

    $response->assertOk()->assertHeader('content-disposition');
    $csv = $response->streamedContent();
    expect($csv)->toContain('first_name')
        ->and($csv)->toContain('# GUIDE')
        ->and($csv)->toContain('Jane')
        ->and($csv)->toContain('Robert')
        ->and($csv)->toContain('Aisha');
});

test('guide rows in uploaded csv are skipped', function () {
    $csv = "first_name,last_name,member_id,status\n".
        "# GUIDE — selection fields,,,Active|Pending\n".
        "Only,Person,M555,Active\n";

    $this->actingAsWithTwoFactor($this->admin)
        ->post(route('settings.registry-import.store'), [
            'type' => 'clients',
            'file' => csvUpload('clients-guide.csv', $csv),
        ])
        ->assertRedirect();

    expect(\App\Models\Client::withoutGlobalScopes()
        ->where('organization_id', $this->org->id)
        ->where('member_id', 'M555')
        ->exists())->toBeTrue()
        ->and(\App\Models\Client::withoutGlobalScopes()
            ->where('organization_id', $this->org->id)
            ->where('first_name', 'like', '#%')
            ->exists())->toBeFalse();
});

test('clients csv upserts by member_id', function () {
    $existing = $this->createClient($this->org->id, [
        'first_name' => 'Old',
        'last_name' => 'Name',
        'member_id' => 'M999',
        'county' => 'Wayne',
    ]);

    $csv = "first_name,last_name,member_id,county,status\n".
        "New,Name,M999,Oakland,Active\n".
        "Fresh,Client,M100,Wayne,Active\n";

    $this->actingAsWithTwoFactor($this->admin)
        ->post(route('settings.registry-import.store'), [
            'type' => 'clients',
            'file' => csvUpload('clients.csv', $csv),
        ])
        ->assertRedirect(route('settings.registry-import', ['type' => 'clients']));

    expect($existing->fresh()->first_name)->toBe('New')
        ->and($existing->fresh()->county)->toBe('Oakland')
        ->and(Client::withoutGlobalScopes()->where('organization_id', $this->org->id)->where('member_id', 'M100')->exists())->toBeTrue();
});

test('caregivers csv upserts by email', function () {
    $existing = $this->createEmployee($this->org->id, [
        'first_name' => 'Old',
        'last_name' => 'CG',
        'email' => 'cg@example.com',
    ]);

    $csv = "first_name,last_name,email,phone,status\n".
        "Maria,Lopez,cg@example.com,3135559999,Active\n";

    $this->actingAsWithTwoFactor($this->admin)
        ->post(route('settings.registry-import.store'), [
            'type' => 'caregivers',
            'file' => csvUpload('caregivers.csv', $csv),
        ])
        ->assertRedirect();

    expect($existing->fresh()->first_name)->toBe('Maria')
        ->and($existing->fresh()->phone)->toBe('3135559999');
});

test('users csv upserts by email', function () {
    $csv = "name,email,role,is_active\n".
        "Desk Staff,desk@example.com,Operations Staff,1\n";

    $this->actingAsWithTwoFactor($this->admin)
        ->post(route('settings.registry-import.store'), [
            'type' => 'users',
            'file' => csvUpload('users.csv', $csv),
        ])
        ->assertRedirect();

    $user = User::where('email', 'desk@example.com')->first();
    expect($user)->not->toBeNull()
        ->and($user->role)->toBe(User::ROLE_STAFF)
        ->and($user->organization_id)->toBe($this->org->id);

    $csv2 = "name,email,role,is_active\n".
        "Desk Lead,desk@example.com,Administrator,1\n";

    $this->actingAsWithTwoFactor($this->admin)
        ->post(route('settings.registry-import.store'), [
            'type' => 'users',
            'file' => csvUpload('users2.csv', $csv2),
        ])
        ->assertRedirect();

    expect($user->fresh()->name)->toBe('Desk Lead')
        ->and($user->fresh()->role)->toBe(User::ROLE_ADMIN);
});

test('assignments csv links caregiver to client', function () {
    $client = $this->createClient($this->org->id, ['member_id' => 'M777', 'first_name' => 'Pat', 'last_name' => 'Client']);
    $cg = $this->createEmployee($this->org->id, ['email' => 'assign-cg@example.com', 'first_name' => 'Ann', 'last_name' => 'Care']);

    $csv = "client_member_id,caregiver_email,relationship,live_in,status\n".
        "M777,assign-cg@example.com,Daughter,0,Active\n";

    $this->actingAsWithTwoFactor($this->admin)
        ->post(route('settings.registry-import.store'), [
            'type' => 'assignments',
            'file' => csvUpload('assignments.csv', $csv),
        ])
        ->assertRedirect();

    expect(CaregiverAssignment::query()
        ->where('client_id', $client->id)
        ->where('employee_id', $cg->id)
        ->where('status', 'Active')
        ->exists())->toBeTrue();
});

test('compliances csv upserts by client caregiver period', function () {
    $client = $this->createClient($this->org->id, ['member_id' => 'M888']);
    $cg = $this->createEmployee($this->org->id, ['email' => 'comp-cg@example.com']);

    CaregiverAssignment::create([
        'organization_id' => $this->org->id,
        'client_id' => $client->id,
        'employee_id' => $cg->id,
        'status' => 'Active',
        'assigned_since' => now()->toDateString(),
    ]);

    $csv = "client_member_id,caregiver_email,period,status,authorized_hours\n".
        "M888,comp-cg@example.com,2025-11,Due,80\n";

    $this->actingAsWithTwoFactor($this->admin)
        ->post(route('settings.registry-import.store'), [
            'type' => 'compliances',
            'file' => csvUpload('compliances.csv', $csv),
        ])
        ->assertRedirect();

    $form = ComplianceForm::query()
        ->where('client_id', $client->id)
        ->where('employee_id', $cg->id)
        ->where('period', '2025-11')
        ->first();

    expect($form)->not->toBeNull()
        ->and((string) $form->authorized_hours)->toBe('80');

    $csv2 = "client_member_id,caregiver_email,period,status,authorized_hours,delivered_hours\n".
        "M888,comp-cg@example.com,2025-11,Submitted,80,72\n";

    $this->actingAsWithTwoFactor($this->admin)
        ->post(route('settings.registry-import.store'), [
            'type' => 'compliances',
            'file' => csvUpload('compliances2.csv', $csv2),
        ])
        ->assertRedirect();

    expect($form->fresh()->status)->toBe('Submitted')
        ->and((string) $form->fresh()->delivered_hours)->toBe('72')
        ->and(ComplianceForm::query()->where('client_id', $client->id)->where('period', '2025-11')->count())->toBe(1);
});
