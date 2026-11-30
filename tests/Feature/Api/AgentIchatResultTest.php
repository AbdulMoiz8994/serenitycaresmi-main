<?php

use App\Http\Middleware\EnsureAgentApiAccess;
use App\Models\AgentAction;
use App\Models\BackgroundCheck;
use App\Models\CaregiverNote;
use App\Models\Document;
use App\Models\User;
use App\Services\AgentApi\AgentActionApplier;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

// A finished ICHAT report the agent downloaded: filed in the caregiver's documents, never under the wrong
// person, "record found" is flagged (never an auto-disqualification), "no record" waits for approval.

beforeEach(function () {
    Storage::fake('local');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->org = $this->createOrganization();
    $this->agent = $this->createUser(User::ROLE_AI_AGENT, ['organization_id' => $this->org->id]);
    Sanctum::actingAs($this->agent, [EnsureAgentApiAccess::ABILITY_READ, EnsureAgentApiAccess::ABILITY_WRITE]);
    $this->cg = $this->createEmployee($this->org->id, ['first_name' => 'Noora', 'last_name' => 'Sayed', 'position' => 'Caregiver']);
});

function ichatPdf(string $body): UploadedFile
{
    $pdf = new Dompdf\Dompdf;
    $pdf->loadHtml('<html><body>'.$body.'</body></html>');
    $pdf->render();

    return UploadedFile::fake()->createWithContent('ichat-'.md5($body).'.pdf', $pdf->output());
}

const ICHAT_CLEAR = '<p>SAYED, NOORA</p><p>Based on the information provided, a search of the Michigan criminal history file has not been located.</p>';
const ICHAT_HIT = '<p>SAYED, NOORA</p><p>MICHIGAN CRIMINAL HISTORY RECORD INFORMATION FOR SID: 281433</p>';

function sendIchat(UploadedFile $file, array $extra = [])
{
    return test()->post('/api/software/v1/files', array_merge(['file' => $file, 'kind' => 'ichat_result', 'agent' => 'DH-08i', 'person' => 'Noora Sayed', 'searched_on' => '2026-10-02'], $extra), ['Accept' => 'application/json']);
}

test('a clean report is filed in the caregiver documents and the Clear status waits for approval', function () {
    $r = sendIchat(ichatPdf(ICHAT_CLEAR))->assertCreated();

    $r->assertJsonPath('caregiver_id', $this->cg->id)->assertJsonPath('parsed.result', 'clear')->assertJsonPath('proposal.outcome', 'pending_review');
    $doc = Document::find($r->json('document_id'));
    expect($doc->documentable_id)->toBe($this->cg->id)->and($doc->name)->toBe('ICHAT background check 2026-10-02')->and($doc->type)->toBe('ichat');
    // Nothing is cleared yet.
    expect(BackgroundCheck::where('employee_id', $this->cg->id)->where('type', 'ICHAT')->exists())->toBeFalse();

    $reviewer = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $this->org->id, 'name' => 'Rae Viewer']);
    $result = app(AgentActionApplier::class)->approve(AgentAction::where('table_name', 'ichat_results')->first(), $reviewer);

    expect($result->outcome)->toBe('applied');
    $check = BackgroundCheck::where('employee_id', $this->cg->id)->where('type', 'ICHAT')->first();
    expect($check->status)->toBe('Clear')->and($check->last_run->toDateString())->toBe('2026-10-02')
        ->and($check->next_due->toDateString())->toBe('2027-10-02')->and($check->approved_by)->toBe('Rae Viewer');
});

test('a record is flagged at once but is never a disqualification', function () {
    $r = sendIchat(ichatPdf(ICHAT_HIT))->assertCreated();

    $r->assertJsonPath('parsed.result', 'possible_match')->assertJsonPath('proposal', null);
    $check = BackgroundCheck::where('employee_id', $this->cg->id)->where('type', 'ICHAT')->first();
    expect($check->status)->toBe('Flagged')->and($check->result)->toBe('Possible match — review');
    expect($this->cg->refresh()->status)->not->toBe('Inactive')->and($this->cg->status)->not->toBe('Terminated');

    $note = CaregiverNote::where('employee_id', $this->cg->id)->first();
    expect($note->tag)->toBe('Concern')->and($note->body)->toContain('Not an automatic disqualification');
});

test('a report that cannot be read is filed with a note for a person', function () {
    sendIchat(ichatPdf('<p>SAYED, NOORA</p><p>Something unexpected.</p>'))->assertCreated()->assertJsonPath('parsed.result', 'review');

    expect(CaregiverNote::where('employee_id', $this->cg->id)->first()->body)->toContain('could not be read automatically');
    expect(BackgroundCheck::where('employee_id', $this->cg->id)->count())->toBe(0);
});

test('a report that does not name the caregiver is never filed under them', function () {
    $r = sendIchat(ichatPdf('<p>JONES, PAT</p><p>has not been located</p>'))->assertCreated();

    $r->assertJsonPath('document_id', null)->assertJsonPath('caregiver_id', null);
    expect($r->json('problem'))->toContain('does not mention the name');
    expect(Document::count())->toBe(0)->and(BackgroundCheck::count())->toBe(0);
    expect(AgentAction::first()->fields['stored_path'])->not->toBeEmpty();
});

test('an unknown or ambiguous caregiver is kept in the agent inbox', function () {
    $this->createEmployee($this->org->id, ['first_name' => 'Noora', 'last_name' => 'Sayed', 'position' => 'Caregiver']);   // two of them

    $r = sendIchat(ichatPdf(ICHAT_CLEAR))->assertCreated();
    expect($r->json('problem'))->toContain('No unique caregiver')->and($r->json('document_id'))->toBeNull();

    // The agent can disambiguate with the caregiver id it already holds.
    $r2 = sendIchat(ichatPdf(ICHAT_CLEAR.'<p>2</p>'), ['caregiver_id' => $this->cg->id])->assertCreated();
    expect($r2->json('caregiver_id'))->toBe($this->cg->id);
});

test('the same report twice is stored once, and another organization is never matched', function () {
    $bytes = ichatPdf(ICHAT_CLEAR)->getContent();
    sendIchat(UploadedFile::fake()->createWithContent('a.pdf', $bytes))->assertCreated();
    sendIchat(UploadedFile::fake()->createWithContent('a-again.pdf', $bytes))->assertOk()->assertJsonPath('duplicate', true);
    expect(Document::count())->toBe(1);

    $other = $this->createOrganization(['name' => 'Other Org']);
    $this->createEmployee($other->id, ['first_name' => 'Pat', 'last_name' => 'Jones', 'position' => 'Caregiver']);
    $r = sendIchat(ichatPdf('<p>JONES, PAT</p><p>has not been located</p>'), ['person' => 'Pat Jones'])->assertCreated();
    expect($r->json('caregiver_id'))->toBeNull();
});

test('the ICHAT kind needs the write ability like every other file', function () {
    Sanctum::actingAs($this->agent, [EnsureAgentApiAccess::ABILITY_READ]);

    sendIchat(ichatPdf(ICHAT_CLEAR))->assertForbidden();
});
