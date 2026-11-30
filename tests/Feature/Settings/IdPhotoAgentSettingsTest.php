<?php

use App\Models\IdPhotoAgentRun;
use App\Models\User;
use App\Support\Access;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Access::syncCatalog();
    Storage::fake('local');
});

function landscapeIdBytes(): string
{
    $img = imagecreatetruecolor(600, 400);
    imagefilledrectangle($img, 40, 90, 200, 340, imagecolorallocate($img, 90, 50, 30));
    ob_start();
    imagejpeg($img);
    $bytes = ob_get_clean();
    imagedestroy($img);

    return $bytes;
}

test('staff id photo agent page loads with run and history tabs', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);

    $this->actingAsWithTwoFactor($admin)
        ->get(route('staff.id-photo-agent'))
        ->assertOk()
        ->assertSee('ID Photo agent')
        ->assertSee('Valora-owned tool')
        ->assertSee('History')
        ->assertSee('Sets profile photos from front IDs')
        ->assertDontSee('Queue job');
});

test('settings id photo url redirects into staff module', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);

    $this->actingAsWithTwoFactor($admin)
        ->get(route('settings.id-photo-agent'))
        ->assertRedirect(route('staff.id-photo-agent'));
});

test('dry run via json creates audit history with people rows', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);
    $client = $this->createClient($org->id, ['photo_path' => null, 'status' => 'Pending', 'first_name' => 'Ada', 'last_name' => 'Lovelace']);

    $relative = 'documents/Client/'.$client->id.'/id.jpg';
    Storage::disk('local')->put($relative, landscapeIdBytes());
    $this->createDocument($org->id, $client, [
        'name' => 'State ID',
        'type' => 'ID',
        'path' => $relative,
        'mime_type' => 'image/jpeg',
        'original_filename' => 'id.jpg',
    ]);

    $this->actingAsWithTwoFactor($admin)
        ->postJson(route('staff.id-photo-agent.run'), [
            'mode' => 'dry_run',
            'scope' => 'clients',
            'client_tabs' => ['pending'],
        ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('run.mode', 'dry_run')
        ->assertJsonPath('run.source', 'staff');

    expect($client->fresh()->photo_path)->toBeNull();

    $run = IdPhotoAgentRun::query()->latest('id')->first();
    expect($run)->not->toBeNull()
        ->and($run->items()->count())->toBeGreaterThanOrEqual(1)
        ->and($run->items()->where('outcome', 'would_update')->exists())->toBeTrue();
});

test('live catch-up via json sets photo and records updated item', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);
    $client = $this->createClient($org->id, ['photo_path' => null, 'status' => 'Active']);

    $relative = 'documents/Client/'.$client->id.'/id.jpg';
    Storage::disk('local')->put($relative, landscapeIdBytes());
    $this->createDocument($org->id, $client, [
        'name' => 'Front ID',
        'type' => 'ID',
        'path' => $relative,
        'mime_type' => 'image/jpeg',
        'original_filename' => 'front-id.jpg',
    ]);

    $response = $this->actingAsWithTwoFactor($admin)
        ->postJson(route('staff.id-photo-agent.run'), [
            'mode' => 'run',
            'scope' => 'clients',
            'client_tabs' => ['active'],
        ])
        ->assertOk()
        ->assertJsonPath('ok', true);

    expect($response->json('message'))->toBeString()->toContain('Catch-up finished');

    expect($client->fresh()->photo_path)->not->toBeNull();

    $run = IdPhotoAgentRun::query()->where('mode', 'run')->latest('id')->first();
    expect($run->items()->where('outcome', 'updated')->where('subject_id', $client->id)->exists())->toBeTrue();
});

test('history endpoint lists runs', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);

    IdPhotoAgentRun::create([
        'organization_id' => $org->id,
        'user_id' => $admin->id,
        'source' => 'staff',
        'mode' => 'dry_run',
        'scope' => 'clients',
        'status' => 'completed',
        'candidates' => 1,
        'with_id' => 1,
        'updated' => 1,
        'no_image' => 0,
        'file_missing' => 0,
        'skipped_back_only' => 0,
        'no_id' => 0,
        'items_count' => 1,
        'finished_at' => now(),
    ]);

    $this->actingAsWithTwoFactor($admin)
        ->getJson(route('staff.id-photo-agent.history'))
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('runs.0.source', 'staff');
});
