<?php

use App\Mail\FormEsignRequestMail;
use App\Models\FormSubmission;
use App\Models\FormTemplate;
use App\Services\FormEsignService;
use App\Services\Integrations\DocuSignClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(fn () => seedModuleBasics());

function makeEsignSubmission(array $clientAttrs = [], array $submissionAttrs = []): FormSubmission
{
    $org = test()->createOrganization();
    $client = test()->createClient($org->id, array_merge([
        'email' => 'signer@example.com',
    ], $clientAttrs));

    $template = FormTemplate::withoutGlobalScopes()->create([
        'organization_id' => $org->id,
        'name' => 'Unit Consent',
        'slug' => 'unit-esign-'.uniqid(),
        'target_type' => FormTemplate::TARGET_CLIENT,
        'fields' => [['key' => 'full_name', 'label' => 'Name', 'type' => 'text']],
        'requires_signature' => true,
        'is_active' => true,
    ]);

    return FormSubmission::withoutGlobalScopes()->create(array_merge([
        'organization_id' => $org->id,
        'form_template_id' => $template->id,
        'subject_type' => \App\Models\Client::class,
        'subject_id' => $client->id,
        'status' => FormSubmission::STATUS_DRAFT,
        'field_values' => ['full_name' => 'Unit Signer'],
        'fields_snapshot' => $template->fields,
    ], $submissionAttrs))->fresh(['template', 'subject']);
}

test('normalizeEmails lowercases dedupes and drops invalid', function () {
    $svc = app(FormEsignService::class);

    expect($svc->normalizeEmails([
        '  Alice@Example.COM ',
        'alice@example.com',
        'not-an-email',
        '',
        null,
        'bob@example.com',
    ]))->toBe(['alice@example.com', 'bob@example.com']);
});

test('subjectEmail returns trimmed email or null', function () {
    $svc = app(FormEsignService::class);
    $org = test()->createOrganization();
    $with = test()->createClient($org->id, ['email' => '  a@b.com  ']);
    $empty = test()->createClient($org->id, ['email' => '']);

    expect($svc->subjectEmail($with))->toBe('a@b.com')
        ->and($svc->subjectEmail($empty))->toBeNull()
        ->and($svc->subjectEmail(null))->toBeNull();
});

test('valora provider sends branded mail sets email_link and signing token', function () {
    Mail::fake();
    $this->mock(DocuSignClient::class, function ($mock) {
        $mock->shouldNotReceive('createEnvelopeForForm');
    });

    $submission = makeEsignSubmission();
    $result = app(FormEsignService::class)->sendForSignature(
        $submission,
        FormEsignService::PROVIDER_VALORA,
    );

    expect($result->status)->toBe(FormSubmission::STATUS_AWAITING_SIGNATURE)
        ->and($result->esign_channel)->toBe('email_link')
        ->and($result->esign_external_id)->toBeNull()
        ->and($result->signing_token)->not->toBeNull()
        ->and($result->expires_at)->not->toBeNull();

    Mail::assertSent(FormEsignRequestMail::class, function ($mail) {
        return $mail->hasTo('signer@example.com');
    });
});

test('valora provider sends to explicit recipient list not subject primary', function () {
    Mail::fake();
    $this->mock(DocuSignClient::class, function ($mock) {
        $mock->shouldNotReceive('createEnvelopeForForm');
    });

    $submission = makeEsignSubmission(['email' => 'primary@example.com']);
    app(FormEsignService::class)->sendForSignature(
        $submission,
        FormEsignService::PROVIDER_VALORA,
        ['secondary@example.com', 'primary@example.com'],
    );

    Mail::assertSent(FormEsignRequestMail::class, fn ($m) => $m->hasTo('secondary@example.com'));
    Mail::assertSent(FormEsignRequestMail::class, fn ($m) => $m->hasTo('primary@example.com'));
    expect(Mail::sent(FormEsignRequestMail::class)->count())->toBe(2);
});

test('valora provider throws when no recipient emails', function () {
    Mail::fake();
    $submission = makeEsignSubmission(['email' => null]);

    expect(fn () => app(FormEsignService::class)->sendForSignature(
        $submission,
        FormEsignService::PROVIDER_VALORA,
    ))->toThrow(RuntimeException::class, 'No recipient email');

    Mail::assertNothingSent();
});

test('invalid provider throws InvalidArgumentException', function () {
    $submission = makeEsignSubmission();

    expect(fn () => app(FormEsignService::class)->sendForSignature($submission, 'fax'))
        ->toThrow(InvalidArgumentException::class, 'Invalid e-sign provider');
});

test('docusign provider succeeds and clears signing token', function () {
    Mail::fake();
    $this->mock(DocuSignClient::class, function ($mock) {
        $mock->shouldReceive('createEnvelopeForForm')
            ->once()
            ->andReturn([
                'success' => true,
                'envelope_id' => 'env-unit-123',
                'message' => 'ok',
            ]);
    });

    $submission = makeEsignSubmission();
    $result = app(FormEsignService::class)->sendForSignature(
        $submission,
        FormEsignService::PROVIDER_DOCUSIGN,
    );

    expect($result->esign_channel)->toBe('docusign')
        ->and($result->esign_external_id)->toBe('env-unit-123')
        ->and($result->signing_token)->toBeNull()
        ->and($result->status)->toBe(FormSubmission::STATUS_AWAITING_SIGNATURE);

    Mail::assertNothingSent();
});

test('docusign provider throws when envelope creation fails', function () {
    Mail::fake();
    $this->mock(DocuSignClient::class, function ($mock) {
        $mock->shouldReceive('createEnvelopeForForm')
            ->once()
            ->andReturn([
                'success' => false,
                'message' => 'DocuSign JWT not configured — using secure in-app link.',
            ]);
    });

    $submission = makeEsignSubmission();

    expect(fn () => app(FormEsignService::class)->sendForSignature(
        $submission,
        FormEsignService::PROVIDER_DOCUSIGN,
    ))->toThrow(RuntimeException::class, 'DocuSign JWT not configured');

    Mail::assertNothingSent();
});

test('auto provider always mails and records docusign when envelope succeeds', function () {
    Mail::fake();
    $this->mock(DocuSignClient::class, function ($mock) {
        $mock->shouldReceive('createEnvelopeForForm')
            ->once()
            ->andReturn([
                'success' => true,
                'envelope_id' => 'env-auto-9',
            ]);
    });

    $submission = makeEsignSubmission();
    $result = app(FormEsignService::class)->sendForSignature(
        $submission,
        FormEsignService::PROVIDER_AUTO,
    );

    expect($result->esign_channel)->toBe('docusign')
        ->and($result->esign_external_id)->toBe('env-auto-9')
        ->and($result->signing_token)->not->toBeNull();

    Mail::assertSent(FormEsignRequestMail::class);
});

test('auto provider still succeeds when docusign fails', function () {
    Mail::fake();
    $this->mock(DocuSignClient::class, function ($mock) {
        $mock->shouldReceive('createEnvelopeForForm')
            ->once()
            ->andReturn(['success' => false, 'message' => 'unavailable']);
    });

    $submission = makeEsignSubmission();
    $result = app(FormEsignService::class)->sendForSignature(
        $submission,
        FormEsignService::PROVIDER_AUTO,
    );

    expect($result->esign_channel)->toBe('email_link')
        ->and($result->esign_external_id)->toBeNull()
        ->and($result->signing_token)->not->toBeNull();

    Mail::assertSent(FormEsignRequestMail::class);
});

test('findByToken returns awaiting submission only', function () {
    Mail::fake();
    $this->mock(DocuSignClient::class, fn ($m) => $m->shouldNotReceive('createEnvelopeForForm'));

    $awaiting = app(FormEsignService::class)->sendForSignature(
        makeEsignSubmission(),
        FormEsignService::PROVIDER_VALORA,
    );

    $draft = makeEsignSubmission();
    $draft->update(['signing_token' => 'draft-token-should-not-match']);

    $svc = app(FormEsignService::class);

    expect($svc->findByToken($awaiting->signing_token)?->id)->toBe($awaiting->id)
        ->and($svc->findByToken('draft-token-should-not-match'))->toBeNull()
        ->and($svc->findByToken('missing'))->toBeNull();
});

test('completeRemoteSign marks signed clears token and rejects wrong status', function () {
    Mail::fake();
    $this->mock(DocuSignClient::class, fn ($m) => $m->shouldNotReceive('createEnvelopeForForm'));

    $submission = app(FormEsignService::class)->sendForSignature(
        makeEsignSubmission(),
        FormEsignService::PROVIDER_VALORA,
    );

    $signed = app(FormEsignService::class)->completeRemoteSign($submission, 'Pat Signer', null);

    expect($signed->status)->toBe(FormSubmission::STATUS_SIGNED)
        ->and($signed->signed_by_name)->toBe('Pat Signer')
        ->and($signed->signing_token)->toBeNull()
        ->and($signed->locked_at)->not->toBeNull();

    expect(fn () => app(FormEsignService::class)->completeRemoteSign($signed, 'Again'))
        ->toThrow(RuntimeException::class, 'not awaiting signature');
});
