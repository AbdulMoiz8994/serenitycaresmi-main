<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Employee;
use App\Models\FormSubmission;
use App\Models\FormTemplate;
use App\Models\User;
use App\Support\FormsLibrary;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class PacketEsignService
{
    public function __construct(
        protected FormsTrackingService $forms,
        protected FormEsignService $esign,
    ) {}

    /**
     * @param  list<string>  $codes
     * @param  list<string>  $recipientEmails
     * @return array{sent: int, skipped: int, errors: list<string>, submission_ids: list<int>}
     */
    public function send(
        ?int $orgId,
        string $type,
        int $subjectId,
        array $codes,
        ?User $user,
        string $provider,
        array $recipientEmails,
    ): array {
        if (! in_array($type, ['client', 'caregiver'], true)) {
            throw new InvalidArgumentException('Type must be client or caregiver.');
        }

        $subject = $type === 'caregiver'
            ? Employee::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->findOrFail($subjectId)
            : Client::query()->when($orgId, fn ($q) => $q->where('organization_id', $orgId))->findOrFail($subjectId);

        $orgId = $orgId ?? (int) $subject->organization_id;
        $targetType = $type === 'caregiver'
            ? FormTemplate::TARGET_EMPLOYEE
            : FormTemplate::TARGET_CLIENT;

        $emails = $this->esign->normalizeEmails($recipientEmails);
        if ($emails === [] && (FormEsignService::isNativeEmailProvider($provider) || $provider === FormEsignService::PROVIDER_AUTO)) {
            throw new RuntimeException('No recipient email. Enter a primary or secondary email.');
        }

        $library = $type === 'caregiver'
            ? FormsLibrary::forCaregiver($subject)
            : FormsLibrary::forClient($subject);

        $byCode = collect($library)->keyBy(fn ($f) => strtoupper((string) $f['code']));

        $sent = 0;
        $skipped = 0;
        $errors = [];
        $submissionIds = [];

        foreach ($codes as $code) {
            $code = trim((string) $code);
            if ($code === '') {
                continue;
            }

            $meta = $byCode->get(strtoupper($code)) ?? FormsLibrary::find($code);
            if (! $meta) {
                $skipped++;
                $errors[] = "{$code}: not in the forms library.";

                continue;
            }

            if (empty($meta['esign'])) {
                $skipped++;
                $errors[] = ($meta['title'] ?? $code).': not eligible for e-signature.';

                continue;
            }

            if (isset($meta['available']) && ! $meta['available']) {
                $skipped++;
                $errors[] = ($meta['title'] ?? $code).': form file missing.';

                continue;
            }

            if (FormsLibrary::path($meta['code']) === null) {
                $skipped++;
                $errors[] = ($meta['title'] ?? $code).': form file missing.';

                continue;
            }

            try {
                $template = $this->resolveTemplate($orgId, $targetType, $meta);
                $prefill = $this->forms->buildPrefill($template, $subject);

                if ($user) {
                    $submission = $this->forms->storeSubmission(
                        $orgId,
                        $template->id,
                        $subject->id,
                        $prefill,
                        $user,
                        'send_signature',
                        $provider,
                        $emails,
                    );
                } else {
                    $subjectClass = $subject instanceof Employee ? Employee::class : Client::class;
                    $submission = FormSubmission::create([
                        'organization_id' => $orgId,
                        'form_template_id' => $template->id,
                        'subject_type' => $subjectClass,
                        'subject_id' => $subject->id,
                        'status' => FormSubmission::STATUS_DRAFT,
                        'field_values' => $prefill,
                        'fields_snapshot' => $template->fields ?? [],
                    ]);
                    $submission = $this->esign->sendForSignature(
                        $submission->fresh(['template', 'subject']),
                        $provider,
                        $emails,
                    );
                }

                $sent++;
                $submissionIds[] = $submission->id;
            } catch (\Throwable $e) {
                $skipped++;
                $errors[] = ($meta['title'] ?? $code).': '.$e->getMessage();
            }
        }

        if ($sent === 0 && $errors !== []) {
            throw new RuntimeException(implode(' ', $errors));
        }

        return [
            'sent' => $sent,
            'skipped' => $skipped,
            'errors' => $errors,
            'submission_ids' => $submissionIds,
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function resolveTemplate(int $orgId, string $targetType, array $meta): FormTemplate
    {
        $slug = Str::slug((string) $meta['code']);

        return FormTemplate::withoutGlobalScopes()->firstOrCreate(
            [
                'organization_id' => $orgId,
                'slug' => $slug,
            ],
            [
                'name' => (string) ($meta['title'] ?? $meta['code']),
                'description' => 'Created from chart packet e-sign ('.($meta['code'] ?? '').').',
                'target_type' => $targetType,
                'fields' => [
                    ['key' => 'full_name', 'label' => 'Full name', 'type' => 'text'],
                ],
                'requires_signature' => true,
                'is_compliance_required' => false,
                'is_active' => true,
            ],
        );
    }
}
