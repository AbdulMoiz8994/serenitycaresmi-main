<?php

use App\Models\Client;
use App\Models\CoverageType;
use App\Models\IntegrationCredential;
use App\Models\Setting;
use App\Models\User;
use App\Support\BillingRates;
use Illuminate\Support\Facades\Http;

// DHS (Home Help) is paid directly by MDHHS through Sigma: no insurance plan, so no eligibility check through Claim.MD.

beforeEach(function () {
    seedModuleBasics();
    Setting::create(['key' => BillingRates::MICH_UNIT_KEY, 'group' => 'billing', 'value_payload' => [
        ['mco' => 'Meridian', 'rate' => 7.5, 'payer_id' => 'MERID', 'modifier' => '', 'channel' => 'clearinghouse'],
    ]]);
    $this->org = $this->createOrganization();
    IntegrationCredential::create(['key' => IntegrationCredential::KEY_CLAIMMD, 'api_key' => 'dhs-test-key']);
});

function dhsTestClient(object $test, string $first, string $program): Client
{
    $type = CoverageType::withoutGlobalScopes()->create(['organization_id' => $test->org->id, 'name' => $program]);

    return Client::withoutGlobalScopes()->create([
        'organization_id' => $test->org->id, 'first_name' => $first, 'last_name' => 'Case', 'dob' => '1950-04-02',
        'mco_name' => 'Meridian', 'member_id' => 'M1', 'status' => 'Active', 'coverage_type_id' => $type->id,
    ]);
}

test('DHS clients are shown as paid via Sigma, never as "no payer", and are not offered a check', function () {
    $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $this->org->id]);
    dhsTestClient($this, 'Dora', 'DHS Home Help');
    dhsTestClient($this, 'Mick', 'MICH');

    $page = $this->actingAsWithTwoFactor($admin)->get(route('eligibility.index'))->assertOk();
    $page->assertSee('Dora Case')->assertSee('paid via Sigma')->assertSee('Mick Case');

    $dhs = $this->actingAsWithTwoFactor($admin)->get(route('eligibility.index', ['tab' => 'dhs']))->assertOk();
    $dhs->assertSee('Dora Case')->assertDontSee('Mick Case');
});

test('Check all leaves DHS clients out', function () {
    Http::fake();
    \Illuminate\Support\Facades\Queue::fake();
    $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $this->org->id]);
    dhsTestClient($this, 'Dora', 'DHS Home Help');

    $this->actingAsWithTwoFactor($admin)->post(route('eligibility.check-all'))->assertRedirect()->assertSessionHas('warning');
    \Illuminate\Support\Facades\Queue::assertNothingPushed();
});
