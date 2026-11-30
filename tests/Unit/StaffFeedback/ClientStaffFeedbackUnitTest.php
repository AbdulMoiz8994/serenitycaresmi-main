<?php

/**
 * Unit coverage for every Staff Feedback / incomplete-migration item Ali filed
 * (Google Doc + walkthrough video). Maps 1:1 to product requirements so we can
 * confirm resolution with confidence before client sign-off.
 */

use App\Models\CareDetail;
use App\Models\Client;
use App\Models\CoverageType;
use App\Models\Document;
use App\Services\AuthorizationParserService;
use App\Services\ClientDocumentsExportService;
use App\Support\DocumentChecklistItems;

beforeEach(function () {
    // Unit suite uses RefreshDatabase via Pest.php.
});

// ─── 1. Time & Task Sheets ───────────────────────────────────────────────────

test('DHS Time & Task text parse reads monthly total and task rows from fixture', function () {
    $path = base_path('tests/Fixtures/document-migration/time-and-task.txt');
    expect(is_file($path))->toBeTrue();

    $fields = app(AuthorizationParserService::class)->parseDhs((string) file_get_contents($path));

    expect($fields['monthly_hours'] ?? null)->toBe(12.0)
        ->and($fields['task_schedule'] ?? [])->not->toBeEmpty()
        ->and(collect($fields['task_schedule'])->pluck('task')->all())->toContain('Eating');
});

test('DHS vision fallback returns empty when Claude is not configured', function () {
    config(['services.claude.api_key' => null, 'services.anthropic.key' => null]);

    $tmp = tempnam(sys_get_temp_dir(), 'dhs');
    file_put_contents($tmp, '%PDF-1.4 empty scanned stub');

    $out = app(AuthorizationParserService::class)->visionDhs($tmp);
    @unlink($tmp);

    expect($out)->toBe([]);
});

test('sheet monthly total is preferred over task rollup constant 4.345 weeks', function () {
    // Product rule: printed "Total per month" is billing source of truth.
    // 7 days × 30 min = 210 min/week × 4.345 ≈ 15.2 h/mo — but sheet says 12.0.
    $path = base_path('tests/Fixtures/document-migration/time-and-task.txt');
    $fields = app(AuthorizationParserService::class)->parseDhs((string) file_get_contents($path));

    expect($fields['monthly_hours'])->toBe(12.0)
        ->and($fields['monthly_hours'])->not->toBe(round(0.5 * 7 * CareDetail::WEEKS_PER_MONTH / 60, 2));
});

// ─── 2. Compliance recordings folder mapping ─────────────────────────────────

test('wellness call recordings map to the Compliance Forms folder', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id);
    $svc = app(ClientDocumentsExportService::class);

    $doc = $this->createDocument($org->id, $client, [
        'name' => 'Wellness call recording — Oct 10, 2026',
        'category' => 'Wellness Call',
        'folder' => null,
    ]);

    expect($svc->folderFor($doc))->toBe('compliance');
});

test('explicit folder override still wins for wellness recordings', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id);
    $svc = app(ClientDocumentsExportService::class);

    $doc = $this->createDocument($org->id, $client, [
        'name' => 'Wellness call recording — Oct 10, 2026',
        'category' => 'Wellness Call',
        'folder' => 'compliance',
    ]);

    expect($svc->folderFor($doc))->toBe('compliance');
});

test('groupedDocuments excludes archived files', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id);

    $live = $this->createDocument($org->id, $client, ['name' => 'Live ID', 'folder' => 'intake']);
    $this->createDocument($org->id, $client, [
        'name' => 'Wrong slot',
        'folder' => 'intake',
        'archived_at' => now(),
    ]);
    $client->load('documents');

    $grouped = app(ClientDocumentsExportService::class)->groupedDocuments($client);

    expect($grouped)->toHaveCount(1)
        ->and($grouped[0]['document']->id)->toBe($live->id);
});

// ─── 3. Document checklist matching (Missing → On file) ──────────────────────

test('hasAuthorizationDocument matches Authorizations folder and Time and Task names', function () {
    $org = $this->createOrganization();
    $byFolder = $this->createClient($org->id);
    $this->createDocument($org->id, $byFolder, [
        'name' => 'Scan.pdf',
        'folder' => 'authorizations',
    ]);
    $byFolder->load('documents');

    $byName = $this->createClient($org->id);
    $this->createDocument($org->id, $byName, [
        'name' => 'Abdul Time and Task Sheet.pdf',
        'folder' => 'general',
    ]);
    $byName->load('documents');

    $empty = $this->createClient($org->id);
    $empty->load('documents');

    expect($byFolder->hasAuthorizationDocument())->toBeTrue()
        ->and($byName->hasAuthorizationDocument())->toBeTrue()
        ->and($empty->hasAuthorizationDocument())->toBeFalse();
});

test('checklist keyForDocument matches Client ID and Time and Task synonyms', function () {
    expect(DocumentChecklistItems::keyForDocument('Client ID.jpeg', null, 'Intake & Identity'))
        ->toBe('id')
        ->and(DocumentChecklistItems::keyForDocument('Abdul Time and Task Sheet.pdf', null, 'Authorizations'))
        ->toBe('time-and-task-sheet')
        ->and(DocumentChecklistItems::keyForDocument('Molina Prior Auth Letter.pdf', null, 'Authorizations'))
        ->toBe('prior-authorization-letter')
        ->and(DocumentChecklistItems::keyForDocument('Client Health Card.jpeg', null, 'intake'))
        ->toBe('insurance-mco-card')
        ->and(DocumentChecklistItems::keyForDocument('MSA-4676 Medical Needs.pdf', null, null))
        ->toBe('physician-order-medical');
});

// ─── 4. Auth status / Needs Attention gap ────────────────────────────────────

test('authStatus is No auth only when no CareDetail exists', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id);
    $client->load('careDetails', 'coverageType');

    expect($client->authStatus())->toMatchArray(['label' => 'No auth', 'tone' => 'gray']);
});

test('DHS CareDetail without end date reads Active not No auth', function () {
    $org = $this->createOrganization();
    $dhs = CoverageType::firstOrCreate(['name' => 'DHS Home Help']);
    $client = $this->createClient($org->id, ['coverage_type_id' => $dhs->id]);

    CareDetail::create([
        'organization_id' => $org->id,
        'client_id' => $client->id,
        'start_date' => today()->subMonth(),
        'end_date' => null,
        'status' => CareDetail::STATUS_ACTIVE,
        'monthly_hours' => 28,
    ]);
    $client->load('careDetails', 'coverageType');

    expect($client->authStatus()['label'])->toBe('Active')
        ->and($client->authStatus()['tone'])->toBe('green');
});

test('DHS past reassessment date never reads Expired red', function () {
    $org = $this->createOrganization();
    $dhs = CoverageType::firstOrCreate(['name' => 'DHS Home Help']);
    $client = $this->createClient($org->id, ['coverage_type_id' => $dhs->id]);

    CareDetail::create([
        'organization_id' => $org->id,
        'client_id' => $client->id,
        'start_date' => today()->subMonths(8),
        'end_date' => today()->subDays(5),
        'status' => CareDetail::STATUS_ACTIVE,
        'monthly_hours' => 20,
    ]);
    $client->load('careDetails', 'coverageType');

    expect($client->authStatus()['label'])->toBe('Reassessment due')
        ->and($client->authStatus()['tone'])->toBe('amber')
        ->and($client->authStatus()['label'])->not->toBe('Expired');
});

test('MICH CareDetail without end date reads Needs end date not No auth', function () {
    $org = $this->createOrganization();
    $mich = CoverageType::firstOrCreate(['name' => 'MICH']);
    $client = $this->createClient($org->id, ['coverage_type_id' => $mich->id]);

    CareDetail::create([
        'organization_id' => $org->id,
        'client_id' => $client->id,
        'start_date' => today()->subMonth(),
        'end_date' => null,
        'status' => CareDetail::STATUS_ACTIVE,
        'total_units' => 100,
    ]);
    $client->load('careDetails', 'coverageType');

    expect($client->authStatus()['label'])->toBe('Needs end date')
        ->and($client->authStatus()['tone'])->toBe('amber');
});
