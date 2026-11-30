<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use App\Traits\BelongsToOrganization;

class Employee extends Model
{
    use HasFactory, BelongsToOrganization;

    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::addGlobalScope(new \App\Models\Scopes\LocationScope);
    }

    protected $fillable = [
        'first_name',
        'last_name',
        'photo_path',
        'user_id',
        'email',
        'phone',
        'address',
        'position',
        'champs_username',
        'champs_password',
        'champs_association_date',
        'status_id',
        'status',
        'office_location',
        'location_id',
        'hire_date',
        'organization_id',
        'date_of_birth',
        'preferred_language',
        'id_expiry_date',
        'city',
        'state',
        'zip_code',
        'is_18_plus',
        'is_work_eligible',
        'has_background_check',
        'emergency_contact_name',
        'emergency_contact_relationship',
        'emergency_contact_phone',
        'scan_id_path',
        // caregiver module
        'gender', 'ssn_last4', 'county', 'emergency_contact_email', 'profile_photo',
        'needs_accommodations', 'caregiver_type', 'relationship_to_client', 'how_recruited',
        'pay_type', 'pay_schedule', 'w4_filing_status', 'direct_deposit_last4',
        'insurance_coverage', 'classification', 'payroll_system', 'onboarding_status',
        'onboarded_by', 'champs_provider_id', 'champs_status', 'milogin_user_id', 'milogin_password', 'champs_application_id', 'champs_submitted_at',
        'ssn_encrypted', 'npi', 'taxonomy_code',
        'attestation_status', 'years_experience', 'prior_experience', 'services',
        'hourly_wage', 'lives_with_client', 'live_in', 'evv_exempt', 'notes',
        'activated_at', 'pay_eligibility_start', 'attestation_expires_at', 'application_signed_at',
        'compliance_attestation',
        'metadata', 'application_details',
        'aw_employee_id', 'aw_setup_status', 'aw_setup_error', 'aw_setup_http_status', 'aw_setup_error_context', 'aw_setup_payload', 'aw_setup_attempted_at',
        'payroll_portal_setup_at', 'payroll_portal_setup_by',
        'payroll_setup_steps', 'payroll_setup_started_at', 'payroll_setup_agent_at',
    ];

    protected $hidden = [
        // MiLogin/CHAMPS password: stored encrypted, never serialized. Only the audited agent endpoint reads it.
        'champs_password',
    ];

    protected $casts = [
        'services'                => 'array',
        'is_18_plus'              => 'boolean',
        'is_work_eligible'        => 'boolean',
        'has_background_check'    => 'boolean',
        'needs_accommodations'    => 'boolean',
        'prior_experience'        => 'boolean',
        'lives_with_client'       => 'boolean',
        'live_in'                 => 'boolean',
        'evv_exempt'              => 'boolean',
        'hourly_wage'             => 'decimal:2',
        'date_of_birth'           => 'date',
        'hire_date'               => 'date',
        'champs_association_date' => 'date',
        'champs_submitted_at' => 'date',
        'id_expiry_date'          => 'date',
        'activated_at'            => 'date',
        'pay_eligibility_start'   => 'date',
        'attestation_expires_at'  => 'date',
        'application_signed_at'   => 'date',
        'compliance_attestation'  => 'array',
        'metadata'                => 'array',
        'application_details'     => 'encrypted:array',
        'aw_setup_payload'         => 'encrypted:array',
        'aw_setup_attempted_at'    => 'datetime',
        'payroll_portal_setup_at'  => 'datetime',
        'payroll_setup_started_at' => 'datetime',
        'payroll_setup_agent_at'   => 'datetime',
        'ssn_encrypted'            => 'encrypted',
        'milogin_password'         => 'encrypted',
    ];

    public const AW_SETUP_SYNCED = 'synced';

    public const AW_SETUP_FAILED = 'failed';

    /**
     * The monthly compliance / anti-fraud attestation statements a caregiver
     * initials. Single source of truth for both the chart display and the
     * controller that records a signature. The final (EVV) line is appended
     * dynamically in complianceAttestationList() based on live-in status.
     */
    public const COMPLIANCE_ATTESTATIONS = [
        'I personally provided all services and was physically present the entire time.',
        'All services followed the MDHHS-approved care plan; no hours outside the approved schedule.',
        'I did not claim hours for any day the client was hospitalized or unavailable.',
        'I did not request payment for services not performed.',
        'All entries were submitted accurately and truthfully.',
        "I reported changes in the client's condition / hospitalization in a timely manner.",
        'I understand false claims may result in termination, repayment, and legal action.',
    ];

    /** Full attestation list for this caregiver, including the EVV line. */
    public function complianceAttestationList(): array
    {
        $list = self::COMPLIANCE_ATTESTATIONS;
        $list[] = 'HHAeXchange clock-in/out completed.'.($this->evv_exempt ? ' (Exempt — live-in)' : '');

        return $list;
    }

    /** True when a real attestation signature is on file. */
    public function hasSignedComplianceAttestation(): bool
    {
        return ! empty($this->compliance_attestation['signed_at'] ?? null);
    }

    public function getNameAttribute()
    {
        return trim("{$this->first_name} {$this->last_name}");
    }

    // ── Credential / compliance expiry flagging (backend automation, no LLM) ──

    /** A credential within this many days of expiry is flagged "Expiring Soon". */
    public const CREDENTIAL_EXPIRY_WINDOW_DAYS = 30;

    private function dateExpiryStatus(?\Illuminate\Support\Carbon $date): string
    {
        if (! $date) {
            return 'Unknown';
        }
        $days = (int) now()->startOfDay()->diffInDays($date->copy()->startOfDay(), false);
        if ($days < 0) {
            return 'Expired';
        }
        if ($days <= self::CREDENTIAL_EXPIRY_WINDOW_DAYS) {
            return 'Expiring Soon';
        }
        return 'Valid';
    }

    public function getIdExpiryStatusAttribute(): string
    {
        return $this->dateExpiryStatus($this->id_expiry_date);
    }

    public function getAttestationExpiryStatusAttribute(): string
    {
        return $this->dateExpiryStatus($this->attestation_expires_at);
    }

    /** CHAMPS association is what lets a caregiver legally work / collect hours. */
    public function getIsChampsAssociatedAttribute(): bool
    {
        return $this->champs_association_date !== null;
    }

    /**
     * Single source of truth for "all screenings clear", used by both the header
     * pill and the Background Checks tab banner so they never disagree. A screening
     * counts as satisfied when it is on file as Clear / On file / Exempted and has
     * not passed its expiration — the same states the per-check card renders green.
     */
    public function screeningAllClear(): bool
    {
        $types = \App\Support\BackgroundCheckTypes::TYPES;
        $byType = $this->backgroundChecks->keyBy('type');

        foreach (array_keys($types) as $k) {
            $b = $byType->get($k);
            if ($k === 'CHAMPS') {
                // CHAMPS passes on a Provider ID (Ali, Sep 2026).
                if (! ($this->champs_provider_id ?: $b?->provider_id) || ($b && $b->status === 'Flagged')) {
                    return false;
                }
                continue;
            }
            if (! $b || ! in_array($b->status, ['Clear', 'On file', 'Exempted'], true) || $b->is_expired) {
                return false;
            }
        }

        return true;
    }

    /**
     * Human-readable compliance alerts for the caregiver, each ['label','tone'].
     * tone: 'red' = blocking/expired, 'amber' = attention soon.
     */
    public function getCredentialAlertsAttribute(): array
    {
        $alerts = [];

        if ($this->id_expiry_status === 'Expired') {
            $alerts[] = ['label' => 'ID expired', 'tone' => 'red'];
        } elseif ($this->id_expiry_status === 'Expiring Soon') {
            $alerts[] = ['label' => 'ID expiring soon', 'tone' => 'amber'];
        }

        if (! $this->is_champs_associated) {
            $alerts[] = ['label' => 'Not CHAMPS-associated — cannot collect hours', 'tone' => 'red'];
        }

        if ($this->has_background_check === false) {
            $alerts[] = ['label' => 'Background check incomplete', 'tone' => 'red'];
        }

        if ($this->attestation_expires_at) {
            if ($this->attestation_expiry_status === 'Expired') {
                $alerts[] = ['label' => 'Live-in attestation expired', 'tone' => 'red'];
            } elseif ($this->attestation_expiry_status === 'Expiring Soon') {
                $alerts[] = ['label' => 'Live-in attestation expiring soon', 'tone' => 'amber'];
            }
        }

        return $alerts;
    }

    // ── Hours rollup across assigned clients (backend automation, no LLM) ──────

    /** Total authorized weekly hours across every client this caregiver serves. */
    public function getTotalWeeklyHoursAttribute(): float
    {
        return round($this->assignments->where('status', 'Active')->map(fn ($a) => $a->client)->filter()->unique('id')->sum(function (Client $client) {
            return (float) ($client->currentAuthorization()?->hours_per_week_value ?? 0);
        }), 2);
    }

    /** Total authorized weekly hours spread across 7 days. */
    public function getTotalDailyHoursAttribute(): float
    {
        return round($this->total_weekly_hours / 7, 2);
    }

    public function getAssignedClientCountAttribute(): int
    {
        return $this->assignments->where('status', 'Active')->map(fn ($a) => $a->client)->filter()->unique('id')->count();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function statusRecord()
    {
        return $this->belongsTo(Status::class, 'status_id');
    }

    public function clients()
    {
        return $this->belongsToMany(Client::class, 'client_employee');
    }

    public function schedules()
    {
        return $this->hasMany(Schedule::class)->withoutGlobalScopes();
    }

    public function documents()
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /** Authenticated URL for the caregiver's profile photo (from a scanned ID), or null. */
    public function photoUrl(): ?string
    {
        return $this->photo_path ? route('caregivers.photo', $this->id) : null;
    }

    // ── Caregiver module relationships ──────────────────────────────

    public function backgroundChecks()
    {
        return $this->hasMany(BackgroundCheck::class);
    }

    public function backgroundCheckRuns()
    {
        return $this->hasMany(BackgroundCheckRun::class);
    }

    public function assignments()
    {
        return $this->hasMany(CaregiverAssignment::class);
    }

    public function activeAssignment()
    {
        return $this->hasOne(CaregiverAssignment::class)->where('status', 'Active')->latestOfMany();
    }

    public function complianceForms()
    {
        return $this->hasMany(ComplianceForm::class);
    }

    public function payRecords()
    {
        return $this->hasMany(PayRecord::class);
    }

    public function communications()
    {
        return $this->hasMany(CaregiverCommunication::class);
    }

    /** Mobile-app activation codes issued to this caregiver, newest first. */
    public function activationCodes()
    {
        return $this->hasMany(CaregiverActivationCode::class, 'employee_id')->latest('id');
    }

    /**
     * The activation code that represents this caregiver's current app access:
     * an activated one wins, else the newest pending, else the most recent.
     */
    public function currentActivationCode(): ?CaregiverActivationCode
    {
        $codes = $this->activationCodes;

        return $codes->firstWhere('status', CaregiverActivationCode::STATUS_ACTIVATED)
            ?? $codes->firstWhere('status', CaregiverActivationCode::STATUS_PENDING)
            ?? $codes->first();
    }

    public function caregiverNotes()
    {
        return $this->hasMany(CaregiverNote::class);
    }

    public function auditLogs()
    {
        return $this->hasMany(CaregiverAuditLog::class);
    }

    public function isAccountantsWorldSynced(): bool
    {
        return $this->aw_setup_status === self::AW_SETUP_SYNCED;
    }

    public function isAwaitingAccountantsWorldSetup(): bool
    {
        return $this->aw_setup_status === self::AW_SETUP_FAILED;
    }

    public function scopeAwaitingAccountantsWorldSetup($query)
    {
        return $query->where('aw_setup_status', self::AW_SETUP_FAILED);
    }

    public function getAwSetupErrorDisplayAttribute(): string
    {
        return app(\App\Services\Payroll\AccountantsWorldErrorFormatter::class)->formatStored($this);
    }

    public function getAwSetupContextLabelAttribute(): string
    {
        return match ($this->aw_setup_error_context) {
            \App\Services\Payroll\AccountantsWorldErrorFormatter::CONTEXT_VERIFY => 'Verify failed',
            \App\Services\Payroll\AccountantsWorldErrorFormatter::CONTEXT_LEGACY => 'Needs recheck',
            default => 'Create failed',
        };
    }
}
