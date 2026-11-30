<?php

namespace App\Services\DocumentMigration;

/**
 * Registry: Drive/classifier document type → extract keys → Valora paths.
 * Paths: client.{col}, employee.{col}, client.emergency.{field},
 * employee.application_details.{key}, employee.metadata.{key}
 */
class DriveFieldMap
{
    /** @return list<string> */
    public static function extractableTypes(): array
    {
        return array_keys(self::definitions());
    }

    public static function isExtractable(string $documentType): bool
    {
        return isset(self::definitions()[$documentType]);
    }

    /**
     * @return array{entity: string, keys: list<string>, paths: array<string, string>}
     */
    public static function definition(string $documentType): ?array
    {
        return self::definitions()[$documentType] ?? null;
    }

    /**
     * @return array<string, array{entity: string, keys: list<string>, paths: array<string, string>}>
     */
    public static function definitions(): array
    {
        return [
            'Client Application (signed)' => [
                'entity' => 'client',
                'keys' => [
                    'first_name', 'last_name', 'dob', 'ssn', 'gender', 'phone', 'email',
                    'address', 'city', 'state', 'zip', 'county',
                    'preferred_language', 'requires_translator', 'member_id', 'medicare_id',
                    'emergency_name', 'emergency_relationship', 'emergency_phone', 'emergency_email',
                    'pcp_name', 'pcp_phone', 'medical_conditions', 'services_requested',
                    'signature_date', 'intake_date', 'referral_source', 'referred_by',
                ],
                'paths' => [
                    'first_name' => 'client.first_name',
                    'last_name' => 'client.last_name',
                    'dob' => 'client.dob',
                    'ssn' => 'client.ssn',
                    'gender' => 'client.gender',
                    'phone' => 'client.phone',
                    'email' => 'client.email',
                    'address' => 'client.address',
                    'city' => 'client.city',
                    'state' => 'client.state',
                    'zip' => 'client.zip',
                    'county' => 'client.county',
                    'preferred_language' => 'client.preferred_language',
                    'requires_translator' => 'client.requires_translator',
                    'member_id' => 'client.member_id',
                    'medicare_id' => 'client.medicare_id',
                    'emergency_name' => 'client.emergency.name',
                    'emergency_relationship' => 'client.emergency.relationship',
                    'emergency_phone' => 'client.emergency.phone',
                    'emergency_email' => 'client.emergency.email',
                    'pcp_name' => 'client.pcp_name',
                    'pcp_phone' => 'client.pcp_phone',
                    'medical_conditions' => 'client.medical_conditions',
                    'services_requested' => 'client.services_requested',
                    'signature_date' => 'client.intake_date',
                    'intake_date' => 'client.intake_date',
                    'referral_source' => 'client.referral_source',
                    'referred_by' => 'client.referred_by',
                ],
            ],
            'Insurance Card' => [
                'entity' => 'client',
                'keys' => [
                    'member_id', 'medicare_id', 'first_name', 'last_name', 'dob', 'gender',
                    'address', 'city', 'state', 'zip', 'coverage_notes',
                ],
                'paths' => [
                    'member_id' => 'client.member_id',
                    'medicare_id' => 'client.medicare_id',
                    'first_name' => 'client.first_name',
                    'last_name' => 'client.last_name',
                    'dob' => 'client.dob',
                    'gender' => 'client.gender',
                    'address' => 'client.address',
                    'city' => 'client.city',
                    'state' => 'client.state',
                    'zip' => 'client.zip',
                    'coverage_notes' => 'client.initial_notes',
                ],
            ],
            'ID' => [
                'entity' => 'client',
                'keys' => ['first_name', 'last_name', 'dob', 'address', 'city', 'state', 'zip', 'county', 'gender', 'member_id'],
                'paths' => [
                    'first_name' => 'client.first_name',
                    'last_name' => 'client.last_name',
                    'dob' => 'client.dob',
                    'address' => 'client.address',
                    'city' => 'client.city',
                    'state' => 'client.state',
                    'zip' => 'client.zip',
                    'county' => 'client.county',
                    'gender' => 'client.gender',
                    'member_id' => 'client.member_id',
                ],
            ],
            // Same OCR keys as client ID, written onto the caregiver chart.
            'Caregiver ID' => [
                'entity' => 'employee',
                'keys' => ['first_name', 'last_name', 'dob', 'address', 'city', 'state', 'zip', 'county', 'gender'],
                'paths' => [
                    'first_name' => 'employee.first_name',
                    'last_name' => 'employee.last_name',
                    'dob' => 'employee.date_of_birth',
                    'address' => 'employee.address',
                    'city' => 'employee.city',
                    'state' => 'employee.state',
                    'zip' => 'employee.zip_code',
                    'county' => 'employee.county',
                    'gender' => 'employee.gender',
                ],
            ],
            'MDHHS-6200 Medical Needs' => [
                'entity' => 'client',
                'keys' => ['medical_conditions', 'care_requirements', 'services_requested'],
                'paths' => [
                    'medical_conditions' => 'client.medical_conditions',
                    // Keep Smartsheet import notes intact; care tasks go to services.
                    'care_requirements' => 'client.services_requested',
                    'services_requested' => 'client.services_requested',
                ],
            ],
            'MCO Authorization' => [
                'entity' => 'client',
                'keys' => [
                    'program', 'authorization_number', 'authorized_hours', 'monthly_hours',
                    'start_date', 'end_date', 'reassessment_date',
                    'billing_code', 'billing_modifier', 'service_description',
                    'total_units', 'units_per_period', 'frequency',
                    'diagnosis_code', 'diagnosis_description', 'task_schedule', 'authorized_by',
                ],
                'paths' => [
                    'program' => 'authorization.program',
                    'authorization_number' => 'authorization.authorization_number',
                    'authorized_hours' => 'authorization.monthly_hours',
                    'monthly_hours' => 'authorization.monthly_hours',
                    'start_date' => 'authorization.start_date',
                    'end_date' => 'authorization.end_date',
                    'reassessment_date' => 'client.reassessment_date',
                    'billing_code' => 'authorization.billing_code',
                    'billing_modifier' => 'authorization.billing_modifier',
                    'service_description' => 'authorization.service_description',
                    'total_units' => 'authorization.total_units',
                    'units_per_period' => 'authorization.units_per_period',
                    'frequency' => 'authorization.frequency',
                    'diagnosis_code' => 'authorization.diagnosis_code',
                    'diagnosis_description' => 'authorization.diagnosis_description',
                    'task_schedule' => 'authorization.task_schedule',
                    'authorized_by' => 'authorization.authorized_by',
                ],
            ],
            'Prior Authorization Request' => self::authorizationFieldDefinition(),
            // DHS Time & Task sheets are the authorization document for Home Help —
            // same chart fields as a Prior Auth letter, separate checklist label.
            'Time & Task Sheet' => self::authorizationFieldDefinition(),
            'Live-In Attestation' => [
                'entity' => 'both',
                'keys' => [
                    'lives_with_caregiver', 'live_in', 'lives_with_client',
                    'live_in_relationship',
                    'attestation_status', 'caregiver_name', 'client_name',
                    'exemption_approved_at', 'exemption_expires_at',
                ],
                'paths' => [
                    'lives_with_caregiver' => 'client.lives_with_caregiver',
                    'live_in_relationship' => 'assignment.relationship',
                    'exemption_approved_at' => 'client.live_in_exemption_approved_at',
                    'exemption_expires_at' => 'client.live_in_exemption_expires_at',
                    'live_in' => 'employee.live_in',
                    'lives_with_client' => 'employee.lives_with_client',
                    'attestation_status' => 'employee.attestation_status',
                ],
            ],
            'Referral Form' => [
                'entity' => 'client',
                'keys' => [
                    'referral_source', 'referral_received_date', 'referred_by',
                    'first_name', 'last_name', 'dob', 'phone', 'member_id',
                    'address', 'city', 'state', 'zip', 'gender', 'email',
                ],
                'paths' => [
                    'referral_source' => 'client.referral_source',
                    'referral_received_date' => 'client.referral_received_date',
                    'referred_by' => 'client.referred_by',
                    'first_name' => 'client.first_name',
                    'last_name' => 'client.last_name',
                    'dob' => 'client.dob',
                    'phone' => 'client.phone',
                    'member_id' => 'client.member_id',
                    'address' => 'client.address',
                    'city' => 'client.city',
                    'state' => 'client.state',
                    'zip' => 'client.zip',
                    'gender' => 'client.gender',
                    'email' => 'client.email',
                ],
            ],
            'Caregiver Application (signed)' => [
                'entity' => 'employee',
                'keys' => [
                    'first_name', 'middle_initial', 'last_name', 'dob', 'ssn',
                    'address', 'city', 'state', 'zip', 'county', 'phone', 'cell_phone', 'email',
                    'gender', 'ethnicity', 'preferred_language', 'home_phone', 'application_signed_at', 'employee_number',
                    'emergency_name', 'emergency_relationship', 'emergency_phone', 'emergency_email',
                ],
                'paths' => [
                    'first_name' => 'employee.first_name',
                    'middle_initial' => 'employee.application_details.middle_initial',
                    'last_name' => 'employee.last_name',
                    'dob' => 'employee.date_of_birth',
                    'ssn' => 'employee.ssn',
                    'address' => 'employee.address',
                    'city' => 'employee.city',
                    'state' => 'employee.state',
                    'zip' => 'employee.zip_code',
                    'county' => 'employee.county',
                    'phone' => 'employee.phone',
                    'cell_phone' => 'employee.phone',
                    'home_phone' => 'employee.application_details.home_phone',
                    'email' => 'employee.email',
                    'gender' => 'employee.gender',
                    'ethnicity' => 'employee.metadata.ethnicity',
                    'preferred_language' => 'employee.preferred_language',
                    'application_signed_at' => 'employee.application_signed_at',
                    'employee_number' => 'employee.aw_employee_id',
                    'emergency_name' => 'employee.emergency_contact_name',
                    'emergency_relationship' => 'employee.emergency_contact_relationship',
                    'emergency_phone' => 'employee.emergency_contact_phone',
                    'emergency_email' => 'employee.emergency_contact_email',
                ],
            ],
            'CHAMPS Enrollment (MSA-204)' => [
                'entity' => 'employee',
                'keys' => [
                    'first_name', 'last_name', 'phone', 'email',
                    'champs_provider_id', 'champs_status',
                ],
                'paths' => [
                    'first_name' => 'employee.first_name',
                    'last_name' => 'employee.last_name',
                    'phone' => 'employee.phone',
                    'email' => 'employee.email',
                    'champs_provider_id' => 'employee.champs_provider_id',
                    'champs_status' => 'employee.champs_status',
                ],
            ],
            'I-9' => [
                'entity' => 'employee',
                'keys' => ['is_work_eligible', 'i9_status', 'i9_docs', 'i9_completed'],
                'paths' => [
                    'is_work_eligible' => 'employee.is_work_eligible',
                    'i9_status' => 'employee.application_details.i9_status',
                    'i9_docs' => 'employee.application_details.i9_docs',
                    'i9_completed' => 'employee.metadata.i9_completed',
                ],
            ],
            'W-4' => [
                'entity' => 'employee',
                'keys' => [
                    'w4_filing_status', 'w4_children', 'w4_other_dependents',
                    'w4_other_income', 'w4_deductions', 'w4_extra', 'w4_multiple_jobs',
                ],
                'paths' => [
                    'w4_filing_status' => 'employee.w4_filing_status',
                    'w4_children' => 'employee.application_details.w4_children',
                    'w4_other_dependents' => 'employee.application_details.w4_other_dependents',
                    'w4_other_income' => 'employee.application_details.w4_other_income',
                    'w4_deductions' => 'employee.application_details.w4_deductions',
                    'w4_extra' => 'employee.application_details.w4_extra',
                    'w4_multiple_jobs' => 'employee.application_details.w4_multiple_jobs',
                ],
            ],
            'Insurance Waiver' => [
                'entity' => 'employee',
                'keys' => ['insurance_coverage', 'waiver_reason', 'waiver_own_types', 'waiver_group_via'],
                'paths' => [
                    'insurance_coverage' => 'employee.insurance_coverage',
                    'waiver_reason' => 'employee.application_details.waiver_reason',
                    'waiver_own_types' => 'employee.application_details.waiver_own_types',
                    'waiver_group_via' => 'employee.application_details.waiver_group_via',
                ],
            ],
            'Direct Deposit Form' => [
                'entity' => 'employee',
                'keys' => ['direct_deposit_last4', 'bank_name', 'routing', 'direct_deposit_status'],
                'paths' => [
                    'direct_deposit_last4' => 'employee.direct_deposit_last4',
                    'bank_name' => 'employee.application_details.bank_name',
                    'routing' => 'employee.application_details.routing',
                    'direct_deposit_status' => 'employee.metadata.direct_deposit_status',
                ],
            ],
        ];
    }

    /**
     * @return array{entity: string, keys: list<string>, paths: array<string, string>}
     */
    protected static function authorizationFieldDefinition(): array
    {
        return [
            'entity' => 'client',
            'keys' => [
                'program', 'authorization_number', 'authorized_hours', 'monthly_hours',
                'start_date', 'end_date', 'reassessment_date',
                'billing_code', 'billing_modifier', 'service_description',
                'total_units', 'units_per_period', 'frequency',
                'diagnosis_code', 'diagnosis_description', 'task_schedule', 'authorized_by',
            ],
            'paths' => [
                'program' => 'authorization.program',
                'authorization_number' => 'authorization.authorization_number',
                'authorized_hours' => 'authorization.monthly_hours',
                'monthly_hours' => 'authorization.monthly_hours',
                'start_date' => 'authorization.start_date',
                'end_date' => 'authorization.end_date',
                'reassessment_date' => 'client.reassessment_date',
                'billing_code' => 'authorization.billing_code',
                'billing_modifier' => 'authorization.billing_modifier',
                'service_description' => 'authorization.service_description',
                'total_units' => 'authorization.total_units',
                'units_per_period' => 'authorization.units_per_period',
                'frequency' => 'authorization.frequency',
                'diagnosis_code' => 'authorization.diagnosis_code',
                'diagnosis_description' => 'authorization.diagnosis_description',
                'task_schedule' => 'authorization.task_schedule',
                'authorized_by' => 'authorization.authorized_by',
            ],
        ];
    }
}
