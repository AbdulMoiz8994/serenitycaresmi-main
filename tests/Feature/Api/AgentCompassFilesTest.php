<?php

use App\Http\Middleware\EnsureAgentApiAccess;
use App\Models\AgentAction;
use App\Models\CareDetail;
use App\Models\Document;
use App\Models\User;
use App\Services\AgentApi\AgentActionApplier;
use App\Services\AgentApi\Compass\ServiceAuthorizationParser;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

// Files the agent downloads from the DAAA Compass portal (Service Authorization PDFs, reports).

beforeEach(function () {
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->org = $this->createOrganization();
    $this->agent = $this->createUser(User::ROLE_AI_AGENT, ['organization_id' => $this->org->id]);
    Sanctum::actingAs($this->agent, [EnsureAgentApiAccess::ABILITY_READ, EnsureAgentApiAccess::ABILITY_WRITE]);
});

/** A Service Authorization PDF laid out like the one in the DAAA walkthrough video. */
function serviceAuthorizationPdf(?string $html = null): string
{
    $pdf = new Dompdf\Dompdf();
    $pdf->loadHtml($html ?? file_get_contents(base_path('tests/Fixtures/compass/service_authorization.html')));
    $pdf->render();

    return $pdf->output();
}

function uploadSa(string $bytes, string $name = 'Service_Authorization.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $bytes);
}

test('the parser reads the current authorization and ignores past services', function () {
    $r = app(ServiceAuthorizationParser::class)->parsePdf(serviceAuthorizationPdf());

    expect($r)->toMatchArray([
        'compass_id' => '13349-83', 'last_name' => 'BAZZI', 'first_name' => 'ABDULGHANI',
        'service' => 'T1019', 'pa_start' => '2026-07-01', 'pa_end' => '2026-09-28',
        'units_per_week' => 46, 'hours_per_week' => 11.5, 'rate' => 7.46,
        'fund_source' => '963 Humana-MICH PCS', 'sdl' => '3149562',
    ]);
});

test('a PDF that is not a service authorization is not parsed', function () {
    expect(app(ServiceAuthorizationParser::class)->parsePdf(serviceAuthorizationPdf('<p>Monthly Detail Report</p>')))->toBeNull();
});

test('a service authorization is saved in the client file and proposed for approval', function () {
    $client = $this->createClient($this->org->id, ['first_name' => 'Abdulghani', 'last_name' => 'Bazzi']);
    $detail = CareDetail::withoutGlobalScopes()->create([
        'organization_id' => $this->org->id, 'client_id' => $client->id,
        'start_date' => '2026-01-01', 'end_date' => '2026-06-30', 'hours_per_week' => 11.5, 'status' => 'Active',
    ]);

    $res = $this->post('/api/software/v1/files', ['file' => uploadSa(serviceAuthorizationPdf()), 'kind' => 'service_authorization', 'agent' => 'CP-03'], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('client_id', $client->id)
        ->assertJsonPath('problem', null)
        ->assertJsonPath('parsed.units_per_week', 46)
        ->assertJsonPath('proposal.outcome', 'pending_review');

    // Saved in the patient's file.
    $doc = Document::find($res->json('document_id'));
    expect($doc->documentable_id)->toBe($client->id)
        ->and($doc->type)->toBe('daaa_service_authorization')
        ->and($doc->name)->toBe('DAAA Service Authorization 13349-83 (2026-07-01 to 2026-09-28)');
    Storage::disk('local')->assertExists($doc->path);

    // Nothing changes until a person approves.
    expect($detail->refresh()->end_date->toDateString())->toBe('2026-06-30');
    $proposal = AgentAction::find($res->json('proposal.id'));
    expect($proposal->agent)->toBe('CP-03')
        ->and($proposal->fields['units_per_week'])->toBe(46)
        ->and($proposal->fields['rate_per_unit'])->toBe(7.46);

    $reviewer = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $this->org->id]);
    expect(app(AgentActionApplier::class)->approve($proposal, $reviewer)->outcome)->toBe('applied');
    $detail->refresh();
    expect($detail->start_date->toDateString())->toBe('2026-07-01')
        ->and($detail->end_date->toDateString())->toBe('2026-09-28');
});

test('the same PDF uploaded twice is stored once', function () {
    $this->createClient($this->org->id, ['first_name' => 'Abdulghani', 'last_name' => 'Bazzi']);
    $bytes = serviceAuthorizationPdf();

    $this->post('/api/software/v1/files', ['file' => uploadSa($bytes), 'kind' => 'service_authorization'], ['Accept' => 'application/json'])->assertCreated();
    $this->post('/api/software/v1/files', ['file' => uploadSa($bytes), 'kind' => 'service_authorization'], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('duplicate', true);

    expect(Document::count())->toBe(1)
        ->and(AgentAction::where('table_name', 'files')->count())->toBe(1)
        ->and(AgentAction::where('table_name', 'authorizations')->count())->toBe(1);
});

test('an authorization for a client we cannot match is kept in the agent inbox, not attached', function () {
    $res = $this->post('/api/software/v1/files', ['file' => uploadSa(serviceAuthorizationPdf()), 'kind' => 'service_authorization'], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('client_id', null)
        ->assertJsonPath('proposal', null);

    expect($res->json('problem'))->toContain('No unique client named "ABDULGHANI BAZZI"');
    expect(Document::count())->toBe(0);
    $action = AgentAction::find($res->json('id'));
    Storage::disk('local')->assertExists($action->fields['stored_path']);
});

test('a monthly detail CSV is kept in the agent inbox', function () {
    $csv = UploadedFile::fake()->createWithContent('monthly_detail_2026-06.csv', "Participant,Units\nBAZZI ABDULGHANI,184\n");

    $res = $this->post('/api/software/v1/files', ['file' => $csv, 'kind' => 'monthly_detail', 'period' => '2026-06'], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('problem', null);

    $action = AgentAction::find($res->json('id'));
    expect($action->outcome)->toBe('recorded')->and($action->fields['period'])->toBe('2026-06');
    Storage::disk('local')->assertExists($action->fields['stored_path']);
});

test('a Compass notice becomes a note on the client', function () {
    $client = $this->createClient($this->org->id, ['first_name' => 'Sabah', 'last_name' => 'Jaber']);

    $this->postJson('/api/software/v1/compass_notices', [
        'key' => 'Sabah Jaber', 'agent' => 'CP-03', 'compass_id' => '13382-37', 'effective' => '07/01/2026',
        'action_detail' => 'New Service Schedule for T1019-Humana - MC. Occurs every Week on Sunday starting on 07/01/2026 until 09/28/2026.',
    ])->assertCreated()->assertJsonPath('outcome', 'applied');

    $log = \App\Models\ActivityLog::where('subject_id', $client->id)->where('action', 'Agent finding')->first();
    expect($log->description)->toStartWith('Agent CP-03 · DAAA Compass notice: New Service Schedule for T1019')
        ->and($log->description)->toEndWith('(effective 07/01/2026)');
});

test('uploads need the write ability and a valid file type', function () {
    Sanctum::actingAs($this->agent, [EnsureAgentApiAccess::ABILITY_READ]);
    $this->post('/api/software/v1/files', ['file' => uploadSa('x'), 'kind' => 'other'], ['Accept' => 'application/json'])->assertForbidden();

    Sanctum::actingAs($this->agent, [EnsureAgentApiAccess::ABILITY_WRITE]);
    $exe = UploadedFile::fake()->createWithContent('x.exe', 'MZ');
    $this->post('/api/software/v1/files', ['file' => $exe, 'kind' => 'other'], ['Accept' => 'application/json'])->assertStatus(422);
    $this->post('/api/software/v1/files', ['file' => uploadSa('x'), 'kind' => 'bills'], ['Accept' => 'application/json'])->assertStatus(422);
});

test('staff can download an inbox file from Agent activity', function () {
    $res = $this->post('/api/software/v1/files', ['file' => uploadSa(serviceAuthorizationPdf()), 'kind' => 'service_authorization'], ['Accept' => 'application/json']);
    $action = AgentAction::find($res->json('id'));

    seedModuleBasics();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $this->org->id]);
    $this->actingAsWithTwoFactor($admin)->get(route('staff.agents.activity.file', $action))->assertOk();

    $outsider = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $this->createOrganization(['name' => 'Other'])->id]);
    $this->actingAsWithTwoFactor($outsider)->get(route('staff.agents.activity.file', $action))->assertNotFound();
});
