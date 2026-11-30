<?php

use App\Models\BillingClaimAudit;
use App\Models\PaymentMatchReview;
use App\Models\SigmaImportRun;
use App\Services\SigmaBulkImportService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function sigmaSampleRows(): array
{
    $csv = file_get_contents(base_path('tests/Fixtures/sigma/eft_sample.csv'));

    return array_map('str_getcsv', preg_split('/\r\n|\n|\r/', trim($csv)));
}

test('parseRows maps Sigma EFT headers to line amount invoice and document id', function () {
    $parsed = app(SigmaBulkImportService::class)->parseRows(sigmaSampleRows());

    expect($parsed)->toHaveCount(8)
        ->and($parsed[0])->toMatchArray([
            'client' => 'NIDHAL AL IEDANI',
            'amount' => 1596.38,
            'claim' => 'ASHA04728994-01',
            'reference' => 'EFT 491 260001035963',
            'paid_on' => '9/28/2026',
        ])
        ->and($parsed[0]['period'])->toBe('8/1/2026 - 8/31/2026')
        ->and(array_sum(array_column($parsed, 'amount')))->toEqualWithDelta(7931.36, 0.01);
});

test('parseRows does not use check_eft_amount as the line amount', function () {
    $parsed = app(SigmaBulkImportService::class)->parseRows(sigmaSampleRows());

    foreach ($parsed as $row) {
        expect($row['amount'])->not->toBe(7931.36)
            ->and($row['amount'])->toBeLessThan(2000);
    }
});

test('normalizeRow accepts Sigma field names and canonical keys', function () {
    $svc = app(SigmaBulkImportService::class);

    expect($svc->normalizeRow([
        'client_name' => 'SUSAN KESHAVARZI',
        'invoice_number' => 'ASHA04689928-01',
        'line_amount' => '1,041.03',
        'document_id' => 'EFT 491 260000967484',
        'check_eft_date' => '9/3/2026',
        'svc_start' => '7/1/2026',
        'svc_end' => '7/31/2026',
    ]))->toMatchArray([
        'client' => 'SUSAN KESHAVARZI',
        'claim' => 'ASHA04689928-01',
        'amount' => 1041.03,
        'reference' => 'EFT 491 260000967484',
        'paid_on' => '9/3/2026',
        'period' => '7/1/2026 - 7/31/2026',
    ]);

    expect($svc->normalizeRow([
        'client' => 'A',
        'claim' => 'B-1',
        'amount' => 10,
        'reference' => 'EFT 1',
        'paid_on' => '2026-01-01',
        'period' => '2026-01',
    ])['claim'])->toBe('B-1');
});

test('importRows posts exact invoice match and queues the rest for review', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['first_name' => 'Nidhal', 'last_name' => 'Al Iedani']);
    billingClaimAuditRecord($org->id, $client->id, [
        'program_type' => BillingClaimAudit::PROGRAM_DHS,
        'invoice_number' => 'ASHA04728994-01',
        'total_amount' => 1596.38,
        'billing_status' => BillingClaimAudit::BILLING_SUBMITTED,
        'claim_status' => BillingClaimAudit::STATUS_AWAITING_PAYMENT,
        'billing_period' => '2026-08-01',
    ]);

    $rows = app(SigmaBulkImportService::class)->parseRows(sigmaSampleRows());
    $summary = app(SigmaBulkImportService::class)->importRows($rows, $org->id, 'CSV', 'sigma');

    expect($summary['parsed'])->toBe(8)
        ->and($summary['posted'])->toBe(1)
        ->and($summary['review'])->toBe(7)
        ->and($summary['posted_amount'])->toEqualWithDelta(1596.38, 0.01)
        ->and($summary['document_id'])->toBe('EFT 491 260001035963')
        ->and($summary['check_eft_amount'])->toEqualWithDelta(7931.36, 0.01);

    $claim = BillingClaimAudit::withoutGlobalScopes()->where('invoice_number', 'ASHA04728994-01')->first();
    expect((float) $claim->paid_amount)->toBe(1596.38)
        ->and($claim->billing_status)->toBe(BillingClaimAudit::BILLING_PAID)
        ->and($claim->payer_reference)->toBe('EFT 491 260001035963');

    expect(PaymentMatchReview::withoutGlobalScopes()->where('organization_id', $org->id)->where('status', 'open')->count())->toBe(7);
});

test('importRows marks underpaid when remittance is short by more than tolerance', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['first_name' => 'Eric', 'last_name' => 'Larson']);
    billingClaimAuditRecord($org->id, $client->id, [
        'program_type' => BillingClaimAudit::PROGRAM_DHS,
        'invoice_number' => 'ASHA04728994-03',
        'total_amount' => 1200.00,
        'billing_status' => BillingClaimAudit::BILLING_PENDING_PAYMENT,
        'claim_status' => BillingClaimAudit::STATUS_AWAITING_PAYMENT,
        'billing_period' => '2026-08-01',
    ]);

    $summary = app(SigmaBulkImportService::class)->importRows([
        [
            'client' => 'ERIC LARSON',
            'claim' => 'ASHA04728994-03',
            'amount' => 1164.87,
            'reference' => 'EFT 491 260001035963',
            'period' => '8/1/2026 - 8/31/2026',
            'paid_on' => '9/28/2026',
            'hours' => null,
        ],
    ], $org->id);

    expect($summary['posted'])->toBe(1);

    $claim = BillingClaimAudit::withoutGlobalScopes()->where('invoice_number', 'ASHA04728994-03')->first();
    expect($claim->billing_status)->toBe(BillingClaimAudit::BILLING_UNDERPAID)
        ->and((float) $claim->balance_amount)->toEqualWithDelta(35.13, 0.01);
});

test('import of unsupported file type posts nothing', function () {
    $org = $this->createOrganization();
    $file = UploadedFile::fake()->create('advice.pdf', 20, 'application/pdf');

    $summary = app(SigmaBulkImportService::class)->import($file, $org->id);

    expect($summary['mode'])->toBe('unsupported')
        ->and($summary['posted'])->toBe(0)
        ->and($summary['parsed'])->toBe(0);
});

test('csv upload through import() posts matched line from fixture', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['first_name' => 'Nidhal', 'last_name' => 'Al Iedani']);
    billingClaimAuditRecord($org->id, $client->id, [
        'program_type' => BillingClaimAudit::PROGRAM_DHS,
        'invoice_number' => 'ASHA04728994-01',
        'total_amount' => 1596.38,
        'billing_status' => BillingClaimAudit::BILLING_SUBMITTED,
        'claim_status' => BillingClaimAudit::STATUS_AWAITING_PAYMENT,
        'billing_period' => '2026-08-01',
    ]);

    $path = base_path('tests/Fixtures/sigma/eft_sample.csv');
    $file = new UploadedFile($path, 'eft_sample.csv', 'text/csv', null, true);

    $summary = app(SigmaBulkImportService::class)->import($file, $org->id);

    expect($summary['mode'])->toBe('CSV')
        ->and($summary['posted'])->toBe(1)
        ->and($summary['document_id'])->toBe('EFT 491 260001035963');
});

test('name + service month matches HH bill and stores Sigma ASHA for next import', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['first_name' => 'Shelinda', 'last_name' => 'Burk']);
    $bill = billingClaimAuditRecord($org->id, $client->id, [
        'program_type' => BillingClaimAudit::PROGRAM_DHS,
        'claim_number' => 'HH-2026-08-AB12',
        'invoice_number' => null,
        'total_amount' => 3126.96,
        'billing_status' => BillingClaimAudit::BILLING_PENDING_PAYMENT,
        'claim_status' => BillingClaimAudit::STATUS_AWAITING_PAYMENT,
        'billing_period' => '2026-08-01',
        'period_start' => '2026-08-01',
        'period_end' => '2026-08-31',
    ]);

    $svc = app(SigmaBulkImportService::class);
    $first = $svc->importRows([[
        'client' => 'SHELINDA BURK',
        'claim' => 'ASHA04717544-01',
        'amount' => 3126.96,
        'period' => '8/1/2026 - 8/31/2026',
        'reference' => 'EFT 491 260000979807',
        'paid_on' => '9/10/2026',
        'hours' => null,
    ]], $org->id);

    expect($first['posted'])->toBe(1);
    $bill->refresh();
    expect($bill->invoice_number)->toBe('ASHA04717544-01')
        ->and($bill->billing_status)->toBe(BillingClaimAudit::BILLING_PAID);

    // Second remittance with same ASHA exact-matches even if name/amount would be ambiguous.
    $bill->forceFill([
        'billing_status' => BillingClaimAudit::BILLING_PENDING_PAYMENT,
        'claim_status' => BillingClaimAudit::STATUS_AWAITING_PAYMENT,
        'paid_amount' => null,
        'paid_at' => null,
        'payment_status' => null,
    ])->saveQuietly();

    $second = $svc->importRows([[
        'client' => 'SHELINDA BURK',
        'claim' => 'ASHA04717544-01',
        'amount' => 3126.96,
        'period' => '8/1/2026 - 8/31/2026',
        'reference' => 'EFT 491 RETRY',
        'paid_on' => '9/17/2026',
        'hours' => null,
    ]], $org->id);

    expect($second['posted'])->toBe(1)->and($second['review'])->toBe(0);
});

test('same amount across months is disambiguated by service period', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['first_name' => 'Fatme', 'last_name' => 'Hammoud']);
    foreach ([['2026-05-01', 'ASHA-MAY'], ['2026-06-01', 'ASHA-JUN'], ['2026-07-01', 'ASHA-JUL']] as [$period, $label]) {
        billingClaimAuditRecord($org->id, $client->id, [
            'program_type' => BillingClaimAudit::PROGRAM_DHS,
            'claim_number' => 'HH-'.$label,
            'invoice_number' => null,
            'total_amount' => 901.17,
            'billing_status' => BillingClaimAudit::BILLING_PENDING_PAYMENT,
            'claim_status' => BillingClaimAudit::STATUS_AWAITING_PAYMENT,
            'billing_period' => $period,
            'period_start' => $period,
            'period_end' => Carbon\Carbon::parse($period)->endOfMonth()->toDateString(),
        ]);
    }

    $summary = app(SigmaBulkImportService::class)->importRows([
        [
            'client' => 'FATME HAMMOUD',
            'claim' => 'ASHA04717544-32',
            'amount' => 901.17,
            'period' => '6/1/2026 - 6/30/2026',
            'reference' => 'EFT 491 260000979807',
            'paid_on' => '9/10/2026',
            'hours' => null,
        ],
    ], $org->id);

    expect($summary['posted'])->toBe(1)->and($summary['review'])->toBe(0);

    $june = BillingClaimAudit::withoutGlobalScopes()
        ->where('client_id', $client->id)
        ->whereDate('billing_period', '2026-06-01')
        ->first();
    expect($june->billing_status)->toBe(BillingClaimAudit::BILLING_PAID)
        ->and($june->invoice_number)->toBe('ASHA04717544-32');
});

test('re-import skips bill already paid with the same amount', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['first_name' => 'Nidhal', 'last_name' => 'Al Iedani']);
    $bill = billingClaimAuditRecord($org->id, $client->id, [
        'program_type' => BillingClaimAudit::PROGRAM_DHS,
        'invoice_number' => 'ASHA04728994-01',
        'total_amount' => 1596.38,
        'paid_amount' => 1596.38,
        'billing_status' => BillingClaimAudit::BILLING_PAID,
        'claim_status' => BillingClaimAudit::STATUS_PAID,
        'payment_status' => BillingClaimAudit::PAYMENT_PAID_FULL,
        'payer_reference' => 'EFT 491 260001035963',
        'paid_at' => now()->subDay(),
        'billing_period' => '2026-08-01',
    ]);

    $summary = app(SigmaBulkImportService::class)->importRows([[
        'client' => 'NIDHAL AL IEDANI',
        'claim' => 'ASHA04728994-01',
        'amount' => 1596.38,
        'period' => '8/1/2026 - 8/31/2026',
        'reference' => 'EFT 491 260001035963',
        'paid_on' => '9/28/2026',
        'hours' => null,
    ]], $org->id);

    expect($summary['posted'])->toBe(0)
        ->and($summary['skipped'] ?? 0)->toBe(1)
        ->and($summary['review'])->toBe(0);

    $bill->refresh();
    expect(optional($bill->paid_at)?->toDateString())->toBe(now()->subDay()->toDateString());
});

test('re-import does not overwrite a different paid amount', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['first_name' => 'Abir', 'last_name' => 'Bazzi']);
    billingClaimAuditRecord($org->id, $client->id, [
        'program_type' => BillingClaimAudit::PROGRAM_DHS,
        'invoice_number' => 'ASHA04717544-04',
        'total_amount' => 2016.27,
        'paid_amount' => 1515.86,
        'billing_status' => BillingClaimAudit::BILLING_UNDERPAID,
        'claim_status' => BillingClaimAudit::STATUS_AWAITING_PAYMENT,
        'payment_status' => BillingClaimAudit::PAYMENT_UNDERPAID,
        'payer_reference' => 'EFT OLD',
        'paid_at' => now()->subDays(3),
        'billing_period' => '2026-08-01',
    ]);

    $summary = app(SigmaBulkImportService::class)->importRows([[
        'client' => 'ABIR BAZZI',
        'claim' => 'ASHA04717544-04',
        'amount' => 2016.27,
        'period' => '8/1/2026 - 8/31/2026',
        'reference' => 'EFT 491 NEW',
        'paid_on' => '9/10/2026',
        'hours' => null,
    ]], $org->id);

    expect($summary['posted'])->toBe(0)->and($summary['review'])->toBe(1);

    $bill = BillingClaimAudit::withoutGlobalScopes()->where('invoice_number', 'ASHA04717544-04')->first();
    expect((float) $bill->paid_amount)->toEqualWithDelta(1515.86, 0.01);
});

test('re-import does not create duplicate open Couldnt match rows', function () {
    $org = $this->createOrganization();
    $row = [
        'client' => 'UNKNOWN PERSON',
        'claim' => 'ASHA-DUP-01',
        'amount' => 100.00,
        'period' => '8/1/2026 - 8/31/2026',
        'reference' => 'EFT 491 DUP',
        'paid_on' => '9/10/2026',
        'hours' => null,
    ];

    $svc = app(SigmaBulkImportService::class);
    $first = $svc->importRows([$row], $org->id);
    $second = $svc->importRows([$row], $org->id);

    expect($first['review'])->toBe(1)
        ->and($second['review'])->toBe(0)
        ->and($second['skipped'] ?? 0)->toBe(1);

    expect(PaymentMatchReview::withoutGlobalScopes()
        ->where('organization_id', $org->id)
        ->where('raw_claim', 'ASHA-DUP-01')
        ->where('status', PaymentMatchReview::STATUS_OPEN)
        ->count())->toBe(1);
});

test('processRun completes a queued run with posted and review counters', function () {
    Storage::fake('local');
    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['first_name' => 'Nidhal', 'last_name' => 'Al Iedani']);
    billingClaimAuditRecord($org->id, $client->id, [
        'program_type' => BillingClaimAudit::PROGRAM_DHS,
        'invoice_number' => 'ASHA04728994-01',
        'total_amount' => 1596.38,
        'billing_status' => BillingClaimAudit::BILLING_SUBMITTED,
        'claim_status' => BillingClaimAudit::STATUS_AWAITING_PAYMENT,
        'billing_period' => '2026-08-01',
    ]);

    $rows = app(SigmaBulkImportService::class)->parseRows(sigmaSampleRows());
    $run = SigmaImportRun::create([
        'organization_id' => $org->id,
        'status' => SigmaImportRun::STATUS_QUEUED,
        'progress_percent' => 0,
        'progress_stage' => 'queued',
        'lines_total' => count($rows),
        'summary' => ['mode' => 'CSV', 'source' => 'sigma', 'lines' => $rows],
    ]);

    $done = app(SigmaBulkImportService::class)->processRun($run, 3);

    expect($done->status)->toBe(SigmaImportRun::STATUS_COMPLETED)
        ->and($done->posted)->toBe(1)
        ->and($done->review)->toBe(7)
        ->and($done->lines_processed)->toBe(8)
        ->and($done->progress_percent)->toBe(100)
        ->and($done->progressPayload()['done'])->toBeTrue()
        ->and($done->summary['lines'] ?? null)->toBeNull();
});

test('processRun honors cancel between chunks', function () {
    Storage::fake('local');
    $org = $this->createOrganization();
    $rows = [
        [
            'client' => 'UNKNOWN A',
            'claim' => 'ASHA-CANCEL-01',
            'amount' => 10.0,
            'period' => '8/1/2026 - 8/31/2026',
            'reference' => 'EFT CANCEL',
            'paid_on' => '9/10/2026',
            'hours' => null,
        ],
        [
            'client' => 'UNKNOWN B',
            'claim' => 'ASHA-CANCEL-02',
            'amount' => 20.0,
            'period' => '8/1/2026 - 8/31/2026',
            'reference' => 'EFT CANCEL',
            'paid_on' => '9/10/2026',
            'hours' => null,
        ],
        [
            'client' => 'UNKNOWN C',
            'claim' => 'ASHA-CANCEL-03',
            'amount' => 30.0,
            'period' => '8/1/2026 - 8/31/2026',
            'reference' => 'EFT CANCEL',
            'paid_on' => '9/10/2026',
            'hours' => null,
        ],
    ];

    $run = SigmaImportRun::create([
        'organization_id' => $org->id,
        'status' => SigmaImportRun::STATUS_RUNNING,
        'progress_percent' => 33,
        'progress_stage' => 'matching',
        'lines_total' => 3,
        'lines_processed' => 1,
        'posted' => 0,
        'skipped' => 0,
        'review' => 1,
        'posted_amount' => 0,
        'cancel_requested_at' => now(),
        'summary' => [
            'mode' => 'CSV',
            'source' => 'sigma',
            'cursor' => 1,
            'lines' => $rows,
        ],
    ]);

    $done = app(SigmaBulkImportService::class)->processRun($run, 1);

    expect($done->status)->toBe(SigmaImportRun::STATUS_CANCELLED)
        ->and($done->lines_processed)->toBe(1)
        ->and($done->review)->toBe(1)
        ->and($done->progressPayload()['done'])->toBeTrue()
        ->and($done->summary['lines'] ?? null)->toBeNull();

    expect(PaymentMatchReview::withoutGlobalScopes()
        ->where('organization_id', $org->id)
        ->where('status', PaymentMatchReview::STATUS_OPEN)
        ->count())->toBe(0);
});

test('requestCancelRun soft then force cancels', function () {
    $run = SigmaImportRun::create([
        'status' => SigmaImportRun::STATUS_RUNNING,
        'progress_stage' => 'matching',
        'lines_total' => 10,
        'summary' => ['lines' => [['client' => 'X', 'amount' => 1]]],
    ]);

    $soft = app(SigmaBulkImportService::class)->requestCancelRun($run, false);
    expect($soft->status)->toBe(SigmaImportRun::STATUS_RUNNING)
        ->and($soft->cancel_requested_at)->not->toBeNull()
        ->and($soft->progress_stage)->toBe('cancelling');

    $forced = app(SigmaBulkImportService::class)->requestCancelRun($soft, true);
    expect($forced->status)->toBe(SigmaImportRun::STATUS_CANCELLED)
        ->and($forced->progressPayload()['done'])->toBeTrue();
});

test('retryOpenReviews posts previously unmatched lines after invoice numbers are saved', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['first_name' => 'Eric', 'last_name' => 'Larson']);
    $bill = billingClaimAuditRecord($org->id, $client->id, [
        'program_type' => BillingClaimAudit::PROGRAM_DHS,
        'claim_number' => 'HH-2026-08-ZZ99',
        'invoice_number' => null,
        'total_amount' => 1164.87,
        'billing_status' => BillingClaimAudit::BILLING_PENDING_PAYMENT,
        'claim_status' => BillingClaimAudit::STATUS_AWAITING_PAYMENT,
        'billing_period' => '2026-08-01',
        'period_start' => '2026-08-01',
        'period_end' => '2026-08-31',
    ]);

    PaymentMatchReview::create([
        'organization_id' => $org->id,
        'source' => 'sigma',
        'reference' => 'EFT 491 TEST',
        'raw_name' => 'ERIC LARSON',
        'raw_claim' => 'ASHA04728994-03',
        'raw_period' => '8/1/2026 - 8/31/2026',
        'amount' => 1164.87,
        'reason' => 'Amount fits 2 open bills',
        'raw_row' => [
            'client' => 'ERIC LARSON',
            'claim' => 'ASHA04728994-03',
            'amount' => 1164.87,
            'period' => '8/1/2026 - 8/31/2026',
            'reference' => 'EFT 491 TEST',
        ],
        'status' => PaymentMatchReview::STATUS_OPEN,
    ]);

    // Pretend staff / prior post already saved the ASHA on the bill.
    $bill->update(['invoice_number' => 'ASHA04728994-03']);

    $result = app(SigmaBulkImportService::class)->retryOpenReviews($org->id);

    expect($result['posted'])->toBe(1)->and($result['still_open'])->toBe(0);
    $bill->refresh();
    expect($bill->billing_status)->toBe(BillingClaimAudit::BILLING_PAID);
});
