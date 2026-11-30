<?php

use App\Console\Commands\ClaimMdPayersCommand;
use App\Models\IntegrationCredential;
use Illuminate\Support\Facades\Http;

const CLAIMMD_PAYERLIST_URL = 'https://svc.claim.md/services/payerlist/';

beforeEach(function () {
    Http::preventStrayRequests();
});

function payerListKey(): void
{
    IntegrationCredential::create(['key' => IntegrationCredential::KEY_CLAIMMD, 'api_key' => 'secret-account-key-123']);
}

test('without an AccountKey the command says so and makes no request', function () {
    $this->artisan('claimmd:payers', ['search' => ['molina']])
        ->expectsOutputToContain('not connected')
        ->assertFailed();

    Http::assertNothingSent();
});

test('it finds payers by name in a nested reply and shows every field it got', function () {
    payerListKey();
    Http::fake([CLAIMMD_PAYERLIST_URL => Http::response(['payer' => [
        ['payer_id' => 'MOL01', 'payer_name' => 'Molina Healthcare of Michigan', 'claims' => 'Y', 'eligibility' => 'Y', 'era' => 'Y', 'enroll_required' => 'N'],
        ['payer_id' => 'HUM02', 'payer_name' => 'Humana Medicaid', 'claims' => 'Y', 'eligibility' => 'N'],
        ['payer_id' => 'OTH03', 'payer_name' => 'Somebody Else'],
    ]], 200)]);

    $this->artisan('claimmd:payers', ['search' => ['MOLINA', 'humana', 'nomatch']])
        ->expectsOutputToContain('3 payers in the list')
        ->expectsOutputToContain('payer_id=MOL01 · payer_name=Molina Healthcare of Michigan · claims=Y · eligibility=Y · era=Y · enroll_required=N')
        ->expectsOutputToContain('payer_id=HUM02')
        ->expectsOutputToContain('"nomatch": 0 match(es)')
        ->assertSuccessful();

    Http::assertSent(fn ($request) => $request->url() === CLAIMMD_PAYERLIST_URL && $request['AccountKey'] === 'secret-account-key-123');
});

test('it never prints the AccountKey and reports Claim.MD errors plainly', function () {
    payerListKey();
    Http::fake([CLAIMMD_PAYERLIST_URL => Http::response(['error' => 'Invalid AccountKey'], 200)]);

    $this->artisan('claimmd:payers', ['search' => ['molina']])
        ->expectsOutputToContain('Claim.MD said: Invalid AccountKey')
        ->doesntExpectOutputToContain('secret-account-key-123')
        ->assertFailed();
});

test('an HTTP error fails cleanly', function () {
    payerListKey();
    Http::fake([CLAIMMD_PAYERLIST_URL => Http::response('Server error', 500)]);

    $this->artisan('claimmd:payers', ['search' => ['molina']])->expectsOutputToContain('HTTP 500')->assertFailed();
});

test('an unreadable reply fails cleanly', function () {
    payerListKey();
    Http::fake([CLAIMMD_PAYERLIST_URL => Http::response('<html>nope</html>', 200)]);

    $this->artisan('claimmd:payers', ['search' => ['molina']])->expectsOutputToContain('no payer list could be read')->assertFailed();
});

test('payerRows copes with a bare list, a nested list and nonsense', function () {
    $rows = [['payer_id' => 'A1', 'payer_name' => 'Alpha']];

    expect(ClaimMdPayersCommand::payerRows($rows))->toBe($rows)
        ->and(ClaimMdPayersCommand::payerRows(['result' => ['payer' => $rows]]))->toBe($rows)
        ->and(ClaimMdPayersCommand::payerRows('text'))->toBe([])
        ->and(ClaimMdPayersCommand::payerRows([]))->toBe([])
        ->and(ClaimMdPayersCommand::payerRows(['a' => 1, 'b' => [1, 2, 3]]))->toBe([]);
});
