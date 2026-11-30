<?php

namespace App\Http\Controllers\Api\Esign;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Employee;
use App\Models\FormTemplate;
use App\Services\AgencyIdentityService;
use App\Services\EsignApiKeyService;
use App\Services\FormEsignService;
use App\Services\GlobalSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

/**
 * Creates disposable org fixtures so partners can Try-it-out in Swagger
 * without manually inventing subject/template IDs.
 *
 * Gated by Settings → Security → "E-sign API testing mode" (dropdown),
 * or the same toggle on the Swagger Test lab (no .env).
 */
class EsignSandboxController extends Controller
{
    public function __construct(
        protected GlobalSettingsService $settings,
        protected EsignApiKeyService $esignKeys,
        protected AgencyIdentityService $agencyIdentity,
    ) {}

    public function status(): JsonResponse
    {
        $enabled = $this->settings->isEsignTestingModeEnabled();

        return response()->json([
            'ok' => true,
            'testing_mode' => $enabled ? 'enabled' : 'disabled',
            'enabled' => $enabled,
            'message' => $enabled
                ? 'E-sign testing mode is Enabled. Sandbox setup is available.'
                : 'E-sign testing mode is Disabled. Enable it in Settings → Security → E-sign API testing mode.',
        ]);
    }

    /**
     * Public sandbox key mint (no login). Only when testing mode is Enabled.
     */
    public function generateKey(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessTestingMode()) {
            return $deny;
        }

        $orgId = $this->agencyIdentity->primaryOrganization()?->id;
        if (! $orgId) {
            return response()->json([
                'ok' => false,
                'error' => 'invalid',
                'message' => 'No organization found to scope a sandbox key.',
            ], 422);
        }

        try {
            $issued = $this->esignKeys->issue((int) $orgId, 'Sandbox Quick test');
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'ok' => false,
                'error' => 'invalid',
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'message' => 'Sandbox key created. Use it only for Try-it-out — live keys belong in Settings → Partner e-sign API.',
            'key' => $issued['plain'],
            'api_key_id' => $issued['api_key']->id,
            'organization_id' => (int) $orgId,
            'name' => $issued['api_key']->name,
        ]);
    }

    public function updateTestingMode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        $this->settings->update([
            'flags.esign_testing_mode' => (bool) $validated['enabled'],
        ]);

        $enabled = $this->settings->isEsignTestingModeEnabled();

        return response()->json([
            'ok' => true,
            'testing_mode' => $enabled ? 'enabled' : 'disabled',
            'enabled' => $enabled,
            'message' => $enabled
                ? 'E-sign testing mode Enabled.'
                : 'E-sign testing mode Disabled.',
        ]);
    }

    public function setup(Request $request): JsonResponse
    {
        if ($deny = $this->denyUnlessTestingMode()) {
            return $deny;
        }

        $orgId = (int) $request->attributes->get('esign_organization_id');

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'subject_type' => ['nullable', 'string', Rule::in(['client', 'caregiver'])],
            'full_name' => ['nullable', 'string', 'max:120'],
            'provider' => ['nullable', 'string', Rule::in(FormEsignService::PROVIDERS)],
        ]);

        $subjectType = $validated['subject_type'] ?? 'client';
        $email = strtolower(trim($validated['email']));
        $fullName = trim((string) ($validated['full_name'] ?? 'Esign Sandbox'));
        [$first, $last] = $this->splitName($fullName);

        if ($subjectType === 'caregiver') {
            $subject = Employee::withoutGlobalScopes()->create([
                'organization_id' => $orgId,
                'first_name' => $first,
                'last_name' => $last !== '' ? $last : 'Sandbox',
                'email' => $email,
                'status' => 'Active',
            ]);
            $targetType = FormTemplate::TARGET_EMPLOYEE;
        } else {
            $subject = Client::withoutGlobalScopes()->create([
                'organization_id' => $orgId,
                'first_name' => $first,
                'last_name' => $last !== '' ? $last : 'Sandbox',
                'email' => $email,
                'status' => 'Active',
            ]);
            $targetType = FormTemplate::TARGET_CLIENT;
        }

        $template = FormTemplate::withoutGlobalScopes()->firstOrCreate(
            [
                'organization_id' => $orgId,
                'slug' => 'esign-sandbox-'.$subjectType,
            ],
            [
                'name' => 'E-Sign Sandbox ('.ucfirst($subjectType).')',
                'description' => 'Auto-created for partner API Try-it-out. Safe to reuse.',
                'target_type' => $targetType,
                'fields' => [
                    ['key' => 'full_name', 'label' => 'Full name', 'type' => 'text'],
                ],
                'requires_signature' => true,
                'is_compliance_required' => false,
                'is_active' => true,
            ],
        );

        if (! $template->is_active || $template->target_type !== $targetType) {
            $template->update([
                'is_active' => true,
                'target_type' => $targetType,
                'requires_signature' => true,
            ]);
        }

        $base = [
            'template_id' => $template->id,
            'subject_type' => $subjectType,
            'subject_id' => $subject->id,
            'fields' => ['full_name' => $fullName],
        ];

        $native = FormEsignService::PROVIDER_SERENITYCARESMI;

        $requests = [
            'serenitycaresmi' => array_merge($base, [
                'provider' => $native,
                'email' => $email,
            ]),
            // Legacy sample key — same payload shape partners already copy
            'valora' => array_merge($base, [
                'provider' => FormEsignService::PROVIDER_VALORA,
                'email' => $email,
            ]),
            'docusign' => array_merge($base, [
                'provider' => 'docusign',
                'email' => $email,
            ]),
            'auto' => array_merge($base, [
                'provider' => 'auto',
                'email' => $email,
            ]),
            'serenitycaresmi_secondary_and_primary' => array_merge($base, [
                'provider' => $native,
                'email' => 'secondary+sandbox@example.com',
                'also_primary' => true,
            ]),
            'library_serenitycaresmi' => [
                'subject_type' => $subjectType,
                'subject_id' => $subject->id,
                'codes' => ['SSHC-CA'],
                'provider' => $native,
                'email' => $email,
                'save_primary' => false,
            ],
            'library_docusign' => [
                'subject_type' => $subjectType,
                'subject_id' => $subject->id,
                'codes' => ['SSHC-CA'],
                'provider' => 'docusign',
                'email' => $email,
            ],
        ];

        $expect = [
            'serenitycaresmi' => [
                'http' => 200,
                'esign_channel' => 'email_link',
                'signing_url' => 'present',
                'mail' => 'FormEsignRequestMail to '.$email,
            ],
            'valora' => [
                'http' => 200,
                'esign_channel' => 'email_link',
                'signing_url' => 'present',
                'mail' => 'FormEsignRequestMail to '.$email.' (legacy provider alias)',
            ],
            'docusign' => [
                'http' => '200 if DocuSign configured, else 422',
                'esign_channel' => 'docusign when success',
                'signing_url' => 'null on DocuSign-only success',
                'mail' => 'none from app (DocuSign emails the signer)',
            ],
            'auto' => [
                'http' => 200,
                'esign_channel' => 'email_link or docusign',
                'signing_url' => 'usually present',
                'mail' => 'always native email to '.$email,
            ],
        ];

        $preferred = $validated['provider'] ?? $native;

        return response()->json([
            'ok' => true,
            'message' => 'Sandbox fixtures ready. Pick a provider from the dropdown, copy JSON, or send a test.',
            'organization_id' => $orgId,
            'preferred_provider' => $preferred,
            'subject' => [
                'type' => $subjectType,
                'id' => $subject->id,
                'email' => $email,
                'name' => trim($first.' '.$last),
            ],
            'template' => [
                'id' => $template->id,
                'name' => $template->name,
                'slug' => $template->slug,
            ],
            'sample_requests' => $requests,
            'expected_results' => $expect,
            'next_steps' => [
                '1. Choose provider (valora / docusign).',
                '2. Use Send test, or copy JSON into POST /send or POST /library/send.',
                '3. For valora/auto, check MAIL_MAILER=log locally or the inbox for '.$email.'.',
                '4. Copy submission.id → GET /submissions/{id} to poll status.',
                '5. Open signing_url from the response to complete a Valora signature.',
            ],
        ]);
    }

    private function denyUnlessTestingMode(): ?JsonResponse
    {
        if ($this->settings->isEsignTestingModeEnabled()) {
            return null;
        }

        return response()->json([
            'ok' => false,
            'error' => 'forbidden',
            'message' => 'E-sign testing mode is Disabled. Enable it under Settings → Security → E-sign API testing mode, or POST /api/esign/v1/sandbox/testing-mode with {"enabled":true}.',
        ], 403);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitName(string $fullName): array
    {
        $fullName = trim(preg_replace('/\s+/', ' ', $fullName) ?? '');
        if ($fullName === '') {
            return ['Esign', 'Sandbox'];
        }

        $parts = explode(' ', $fullName, 2);

        return [$parts[0], $parts[1] ?? 'Sandbox'];
    }
}
