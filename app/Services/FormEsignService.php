<?php

namespace App\Services;

use App\Mail\FormEsignRequestMail;
use App\Models\Client;
use App\Models\Employee;
use App\Models\FormSubmission;
use App\Services\Integrations\DocuSignClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Outbound e-sign with selectable provider:
 * - serenitycaresmi (alias: valora): branded email + /esign link only
 * - docusign: DocuSign envelope required (no native email)
 * - auto: native email always; DocuSign when credentials hydrate (best-effort)
 */
class FormEsignService
{
    public const PROVIDER_SERENITYCARESMI = 'serenitycaresmi';

    /** @deprecated Prefer PROVIDER_SERENITYCARESMI; kept so existing API clients and DB rows keep working */
    public const PROVIDER_VALORA = 'valora';

    public const PROVIDER_DOCUSIGN = 'docusign';

    public const PROVIDER_AUTO = 'auto';

    public const PROVIDERS = [
        self::PROVIDER_SERENITYCARESMI,
        self::PROVIDER_VALORA,
        self::PROVIDER_DOCUSIGN,
        self::PROVIDER_AUTO,
    ];

    public function __construct(
        protected DocuSignClient $docuSign,
    ) {}

    /** Native email-link providers (canonical + legacy alias). */
    public static function isNativeEmailProvider(string $provider): bool
    {
        return in_array($provider, [self::PROVIDER_SERENITYCARESMI, self::PROVIDER_VALORA], true);
    }

    /**
     * @param  list<string>|null  $recipientEmails  Override recipient list (primary/secondary from UI).
     */
    public function sendForSignature(
        FormSubmission $submission,
        string $provider = self::PROVIDER_AUTO,
        ?array $recipientEmails = null,
    ): FormSubmission {
        $provider = strtolower(trim($provider));
        if (! in_array($provider, self::PROVIDERS, true)) {
            throw new InvalidArgumentException(
                'Invalid e-sign provider. Use: '.implode(', ', self::PROVIDERS).'.'
            );
        }

        $submission->loadMissing(['template', 'subject']);

        $token = $submission->signing_token ?: Str::random(48);
        $channel = 'email_link';
        $externalId = null;

        $subject = $submission->subject;
        $emails = $this->normalizeEmails(
            $recipientEmails ?? array_filter([$this->subjectEmail($subject)])
        );
        $primaryForDocuSign = $emails[0] ?? null;
        $name = $submission->subjectName();
        $formName = $submission->template?->name ?? 'Form';
        $signingUrl = url('/esign/'.$token);

        $sendNativeEmail = self::isNativeEmailProvider($provider) || $provider === self::PROVIDER_AUTO;
        $sendDocuSign = $provider === self::PROVIDER_DOCUSIGN || $provider === self::PROVIDER_AUTO;

        if ($sendNativeEmail) {
            if ($emails === []) {
                throw new RuntimeException(
                    'No recipient email. Choose the primary email or enter a secondary email before sending.'
                );
            }

            foreach ($emails as $email) {
                try {
                    Mail::to($email)->send(new FormEsignRequestMail($submission, $name, $signingUrl, $formName));
                    Log::info('Form e-sign email sent', [
                        'submission_id' => $submission->id,
                        'to' => $email,
                        'provider' => $provider,
                    ]);
                } catch (\Throwable $e) {
                    Log::warning('Form e-sign email failed', [
                        'submission_id' => $submission->id,
                        'to' => $email,
                        'error' => $e->getMessage(),
                    ]);
                    throw new RuntimeException('Could not send e-sign email to '.$email.': '.$e->getMessage());
                }
            }
        }

        if ($sendDocuSign) {
            if (! $primaryForDocuSign) {
                if ($provider === self::PROVIDER_DOCUSIGN) {
                    throw new RuntimeException('Signer email is required for DocuSign.');
                }
            } else {
                $docuSignResult = $this->docuSign->createEnvelopeForForm(
                    $formName,
                    $primaryForDocuSign,
                    $name,
                    $signingUrl,
                    $this->renderUnsignedPdfBinary($submission),
                );

                if (($docuSignResult['success'] ?? false) === true) {
                    $channel = 'docusign';
                    $externalId = $docuSignResult['envelope_id'] ?? null;
                } elseif ($provider === self::PROVIDER_DOCUSIGN) {
                    throw new RuntimeException(
                        $docuSignResult['message'] ?? 'DocuSign envelope could not be created.'
                    );
                }
            }
        }

        if (self::isNativeEmailProvider($provider)) {
            $channel = 'email_link';
            $externalId = null;
        }

        if ($provider === self::PROVIDER_DOCUSIGN) {
            $channel = 'docusign';
        }

        $submission->update([
            'status' => FormSubmission::STATUS_AWAITING_SIGNATURE,
            'signing_token' => $provider === self::PROVIDER_DOCUSIGN ? null : $token,
            'expires_at' => $submission->expires_at ?? now()->addDays(14),
            'esign_sent_at' => now(),
            'esign_channel' => $channel,
            'esign_external_id' => $externalId,
            'locked_at' => null,
            'fields_snapshot' => $submission->fields_snapshot
                ?: ($submission->template?->fields ?? []),
        ]);

        return $submission->fresh(['template']);
    }

    public function findByToken(string $token): ?FormSubmission
    {
        return FormSubmission::query()
            ->where('signing_token', $token)
            ->where('status', FormSubmission::STATUS_AWAITING_SIGNATURE)
            ->with(['template'])
            ->first();
    }

    public function completeRemoteSign(
        FormSubmission $submission,
        string $signedByName,
        ?string $signatureImage = null,
    ): FormSubmission {
        if ($submission->status !== FormSubmission::STATUS_AWAITING_SIGNATURE) {
            throw new \RuntimeException('This form is not awaiting signature.');
        }

        if ($submission->expires_at && $submission->expires_at->isPast()) {
            $submission->update(['status' => FormSubmission::STATUS_EXPIRED]);
            throw new \RuntimeException('This signing link has expired.');
        }

        $values = $submission->field_values ?? [];
        $values['signature_name'] = $signedByName;
        if ($signatureImage) {
            $values['signature_image'] = $signatureImage;
        }

        $submission->update([
            'field_values' => $values,
            'status' => FormSubmission::STATUS_SIGNED,
            'signed_at' => now(),
            'signed_by_name' => $signedByName,
            'signature_image' => $signatureImage,
            'locked_at' => now(),
            'fields_snapshot' => $submission->fields_snapshot ?: ($submission->template?->fields ?? []),
            'expires_at' => null,
            'signing_token' => null,
        ]);

        app(FormsTrackingService::class)->fileSignedDocument(
            $submission->fresh(['template']),
            $submission->template,
        );

        return $submission->fresh(['template', 'document']);
    }

    public function subjectEmail(mixed $subject): ?string
    {
        if ($subject instanceof Client || $subject instanceof Employee) {
            $email = trim((string) ($subject->email ?? ''));

            return $email !== '' ? $email : null;
        }

        return null;
    }

    /**
     * @param  list<string|null>  $emails
     * @return list<string>
     */
    public function normalizeEmails(array $emails): array
    {
        $out = [];
        foreach ($emails as $email) {
            $email = strtolower(trim((string) $email));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $out[$email] = $email;
        }

        return array_values($out);
    }

    /**
     * Render the current form answers as a PDF for DocuSign envelopes.
     * Returns null on failure so the client can fall back to a text stub.
     */
    private function renderUnsignedPdfBinary(FormSubmission $submission): ?string
    {
        try {
            $template = $submission->template;
            if (! $template) {
                return null;
            }

            $fields = $submission->fields_snapshot ?? $template->fields ?? [];

            return \Barryvdh\DomPDF\Facade\Pdf::loadView('pages.forms.pdf', [
                'submission' => $submission,
                'template' => $template,
                'fields' => $fields,
                'subjectName' => $submission->subjectName(),
                'values' => $submission->field_values ?? [],
            ])->setPaper('letter')->output();
        } catch (\Throwable $e) {
            Log::warning('Form e-sign PDF render failed', [
                'submission_id' => $submission->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }
}
