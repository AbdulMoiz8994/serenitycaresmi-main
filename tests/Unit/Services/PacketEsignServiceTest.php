<?php

use App\Mail\FormEsignRequestMail;
use App\Models\FormSubmission;
use App\Models\FormTemplate;
use App\Models\User;
use App\Services\FormEsignService;
use App\Services\Integrations\DocuSignClient;
use App\Services\PacketEsignService;
use App\Support\FormsLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    seedModuleBasics();

    $pdfPath = FormsLibrary::path('SSHC-CA');
    if (! $pdfPath) {
        $dir = storage_path('app/forms-library');
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($dir.'/SSHC-CA.pdf', '%PDF-1.4 unit-test');
    }
});

test('packet send with user creates template submission and mails', function () {
    Mail::fake();
    $this->mock(DocuSignClient::class, fn ($m) => $m->shouldNotReceive('createEnvelopeForForm'));

    $org = test()->createOrganization();
    $admin = test()->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);
    $client = test()->createClient($org->id, ['email' => 'packet-unit@example.com']);

    $result = app(PacketEsignService::class)->send(
        $org->id,
        'client',
        $client->id,
        ['SSHC-CA'],
        $admin,
        FormEsignService::PROVIDER_VALORA,
        ['packet-unit@example.com'],
    );

    expect($result['sent'])->toBe(1)
        ->and($result['skipped'])->toBe(0)
        ->and($result['submission_ids'])->toHaveCount(1)
        ->and($result['errors'])->toBe([]);

    $submission = FormSubmission::withoutGlobalScopes()->find($result['submission_ids'][0]);
    expect($submission)->not->toBeNull()
        ->and($submission->status)->toBe(FormSubmission::STATUS_AWAITING_SIGNATURE)
        ->and($submission->created_by_user_id)->toBe($admin->id)
        ->and($submission->esign_channel)->toBe('email_link');

    expect(FormTemplate::withoutGlobalScopes()
        ->where('organization_id', $org->id)
        ->where('slug', 'sshc-ca')
        ->exists())->toBeTrue();

    Mail::assertSent(FormEsignRequestMail::class);
});

test('packet send without user works for partner api path', function () {
    Mail::fake();
    $this->mock(DocuSignClient::class, fn ($m) => $m->shouldNotReceive('createEnvelopeForForm'));

    $org = test()->createOrganization();
    $client = test()->createClient($org->id, ['email' => 'api-packet@example.com']);

    $result = app(PacketEsignService::class)->send(
        $org->id,
        'client',
        $client->id,
        ['SSHC-CA'],
        null,
        FormEsignService::PROVIDER_VALORA,
        ['api-packet@example.com'],
    );

    expect($result['sent'])->toBe(1);

    $submission = FormSubmission::withoutGlobalScopes()->find($result['submission_ids'][0]);
    expect($submission->created_by_user_id)->toBeNull()
        ->and($submission->status)->toBe(FormSubmission::STATUS_AWAITING_SIGNATURE);

    Mail::assertSent(FormEsignRequestMail::class);
});

test('packet send skips unknown and non-esign codes', function () {
    Mail::fake();
    $this->mock(DocuSignClient::class, fn ($m) => $m->shouldNotReceive('createEnvelopeForForm'));

    $org = test()->createOrganization();
    $client = test()->createClient($org->id, ['email' => 'skip@example.com']);

    $result = app(PacketEsignService::class)->send(
        $org->id,
        'client',
        $client->id,
        ['SSHC-CA', 'NOT-A-REAL-CODE-XYZ'],
        null,
        FormEsignService::PROVIDER_VALORA,
        ['skip@example.com'],
    );

    expect($result['sent'])->toBe(1)
        ->and($result['skipped'])->toBe(1)
        ->and($result['errors'][0])->toContain('not in the forms library');
});

test('packet send throws when valora and no emails', function () {
    $org = test()->createOrganization();
    $client = test()->createClient($org->id, ['email' => null]);

    expect(fn () => app(PacketEsignService::class)->send(
        $org->id,
        'client',
        $client->id,
        ['SSHC-CA'],
        null,
        FormEsignService::PROVIDER_VALORA,
        [],
    ))->toThrow(RuntimeException::class, 'No recipient email');
});

test('packet send rejects invalid type', function () {
    $org = test()->createOrganization();
    $client = test()->createClient($org->id);

    expect(fn () => app(PacketEsignService::class)->send(
        $org->id,
        'patient',
        $client->id,
        ['SSHC-CA'],
        null,
        FormEsignService::PROVIDER_VALORA,
        ['a@b.com'],
    ))->toThrow(InvalidArgumentException::class, 'Type must be client or caregiver');
});

test('packet send throws when every code fails', function () {
    Mail::fake();
    $org = test()->createOrganization();
    $client = test()->createClient($org->id, ['email' => 'fail-all@example.com']);

    expect(fn () => app(PacketEsignService::class)->send(
        $org->id,
        'client',
        $client->id,
        ['TOTALLY-MISSING-CODE'],
        null,
        FormEsignService::PROVIDER_VALORA,
        ['fail-all@example.com'],
    ))->toThrow(RuntimeException::class);
});
