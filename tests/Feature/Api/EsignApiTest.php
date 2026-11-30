<?php

use App\Mail\FormEsignRequestMail;
use App\Models\ApiKey;
use App\Models\FormSubmission;
use App\Models\FormTemplate;
use App\Models\Setting;
use App\Models\User;
use App\Services\FormEsignService;
use App\Services\GlobalSettingsService;
use App\Services\Integrations\DocuSignClient;
use Illuminate\Support\Facades\Mail;

beforeEach(fn () => seedModuleBasics());

function esignPartnerKey(int $orgId, array $overrides = []): ApiKey
{
    return ApiKey::create(array_merge([
        'organization_id' => $orgId,
        'name' => 'Partner e-sign',
        'key' => 'esign_test_'.uniqid(),
        'active' => true,
        'scopes' => [ApiKey::SCOPE_ESIGN],
    ], $overrides));
}

test('esign api rejects missing api key', function () {
    $this->postJson('/api/esign/v1/send', [])
        ->assertUnauthorized()
        ->assertJsonPath('error', 'unauthenticated');
});

test('esign api rejects global api key without org scope', function () {
    $key = ApiKey::create([
        'name' => 'Legacy',
        'key' => 'api_legacy_'.uniqid(),
        'active' => true,
    ]);

    $this->withHeader('X-Api-Key', $key->key)
        ->postJson('/api/esign/v1/send', [])
        ->assertUnauthorized();
});

test('valora provider sends mail and skips docusign', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['email' => 'signer@example.com']);
    $key = esignPartnerKey($org->id);

    Mail::fake();

    $this->mock(DocuSignClient::class, function ($mock) {
        $mock->shouldNotReceive('createEnvelopeForForm');
    });

    $template = FormTemplate::withoutGlobalScopes()->create([
        'organization_id' => $org->id,
        'name' => 'Consent',
        'slug' => 'esign-api-valora',
        'target_type' => FormTemplate::TARGET_CLIENT,
        'fields' => [['key' => 'full_name', 'label' => 'Name']],
        'requires_signature' => true,
        'is_active' => true,
    ]);

    $response = $this->withHeader('X-Api-Key', $key->key)
        ->postJson('/api/esign/v1/send', [
            'template_id' => $template->id,
            'subject_type' => 'client',
            'subject_id' => $client->id,
            'fields' => ['full_name' => 'Signer'],
            'provider' => 'valora',
        ]);

    $response->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('submission.status', FormSubmission::STATUS_AWAITING_SIGNATURE)
        ->assertJsonPath('submission.esign_channel', 'email_link');

    expect($response->json('submission.signing_url'))->toContain('/esign/');

    Mail::assertSent(FormEsignRequestMail::class);
});

test('docusign provider returns 422 when not configured', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['email' => 'signer@example.com']);
    $key = esignPartnerKey($org->id);

    Mail::fake();

    $this->mock(DocuSignClient::class, function ($mock) {
        $mock->shouldReceive('createEnvelopeForForm')
            ->once()
            ->andReturn([
                'success' => false,
                'message' => 'DocuSign JWT not configured — using secure in-app link.',
            ]);
    });

    $template = FormTemplate::withoutGlobalScopes()->create([
        'organization_id' => $org->id,
        'name' => 'Consent DS',
        'slug' => 'esign-api-docusign',
        'target_type' => FormTemplate::TARGET_CLIENT,
        'fields' => [],
        'requires_signature' => true,
        'is_active' => true,
    ]);

    $this->withHeader('Authorization', 'Bearer '.$key->key)
        ->postJson('/api/esign/v1/send', [
            'template_id' => $template->id,
            'subject_type' => 'client',
            'subject_id' => $client->id,
            'provider' => 'docusign',
        ])
        ->assertStatus(422)
        ->assertJsonPath('error', 'invalid');

    Mail::assertNothingSent();
});

test('esign api show and resend work for org key', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['email' => 'resend@example.com']);
    $key = esignPartnerKey($org->id);

    Mail::fake();
    $this->mock(DocuSignClient::class, function ($mock) {
        $mock->shouldNotReceive('createEnvelopeForForm');
    });

    $template = FormTemplate::withoutGlobalScopes()->create([
        'organization_id' => $org->id,
        'name' => 'Resend Form',
        'slug' => 'esign-api-resend',
        'target_type' => FormTemplate::TARGET_CLIENT,
        'fields' => [],
        'requires_signature' => true,
        'is_active' => true,
    ]);

    $send = $this->withHeader('X-Api-Key', $key->key)
        ->postJson('/api/esign/v1/send', [
            'template_id' => $template->id,
            'subject_type' => 'client',
            'subject_id' => $client->id,
            'provider' => FormEsignService::PROVIDER_VALORA,
        ])
        ->assertOk();

    $id = $send->json('submission.id');

    $this->withHeader('X-Api-Key', $key->key)
        ->getJson("/api/esign/v1/submissions/{$id}")
        ->assertOk()
        ->assertJsonPath('submission.id', $id);

    $this->withHeader('X-Api-Key', $key->key)
        ->postJson("/api/esign/v1/submissions/{$id}/resend", [
            'provider' => 'valora',
        ])
        ->assertOk()
        ->assertJsonPath('submission.status', FormSubmission::STATUS_AWAITING_SIGNATURE);

    expect(Mail::sent(FormEsignRequestMail::class)->count())->toBe(2);
});

test('esign api cannot read another organizations submission', function () {
    $orgA = $this->createOrganization();
    $orgB = $this->createOrganization();
    $keyB = esignPartnerKey($orgB->id);

    $submission = FormSubmission::withoutGlobalScopes()->create([
        'organization_id' => $orgA->id,
        'form_template_id' => FormTemplate::withoutGlobalScopes()->create([
            'organization_id' => $orgA->id,
            'name' => 'Other Org',
            'slug' => 'other-org-esign',
            'target_type' => FormTemplate::TARGET_CLIENT,
            'fields' => [],
            'requires_signature' => true,
            'is_active' => true,
        ])->id,
        'subject_type' => \App\Models\Client::class,
        'subject_id' => $this->createClient($orgA->id)->id,
        'status' => FormSubmission::STATUS_AWAITING_SIGNATURE,
        'field_values' => [],
    ]);

    $this->withHeader('X-Api-Key', $keyB->key)
        ->getJson("/api/esign/v1/submissions/{$submission->id}")
        ->assertNotFound();
});

test('staff send with valora provider skips docusign', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);
    $client = $this->createClient($org->id, ['email' => 'staff-valora@example.com']);

    Mail::fake();
    $this->mock(DocuSignClient::class, function ($mock) {
        $mock->shouldNotReceive('createEnvelopeForForm');
    });

    $template = FormTemplate::withoutGlobalScopes()->create([
        'organization_id' => $org->id,
        'name' => 'Staff Valora',
        'slug' => 'staff-valora-esign',
        'target_type' => FormTemplate::TARGET_CLIENT,
        'fields' => [],
        'requires_signature' => true,
        'is_active' => true,
    ]);

    $submission = app(\App\Services\FormsTrackingService::class)->storeSubmission(
        $org->id,
        $template->id,
        $client->id,
        ['full_name' => 'Staff'],
        $admin,
        'send_signature',
        FormEsignService::PROVIDER_VALORA,
    );

    expect($submission->esign_channel)->toBe('email_link');
    Mail::assertSent(FormEsignRequestMail::class);
});

test('staff send to secondary email and optional primary copy', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);
    $client = $this->createClient($org->id, ['email' => 'primary@example.com']);

    Mail::fake();
    $this->mock(DocuSignClient::class, function ($mock) {
        $mock->shouldNotReceive('createEnvelopeForForm');
    });

    $template = FormTemplate::withoutGlobalScopes()->create([
        'organization_id' => $org->id,
        'name' => 'Secondary Email Form',
        'slug' => 'secondary-email-esign',
        'target_type' => FormTemplate::TARGET_CLIENT,
        'fields' => [],
        'requires_signature' => true,
        'is_active' => true,
    ]);

    $this->actingAsWithTwoFactor($admin)
        ->post(route('forms.store', $template->id), [
            'subject_id' => $client->id,
            'action' => 'send_signature',
            'esign_provider' => 'valora',
            'esign_email_choice' => 'secondary',
            'esign_secondary_email' => 'secondary@example.com',
            'esign_also_primary' => '1',
            'fields' => ['full_name' => 'Secondary Test'],
        ])
        ->assertRedirect();

    Mail::assertSent(FormEsignRequestMail::class, fn ($mail) => $mail->hasTo('secondary@example.com'));
    Mail::assertSent(FormEsignRequestMail::class, fn ($mail) => $mail->hasTo('primary@example.com'));
});

test('staff send fails when primary missing and secondary not provided', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);
    $client = $this->createClient($org->id, ['email' => null]);

    Mail::fake();

    $template = FormTemplate::withoutGlobalScopes()->create([
        'organization_id' => $org->id,
        'name' => 'No Email Form',
        'slug' => 'no-email-esign',
        'target_type' => FormTemplate::TARGET_CLIENT,
        'fields' => [],
        'requires_signature' => true,
        'is_active' => true,
    ]);

    $this->actingAsWithTwoFactor($admin)
        ->from(route('forms.fill', $template->id).'?subject_id='.$client->id)
        ->post(route('forms.store', $template->id), [
            'subject_id' => $client->id,
            'action' => 'send_signature',
            'esign_provider' => 'valora',
            'esign_email_choice' => 'primary',
            'fields' => ['full_name' => 'No Email'],
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('esign_primary_email');

    Mail::assertNothingSent();
});

test('staff can enter primary email when empty and it is saved', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);
    $client = $this->createClient($org->id, ['email' => null]);

    Mail::fake();
    $this->mock(DocuSignClient::class, function ($mock) {
        $mock->shouldNotReceive('createEnvelopeForForm');
    });

    $template = FormTemplate::withoutGlobalScopes()->create([
        'organization_id' => $org->id,
        'name' => 'Enter Primary Form',
        'slug' => 'enter-primary-esign',
        'target_type' => FormTemplate::TARGET_CLIENT,
        'fields' => [],
        'requires_signature' => true,
        'is_active' => true,
    ]);

    $this->actingAsWithTwoFactor($admin)
        ->post(route('forms.store', $template->id), [
            'subject_id' => $client->id,
            'action' => 'send_signature',
            'esign_provider' => 'valora',
            'esign_email_choice' => 'primary',
            'esign_primary_email' => 'newprimary@example.com',
            'fields' => ['full_name' => 'New Primary'],
        ])
        ->assertRedirect();

    expect($client->fresh()->email)->toBe('newprimary@example.com');
    Mail::assertSent(FormEsignRequestMail::class, fn ($mail) => $mail->hasTo('newprimary@example.com'));
});

test('sandbox setup requires testing mode enabled via settings dropdown', function () {
    $org = $this->createOrganization();
    $key = esignPartnerKey($org->id);

    $this->getJson('/api/esign/v1/sandbox/status')
        ->assertOk()
        ->assertJsonPath('enabled', false);

    $this->withHeader('X-Api-Key', $key->key)
        ->postJson('/api/esign/v1/sandbox/setup', [
            'email' => 'sandbox-tester@example.com',
        ])
        ->assertForbidden()
        ->assertJsonPath('error', 'forbidden');

    $this->withHeader('X-Api-Key', $key->key)
        ->postJson('/api/esign/v1/sandbox/testing-mode', ['enabled' => true])
        ->assertOk()
        ->assertJsonPath('enabled', true)
        ->assertJsonPath('testing_mode', 'enabled');

    expect(Setting::query()->where('key', 'flags.esign_testing_mode')->value('value_payload'))->toBeTrue()
        ->and(app(GlobalSettingsService::class)->isEsignTestingModeEnabled())->toBeTrue();

    $response = $this->withHeader('X-Api-Key', $key->key)
        ->postJson('/api/esign/v1/sandbox/setup', [
            'email' => 'sandbox-tester@example.com',
            'subject_type' => 'client',
            'full_name' => 'Sandbox Tester',
        ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('subject.email', 'sandbox-tester@example.com');

    $subjectId = $response->json('subject.id');
    $templateId = $response->json('template.id');

    expect($response->json('sample_requests.valora.provider'))->toBe('valora')
        ->and($response->json('sample_requests.docusign.provider'))->toBe('docusign')
        ->and($response->json('sample_requests.auto.provider'))->toBe('auto')
        ->and($response->json('sample_requests.valora.subject_id'))->toBe($subjectId)
        ->and($response->json('sample_requests.valora.template_id'))->toBe($templateId);

    Mail::fake();
    $this->mock(DocuSignClient::class, function ($mock) {
        $mock->shouldNotReceive('createEnvelopeForForm');
    });

    $this->withHeader('X-Api-Key', $key->key)
        ->postJson('/api/esign/v1/send', $response->json('sample_requests.valora'))
        ->assertOk()
        ->assertJsonPath('submission.esign_channel', 'email_link');

    Mail::assertSent(FormEsignRequestMail::class, fn ($mail) => $mail->hasTo('sandbox-tester@example.com'));

    $this->withHeader('X-Api-Key', $key->key)
        ->postJson('/api/esign/v1/sandbox/testing-mode', ['enabled' => false])
        ->assertOk()
        ->assertJsonPath('enabled', false);
});

test('settings page lists and issues live esign api keys without authenticator unlock', function () {
    $org = $this->createOrganization();
    $owner = $this->createUser(User::ROLE_SUPER_ADMIN, ['organization_id' => $org->id]);

    $this->actingAsWithTwoFactor($owner)
        ->get(route('settings.esign-api-keys'))
        ->assertOk()
        ->assertSee('Partner e-sign API', false)
        ->assertSee('Generate key', false);

    $this->actingAsWithTwoFactor($owner)
        ->postJson(route('settings.esign-api-keys.store'), ['name' => 'Mobile partner'])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('organization_id', $org->id);

    $id = ApiKey::query()->where('organization_id', $org->id)->value('id');

    $this->actingAsWithTwoFactor($owner)
        ->deleteJson(route('settings.esign-api-keys.destroy', $id))
        ->assertOk()
        ->assertJsonPath('ok', true);

    expect(ApiKey::query()->whereKey($id)->exists())->toBeFalse();
});

test('sandbox generate key works without login when testing mode enabled', function () {
    $this->createOrganization();

    $this->postJson('/api/esign/v1/sandbox/generate-key')
        ->assertForbidden();

    app(\App\Services\GlobalSettingsService::class)->update([
        'flags.esign_testing_mode' => true,
    ]);

    $plain = $this->postJson('/api/esign/v1/sandbox/generate-key')
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->json('key');

    expect($plain)->toStartWith('esign_');
});

test('guest cannot generate live esign api key from settings', function () {
    $this->postJson(route('settings.esign-api-keys.store'), [])
        ->assertUnauthorized();
});

test('esign openapi and swagger docs are public', function () {
    $yaml = $this->get('/api/esign/v1/openapi.yaml')->assertOk();

    expect($yaml->headers->get('content-type'))->toContain('yaml');

    $body = file_get_contents(base_path('docs/openapi/esign-v1.yaml'));
    expect($body)->toBeString()
        ->and(str_contains($body, 'openapi:'))->toBeTrue()
        ->and(str_contains($body, '/send'))->toBeTrue()
        ->and(str_contains($body, '/library/send'))->toBeTrue()
        ->and(str_contains($body, '/sandbox/setup'))->toBeTrue()
        ->and(str_contains($body, 'name: Docs'))->toBeFalse();

    $liveYaml = $this->get('/api/esign/v1/openapi.yaml?mode=live')->assertOk()->getContent();
    expect($liveYaml)
        ->toContain('/send')
        ->toContain('/library/send')
        ->not->toContain('/sandbox/setup')
        ->not->toContain('name: Sandbox');

    $sandboxYaml = $this->get('/api/esign/v1/openapi.yaml?mode=sandbox')->assertOk()->getContent();
    expect($sandboxYaml)
        ->toContain('/sandbox/setup')
        ->toContain('name: Sandbox');

    $docs = $this->get('/api/esign/v1/docs')->assertOk();
    expect($docs->getContent())
        ->toContain('Partner E-Sign API')
        ->toContain('vc-docs-mode')
        ->toContain('vc-mode-live')
        ->toContain('openapi.yaml?mode=live')
        ->toContain('navigateDocsMode')
        ->toContain('valora_esign_force_reauth')
        ->toContain('option value="live"')
        ->toContain('option value="sandbox"')
        ->toContain('id="vc-quick-test"')
        ->toContain('Quick test')
        ->toContain('Send test')
        ->toContain('Generate')
        ->toContain('Copy')
        ->toContain('sandbox/generate-key')
        ->toContain('/api/esign/v1/send')
        ->toContain('Serenity Cares (email link)')
        ->toContain('DocuSign')
        ->toContain('defaultModelsExpandDepth: -1');

    $sandboxDocs = $this->get('/api/esign/v1/docs?mode=sandbox')->assertOk();
    expect($sandboxDocs->getContent())
        ->toContain('vc-mode-sandbox')
        ->toContain('openapi.yaml?mode=sandbox')
        ->toContain('option value="sandbox" selected');
});

test('partner library send endpoint sends library codes and can save primary', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['email' => null]);
    $key = esignPartnerKey($org->id);

    Mail::fake();
    $this->mock(DocuSignClient::class, function ($mock) {
        $mock->shouldNotReceive('createEnvelopeForForm');
    });

    $pdfPath = \App\Support\FormsLibrary::path('SSHC-CA');
    if (! $pdfPath) {
        $dir = storage_path('app/forms-library');
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($dir.'/SSHC-CA.pdf', '%PDF-1.4 test');
    }

    $this->withHeader('X-Api-Key', $key->key)
        ->postJson('/api/esign/v1/library/send', [
            'subject_type' => 'client',
            'subject_id' => $client->id,
            'codes' => ['SSHC-CA'],
            'provider' => 'valora',
            'email' => 'library-api@example.com',
            'save_primary' => true,
        ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('sent', 1)
        ->assertJsonPath('provider_requested', 'valora');

    expect($client->fresh()->email)->toBe('library-api@example.com');
    Mail::assertSent(FormEsignRequestMail::class, fn ($mail) => $mail->hasTo('library-api@example.com'));
});

test('partner send with email and also_primary mails both', function () {
    $org = $this->createOrganization();
    $client = $this->createClient($org->id, ['email' => 'primary-api@example.com']);
    $key = esignPartnerKey($org->id);

    Mail::fake();
    $this->mock(DocuSignClient::class, function ($mock) {
        $mock->shouldNotReceive('createEnvelopeForForm');
    });

    $template = FormTemplate::withoutGlobalScopes()->create([
        'organization_id' => $org->id,
        'name' => 'Also Primary API',
        'slug' => 'also-primary-api',
        'target_type' => FormTemplate::TARGET_CLIENT,
        'fields' => [],
        'requires_signature' => true,
        'is_active' => true,
    ]);

    $this->withHeader('X-Api-Key', $key->key)
        ->postJson('/api/esign/v1/send', [
            'template_id' => $template->id,
            'subject_type' => 'client',
            'subject_id' => $client->id,
            'provider' => 'valora',
            'email' => 'secondary-api@example.com',
            'also_primary' => true,
        ])
        ->assertOk();

    Mail::assertSent(FormEsignRequestMail::class, fn ($mail) => $mail->hasTo('secondary-api@example.com'));
    Mail::assertSent(FormEsignRequestMail::class, fn ($mail) => $mail->hasTo('primary-api@example.com'));
});

test('chart packet esign endpoint sends for a library code', function () {
    $org = $this->createOrganization();
    $admin = $this->createUser(User::ROLE_ADMIN, ['organization_id' => $org->id]);
    $client = $this->createClient($org->id, ['email' => 'packet@example.com']);

    Mail::fake();
    $this->mock(DocuSignClient::class, function ($mock) {
        $mock->shouldNotReceive('createEnvelopeForForm');
    });

    // Ensure library PDF exists for SSHC-CA (or skip if missing in CI).
    $pdfPath = \App\Support\FormsLibrary::path('SSHC-CA');
    if (! $pdfPath) {
        $dir = storage_path('app/forms-library');
        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        file_put_contents($dir.'/SSHC-CA.pdf', '%PDF-1.4 test');
    }

    $this->actingAsWithTwoFactor($admin)
        ->postJson(route('forms-library.esign', ['type' => 'client', 'id' => $client->id]), [
            'codes' => ['SSHC-CA'],
            'provider' => 'valora',
            'esign_email_choice' => 'primary',
        ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('sent', 1);

    Mail::assertSent(FormEsignRequestMail::class);
    expect(FormTemplate::withoutGlobalScopes()
        ->where('organization_id', $org->id)
        ->where('slug', 'sshc-ca')
        ->exists())->toBeTrue();
});
