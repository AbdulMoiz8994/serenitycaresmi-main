<?php

use App\Models\Document;
use App\Models\User;
use App\Services\DocumentStorageService;
use App\Support\Access;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Access::syncCatalog();
    Storage::fake('local');
});

function makeLandscapeIdJpegBytes(): string
{
    $img = imagecreatetruecolor(600, 400);
    $bg = imagecolorallocate($img, 210, 210, 210);
    imagefill($img, 0, 0, $bg);
    $face = imagecolorallocate($img, 90, 50, 30);
    imagefilledrectangle($img, 40, 90, 200, 340, $face);
    ob_start();
    imagejpeg($img, null, 90);
    $bytes = ob_get_clean();
    imagedestroy($img);

    return $bytes;
}

function makeLandscapeIdUploadedFile(string $name = 'front-id.jpg'): UploadedFile
{
    $bytes = makeLandscapeIdJpegBytes();
    $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'id-'.uniqid('', true).'.jpg';
    file_put_contents($path, $bytes);

    return new UploadedFile($path, $name, 'image/jpeg', null, true);
}

function makePdfWithEmbeddedJpeg(): string
{
    $jpeg = makeLandscapeIdJpegBytes();
    $flate = gzcompress($jpeg);
    $pdf = "%PDF-1.4\n"
        ."1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n"
        ."2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n"
        ."3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 200] /Contents 4 0 R >>endobj\n"
        ."4 0 obj<< /Length 0 >>stream\nendstream\nendobj\n"
        ."5 0 obj<< /Type /XObject /Subtype /Image /Width 600 /Height 400 "
        ."/ColorSpace /DeviceRGB /Filter [/FlateDecode/DCTDecode] /Length ".strlen($flate)." >>\n"
        ."stream\n".$flate."\nendstream\nendobj\n"
        ."xref\n0 5\ntrailer<< /Root 1 0 R >>\nstartxref\n0\n%%EOF\n";

    $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'dm-embed-'.uniqid('', true).'.pdf';
    file_put_contents($path, $pdf);

    return $path;
}

test('storeIdScan from a landscape image sets client photo_path', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id);
    $svc = app(DocumentStorageService::class);

    [, $photoPath] = $svc->storeIdScan(makeLandscapeIdUploadedFile(), $client, 'ID — Test Client');

    expect($photoPath)->not->toBeNull()
        ->and($client->fresh()->photo_path)->toBe($photoPath);
    Storage::disk('local')->assertExists($photoPath);
});

test('deriveProfilePhotoFromPath extracts a photo from a PDF with an embedded JPEG', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id);
    $svc = app(DocumentStorageService::class);
    $pdfPath = makePdfWithEmbeddedJpeg();

    try {
        $photoPath = $svc->deriveProfilePhotoFromPath($client, $pdfPath);
        expect($photoPath)->not->toBeNull();
        Storage::disk('local')->assertExists($photoPath);
    } finally {
        @unlink($pdfPath);
    }
});

test('client scan-id route updates photo_path from a PNG upload', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id);
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);

    $this->actingAsWithTwoFactor($admin)
        ->post(route('clients.scan-id', $client->id), [
            'id_document' => makeLandscapeIdUploadedFile('scan.png'),
        ])
        ->assertRedirect();

    $client->refresh();
    expect($client->photo_path)->not->toBeNull();
    Storage::disk('local')->assertExists($client->photo_path);
});

test('caregiver pick-existing front ID sets photo_path', function () {
    $org = $this->createOrganization();
    $caregiver = $this->createEmployee($org->id, ['position' => 'Caregiver', 'photo_path' => null]);
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);

    $relative = 'documents/Employee/'.$caregiver->id.'/existing-front.jpg';
    Storage::disk('local')->put($relative, makeLandscapeIdJpegBytes());

    $doc = $this->createDocument($org->id, $caregiver, [
        'name' => 'Drivers License',
        'type' => 'ID',
        'path' => $relative,
        'mime_type' => 'image/jpeg',
        'original_filename' => 'existing-front.jpg',
        'category' => 'Intake & Identity',
    ]);

    $this->actingAsWithTwoFactor($admin)
        ->post(route('caregivers.scan-id', $caregiver->id), [
            'existing_front_id' => $doc->id,
        ])
        ->assertRedirect();

    $caregiver->refresh();
    expect($caregiver->photo_path)->not->toBeNull()
        ->and($doc->fresh()->name)->toStartWith('Front ID');
    Storage::disk('local')->assertExists($caregiver->photo_path);
});

test('document upload typed as ID sets the chart photo', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id);
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);

    $this->actingAsWithTwoFactor($admin)
        ->post(route('documents.store'), [
            'documentable_type' => 'Client',
            'documentable_id' => $client->id,
            'name' => 'Photo ID',
            'type' => 'ID',
            'category' => 'Intake & Identity',
            'file' => makeLandscapeIdUploadedFile('photo-id.jpg'),
        ])
        ->assertRedirect();

    expect($client->fresh()->photo_path)->not->toBeNull();
});

test('backfill command dry-run counts people with ID docs and no photo', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['photo_path' => null, 'status' => 'Pending']);
    $relative = 'documents/Client/'.$client->id.'/id.jpg';
    Storage::disk('local')->put($relative, makeLandscapeIdJpegBytes());
    $this->createDocument($org->id, $client, [
        'name' => 'State ID',
        'type' => 'ID',
        'path' => $relative,
        'mime_type' => 'image/jpeg',
        'original_filename' => 'id.jpg',
    ]);

    Artisan::call('charts:backfill-id-photos', ['--org' => $org->id, '--dry-run' => true]);

    expect($client->fresh()->photo_path)->toBeNull();

    $res = app(DocumentStorageService::class)->backfillMissingProfilePhotos($org->id, dryRun: false);
    expect($res['updated'])->toBeGreaterThanOrEqual(1)
        ->and($client->fresh()->photo_path)->not->toBeNull();
});

test('backfill skips Back ID and inactive charts by default', function () {
    $org = $this->createOrganization();
    $svc = app(DocumentStorageService::class);

    $inactive = $this->createClient($org->id, ['photo_path' => null, 'status' => 'Inactive']);
    $inactivePath = 'documents/Client/'.$inactive->id.'/id.jpg';
    Storage::disk('local')->put($inactivePath, makeLandscapeIdJpegBytes());
    $this->createDocument($org->id, $inactive, [
        'name' => 'State ID',
        'type' => 'ID',
        'path' => $inactivePath,
        'mime_type' => 'image/jpeg',
        'original_filename' => 'id.jpg',
    ]);

    $pending = $this->createClient($org->id, ['photo_path' => null, 'status' => 'Pending']);
    $backPath = 'documents/Client/'.$pending->id.'/back.jpg';
    Storage::disk('local')->put($backPath, makeLandscapeIdJpegBytes());
    $this->createDocument($org->id, $pending, [
        'name' => 'Back ID — Test',
        'type' => 'ID',
        'path' => $backPath,
        'mime_type' => 'image/jpeg',
        'original_filename' => 'back-id.jpg',
    ]);

    $res = $svc->backfillMissingProfilePhotos($org->id, dryRun: false);

    expect($inactive->fresh()->photo_path)->toBeNull()
        ->and($pending->fresh()->photo_path)->toBeNull()
        ->and($res['skipped_back_only'])->toBeGreaterThanOrEqual(1);
});

test('isIdDocument recognizes common ID labels', function () {
    $svc = app(DocumentStorageService::class);

    expect($svc->isIdDocument('ID', null))->toBeTrue()
        ->and($svc->isIdDocument(null, 'Front ID — Jane Doe'))->toBeTrue()
        ->and($svc->isIdDocument(null, 'Drivers License'))->toBeTrue()
        ->and($svc->isIdDocument(null, 'Prior Authorization Letter'))->toBeFalse()
        ->and($svc->isIdDocument('MDHHS-6200 Medical Needs', 'Fayez Obeid Medical Needs Form'))->toBeFalse()
        ->and($svc->isIdDocument(null, 'Jane ID Medicaid'))->toBeTrue()
        ->and($svc->isBackIdDocument(null, 'Back ID — Jane'))->toBeTrue()
        ->and($svc->isFrontIdDocument(null, 'Back ID — Jane'))->toBeFalse()
        ->and($svc->isFrontIdDocument('ID', 'Front ID — Jane'))->toBeTrue()
        ->and($svc->isFrontIdDocument('ID', 'Rochelle Social card'))->toBeFalse()
        ->and($svc->isSocialOrSsnDocument('ID', 'Rochelle Social card'))->toBeTrue();
});

test('ai scan-id with client_id files the ID and sets photo_path', function () {
    config()->set('services.anthropic.key', 'test-key');
    config()->set('services.anthropic.model', 'claude-sonnet-4-6');
    \Illuminate\Support\Facades\Http::fake(['api.anthropic.com/*' => \Illuminate\Support\Facades\Http::response([
        'content' => [['type' => 'text', 'text' => json_encode([
            'first_name' => 'Test', 'last_name' => 'Client',
        ])]],
        'stop_reason' => 'end_turn',
        'model' => 'claude-sonnet-4-6',
        'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
    ])]);

    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['photo_path' => null, 'status' => 'Pending']);
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);

    $this->actingAsWithTwoFactor($admin)
        ->post(route('ai.scan-id'), [
            'image' => makeLandscapeIdUploadedFile('scan.png'),
            'client_id' => $client->id,
        ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('result.photo_updated', true);

    $client->refresh();
    expect($client->photo_path)->not->toBeNull()
        ->and($client->documents()->where('type', 'ID')->count())->toBeGreaterThanOrEqual(1);
    Storage::disk('local')->assertExists($client->photo_path);
});
