<?php

use App\Http\Middleware\EnsureAgentApiAccess;
use App\Models\CaregiverAuditLog;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

require_once __DIR__.'/ChampsTestHelpers.php';

// The CHAMPS agents fetch ONE caregiver's MiLogin login at a time from the chart (encrypted at rest), through an
// audited endpoint behind its own ability — not from a second copy of every password in an AWS secret.

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->org = $this->createOrganization();
    $this->agent = $this->createUser(User::ROLE_AI_AGENT, ['organization_id' => $this->org->id]);
});

function asAgent(array $abilities): void
{
    Sanctum::actingAs(test()->agent, $abilities);
}

function withLogin(array $attrs = [])
{
    return champsCaregiver(test()->org->id, 'Eva', 'Login', array_merge([
        'email' => 'Eva@Example.com', 'milogin_user_id' => 'eva.milogin', 'milogin_password' => 'S3cret-pw!',
    ], $attrs));
}

test('the login is served only with the credentials ability, and is never cached', function () {
    $eva = withLogin();

    asAgent([EnsureAgentApiAccess::ABILITY_READ, EnsureAgentApiAccess::ABILITY_WRITE]);
    $this->getJson("/api/software/v1/champs-login/{$eva->id}")->assertForbidden();

    asAgent([EnsureAgentApiAccess::ABILITY_READ, EnsureAgentApiAccess::ABILITY_CREDENTIALS]);
    $response = $this->getJson("/api/software/v1/champs-login/{$eva->id}")->assertOk()
        ->assertExactJson(['user' => 'eva.milogin', 'password' => 'S3cret-pw!', 'email' => 'eva@example.com']);
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('the password is encrypted in the database, and the old username column is the fallback', function () {
    $eva = withLogin(['milogin_user_id' => null, 'champs_username' => 'eva.champs']);

    $raw = DB::table('employees')->where('id', $eva->id)->value('milogin_password');
    expect($raw)->not->toBe('S3cret-pw!')->and($raw)->not->toContain('S3cret');
    expect(Employee::withoutGlobalScopes()->find($eva->id)->milogin_password)->toBe('S3cret-pw!');

    asAgent([EnsureAgentApiAccess::ABILITY_READ, EnsureAgentApiAccess::ABILITY_CREDENTIALS]);
    $this->getJson("/api/software/v1/champs-login/{$eva->id}")->assertOk()->assertJsonPath('user', 'eva.champs');
});

test('another organization, a caregiver who left, or a half-filled login is a 404', function () {
    $other = $this->createOrganization(['name' => 'Other Org']);
    $theirs = $this->createEmployee($other->id, ['first_name' => 'Not', 'last_name' => 'Mine', 'position' => 'Caregiver',
        'milogin_user_id' => 'x', 'milogin_password' => 'y']);
    $gone = withLogin(['status' => 'Terminated']);
    $noPassword = champsCaregiver($this->org->id, 'No', 'Password', ['milogin_user_id' => 'np']);
    $noUser = champsCaregiver($this->org->id, 'No', 'User', ['milogin_password' => 'pw']);

    asAgent([EnsureAgentApiAccess::ABILITY_READ, EnsureAgentApiAccess::ABILITY_CREDENTIALS]);
    foreach ([$theirs, $gone, $noPassword, $noUser] as $e) {
        $this->getJson("/api/software/v1/champs-login/{$e->id}")->assertNotFound()->assertJsonMissingPath('password');
    }
    $this->getJson('/api/software/v1/champs-login/999999')->assertNotFound();
});

test('every use is written to the caregiver audit trail without the password', function () {
    $eva = withLogin();
    asAgent([EnsureAgentApiAccess::ABILITY_READ, EnsureAgentApiAccess::ABILITY_CREDENTIALS]);

    $this->getJson("/api/software/v1/champs-login/{$eva->id}")->assertOk();

    $log = CaregiverAuditLog::where('employee_id', $eva->id)->where('action', 'Credential used')->sole();
    expect($log->actor_type)->toBe('agent')->and($log->source)->toBe('Agent API');
    expect(json_encode($log->toArray()))->not->toContain('S3cret');
});

test('tables say whether a login is on file but never carry it', function () {
    withLogin();
    champsCaregiver($this->org->id, 'No', 'Login');
    asAgent([EnsureAgentApiAccess::ABILITY_READ]);

    $response = $this->getJson('/api/software/v1/champs_status')->assertOk();
    $rows = collect($response->json('rows'))->keyBy('caregiver_name');
    expect($rows['Eva Login']['has_login'])->toBe('yes')->and($rows['No Login']['has_login'])->toBe('no');
    expect($response->getContent())->not->toContain('S3cret')->not->toContain('eva.milogin');
});

test('staff set the login on the caregiver chart: write-only, encrypted, audited, blank keeps it', function () {
    $staff = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $this->org->id]);
    $eva = champsCaregiver($this->org->id, 'Eva', 'Chart');

    $this->actingAsWithTwoFactor($staff)
        ->post(route('caregivers.update', $eva->id), ['milogin_user_id' => 'eva.new', 'milogin_password' => 'Typed-pw-1'])
        ->assertRedirect();

    $fresh = Employee::withoutGlobalScopes()->find($eva->id);
    expect($fresh->milogin_user_id)->toBe('eva.new')->and($fresh->milogin_password)->toBe('Typed-pw-1');
    expect(DB::table('employees')->where('id', $eva->id)->value('milogin_password'))->not->toContain('Typed-pw-1');

    // A blank password box keeps the saved one.
    $this->actingAsWithTwoFactor($staff)
        ->post(route('caregivers.update', $eva->id), ['milogin_user_id' => 'eva.new', 'milogin_password' => ''])
        ->assertRedirect();
    expect(Employee::withoutGlobalScopes()->find($eva->id)->milogin_password)->toBe('Typed-pw-1');

    // The audit trail records that it changed, never the value.
    $entries = CaregiverAuditLog::where('employee_id', $eva->id)->get();
    expect($entries->pluck('value_after')->implode(' '))->toContain('MiLogin password');
    expect(json_encode($entries->toArray()))->not->toContain('Typed-pw-1');

    // The chart never prints the password back.
    $page = $this->actingAsWithTwoFactor($staff)->get(route('caregivers.show', ['id' => $eva->id, 'tab' => 'access']))->assertOk();
    $page->assertDontSee('Typed-pw-1', false);
});
