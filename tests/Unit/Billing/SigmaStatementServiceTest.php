<?php

use App\Services\Billing\SigmaStatementService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('hintsFromFilename parses Sigma download naming convention', function () {
    $hints = app(SigmaStatementService::class)->hintsFromFilename('2026-09-04_9016772973_1734.26.pdf');

    expect($hints['check_eft_date'])->toBe('2026-09-04')
        ->and($hints['check_eft_no'])->toBe('9016772973')
        ->and($hints['check_eft_amount'])->toBe(1734.26)
        ->and($hints['meta']['parsed_from_filename'])->toBeTrue();
});

test('hintsFromFilename ignores unrelated names', function () {
    $hints = app(SigmaStatementService::class)->hintsFromFilename('remittance-advice.pdf');

    expect($hints['check_eft_no'])->toBeNull()
        ->and($hints['check_eft_amount'])->toBeNull()
        ->and($hints['check_eft_date'])->toBeNull();
});

test('store persists pdf and applies filename hints when metadata omitted', function () {
    Storage::fake('local');
    $org = $this->createOrganization();
    $user = $this->createUser(\App\Models\User::ROLE_ADMIN, ['organization_id' => $org->id]);

    $path = base_path('tests/Fixtures/sigma/eft_statement_sample.pdf');
    $file = new UploadedFile($path, '2026-09-04_9016772973_1734.26.pdf', 'application/pdf', null, true);

    $statement = app(SigmaStatementService::class)->store($file, $org->id, $user, ['source' => 'api']);

    expect($statement->organization_id)->toBe($org->id)
        ->and($statement->check_eft_no)->toBe('9016772973')
        ->and((float) $statement->check_eft_amount)->toBe(1734.26)
        ->and($statement->check_eft_date->toDateString())->toBe('2026-09-04')
        ->and($statement->original_name)->toBe('2026-09-04_9016772973_1734.26.pdf')
        ->and($statement->path)->not->toBeEmpty();

    Storage::disk('local')->assertExists($statement->path);
});

test('store prefers explicit metadata over filename hints', function () {
    Storage::fake('local');
    $org = $this->createOrganization();

    $path = base_path('tests/Fixtures/sigma/eft_statement_sample.pdf');
    $file = new UploadedFile($path, '2026-09-04_9016772973_1734.26.pdf', 'application/pdf', null, true);

    $statement = app(SigmaStatementService::class)->store($file, $org->id, null, [
        'document_id' => 'EFT 491 260000967484',
        'check_eft_no' => '202609016772973',
        'check_eft_date' => '2026-09-03',
        'check_eft_amount' => 1734.26,
    ]);

    expect($statement->document_id)->toBe('EFT 491 260000967484')
        ->and($statement->check_eft_no)->toBe('202609016772973')
        ->and($statement->check_eft_date->toDateString())->toBe('2026-09-03');
});
