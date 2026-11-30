<?php

/**
 * Path A reconciliation queue: active clients with a PA / Time & Task PDF
 * on the chart but no Care Detail yet.
 */

use App\Models\CareDetail;
use App\Models\CoverageType;
use App\Models\Status;
use App\Models\User;

beforeEach(fn () => seedModuleBasics());

function activeClientStatusId(): int
{
    return Status::firstOrCreate(
        ['entity_type' => 'Client', 'name' => 'Active'],
        ['color' => '#067647', 'sort_order' => 1]
    )->id;
}

test('authorizations page buckets PDF-on-file clients separately from empty charts', function () {
    $org = $this->createOrganization();
    // Super Admin bypasses permission gates reliably in CI/local.
    $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
    $statusId = activeClientStatusId();
    $dhs = CoverageType::firstOrCreate(['name' => 'DHS Home Help']);

    $withPdf = $this->createClient($org->id, [
        'first_name' => 'Has',
        'last_name' => 'Pdf',
        'status' => 'Active',
        'status_id' => $statusId,
        'coverage_type_id' => $dhs->id,
    ]);
    $this->createDocument($org->id, $withPdf, [
        'name' => 'Prior Authorization Letter — Has Pdf',
        'folder' => 'authorizations',
        'category' => 'Authorizations',
    ]);

    $empty = $this->createClient($org->id, [
        'first_name' => 'Truly',
        'last_name' => 'Empty',
        'status' => 'Active',
        'status_id' => $statusId,
        'coverage_type_id' => $dhs->id,
    ]);

    $withCare = $this->createClient($org->id, [
        'first_name' => 'Has',
        'last_name' => 'Care',
        'status' => 'Active',
        'status_id' => $statusId,
        'coverage_type_id' => $dhs->id,
    ]);
    CareDetail::create([
        'organization_id' => $org->id,
        'client_id' => $withCare->id,
        'start_date' => today()->subMonth(),
        'end_date' => today()->addMonths(5),
        'status' => CareDetail::STATUS_ACTIVE,
        'monthly_hours' => 40,
    ]);
    $this->createDocument($org->id, $withCare, [
        'name' => 'Time and Task Sheet',
        'folder' => 'authorizations',
    ]);

    $html = $this->actingAsWithTwoFactor($admin)
        ->get(route('authorizations', ['view' => 'doc_only']))
        ->assertOk()
        ->assertSee('PDF on file — enter auth')
        ->assertSee('Enter on chart')
        ->assertSee('Has Pdf')
        ->assertSee('Truly Empty')
        ->getContent();

    // @js() escapes quotes as \u0022 in the embedded rows payload.
    expect($html)->toContain('doc_only')
        ->and($html)->toContain('\u0022bucket\u0022:\u0022doc_only\u0022')
        ->and($html)->toContain('\u0022bucket\u0022:\u0022none\u0022')
        ->and($html)->toContain('Has Care'); // Care Detail present → not doc_only
});

test('time and task filename without folder still counts as auth document', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
    $statusId = activeClientStatusId();

    $client = $this->createClient($org->id, [
        'first_name' => 'Tt',
        'last_name' => 'Name',
        'status' => 'Active',
        'status_id' => $statusId,
    ]);
    $this->createDocument($org->id, $client, [
        'name' => 'Abdul Time and Task Sheet.pdf',
        'folder' => 'general',
    ]);

    $html = $this->actingAsWithTwoFactor($admin)
        ->get(route('authorizations'))
        ->assertOk()
        ->assertSee('Tt Name')
        ->getContent();

    expect($html)->toContain('\u0022name\u0022:\u0022Tt Name\u0022')
        ->and($html)->toContain('\u0022bucket\u0022:\u0022doc_only\u0022');
});

test('DHS past sheet end date buckets as reassess not expired', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
    $statusId = activeClientStatusId();
    $dhs = CoverageType::firstOrCreate(['name' => 'DHS Home Help']);
    $mich = CoverageType::firstOrCreate(['name' => 'MICH']);

    $dhsClient = $this->createClient($org->id, [
        'first_name' => 'Dhs',
        'last_name' => 'Overdue',
        'status' => 'Active',
        'status_id' => $statusId,
        'coverage_type_id' => $dhs->id,
    ]);
    CareDetail::create([
        'organization_id' => $org->id,
        'client_id' => $dhsClient->id,
        'start_date' => today()->subMonths(8),
        'end_date' => today()->subDays(10),
        'status' => CareDetail::STATUS_ACTIVE,
        'monthly_hours' => 40,
    ]);

    $michClient = $this->createClient($org->id, [
        'first_name' => 'Mich',
        'last_name' => 'Expired',
        'status' => 'Active',
        'status_id' => $statusId,
        'coverage_type_id' => $mich->id,
    ]);
    CareDetail::create([
        'organization_id' => $org->id,
        'client_id' => $michClient->id,
        'start_date' => today()->subMonths(4),
        'end_date' => today()->subDays(10),
        'status' => CareDetail::STATUS_ACTIVE,
        'total_units' => 100,
    ]);

    $html = $this->actingAsWithTwoFactor($admin)
        ->get(route('authorizations', ['view' => 'reassess']))
        ->assertOk()
        ->assertSee('Reassessment due')
        ->assertSee('Dhs Overdue')
        ->getContent();

    expect($html)->toContain('\u0022name\u0022:\u0022Dhs Overdue\u0022')
        ->and($html)->toContain('\u0022bucket\u0022:\u0022reassess\u0022')
        ->and($html)->toContain('\u0022name\u0022:\u0022Mich Expired\u0022')
        ->and($html)->toContain('\u0022bucket\u0022:\u0022exp\u0022')
        ->and($html)->not->toMatch('/Dhs Overdue.{0,120}\\\\u0022bucket\\\\u0022:\\\\u0022exp\\\\u0022/');
});

test('archived authorization pdf does not create doc_only bucket', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);
    $statusId = activeClientStatusId();

    $client = $this->createClient($org->id, [
        'first_name' => 'Archived',
        'last_name' => 'Doc',
        'status' => 'Active',
        'status_id' => $statusId,
    ]);
    $this->createDocument($org->id, $client, [
        'name' => 'Prior Authorization Letter',
        'folder' => 'authorizations',
        'archived_at' => now(),
    ]);

    $html = $this->actingAsWithTwoFactor($admin)
        ->get(route('authorizations'))
        ->assertOk()
        ->assertSee('Archived Doc')
        ->getContent();

    // Client remains in none (no live Care Detail, archived PDF ignored).
    expect($html)->toContain('\u0022name\u0022:\u0022Archived Doc\u0022')
        ->and($html)->toContain('\u0022bucket\u0022:\u0022none\u0022')
        ->and($html)->not->toMatch('/Archived Doc.{0,80}doc_only/');
});
