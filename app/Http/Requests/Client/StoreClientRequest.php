<?php

namespace App\Http\Requests\Client;

use Illuminate\Foundation\Http\FormRequest;

class StoreClientRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', \App\Models\Client::class);
    }

    protected function prepareForValidation(): void
    {
        // Services Requested carries a hidden empty marker so unchecking every box
        // still submits the field — drop the blanks before saving.
        if ($this->has('services_requested') && is_array($this->input('services_requested'))) {
            $this->merge([
                'services_requested' => array_values(array_filter(
                    $this->input('services_requested'),
                    fn ($v) => is_string($v) && $v !== ''
                )),
            ]);
        }
    }

    /**
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'first_name'      => ['required', 'string', 'max:255'],
            'last_name'       => ['required', 'string', 'max:255'],
            'dob'             => ['nullable', 'date'],
            'ssn'             => ['nullable', 'string', 'max:11'],
            'email'           => ['nullable', 'email', 'unique:clients,email'],
            'phone'           => ['nullable', 'string', 'max:20'],
            'address'         => ['nullable', 'string', 'max:255'],
            'city'            => ['nullable', 'string', 'max:120'],
            'state'           => ['nullable', 'string', 'max:20'],
            'zip'             => ['nullable', 'string', 'max:20'],
            'county'          => ['nullable', 'string', 'max:255'],
            'member_id'       => ['nullable', 'string', 'max:50', 'unique:clients,member_id'],
            'coverage_type_id' => ['required', 'exists:coverage_types,id'],
            'status_id'       => ['nullable', 'exists:statuses,id'],
            'billing_rate'    => ['nullable', 'numeric', 'min:0'],
            'gender'          => ['nullable', 'string', 'max:50'],
            'preferred_language' => ['nullable', 'string', 'max:50'],
            'requires_translator' => ['nullable', 'string', 'max:10'],
            'medicare_id'     => ['nullable', 'string', 'max:20'],
            'health_plan_id'  => ['nullable', 'string', 'max:50'],
            'mco_name'        => ['nullable', 'string', 'max:100'],
            'pcp_contact_id'  => ['nullable', 'exists:contacts,id'],
            'pcp_name'        => ['nullable', 'string', 'max:255'],
            'pcp_phone'       => ['nullable', 'string', 'max:20'],
            'pcp_fax'         => ['nullable', 'string', 'max:20'],
            'pcp_npi'         => ['nullable', 'string', 'max:30'],
            'medical_conditions' => ['nullable', 'string'],
            'emergency_name'  => ['nullable', 'string', 'max:255'],
            'emergency_relationship' => ['nullable', 'string', 'max:50'],
            'emergency_relationship_other' => ['nullable', 'string', 'max:100'],
            'emergency_phone' => ['nullable', 'string', 'max:20'],
            'emergency_email' => ['nullable', 'email'],
            'eligibility_verified' => ['nullable'],
            // Intake & Screening (captured during enrollment — item 4.1 / 4.2)
            'referral_source'          => ['nullable', 'string', 'max:100'],
            'referred_by'              => ['nullable', 'string', 'max:255'],
            'referral_received_date'   => ['nullable', 'date'],
            'currently_receiving_care' => ['nullable', 'string', 'max:10'],
            'current_home_care_agency' => ['nullable', 'string', 'max:255'],
            'intake_date'              => ['nullable', 'date'],
            'intake_taken_by'          => ['nullable', 'string', 'max:120'],
            'initial_notes'            => ['nullable', 'string', 'max:5000'],
            'services_requested'       => ['nullable', 'array'],
            'services_requested.*'     => ['string', 'max:60'],
            // Kept from Scan ID on enroll — filed as Front ID + chart avatar after create.
            'id_scan_image'            => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:10240'],
        ];
    }
}
