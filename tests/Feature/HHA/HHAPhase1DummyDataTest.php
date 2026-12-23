<?php

use App\Models\ActivityLog;
use App\Models\Client;
use App\Models\Employee;
use App\Models\Location;
use App\Models\Organization;
use App\Models\Schedule;
use App\Services\HHA\HHAPhase1DummyData;
use App\Services\HHA\HHAPhase1TestService;
use App\Services\HHA\HHASyncService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    seedModuleBasics();
    config([
        'hha.api_url' => 'https://implementation.hhaexchange.com',
        'hha.environment' => 'implementation',
        'hha.token_url' => 'https://implementation.hhaexchange.com/identity/connect/token',
        'hha.client_id' => 'hha-id',
        'hha.client_secret' => 'hha-secret',
        'hha.scope' => 'write:aggregator',
        'hha.attestation_status' => 'approved',
        'hha.provider_tax_id' => '393517913',
        'hha.payer_id' => 'MI73',
        'hha.office_npi' => '1679459770',
    ]);
});

function hhaDummyCounts(): array
{
    return [
        'clients' => Client::withoutGlobalScopes()->count(),
        'employees' => Employee::withoutGlobalScopes()->count(),
        'schedules' => Schedule::withoutGlobalScopes()->withTrashed()->count(),
        'orgs' => Organization::query()->count(),
        'locations' => Location::query()->count(),
    ];
}

function hhaDummyFakeHha(): void
{
    Http::fake([
        'https://implementation.hhaexchange.com/identity/connect/token' => Http::response(['access_token' => 't', 'expires_in' => 1800], 200),
        'https://implementation.hhaexchange.com/api/v2/caregivers' => Http::response(['transactionId' => 'tx-cg'], 200),
        'https://implementation.hhaexchange.com/api/v2/visits' => Http::response(['transactionId' => 'tx-v'], 202),
    ]);
}

function hhaPreparedDummies(): array
{
    test()->artisan('hha:phase1-prepare')->assertSuccessful();

    $employee = Employee::withoutGlobalScopes()->where('email', HHAPhase1DummyData::CAREGIVER_EMAIL)->firstOrFail();
    $schedules = Schedule::withoutGlobalScopes()->where('employee_id', $employee->id)->orderBy('id')->get();

    return [$employee, $schedules];
}

test('prepare refuses to run when there is no organization and creates nothing', function () {
    Http::fake();
    $before = hhaDummyCounts();

    $this->artisan('hha:phase1-prepare')->assertFailed();

    expect(hhaDummyCounts())->toBe($before)
        ->and(Organization::query()->count())->toBe(0);
    Http::assertNothingSent();
});

test('prepare dry-run writes nothing', function () {
    $this->createOrganization();
    $before = hhaDummyCounts();

    $this->artisan('hha:phase1-prepare', ['--dry-run' => true])
        ->expectsOutputToContain('DRY RUN')
        ->assertSuccessful();

    expect(hhaDummyCounts())->toBe($before);
});

test('prepare creates the dummy rows, is idempotent and invents no organization or location', function () {
    $org = $this->createOrganization(['name' => 'Existing Agency']);
    $before = hhaDummyCounts();

    [$employee, $schedules] = hhaPreparedDummies();

    $after = hhaDummyCounts();
    expect($after['clients'] - $before['clients'])->toBe(5)
        ->and($after['employees'] - $before['employees'])->toBe(1)
        ->and($after['schedules'] - $before['schedules'])->toBe(2)
        ->and($after['orgs'])->toBe(1)
        ->and($after['locations'])->toBe($before['locations'])
        ->and(Organization::query()->first()->name)->toBe('Existing Agency');

    expect($employee->organization_id)->toBe($org->id)
        ->and($employee->metadata[HHAPhase1DummyData::MARKER])->toBeTrue()
        ->and($schedules)->toHaveCount(2);

    $elton = Client::withoutGlobalScopes()->where('member_id', '911111111')->first();
    expect($elton->first_name)->toBe('Elton')
        ->and($elton->mco_name)->toBe(HHAPhase1DummyData::CLIENT_MARKER)
        ->and($elton->state)->toBe('MI') // HHAX-provided value kept as given
        ->and($elton->zip)->toBe('39501');

    $snapshot = [
        Client::withoutGlobalScopes()->orderBy('id')->get()->map->getAttributes()->all(),
        Employee::withoutGlobalScopes()->orderBy('id')->get()->map->getAttributes()->all(),
        Schedule::withoutGlobalScopes()->orderBy('id')->get()->map->getAttributes()->all(),
    ];

    $this->artisan('hha:phase1-prepare')->assertSuccessful();

    expect(hhaDummyCounts())->toBe($after)
        ->and([
            Client::withoutGlobalScopes()->orderBy('id')->get()->map->getAttributes()->all(),
            Employee::withoutGlobalScopes()->orderBy('id')->get()->map->getAttributes()->all(),
            Schedule::withoutGlobalScopes()->orderBy('id')->get()->map->getAttributes()->all(),
        ])->toBe($snapshot);
});

test('prepare reuses the first active existing location', function () {
    $this->createOrganization();
    Location::query()->delete();
    Location::create(['name' => 'Closed Office', 'is_active' => false]);
    $open = Location::create(['name' => 'Open Office', 'is_active' => true]);

    [$employee] = hhaPreparedDummies();

    expect($employee->location_id)->toBe($open->id)
        ->and(Location::query()->count())->toBe(2)
        ->and(Client::withoutGlobalScopes()->where('member_id', '911111111')->value('location_id'))->toBe($open->id);
});

test('prepare works when no location exists and does not invent one', function () {
    $this->createOrganization();
    Location::query()->delete();

    [$employee] = hhaPreparedDummies();

    expect(Location::query()->count())->toBe(0)
        ->and($employee->location_id)->toBeNull()
        ->and(Client::withoutGlobalScopes()->where('member_id', '911111111')->value('location_id'))->toBeNull();
});

test('prepare sends nothing and fires no outbound side effect', function () {
    Http::fake();
    Mail::fake();
    Notification::fake();
    Queue::fake();
    $this->createOrganization();
    $logsBefore = ActivityLog::query()->count();

    $this->artisan('hha:phase1-prepare')->assertSuccessful();
    $this->artisan('hha:phase1-prepare')->assertSuccessful();

    Http::assertNothingSent();
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    Notification::assertNothingSent();
    Queue::assertNothingPushed();
    expect(ActivityLog::query()->count())->toBe($logsBefore);
});

test('prepare refuses to touch a row that uses a dummy identity but is not marked as dummy', function () {
    $org = $this->createOrganization();
    $real = $this->createClient($org->id, ['member_id' => '911111111', 'first_name' => 'Real', 'last_name' => 'Person']);
    $before = hhaDummyCounts();

    $this->artisan('hha:phase1-prepare')->assertFailed();

    expect(hhaDummyCounts())->toBe($before)
        ->and($real->fresh()->first_name)->toBe('Real');
});

test('the hourly HHA sync jobs do not pick up the dummy rows', function () {
    $this->createOrganization();
    hhaPreparedDummies();
    hhaDummyFakeHha();

    $visits = app(HHASyncService::class)->syncPendingVisits();
    $caregivers = app(HHASyncService::class)->syncCaregivers();

    expect($visits['synced'] + $visits['failed'] + $visits['pending'])->toBe(0)
        ->and($caregivers['synced'] + $caregivers['failed'])->toBe(0);
    // At most an OAuth token request may happen; no caregiver or visit data is posted.
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/api/v2/'));
});

test('cleanup removes only the dummy rows and leaves real data untouched', function () {
    $org = $this->createOrganization();
    $realClient = $this->createClient($org->id, ['member_id' => '1234567890', 'first_name' => 'Real', 'last_name' => 'Client']);
    $realEmployee = $this->createEmployee($org->id, ['position' => 'Caregiver', 'email' => 'real.caregiver@example.test']);
    $realVisit = $this->createSchedule($org->id, $realClient->id, $realEmployee->id, [
        'status' => Schedule::STATUS_COMPLETED,
        'actual_clock_in' => now()->subDay(),
        'actual_clock_out' => now()->subDay()->addHours(4),
    ]);
    // Same shape as a dummy visit but not marked, and tied to real people.
    $lookalike = $this->createEmployee($org->id, ['position' => 'Caregiver', 'email' => 'someone.else@example.test']);

    hhaPreparedDummies();
    $withDummies = hhaDummyCounts();

    $this->artisan('hha:phase1-cleanup', ['--dry-run' => true])->assertSuccessful();
    expect(hhaDummyCounts())->toBe($withDummies);

    $this->artisan('hha:phase1-cleanup')
        ->expectsConfirmation('Delete these 8 dummy rows? Real clients, caregivers and visits are not touched.', 'no')
        ->assertSuccessful();
    expect(hhaDummyCounts())->toBe($withDummies);

    $this->artisan('hha:phase1-cleanup', ['--force' => true])->assertSuccessful();

    expect(Client::withoutGlobalScopes()->whereIn('member_id', HHAPhase1DummyData::memberIds())->count())->toBe(0)
        ->and(Employee::withoutGlobalScopes()->where('email', HHAPhase1DummyData::CAREGIVER_EMAIL)->count())->toBe(0)
        ->and(Schedule::withoutGlobalScopes()->withTrashed()->where('metadata->hhax_phase1_dummy', true)->count())->toBe(0)
        ->and(Client::withoutGlobalScopes()->find($realClient->id))->not->toBeNull()
        ->and(Employee::withoutGlobalScopes()->find($realEmployee->id))->not->toBeNull()
        ->and(Employee::withoutGlobalScopes()->find($lookalike->id))->not->toBeNull()
        ->and(Schedule::withoutGlobalScopes()->find($realVisit->id))->not->toBeNull()
        ->and(Organization::query()->count())->toBe(1);

    // Running it again is a harmless no-op.
    $this->artisan('hha:phase1-cleanup', ['--force' => true])->assertSuccessful();
});

test('cleanup never deletes a dummy client that something real is attached to', function () {
    $org = $this->createOrganization();
    $realEmployee = $this->createEmployee($org->id, ['position' => 'Caregiver']);
    [$employee] = hhaPreparedDummies();
    $elton = Client::withoutGlobalScopes()->where('member_id', '911111111')->first();
    $realVisit = $this->createSchedule($org->id, $elton->id, $realEmployee->id);

    $this->artisan('hha:phase1-cleanup', ['--force' => true])->assertSuccessful();

    expect(Client::withoutGlobalScopes()->find($elton->id))->not->toBeNull()
        ->and(Schedule::withoutGlobalScopes()->find($realVisit->id))->not->toBeNull()
        ->and(Client::withoutGlobalScopes()->where('member_id', '922222222')->exists())->toBeFalse();
});

test('cleanup ignores a row with the dummy member id that is not marked as dummy', function () {
    $org = $this->createOrganization();
    $real = $this->createClient($org->id, ['member_id' => '911111111']);

    $this->artisan('hha:phase1-cleanup', ['--force' => true])->assertSuccessful();

    expect(Client::withoutGlobalScopes()->find($real->id))->not->toBeNull();
});

test('phase1 scenarios refuse to run without an id and send nothing', function (string $scenario) {
    $org = $this->createOrganization();
    // Real data that the old code would have grabbed as a fallback.
    $client = $this->createClient($org->id, ['member_id' => '1234567890']);
    $employee = $this->createEmployee($org->id, ['position' => 'Caregiver', 'date_of_birth' => '1970-01-01']);
    $this->createSchedule($org->id, $client->id, $employee->id, [
        'actual_clock_in' => now()->subDay(),
        'actual_clock_out' => now()->subDay()->addHour(),
    ]);
    hhaDummyFakeHha();

    $result = app(HHAPhase1TestService::class)->run($scenario, ['evvmsid' => 'EVV-1']);

    expect($result['success'])->toBeFalse()
        ->and($result['details']['refused'] ?? false)->toBeTrue()
        ->and($result['message'])->toContain('hha:phase1-prepare');
    Http::assertNothingSent();
    expect(Employee::withoutGlobalScopes()->count())->toBe(1); // no 'Phase1 Caregiver' row invented
})->with(['2-001', '3-001', '4-001', '5-001', '6-001', '7-001', '9-001', '10-001']);

test('phase1 refuses a real caregiver or visit unless allow_real_data is passed', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['member_id' => '1234567890']);
    $employee = $this->createEmployee($org->id, [
        'position' => 'Caregiver',
        'date_of_birth' => '1970-01-01',
        'address' => '1 Real St, Lansing, MI 48906',
    ]);
    $visit = $this->createSchedule($org->id, $client->id, $employee->id, [
        'actual_clock_in' => now()->subDay(),
        'actual_clock_out' => now()->subDay()->addHour(),
    ]);
    hhaDummyFakeHha();
    $service = app(HHAPhase1TestService::class);

    foreach (['2-001', '3-001', '9-001', '10-001'] as $scenario) {
        $result = $service->run($scenario, ['employee_id' => $employee->id]);
        expect($result['success'])->toBeFalse()->and($result['details']['refused'] ?? false)->toBeTrue();
    }
    foreach (['4-001', '5-001', '6-001'] as $scenario) {
        $result = $service->run($scenario, ['schedule_id' => $visit->id]);
        expect($result['success'])->toBeFalse()->and($result['details']['refused'] ?? false)->toBeTrue();
    }
    Http::assertNothingSent();

    expect($service->run('2-001', ['employee_id' => $employee->id, 'allow_real_data' => true])['success'])->toBeTrue();
});

test('phase1 refuses a dummy-looking visit whose client is a real person', function () {
    $org = $this->createOrganization();
    [$dummyEmployee, $dummyVisits] = hhaPreparedDummies();
    $realClient = $this->createClient($org->id, ['member_id' => '1234567890']);
    $dummyVisits[0]->forceFill(['client_id' => $realClient->id])->saveQuietly();
    hhaDummyFakeHha();

    $result = app(HHAPhase1TestService::class)->run('4-001', ['schedule_id' => $dummyVisits[0]->id]);

    expect($result['success'])->toBeFalse()->and($result['details']['refused'] ?? false)->toBeTrue();
    Http::assertNothingSent();
});

test('phase1 refuses to run against the production HHAeXchange cloud', function () {
    $this->createOrganization();
    [$employee] = hhaPreparedDummies();
    config(['hha.api_url' => 'https://cloud.hhaexchange.com']);
    Http::fake();

    $result = app(HHAPhase1TestService::class)->run('2-001', ['employee_id' => $employee->id]);

    expect($result['success'])->toBeFalse()->and($result['details']['refused'] ?? false)->toBeTrue();
    Http::assertNothingSent();
});

test('phase1 test command exits non-zero when refused', function () {
    $this->createOrganization();
    Http::fake();

    $this->artisan('hha:phase1-test', ['scenario' => '2-001'])
        ->expectsOutputToContain('hha:phase1-prepare')
        ->assertFailed();

    Http::assertNothingSent();
});

test('dummy caregiver and visit payloads are complete with no fabricated defaults', function () {
    $this->createOrganization();
    [$employee, $visits] = hhaPreparedDummies();
    $sync = app(HHASyncService::class);

    $caregiver = $sync->buildCaregiverPayload($employee);
    expect($caregiver['externalID'])->toBe((string) $employee->id) // no champs_provider_id, so the local id
        ->and($caregiver['firstName'])->toBe('HHAX')
        ->and($caregiver['lastName'])->toBe('QA Caregiver')
        ->and($caregiver['dateOfBirth'])->toBe('1985-09-19') // not the 1980-01-01 fallback
        ->and($caregiver['hireDate'])->toBe('2020-10-01')    // not the 1900-01-02 fallback
        ->and($caregiver['gender'])->toBe('Female')
        ->and($caregiver['email'])->toBe(HHAPhase1DummyData::CAREGIVER_EMAIL)
        ->and($caregiver['phoneNumber'])->toBe('3135550142')
        ->and($caregiver['address'])->toBe([
            'city' => 'Detroit',
            'state' => 'MI',
            'zipcode' => '48201',
            'addressLine1' => '111 Park St',
        ]);

    $visit = $sync->buildVisitPayload($visits[0]->load(['client', 'employee', 'organization']));
    expect($visit['member']['identifier'])->toBe('911111111')
        ->and($visit['member']['qualifier'])->toBe('MedicaidID')
        ->and($visit['caregiver'])->toBe(['qualifier' => 'ExternalID', 'identifier' => (string) $employee->id])
        ->and($visit['providerTaxId'])->toBe('393517913')
        ->and($visit['payerId'])->toBe('MI73')
        ->and($visit['visitStartDateTime'])->toEndWith('T09:00:00.00')
        ->and($visit['visitEndDateTime'])->toEndWith('T13:00:00.00')
        ->and($visit['scheduleStartTime'])->toBe($visit['visitStartDateTime'])
        ->and($visit['evv']['clockIn'])->toHaveKeys(['callDateTime', 'callType', 'callLatitude', 'callLongitude', 'serviceAddress'])
        ->and($visit['evv']['clockIn']['serviceAddress'])->toMatchArray(['addressLine1' => '4705 11th St #1', 'city' => 'Gulfport', 'zipcode' => '39501']);
});

test('the full dummy flow sends only dummy data to HHAX', function () {
    $org = $this->createOrganization();
    // Real data that must never show up in any request.
    $realClient = $this->createClient($org->id, ['member_id' => '5550001111', 'first_name' => 'Realclient', 'last_name' => 'Secretname']);
    $realEmployee = $this->createEmployee($org->id, ['position' => 'Caregiver', 'first_name' => 'Realcaregiver', 'last_name' => 'Secretname', 'date_of_birth' => '1970-02-02']);
    $this->createSchedule($org->id, $realClient->id, $realEmployee->id, [
        'status' => Schedule::STATUS_COMPLETED,
        'actual_clock_in' => now()->subHours(3),
        'actual_clock_out' => now()->subHours(2),
    ]);

    [$employee, $visits] = hhaPreparedDummies();
    hhaDummyFakeHha();
    $service = app(HHAPhase1TestService::class);

    expect($service->run('2-001', ['employee_id' => $employee->id])['success'])->toBeTrue()
        ->and($service->run('3-001', ['employee_id' => $employee->id])['success'])->toBeTrue()
        ->and($service->run('4-001', ['schedule_id' => $visits[0]->id])['success'])->toBeTrue()
        ->and($service->run('5-001', ['schedule_id' => $visits[1]->id])['success'])->toBeTrue()
        ->and($service->run('6-001', ['schedule_id' => $visits[0]->id])['success'])->toBeTrue();

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/api/v2/caregivers')
        && $r->data()['firstName'] === 'HHAX'
        && $r->data()['dateOfBirth'] === '1985-09-19'
        && $r->data()['address']['zipcode'] === '48201');

    $bodies = [];
    Http::assertSent(function (Request $r) use (&$bodies) {
        if (str_contains($r->url(), '/api/v2/')) {
            $bodies[] = json_encode($r->data());
        }

        return true;
    });
    $all = implode("\n", $bodies);

    expect($bodies)->not->toBeEmpty()
        ->and($all)->toContain('911111111')
        ->and($all)->toContain('922222222')
        ->and($all)->not->toContain('Realclient')
        ->and($all)->not->toContain('Realcaregiver')
        ->and($all)->not->toContain('Secretname')
        ->and($all)->not->toContain('5550001111')
        ->and($all)->not->toContain('1970-02-02');
});
