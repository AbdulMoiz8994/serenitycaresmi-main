<?php

use App\Models\Schedule;
use App\Services\HHA\HHAExchangeClient;
use App\Services\HHA\HHAPhase1TestService;
use App\Services\HHA\HHASyncService;
use App\Services\VisitReportService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'hha.api_url' => 'https://implementation.hhaexchange.com',
        'hha.token_url' => 'https://implementation.hhaexchange.com/identity/connect/token',
        'hha.client_id' => 'reliability-client',
        'hha.client_secret' => 'reliability-secret',
        'hha.attestation_status' => 'approved',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        '*/identity/connect/token' => Http::response(['access_token' => 'fake-token', 'expires_in' => 1800]),
    ]);
    $this->mock(VisitReportService::class, function ($mock) {
        $mock->shouldReceive('hasCleanTimeData')->andReturn(true);
    });
});

function hhaReliabilityHttp(array $overrides = []): void
{
    Http::fake(array_merge([
        '*/api/v2/visits' => Http::response(['transactionId' => 'tx-reliability'], 202),
        '*/api/v2/visits/transactions/*' => Http::response(['status' => 'Pending']),
    ], $overrides));
}

function hhaReliabilityVisit(array $export = []): Schedule
{
    $org = test()->createOrganization();
    $client = test()->createClient($org->id);
    $employee = test()->createEmployee($org->id, [
        'metadata' => ['hha_caregiver' => ['status' => 'synced']],
    ]);

    return test()->createSchedule($org->id, $client->id, $employee->id, [
        'status' => Schedule::STATUS_COMPLETED,
        'actual_clock_in' => now()->subHours(2),
        'actual_clock_out' => now()->subHour(),
        'evv_status' => true,
        'metadata' => ['hha_export' => $export],
    ]);
}

test('accepted visit stays pending then confirms by polling without a second post', function () {
    hhaReliabilityHttp([
        '*/api/v2/visits/transactions/*' => Http::sequence()
            ->push(['status' => 'Pending'])
            ->push(['evvDetails' => [['status' => 'Success', 'evvmsId' => 'confirmed-1']]]),
    ]);
    $visit = hhaReliabilityVisit();
    $sync = app(HHASyncService::class);

    expect($sync->syncVisit($visit))->toBe('pending')
        ->and($visit->fresh()->metadata['hha_export'])->toMatchArray([
            'status' => 'pending', 'transaction_id' => 'tx-reliability', 'poll_attempts' => 1,
        ])
        ->and($visit->fresh()->metadata['hha_export'])->not->toHaveKey('synced_at');

    expect($sync->syncVisit($visit))->toBe('skipped');
    $this->travel(61)->seconds();
    expect($sync->syncVisit($visit))->toBe('synced')
        ->and($visit->fresh()->metadata['hha_export'])->toMatchArray([
            'status' => 'synced', 'evvmsid' => 'confirmed-1', 'poll_attempts' => 2,
        ]);
    expect($sync->syncVisit($visit))->toBe('skipped');

    $posts = Http::recorded(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/api/v2/visits'));
    expect($posts)->toHaveCount(1);
    expect(Http::recorded(fn ($request) => str_ends_with($request->url(), '/identity/connect/token')))->toHaveCount(1);
});

test('transaction validation failure never confirms an id from a failed record', function () {
    hhaReliabilityHttp(['*/api/v2/visits/transactions/*' => Http::response([
        'evvDetails' => [['status' => 'Failed', 'evvmsId' => 'unusable-id', 'message' => 'Office is not found based on Qualifier value']],
    ])]);
    $visit = hhaReliabilityVisit(['status' => 'pending', 'transaction_id' => 'tx-existing']);
    $sync = app(HHASyncService::class);

    expect($sync->syncVisit($visit))->toBe('failed')
        ->and($visit->fresh()->metadata['hha_export'])->toMatchArray([
            'status' => 'rejected', 'message' => 'Office is not found based on Qualifier value',
        ]);
    $this->travel(2)->hours();
    expect($sync->syncVisit($visit))->toBe('skipped');
    Http::assertNotSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/api/v2/visits'));
});

test('transient status failure retains transaction and can confirm later', function () {
    hhaReliabilityHttp(['*/api/v2/visits/transactions/*' => Http::sequence()
        ->push(['message' => 'Temporarily unavailable'], 503)
        ->push(['evvDetails' => [['status' => 'Success', 'evvmsId' => 'confirmed-after-retry']]])]);
    $visit = hhaReliabilityVisit(['status' => 'pending', 'transaction_id' => 'tx-existing']);
    $sync = app(HHASyncService::class);

    expect($sync->syncVisit($visit))->toBe('pending')
        ->and($visit->fresh()->metadata['hha_export']['transaction_id'])->toBe('tx-existing');
    $this->travel(61)->seconds();
    expect($sync->syncVisit($visit))->toBe('synced');
    Http::assertNotSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/api/v2/visits'));
});

test('polling is bounded and requires review after 24 unconfirmed checks', function () {
    hhaReliabilityHttp();
    $visit = hhaReliabilityVisit(['status' => 'pending', 'transaction_id' => 'tx-existing', 'poll_attempts' => 23]);
    $sync = app(HHASyncService::class);

    expect($sync->syncVisit($visit))->toBe('failed')
        ->and($visit->fresh()->metadata['hha_export']['status'])->toBe('needs_review');
    $this->travel(2)->hours();
    expect($sync->syncVisit($visit))->toBe('skipped');
});

test('legacy accepted metadata polls its saved transaction instead of reposting', function () {
    hhaReliabilityHttp(['*/api/v2/visits/transactions/*' => Http::response(['status' => 'Success', 'evvmsId' => 'legacy-confirmed'])]);
    $visit = hhaReliabilityVisit(['status' => 'synced', 'transaction_id' => 'tx-legacy', 'evvmsid' => null]);

    expect(app(HHASyncService::class)->syncVisit($visit))->toBe('synced')
        ->and($visit->fresh()->metadata['hha_export']['evvmsid'])->toBe('legacy-confirmed');
    Http::assertNotSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/api/v2/visits'));
});

test('legacy accepted visit without transaction requires review instead of duplicate submission', function () {
    hhaReliabilityHttp();
    $visit = hhaReliabilityVisit(['status' => 'synced']);

    expect(app(HHASyncService::class)->syncVisit($visit))->toBe('failed')
        ->and($visit->fresh()->metadata['hha_export']['status'])->toBe('needs_review');
    Http::assertNotSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/api/v2/visits'));
});

test('accepted submission with missing transaction id requires review', function () {
    hhaReliabilityHttp(['*/api/v2/visits' => Http::response([], 202)]);
    $visit = hhaReliabilityVisit();
    $sync = app(HHASyncService::class);

    expect($sync->syncVisit($visit))->toBe('failed')
        ->and($visit->fresh()->metadata['hha_export']['status'])->toBe('needs_review')
        ->and($sync->syncVisit($visit))->toBe('skipped');
});

test('pending attestation blocks scheduled sync and transaction polls without HTTP calls', function () {
    config(['hha.attestation_status' => 'pending']);
    $visit = hhaReliabilityVisit(['status' => 'pending', 'transaction_id' => 'tx-existing']);

    expect(app(HHASyncService::class)->syncVisit($visit))->toBe('skipped')
        ->and(app(HHASyncService::class)->syncPendingVisits())->toMatchArray(['synced' => 0, 'pending' => 0]);
    Http::assertNothingSent();
});

test('pending transaction cannot pass phase one confirmation scenario', function () {
    hhaReliabilityHttp();
    $result = app(HHAPhase1TestService::class)->run('5-002', ['transaction_id' => 'tx-pending']);
    expect($result['success'])->toBeFalse();
});

test('older unconfirmed transactions are not starved by recently confirmed visits', function () {
    hhaReliabilityHttp(['*/api/v2/visits/transactions/*' => Http::response(['status' => 'Success', 'evvmsId' => 'older-confirmed'])]);
    $old = hhaReliabilityVisit(['status' => 'pending', 'transaction_id' => 'tx-old']);
    for ($i = 0; $i < 5; $i++) {
        hhaReliabilityVisit(['status' => 'synced', 'evvmsid' => 'already-'.$i]);
    }

    expect(app(HHASyncService::class)->syncPendingVisits(null, 1)['synced'])->toBe(1)
        ->and($old->fresh()->metadata['hha_export']['evvmsid'])->toBe('older-confirmed');
});

test('pending status with an id and mixed failed batch cannot count as confirmed', function () {
    hhaReliabilityHttp(['*/api/v2/visits/transactions/*' => Http::sequence()
        ->push(['status' => 'Pending', 'evvmsId' => 'not-confirmed'])
        ->push(['evvDetails' => [
            ['status' => 'Success', 'evvmsId' => 'first'],
            ['status' => 'Failed', 'message' => 'Invalid office'],
        ]])]);
    $client = app(HHAExchangeClient::class);
    expect($client->getTransaction('tx-pending')['status'])->toBe('pending')
        ->and($client->getTransaction('tx-mixed')['status'])->toBe('rejected');
});

test('submission connection loss preserves unknown outcome and prevents automatic repost', function () {
    hhaReliabilityHttp(['*/api/v2/visits' => Http::failedConnection()]);
    $visit = hhaReliabilityVisit();
    $sync = app(HHASyncService::class);

    expect($sync->syncVisit($visit))->toBe('failed')
        ->and($visit->fresh()->metadata['hha_export']['status'])->toBe('needs_review')
        ->and($sync->syncVisit($visit))->toBe('skipped');
});

test('status connection loss preserves transaction for a later poll', function () {
    hhaReliabilityHttp(['*/api/v2/visits/transactions/*' => Http::failedConnection()]);
    $visit = hhaReliabilityVisit(['status' => 'pending', 'transaction_id' => 'tx-existing']);

    expect(app(HHASyncService::class)->syncVisit($visit))->toBe('pending')
        ->and($visit->fresh()->metadata['hha_export'])->toMatchArray([
            'status' => 'pending', 'transaction_id' => 'tx-existing', 'poll_attempts' => 1,
        ]);
    Http::assertNotSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/api/v2/visits'));
});

test('overlapping exporter skips a visit already locked by another process', function () {
    $visit = hhaReliabilityVisit();
    $lock = \Illuminate\Support\Facades\Cache::lock('hha.visit.'.$visit->id, 180);
    expect($lock->get())->toBeTrue();
    try {
        expect(app(HHASyncService::class)->syncVisit($visit))->toBe('skipped');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/api/v2/visits'));
    } finally {
        $lock->release();
    }
});

test('oauth cache is isolated when the API credentials or environment change', function () {
    hhaReliabilityHttp();
    $client = app(HHAExchangeClient::class);
    expect($client->isConnected())->toBeTrue()->and($client->isConnected())->toBeTrue();
    config(['hha.client_secret' => 'rotated-secret']);
    expect($client->isConnected())->toBeTrue();
    expect(Http::recorded(fn ($request) => str_ends_with($request->url(), '/identity/connect/token')))->toHaveCount(2);
});

test('caregiver create and update phase one scenarios do not require a visit confirmation id', function () {
    Http::fake(['*/api/v2/caregivers' => Http::response(['transactionId' => 'tx-caregiver'], 200)]);
    $visit = hhaReliabilityVisit();
    // Phase 1 caregiver scenarios refuse to invent a birth date or address.
    $visit->employee->update(['date_of_birth' => '1985-09-19', 'address' => '111 Park St, Detroit, MI 48201']);
    $service = app(HHAPhase1TestService::class);
    expect($service->run('2-001', ['employee_id' => $visit->employee_id, 'allow_real_data' => true])['success'])->toBeTrue()
        ->and($service->run('3-001', ['employee_id' => $visit->employee_id, 'allow_real_data' => true])['success'])->toBeTrue();
});

test('scheduler still reconciles an accepted visit after local cancellation', function () {
    hhaReliabilityHttp(['*/api/v2/visits/transactions/*' => Http::response(['status' => 'Success', 'evvmsId' => 'remote-confirmed'])]);
    $visit = hhaReliabilityVisit(['status' => 'pending', 'transaction_id' => 'tx-existing']);
    $visit->update(['status' => Schedule::STATUS_CANCELLED]);

    expect(app(HHASyncService::class)->syncPendingVisits()['synced'])->toBe(1)
        ->and($visit->fresh()->metadata['hha_export']['evvmsid'])->toBe('remote-confirmed');
    Http::assertNotSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/api/v2/visits'));
});

test('caregiver connection failure does not abort the rest of a visit sync batch', function () {
    hhaReliabilityHttp(['*/api/v2/caregivers' => Http::failedConnection()]);
    $visit = hhaReliabilityVisit();
    $visit->employee->update(['metadata' => []]);

    expect(app(HHASyncService::class)->syncPendingVisits()['failed'])->toBe(1)
        ->and($visit->employee->fresh()->metadata['hha_caregiver']['status'])->toBe('failed');
    Http::assertNotSent(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/api/v2/visits'));
});

test('clock out commits local changes before external export and returns refreshed metadata', function () {
    $visit = hhaReliabilityVisit();
    $visit->update(['status' => Schedule::STATUS_CLOCKED_IN, 'actual_clock_out' => null]);
    $baseline = \Illuminate\Support\Facades\DB::transactionLevel();
    $this->mock(VisitReportService::class, function ($mock) {
        $mock->shouldReceive('hasCleanTimeData')->andReturn(true);
        $mock->shouldReceive('locationMatches')->andReturn(true);
        $mock->shouldReceive('markBillableIfClean')->andReturnNull();
        $mock->shouldReceive('isBillable')->andReturn(true);
    });
    $this->mock(HHASyncService::class, function ($mock) use ($baseline) {
        $mock->shouldReceive('syncVisit')->once()->andReturnUsing(function (Schedule $schedule) use ($baseline) {
            // RefreshDatabase's wrapping transaction is the only allowed one.
            expect(\Illuminate\Support\Facades\DB::transactionLevel())->toBe($baseline)
                ->and($schedule->fresh()->status)->toBe(Schedule::STATUS_COMPLETED);
            $schedule->forceFill(['metadata' => ['hha_export' => ['status' => 'pending']]])->saveQuietly();

            return 'pending';
        });
    });

    $result = app(\App\Services\ScheduleClockService::class)->clockOut($visit, 'Done', 42.33, -83.04);
    expect($result->status)->toBe(Schedule::STATUS_COMPLETED)
        ->and($result->metadata['hha_export']['status'])->toBe('pending');
});

test('clock out remains completed if the best effort exporter fails', function () {
    $visit = hhaReliabilityVisit();
    $visit->update(['status' => Schedule::STATUS_CLOCKED_IN, 'actual_clock_out' => null]);
    $this->mock(VisitReportService::class, function ($mock) {
        $mock->shouldReceive('hasCleanTimeData')->andReturn(true);
        $mock->shouldReceive('locationMatches')->andReturn(true);
        $mock->shouldReceive('markBillableIfClean')->andReturnNull();
        $mock->shouldReceive('isBillable')->andReturn(true);
    });
    $this->mock(HHASyncService::class, fn ($mock) => $mock->shouldReceive('syncVisit')->once()->andThrow(new RuntimeException('Remote service unavailable')));

    $result = app(\App\Services\ScheduleClockService::class)->clockOut($visit);
    expect($result->status)->toBe(Schedule::STATUS_COMPLETED)
        ->and($result->actual_clock_out)->not->toBeNull()
        ->and($visit->fresh()->status)->toBe(Schedule::STATUS_COMPLETED);
});

test('clock out inside a rolled back outer transaction never submits a remote visit', function () {
    $visit = hhaReliabilityVisit();
    $visit->update(['status' => Schedule::STATUS_CLOCKED_IN, 'actual_clock_out' => null]);
    $this->mock(VisitReportService::class, function ($mock) {
        $mock->shouldReceive('hasCleanTimeData')->andReturn(true);
        $mock->shouldReceive('locationMatches')->andReturn(true);
        $mock->shouldReceive('markBillableIfClean')->andReturnNull();
        $mock->shouldReceive('isBillable')->andReturn(true);
    });
    $this->mock(HHASyncService::class, fn ($mock) => $mock->shouldNotReceive('syncVisit'));
    \Illuminate\Support\Facades\DB::beginTransaction();
    try {
        app(\App\Services\ScheduleClockService::class)->clockOut($visit);
    } finally {
        \Illuminate\Support\Facades\DB::rollBack();
    }
    expect($visit->fresh()->status)->toBe(Schedule::STATUS_CLOCKED_IN);
});

test('transaction top-level failure without details rejects and preserves message', function () {
    hhaReliabilityHttp(['*/api/v2/visits/transactions/*' => Http::response([
        'status' => 'Failed',
        'message' => 'Office NPI 101007 Office is not found',
        'evvDetails' => [],
    ])]);
    $visit = hhaReliabilityVisit(['status' => 'pending', 'transaction_id' => 'tx-top-level-fail']);
    $sync = app(HHASyncService::class);

    expect($sync->syncVisit($visit))->toBe('failed')
        ->and($visit->fresh()->metadata['hha_export'])->toMatchArray([
            'status' => 'rejected',
            'message' => 'Office NPI 101007 Office is not found',
        ]);
});

test('http 400 rejection on visit export marks needs_review and prevents duplicate submission', function () {
    hhaReliabilityHttp(['*/api/v2/visits' => Http::response([
        'message' => 'Invalid caregiver external ID or tax ID mismatch',
    ], 400)]);
    $visit = hhaReliabilityVisit();
    $sync = app(HHASyncService::class);

    expect($sync->syncVisit($visit))->toBe('failed')
        ->and($visit->fresh()->metadata['hha_export'])->toMatchArray([
            'status' => 'needs_review',
            'message' => 'Invalid caregiver external ID or tax ID mismatch',
            'http_status' => 400,
        ]);

    $this->travel(2)->hours();
    expect($sync->syncVisit($visit))->toBe('skipped');
    $posts = Http::recorded(fn ($request) => $request->method() === 'POST' && str_ends_with($request->url(), '/api/v2/visits'));
    expect($posts)->toHaveCount(1);
});

test('html gateway error message is sanitized and truncated without storing raw markup', function () {
    $rawHtml = '<html><head><title>502 Bad Gateway</title></head><body><center><h1>502 Bad Gateway</h1></center><hr><center>cloudflare</center>'.str_repeat(' trailing debug information', 50).'</body></html>';
    hhaReliabilityHttp(['*/api/v2/visits' => Http::response($rawHtml, 502)]);
    $visit = hhaReliabilityVisit();
    $sync = app(HHASyncService::class);

    expect($sync->syncVisit($visit))->toBe('failed');
    $message = $visit->fresh()->metadata['hha_export']['message'];
    expect($message)->not->toContain('<html')
        ->and($message)->not->toContain('<h1>')
        ->and(strlen($message))->toBeLessThanOrEqual(505);
});
