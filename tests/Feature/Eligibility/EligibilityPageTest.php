<?php

use App\Jobs\RunEligibilityChecksJob;
use App\Models\Client;
use App\Models\CoverageVerification;
use App\Models\IntegrationCredential;
use App\Models\Setting;
use App\Models\User;
use App\Services\Eligibility\ClaimMdEligibilityService;
use App\Support\BillingRates;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

const CLAIMMD_ELIG_URL = 'https://svc.claim.md/services/eligdata/';

beforeEach(function () {
    seedModuleBasics();
    Setting::create(['key' => BillingRates::MICH_UNIT_KEY, 'group' => 'billing', 'value_payload' => [
        ['mco' => 'Meridian', 'rate' => 7.5, 'payer_id' => 'MERID', 'modifier' => '', 'channel' => 'clearinghouse'],
        ['mco' => 'No Payer Plan', 'rate' => 7.5, 'payer_id' => '', 'modifier' => '', 'channel' => 'clearinghouse'],
    ]]);
    $this->org = $this->createOrganization();
});

function eligClient(object $test, string $first, array $extra = []): Client
{
    return Client::withoutGlobalScopes()->create(array_merge([
        'organization_id' => $test->org->id,
        'first_name' => $first, 'last_name' => 'Tester', 'dob' => '1950-04-02', 'mco_name' => 'Meridian', 'member_id' => 'M123456', 'status' => 'Active',
    ], $extra));
}

function connectClaimMd(): void
{
    IntegrationCredential::create(['key' => IntegrationCredential::KEY_CLAIMMD, 'api_key' => 'elig-test-key']);
}

test('a client with a payer is checked through Claim.MD and the result is saved on the chart and in the log', function () {
    connectClaimMd();
    Http::fake([CLAIMMD_ELIG_URL => Http::response(['elig' => [['status' => 'Active Coverage']]], 200)]);
    $client = eligClient($this, 'Ann');

    $result = app(ClaimMdEligibilityService::class)->verify($client);
    app(ClaimMdEligibilityService::class)->applyToClient($client, $result, null);

    expect($result['status'])->toBe('active')->and($result['source'])->toBe('claimmd');
    expect($client->fresh()->eligibility_status)->toBe('active');
    expect(CoverageVerification::withoutGlobalScopes()->where('client_id', $client->id)->first()->method)->toBe(CoverageVerification::METHOD_CLAIMMD);
    Http::assertSent(fn ($r) => $r['payerid'] === 'MERID' && $r['ins_name_l'] === 'Tester' && $r['ins_dob'] === '19500402' && $r['ins_number'] === 'M123456' && $r['AccountKey'] === 'elig-test-key');
});

test('inactive and not-found replies are coverage issues, and an unreadable reply is never read as active', function () {
    connectClaimMd();
    $service = app(ClaimMdEligibilityService::class);
    $client = eligClient($this, 'Bea');

    Http::fake([CLAIMMD_ELIG_URL => Http::sequence()
        ->push(['elig' => [['status' => 'Inactive']]], 200)
        ->push(['message' => 'Subscriber not found'], 200)
        ->push(['no' => 'idea'], 200)
        ->push(['error' => 'Invalid payer'], 200)]);

    expect($service->verify($client))->toMatchArray(['status' => 'inactive', 'coverage_issue' => true]);
    expect($service->verify($client))->toMatchArray(['status' => 'not_found', 'coverage_issue' => true]);
    expect($service->verify($client))->toMatchArray(['status' => 'error', 'ok' => false]);
    expect($service->verify($client)['message'])->toContain('Invalid payer');
});

test('a client with no payer on file is reported as such and Claim.MD is never called', function () {
    connectClaimMd();
    Http::fake();
    $client = eligClient($this, 'Cy', ['mco_name' => 'No Payer Plan']);

    $result = app(ClaimMdEligibilityService::class)->verify($client);

    expect($result['status'])->toBe('no_payer')->and($result['ok'])->toBeFalse();
    Http::assertNothingSent();
});

test('the Eligibility page lists every active client with the right status and hides inactive ones', function () {
    connectClaimMd();
    $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $this->org->id]);
    eligClient($this, 'Verified', ['eligibility_status' => 'active', 'eligibility_checked_at' => now(), 'eligibility_coverage_issue' => false]);
    eligClient($this, 'Problem', ['eligibility_status' => 'inactive', 'eligibility_checked_at' => now(), 'eligibility_coverage_issue' => true]);
    eligClient($this, 'Fresh');
    eligClient($this, 'NoPlan', ['mco_name' => 'No Payer Plan']);
    eligClient($this, 'Gone', ['status' => 'Inactive']);

    $this->actingAsWithTwoFactor($admin)->get(route('eligibility.index'))
        ->assertOk()->assertSee('Verified Tester')->assertSee('Problem Tester')->assertSee('Fresh Tester')->assertSee('NoPlan Tester')->assertDontSee('Gone Tester');

    $this->actingAsWithTwoFactor($admin)->get(route('eligibility.index', ['tab' => 'issue']))
        ->assertOk()->assertSee('Problem Tester')->assertDontSee('Fresh Tester');
});

test('Check now checks one client and tells you the result', function () {
    connectClaimMd();
    Http::fake([CLAIMMD_ELIG_URL => Http::response(['elig' => [['status' => 'Active']]], 200)]);
    $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $this->org->id]);
    $client = eligClient($this, 'Dee');

    $this->actingAsWithTwoFactor($admin)->post(route('eligibility.check', $client->id))->assertRedirect()->assertSessionHas('success');

    expect($client->fresh()->eligibility_status)->toBe('active')->and($client->fresh()->eligibility_checked_at)->not->toBeNull();
});

test('Check all queues small batches for clients that have a payer, and does nothing without a connection', function () {
    Queue::fake();
    $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $this->org->id]);
    foreach (range(1, 25) as $i) {
        eligClient($this, 'Many'.$i);
    }
    eligClient($this, 'NoPlan', ['mco_name' => 'No Payer Plan']);

    $this->actingAsWithTwoFactor($admin)->post(route('eligibility.check-all'))->assertRedirect()->assertSessionHas('warning');
    Queue::assertNothingPushed();

    connectClaimMd();
    $this->actingAsWithTwoFactor($admin)->post(route('eligibility.check-all'))->assertRedirect()->assertSessionHas('success');
    Queue::assertPushed(RunEligibilityChecksJob::class, 2); // 25 clients with a payer: batches of 20 + 5; the no-payer client is left out
});

test('a user without the right to edit clients cannot run checks', function () {
    connectClaimMd();
    $staff = $this->createUser(User::ROLE_EMPLOYEE, ['organization_id' => $this->org->id]);
    $client = eligClient($this, 'Eve');

    $this->actingAsWithTwoFactor($staff)->post(route('eligibility.check', $client->id))->assertForbidden();
});

test('a Claim.MD error list is shown as readable text with the field name', function () {
    connectClaimMd();
    Http::fake([CLAIMMD_ELIG_URL => Http::response(['error' => [['error_code' => '3', 'error_mess' => 'Invalid Payer ID', 'field' => 'payerid'], ['error_code' => '9', 'error_mess' => 'Missing member number', 'field' => 'ins_number']]], 200)]);

    $result = app(ClaimMdEligibilityService::class)->verify(eligClient($this, 'Fay'));

    expect($result['status'])->toBe('error')
        ->and($result['message'])->toContain('Invalid Payer ID (payerid)')
        ->and($result['message'])->toContain('Missing member number (ins_number)');
});
