<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Global settings save (rebuilt Sep 30 2026).
 * Only the fields each section still shows are accepted; retired switches
 * (require_2fa, IP restrictions, PHI-logging switch, single approver, default
 * autonomy, sign-up mode, retention days) are no longer written from here.
 */
class UpdateGlobalSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return \App\Support\SettingsMenu::isOwner($this->user());
    }

    public function rules(): array
    {
        return match ($this->input('_tab')) {
            'billing-claims' => $this->billingClaimsRules(),
            'security-compliance' => $this->securityComplianceRules(),
            'access-activation' => $this->accessRules(),
            'ai-automation' => $this->automationRules(),
            'notifications-language' => $this->notificationsRules(),
            default => ['_tab' => ['required', Rule::in(['billing-claims', 'security-compliance', 'access-activation', 'ai-automation', 'notifications-language'])]],
        };
    }

    protected function billingClaimsRules(): array
    {
        return [
            'billing' => ['required', 'array'],
            'billing.default_asw_email' => ['nullable', 'email', 'max:255'],
            'billing.sigma_portal_url' => ['nullable', 'url', 'max:500'],
        ];
    }

    protected function securityComplianceRules(): array
    {
        return [
            'security' => ['required', 'array'],
            'security.session_timeout_minutes' => ['required', 'integer', 'min:5', 'max:480'],
            'security.reauth_minutes' => ['required', 'integer', Rule::in([0, 5, 10, 15, 30])],
            'uploads' => ['required', 'array'],
            'uploads.max_file_size_kb' => ['required', 'integer', 'min:512', 'max:51200'],
            'flags' => ['sometimes', 'array'],
            'flags.maintenance_mode' => ['sometimes', 'boolean'],
            'flags.esign_testing_mode' => ['sometimes', 'boolean'],
        ];
    }

    protected function accessRules(): array
    {
        return [
            'access' => ['required', 'array'],
            'access.code_expiry_days' => ['required', 'integer', Rule::in(array_keys(config('global_settings.code_expiry_options', [])))],
            'access.bind_code_to_caregiver' => ['sometimes', 'boolean'],
        ];
    }

    protected function automationRules(): array
    {
        return [
            'automation' => ['required', 'array'],
            'automation.miss_rate_ceiling' => ['required', 'numeric', 'min:0.1', 'max:100'],
            'automation.approval_threshold' => ['required', 'integer', 'min:0', 'max:1000000'],
        ];
    }

    protected function notificationsRules(): array
    {
        return [
            'notifications' => ['required', 'array'],
            'notifications.supported_languages' => ['required', 'array', 'min:1'],
            'notifications.supported_languages.*' => ['string', Rule::in(array_keys(config('global_settings.supported_languages', [])))],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('access')) {
            $this->merge(['access' => array_merge($this->input('access', []), [
                'bind_code_to_caregiver' => $this->boolean('access.bind_code_to_caregiver'),
            ])]);
        }
        if ($this->has('flags')) {
            $flags = $this->input('flags', []);
            if (array_key_exists('maintenance_mode', $flags)) {
                $flags['maintenance_mode'] = $this->boolean('flags.maintenance_mode');
            }
            if (array_key_exists('esign_testing_mode', $flags)) {
                $flags['esign_testing_mode'] = $this->boolean('flags.esign_testing_mode');
            }
            $this->merge(['flags' => $flags]);
        }
    }

    /** Only keys this section is allowed to write. */
    public function validatedFlat(): array
    {
        $flat = Arr::dot($this->validated());
        $allowed = match ($this->input('_tab')) {
            'billing-claims' => ['billing.default_asw_email', 'billing.sigma_portal_url'],
            'security-compliance' => ['security.session_timeout_minutes', 'security.reauth_minutes', 'uploads.max_file_size_kb', 'flags.maintenance_mode', 'flags.esign_testing_mode'],
            'access-activation' => ['access.code_expiry_days', 'access.bind_code_to_caregiver'],
            'ai-automation' => ['automation.miss_rate_ceiling', 'automation.approval_threshold'],
            'notifications-language' => ['notifications.supported_languages'],
            default => [],
        };
        $out = [];
        foreach ($allowed as $k) {
            if (array_key_exists($k, $flat)) {
                $out[$k] = $flat[$k];
            }
        }
        if (isset($this->validated()['notifications']['supported_languages'])) {
            $out['notifications.supported_languages'] = array_values($this->validated()['notifications']['supported_languages']);
        }

        return $out;
    }

    protected function failedValidation(Validator $validator): void
    {
        $tab = $this->input('_tab', 'agency-profile');

        throw (new ValidationException($validator))
            ->redirectTo(route('settings.global', ['tab' => $tab]));
    }
}
