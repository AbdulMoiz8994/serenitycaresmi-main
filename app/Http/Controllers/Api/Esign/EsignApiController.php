<?php

namespace App\Http\Controllers\Api\Esign;

use App\Http\Controllers\Controller;
use App\Models\Client;
use App\Models\Employee;
use App\Models\FormSubmission;
use App\Models\FormTemplate;
use App\Services\FormEsignService;
use App\Services\PacketEsignService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use RuntimeException;

class EsignApiController extends Controller
{
    public function __construct(
        protected FormEsignService $esign,
        protected PacketEsignService $packetEsign,
    ) {}

    public function send(Request $request): JsonResponse
    {
        $orgId = (int) $request->attributes->get('esign_organization_id');

        $validated = $request->validate([
            'template_id' => ['required', 'integer'],
            'subject_type' => ['required', 'string', Rule::in(['client', 'caregiver'])],
            'subject_id' => ['required', 'integer'],
            'fields' => ['nullable', 'array'],
            'provider' => ['nullable', 'string', Rule::in(FormEsignService::PROVIDERS)],
            'email' => ['nullable', 'email', 'max:255'],
            'also_primary' => ['nullable', 'boolean'],
        ]);

        $provider = $validated['provider'] ?? FormEsignService::PROVIDER_SERENITYCARESMI;

        $template = FormTemplate::query()
            ->where('organization_id', $orgId)
            ->where('is_active', true)
            ->find($validated['template_id']);

        if (! $template) {
            return $this->error('not_found', 'Form template not found for this organization.', 404);
        }

        $expectedTarget = $validated['subject_type'] === 'caregiver'
            ? FormTemplate::TARGET_EMPLOYEE
            : FormTemplate::TARGET_CLIENT;

        if ($template->target_type !== $expectedTarget) {
            return $this->error(
                'invalid',
                'subject_type does not match this template (expected '.$template->target_type.').',
                422,
            );
        }

        $subjectClass = $expectedTarget === FormTemplate::TARGET_EMPLOYEE
            ? Employee::class
            : Client::class;

        $subject = $subjectClass::query()
            ->where('organization_id', $orgId)
            ->whereKey((int) $validated['subject_id'])
            ->first();

        if (! $subject) {
            return $this->error('not_found', 'Subject not found for this organization.', 404);
        }

        $submission = FormSubmission::create([
            'organization_id' => $orgId,
            'form_template_id' => $template->id,
            'subject_type' => $subjectClass,
            'subject_id' => $subject->id,
            'status' => FormSubmission::STATUS_DRAFT,
            'field_values' => $validated['fields'] ?? [],
            'fields_snapshot' => $template->fields ?? [],
        ]);

        $recipients = null;
        if (! empty($validated['email'])) {
            $recipients = [$validated['email']];
            if ($request->boolean('also_primary')) {
                $primary = $this->esign->subjectEmail($subject);
                if ($primary) {
                    $recipients[] = $primary;
                }
            }
            $recipients = $this->esign->normalizeEmails($recipients);
        }

        try {
            $submission = $this->esign->sendForSignature(
                $submission->fresh(['template', 'subject']),
                $provider,
                $recipients,
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $this->error('invalid', $e->getMessage(), 422);
        }

        return response()->json($this->serialize($submission, $provider));
    }

    /**
     * Send forms by forms-library code(s) for e-signature
     * (same idea as chart Documents → Forms & signatures).
     */
    public function sendLibrary(Request $request): JsonResponse
    {
        $orgId = (int) $request->attributes->get('esign_organization_id');

        $validated = $request->validate([
            'subject_type' => ['required', 'string', Rule::in(['client', 'caregiver'])],
            'subject_id' => ['required', 'integer'],
            'codes' => ['required', 'array', 'min:1'],
            'codes.*' => ['required', 'string', 'max:64'],
            'provider' => ['nullable', 'string', Rule::in(FormEsignService::PROVIDERS)],
            'email' => ['nullable', 'email', 'max:255'],
            'also_primary' => ['nullable', 'boolean'],
            'save_primary' => ['nullable', 'boolean'],
        ]);

        $provider = $validated['provider'] ?? FormEsignService::PROVIDER_SERENITYCARESMI;
        $type = $validated['subject_type'];

        $subjectClass = $type === 'caregiver' ? Employee::class : Client::class;
        $subject = $subjectClass::query()
            ->where('organization_id', $orgId)
            ->whereKey((int) $validated['subject_id'])
            ->first();

        if (! $subject) {
            return $this->error('not_found', 'Subject not found for this organization.', 404);
        }

        $recipients = [];
        if (! empty($validated['email'])) {
            $recipients[] = $validated['email'];
            if ($request->boolean('also_primary')) {
                $primary = $this->esign->subjectEmail($subject);
                if ($primary) {
                    $recipients[] = $primary;
                }
            }
            if ($request->boolean('save_primary') && ! $this->esign->subjectEmail($subject)) {
                $subject->forceFill(['email' => strtolower((string) $validated['email'])])->save();
            }
        } else {
            $primary = $this->esign->subjectEmail($subject);
            if ($primary) {
                $recipients[] = $primary;
            }
        }
        $recipients = $this->esign->normalizeEmails($recipients);

        try {
            $result = $this->packetEsign->send(
                $orgId,
                $type,
                (int) $validated['subject_id'],
                $validated['codes'],
                null,
                $provider,
                $recipients,
            );
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $this->error('invalid', $e->getMessage(), 422);
        }

        return response()->json([
            'ok' => true,
            'message' => $result['sent'] === 1
                ? '1 form sent for e-signature.'
                : $result['sent'].' forms sent for e-signature.',
            'provider_requested' => $provider,
            ...$result,
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $orgId = (int) $request->attributes->get('esign_organization_id');

        $submission = FormSubmission::query()
            ->where('organization_id', $orgId)
            ->with('template')
            ->find($id);

        if (! $submission) {
            return $this->error('not_found', 'Submission not found.', 404);
        }

        return response()->json($this->serialize($submission));
    }

    public function resend(Request $request, int $id): JsonResponse
    {
        $orgId = (int) $request->attributes->get('esign_organization_id');

        $validated = $request->validate([
            'provider' => ['nullable', 'string', Rule::in(FormEsignService::PROVIDERS)],
        ]);

        $submission = FormSubmission::query()
            ->where('organization_id', $orgId)
            ->with(['template', 'subject'])
            ->find($id);

        if (! $submission) {
            return $this->error('not_found', 'Submission not found.', 404);
        }

        if ($submission->status === FormSubmission::STATUS_SIGNED) {
            return $this->error('invalid', 'This form is already signed.', 422);
        }

        if ($submission->status === FormSubmission::STATUS_VOIDED) {
            return $this->error('invalid', 'This form has been voided.', 422);
        }

        $provider = $validated['provider']
            ?? $this->inferProviderFromChannel($submission->esign_channel)
            ?? FormEsignService::PROVIDER_SERENITYCARESMI;

        try {
            $submission = $this->esign->sendForSignature($submission, $provider);
        } catch (InvalidArgumentException|RuntimeException $e) {
            return $this->error('invalid', $e->getMessage(), 422);
        }

        return response()->json($this->serialize($submission, $provider));
    }

    /**
     * @return array<string, mixed>
     */
    private function serialize(FormSubmission $submission, ?string $requestedProvider = null): array
    {
        $signingUrl = null;
        if (
            $submission->signing_token
            && $submission->status === FormSubmission::STATUS_AWAITING_SIGNATURE
        ) {
            $signingUrl = url('/esign/'.$submission->signing_token);
        }

        return [
            'ok' => true,
            'submission' => [
                'id' => $submission->id,
                'status' => $submission->status,
                'provider_requested' => $requestedProvider,
                'esign_channel' => $submission->esign_channel,
                'esign_external_id' => $submission->esign_external_id,
                'esign_sent_at' => $submission->esign_sent_at?->toIso8601String(),
                'expires_at' => $submission->expires_at?->toIso8601String(),
                'signed_at' => $submission->signed_at?->toIso8601String(),
                'template_id' => $submission->form_template_id,
                'template_name' => $submission->template?->name,
                'signing_url' => $signingUrl,
            ],
        ];
    }

    private function inferProviderFromChannel(?string $channel): ?string
    {
        return match ($channel) {
            'docusign' => FormEsignService::PROVIDER_DOCUSIGN,
            'email_link' => FormEsignService::PROVIDER_SERENITYCARESMI,
            default => null,
        };
    }

    private function error(string $error, string $message, int $status): JsonResponse
    {
        return response()->json([
            'ok' => false,
            'error' => $error,
            'message' => $message,
        ], $status);
    }
}
