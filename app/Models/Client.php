<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use App\Traits\BelongsToOrganization;
use App\Traits\LogsActivity;

class Client extends Model
{
    use HasFactory, BelongsToOrganization, LogsActivity;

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
        'dob',
        'email',
        'phone',
        'address',
        'city',
        'state',
        'zip',
        'home_latitude',
        'home_longitude',
        'county',
        'member_id',
        'coverage_type_id',
        'status_id',
        'status',
        'office_location',
        'location_id',
        'billing_rate',
        'organization_id',
        'ssn_last4',
        'ssn_encrypted',
        // Personal / demographics
        'gender',
        'preferred_language',
        'requires_translator',
        // Eligibility & Insurance
        'mco_name',
        'medicare_id',
        'health_plan_id',
        'diagnosis_code',
        'diagnosis_description',
        'diagnoses',
        // PCP & medical
        'medical_conditions',
        // Household / Live-In
        'lives_with_caregiver',
        'evv_status',
        'live_in_exemption_status',
        'live_in_exemption_submitted_at',
        'live_in_exemption_approved_at',
        'live_in_exemption_expires_at',
        'onboarding_steps',
        // Intake & Screening tab
        'referral_source',
        'referral_received_date',
        'referred_by',
        'currently_receiving_care',
        'current_home_care_agency',
        'photo_path',
        'intake_taken_by',
        'intake_date',
        'hra_date_received',
        'reassessment_date',
        'reassessment_unknown',
        'reassessment_history',
        'document_checklist',
        'eligibility_verified_date',
        'eligibility_result',
        'eligibility_status',
        'eligibility_source',
        'eligibility_payload',
        'eligibility_checked_at',
        'eligibility_checked_by',
        'eligibility_coverage_issue',
        'services_requested',
        'initial_notes',
        'household_details',
    ];

    protected $casts = [
        'dob' => 'date',
        'lives_with_caregiver' => 'boolean',
        'live_in_exemption_submitted_at' => 'date',
        'live_in_exemption_approved_at' => 'date',
        'live_in_exemption_expires_at' => 'date',
        'onboarding_steps' => 'array',
        'diagnoses' => 'array',
        'ssn_encrypted' => 'encrypted',
        'home_latitude' => 'float',
        'home_longitude' => 'float',
        // Intake & Screening
        'referral_received_date' => 'date',
        'intake_date' => 'date',
        'hra_date_received' => 'date',
        'reassessment_date' => 'date',
        'reassessment_unknown' => 'boolean',
        'reassessment_history' => 'array',
        'document_checklist' => 'array',
        'household_details' => 'array',
        'eligibility_verified_date' => 'date',
        'eligibility_payload' => 'array',
        'eligibility_checked_at' => 'datetime',
        'eligibility_coverage_issue' => 'boolean',
        'services_requested' => 'array',
    ];

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    /**
     * Health Risk Assessment prep date: the business day before the received HRA
     * date. If the day-before lands on a weekend, roll back to the Friday. Null
     * when no HRA date has been received.
     */
    public function hraPrepDate(): ?\Carbon\Carbon
    {
        if (! $this->hra_date_received) {
            return null;
        }

        $prep = $this->hra_date_received->copy()->subDay();
        while ($prep->isWeekend()) {
            $prep->subDay();
        }

        return $prep;
    }

    /**
     * Reassessment reminder date: the business day before the scheduled
     * reassessment (weekends roll back to Friday). Null when none is scheduled.
     */
    public function reassessmentReminderDate(): ?\Carbon\Carbon
    {
        if (! $this->reassessment_date) {
            return null;
        }

        $reminder = $this->reassessment_date->copy()->subDay();
        while ($reminder->isWeekend()) {
            $reminder->subDay();
        }

        return $reminder;
    }

    public function statusRecord()
    {
        return $this->belongsTo(Status::class, 'status_id');
    }

    public function coverageType()
    {
        return $this->belongsTo(CoverageType::class);
    }

    public function contacts()
    {
        return $this->belongsToMany(Contact::class, 'client_contact')->withPivot('role');
    }

    public function employees()
    {
        return $this->belongsToMany(Employee::class, 'client_employee');
    }

    public function caregiverAssignments()
    {
        return $this->hasMany(CaregiverAssignment::class);
    }

    public function careDetails()
    {
        return $this->hasMany(CareDetail::class);
    }

    public function schedules()
    {
        return $this->hasMany(Schedule::class)->withoutGlobalScopes();
    }

    public function billings()
    {
        return $this->hasMany(Billing::class);
    }

    /** MICH claims (837P) live in their own audit table, separate from DHS Billing. */
    public function claimAudits()
    {
        return $this->hasMany(BillingClaimAudit::class);
    }

    public function documents()
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /** Authenticated URL for the client's profile photo (from a scanned ID), or null. */
    public function photoUrl(): ?string
    {
        return $this->photo_path ? route('clients.photo', $this->id) : null;
    }

    public function requests()
    {
        return $this->hasMany(ClientRequest::class);
    }

    /** Coverage/eligibility check history (newest first drives current status). */
    public function coverageVerifications()
    {
        return $this->hasMany(CoverageVerification::class)->latest('checked_at');
    }

    /** The most recent coverage check, or null if never verified. */
    public function latestCoverageVerification(): ?CoverageVerification
    {
        if ($this->relationLoaded('coverageVerifications')) {
            return $this->coverageVerifications->first();
        }

        return $this->coverageVerifications()->first();
    }

    /**
     * Derived coverage status for the chart. Every client that has never had a
     * confirmed check reads "Pending Coverage Verification" (red) — including
     * before the first monthly check. A confirmed active check reads
     * "Verified Coverage" (green); a later check that finds no active coverage
     * reads "Coverage Inactive" (red). Applies to both MICH and DHS.
     *
     * @return array{state:string, label:string, tone:string, checked_at:?\Carbon\Carbon, method:?string}
     */
    public function coverageStatus(): array
    {
        $pending = ['state' => 'pending', 'label' => 'Pending Coverage Verification', 'tone' => 'red', 'checked_at' => null, 'method' => null];

        $latest = $this->latestCoverageVerification();
        if ($latest) {
            if ($latest->coverage_active === true) {
                return ['state' => 'verified', 'label' => 'Verified Coverage', 'tone' => 'green', 'checked_at' => $latest->checked_at, 'method' => $latest->method];
            }
            if ($latest->coverage_active === false) {
                return ['state' => 'inactive', 'label' => 'Coverage Inactive', 'tone' => 'red', 'checked_at' => $latest->checked_at, 'method' => $latest->method];
            }
            // Ran but couldn't confirm — still needs verification.
            return array_merge($pending, ['checked_at' => $latest->checked_at, 'method' => $latest->method]);
        }

        // No log yet — bridge from the legacy eligibility fields so clients that
        // were already verified/flagged before the log existed still read right.
        if (! empty($this->eligibility_coverage_issue)) {
            return ['state' => 'inactive', 'label' => 'Coverage Inactive', 'tone' => 'red', 'checked_at' => $this->eligibility_checked_at, 'method' => $this->eligibility_source];
        }
        if (strcasecmp((string) $this->eligibility_result, 'Eligible') === 0
            || strcasecmp((string) $this->eligibility_status, 'active') === 0) {
            return ['state' => 'verified', 'label' => 'Verified Coverage', 'tone' => 'green', 'checked_at' => $this->eligibility_checked_at, 'method' => $this->eligibility_source];
        }

        return $pending;
    }

    public function statusHistories()
    {
        return $this->hasMany(ClientStatusHistory::class)->orderByDesc('effective_date');
    }

    public function notes()
    {
        return $this->hasMany(ClientNote::class)->latest();
    }

    public function coverageChanges()
    {
        return $this->hasMany(ClientCoverageChange::class)->latest();
    }

    /** Append-only history of onboarding / screening step status changes. */
    public function onboardingStepLogs()
    {
        return $this->hasMany(OnboardingStepLog::class)->latest('changed_at');
    }

    /**
     * The client's current coverage — program, insurer (MCO), member id and rate —
     * as billing sees it right now. Captured onto each month's billing record at
     * generation so that month stays locked to what it was billed under even if
     * the client's insurance or program later changes.
     *
     * @return array<string, mixed>
     */
    public function coverageSnapshot(): array
    {
        $mco = $this->mco_name ?: null;
        $isDhs = $this->program_label === 'DHS';
        $county = trim((string) ($this->county ?? ''));

        return [
            'program' => $this->coverageType?->name ?? '',
            'program_bucket' => $this->program_label,
            'mco' => $mco,
            'payer' => $isDhs
                ? ($county !== '' ? $county.' County MDHHS' : 'MDHHS')
                : ($mco ?: '—'),
            'payer_id' => $mco ? \App\Support\BillingRates::payerIdForMco($mco) : null,
            'member_id' => $this->health_plan_id ?: ($this->member_id ?: null),
            'medicaid_id' => $this->member_id ?: null,
            'rate' => $isDhs
                ? \App\Support\BillingRates::dhsHourlyRate()
                : ($mco ? \App\Support\BillingRates::unitRateForMco($mco) : null),
            'rate_unit' => $isDhs ? 'per hour' : 'per 15-min unit',
            'modifier' => $mco ? \App\Support\BillingRates::modifierForMco($mco) : null,
            'channel' => $mco ? \App\Support\BillingRates::channelForMco($mco) : null,
            'captured_at' => \Carbon\Carbon::now()->toDateString(),
        ];
    }

    // ──────────────────────────────────────────────────────────────────────
    // Display helpers for the Client module UI (registry + profile).
    // All are null-safe so views render whether or not relations are loaded.
    // ──────────────────────────────────────────────────────────────────────

    /** A client stuck this many days in a waiting status needs office attention. */
    public const STATUS_ATTENTION_WINDOW_DAYS = 45;

    /** Statuses where sitting too long is a problem worth flagging. */
    public const WAITING_STATUSES = ['Pending', 'Pending Application', 'On Hold', 'Request Medical Needs Form', 'Awaiting Medical Needs Form', 'Pending Approval', 'Pending Transfer'];

    /** Current status name (status record wins over the legacy string column). */
    public function getCurrentStatusNameAttribute(): string
    {
        // A client with no status set is still in onboarding — never assume Active.
        return $this->statusRecord?->name ?? $this->status ?? 'Pending';
    }

    /** When the client entered the current status (history wins, else created_at). */
    public function getCurrentStatusSinceAttribute(): ?\Carbon\Carbon
    {
        $name = $this->current_status_name;

        $since = $this->relationLoaded('statusHistories')
            ? $this->statusHistories->firstWhere('to_status', $name)?->effective_date
            : $this->statusHistories()->where('to_status', $name)->first()?->effective_date;

        $since = $since ?? $this->created_at;

        return $since ? \Carbon\Carbon::parse($since) : null;
    }

    /** Whole days the client has sat in the current status. */
    public function getDaysInCurrentStatusAttribute(): ?int
    {
        $since = $this->current_status_since;

        return $since ? (int) $since->copy()->startOfDay()->diffInDays(now()->startOfDay()) : null;
    }

    /** True when a waiting status has exceeded the attention window — drives the stale-status alert. */
    public function getStatusNeedsAttentionAttribute(): bool
    {
        $days = $this->days_in_current_status;

        return $days !== null
            && $days > self::STATUS_ATTENTION_WINDOW_DAYS
            && in_array($this->current_status_name, self::WAITING_STATUSES, true);
    }

    /** Query helper: clients currently in a waiting status (candidates for the stale-status sweep). */
    public function scopeInWaitingStatus($query)
    {
        return $query->where(function ($q) {
            $q->whereIn('status', self::WAITING_STATUSES)
              ->orWhereHas('statusRecord', fn ($s) => $s->whereIn('name', self::WAITING_STATUSES));
        });
    }

    /** Age in whole years from dob, or null. */
    public function getAgeAttribute(): ?int
    {
        return $this->dob ? \Carbon\Carbon::parse($this->dob)->age : null;
    }

    /**
     * Coarse program bucket used for billing routing, filters and KPIs: DHS vs
     * everything-else (MICH). Kept intentionally binary — many call sites branch on
     * `=== 'DHS'` / `=== 'MICH'`. For the true program shown in list columns use
     * {@see getProgramDisplayAttribute()}.
     */
    public function getProgramLabelAttribute(): string
    {
        $name = (string) ($this->coverageType?->name ?? '');
        if ($name === '') {
            return '—';
        }
        if (stripos($name, 'DHS') !== false || stripos($name, 'Home Help') !== false) {
            return 'DHS';
        }

        return 'MICH';
    }

    /**
     * Full program code for display columns: DHS / MICH / ICO / DAAA / Private Pay.
     * DHS collapses "DHS Home Help"; the managed-care programs stay distinct so a
     * row never mislabels an ICO or DAAA client as "MICH".
     */
    public function getProgramDisplayAttribute(): string
    {
        $name = trim((string) ($this->coverageType?->name ?? ''));

        if ($name === '') {
            return '—';
        }

        if (stripos($name, 'DHS') !== false || stripos($name, 'Home Help') !== false) {
            return 'DHS';
        }

        foreach (['MICH', 'ICO', 'DAAA'] as $code) {
            if (stripos($name, $code) !== false) {
                return $code;
            }
        }

        if (stripos($name, 'Private') !== false || stripos($name, 'Self-Pay') !== false) {
            return 'Private Pay';
        }

        return $name;
    }

    /**
     * The authorization (care detail) in effect on a given date, honoring
     * program rules and overlaps:
     *   • MICH — the prior authorization expires on its end_date (hard expiry).
     *   • DHS  — the Time & Task sheet's end date is a 6-month *reassessment*,
     *            not an expiry; service continues, so a sheet stays in effect
     *            until a newer sheet supersedes it.
     * When periods overlap, the sheet/PA with the latest start date wins (a
     * newer authorization always takes over from its own start date). Records
     * explicitly marked "Superseded" are ignored.
     */
    public function authorizationForDate(\Carbon\Carbon $date): ?CareDetail
    {
        $details = $this->relationLoaded('careDetails') ? $this->careDetails : $this->careDetails()->get();
        $clientProgram = $this->program_label;
$day = $date->copy()->startOfDay();
$best = null;
$history = null;

foreach ($details as $d) {
if (strcasecmp((string) $d->status, 'Suspended') === 0) {
continue;
}
// Saving a newer sheet / PA retires the older record to "Superseded", but
// the older one still governed the days BEFORE the newer one starts (a
// mid-month change). Superseded records only fill dates no live record
// covers, so history proration stays right and never overrides the live one.
$isHistory = strcasecmp((string) $d->status, 'Superseded') === 0;
            if (! $d->start_date || $d->start_date->copy()->startOfDay()->gt($day)) {
                continue; // not started yet
            }
            // Resolve the expiry rule from THIS authorization's own program (stamped
            // at creation), not the client's current program — so after a switch the
            // old-program authorization still follows its own program's rules.
            $authIsDhs = strcasecmp((string) ($d->program ?: $clientProgram), 'DHS') === 0;
            // MICH prior auths stop at their end date; DHS sheets do not.
            if (! $authIsDhs && $d->end_date && $d->end_date->copy()->endOfDay()->lt($day)) {
                continue;
            }
if ($isHistory) {
if ($history === null
|| $d->start_date->gt($history->start_date)
|| ($d->start_date->eq($history->start_date) && $d->id > $history->id)) {
$history = $d;
}
continue;
}
if ($best === null
|| $d->start_date->gt($best->start_date)
|| ($d->start_date->eq($best->start_date) && $d->id > $best->id)) {
$best = $d;
}
}

return $best ?? $history;
    }

    /**
     * The authorization to surface at the top of the chart: the one in effect
     * today, or — if none is in effect (all future, or a MICH PA has lapsed) —
     * the most recently effective one, so the latest sheet always shows.
     */
/**
 * Authorized hours for a month across EVERY sheet / PA that covers it, day by
 * day (a mid-month change splits the month between the old and new sheet).
 * Days in a payer-suspension gap and the given missed day numbers carry no
 * share. Null when no day of the month is covered. The one figure compliance,
 * payroll and the Program & Auth panel should all agree on.
 *
 * @param array<int, int> $missedDayNums
 */
public function authorizedHoursForMonth(\Carbon\Carbon $month, array $missedDayNums = []): ?float
{
$monthStart = $month->copy()->startOfMonth();
$total = 0.0;
$any = false;
for ($i = 0; $i < $monthStart->daysInMonth; $i++) {
$day = $monthStart->copy()->addDays($i);
$auth = $this->authorizationForDate($day);
if (! $auth || $auth->suspendedDaysBetween($day->copy(), $day->copy()) > 0) {
continue;
}
$daily = $auth->dailyAuthorizedHours($monthStart);
if ($daily === null) {
continue;
}
$any = true;
if (in_array((int) $day->day, $missedDayNums, true)) {
continue;
}
$total += $daily;
}

return $any ? round($total, 2) : null;
}

    public function currentAuthorization(): ?CareDetail
    {
        $details = $this->relationLoaded('careDetails') ? $this->careDetails : $this->careDetails()->get();

        // Newest-saved-wins: saving/editing an authorization marks it Active and
        // supersedes the rest, so the active one is simply the most-recently saved
        // record that is neither Superseded nor Suspended. Fall back to the newest
        // non-retired record if none carries the Active flag (legacy data).
        $eligible = $details->filter(function ($d) {
            return strcasecmp((string) $d->status, CareDetail::STATUS_SUPERSEDED) !== 0
                && strcasecmp((string) $d->status, CareDetail::STATUS_SUSPENDED) !== 0;
        });

        $active = $eligible->filter(fn ($d) => strcasecmp((string) $d->status, CareDetail::STATUS_ACTIVE) === 0);
        $pool = $active->isNotEmpty() ? $active : $eligible;

        return $pool
            ->sortByDesc(fn ($d) => (optional($d->updated_at)->timestamp ?? optional($d->created_at)->timestamp ?? 0) * 100000000 + $d->id)
            ->first();
    }

    /**
     * True when a PA / Time & Task PDF is filed on the chart (Authorizations
     * folder or a matching name) — even if no Care Detail has been entered yet.
     */
    public function hasAuthorizationDocument(): bool
    {
        // Registry uses withExists(... as has_authorization_document) so the list
        // never hydrates every document row on a live roster.
        if (array_key_exists('has_authorization_document', $this->attributes)) {
            return (bool) $this->attributes['has_authorization_document'];
        }

        $docs = $this->relationLoaded('documents')
            ? $this->documents
            : $this->documents()->get();

        return $docs
            ->filter(fn ($d) => empty($d->archived_at))
            ->contains(function ($d) {
                $folder = strtolower((string) ($d->folder ?? ''));
                if ($folder === 'authorizations') {
                    return true;
                }
                $blob = strtolower(trim(($d->name ?? '').' '.($d->original_filename ?? '').' '.($d->category ?? '')));

                return str_contains($blob, 'authoriz')
                    || str_contains($blob, 'prior auth')
                    || str_contains($blob, 'time and task')
                    || str_contains($blob, 'time & task')
                    || str_contains($blob, 'dhs-1210')
                    || str_contains($blob, 'dhs 1210')
                    || str_contains($blob, 'task sheet');
            });
    }

    /**
     * Authorization status summary: ['label', 'tone', 'days'].
     * tone maps to the <x-ui.pill> variants.
     */
    public function authStatus(): array
    {
        $auth = $this->currentAuthorization();

        if (! $auth) {
            return ['label' => 'No auth', 'tone' => 'gray', 'days' => null];
        }

        // A CareDetail without an end date is still an authorization on file —
        // DHS Home Help often has only a start + reassessment, not a hard end.
        if (! $auth->end_date) {
            if ($this->program_label === 'DHS') {
                return ['label' => 'Active', 'tone' => 'green', 'days' => null];
            }

            return ['label' => 'Needs end date', 'tone' => 'amber', 'days' => null];
        }

        $days = (int) now()->startOfDay()->diffInDays(\Carbon\Carbon::parse($auth->end_date)->startOfDay(), false);

        // DHS Home Help is Time/Task: the end date is a 6-month reassessment, not an
        // expiry. Service never stops, so it must never read "Expired" — surface the
        // reassessment cadence instead (mirrors the Authorizations page rule).
        if ($this->program_label === 'DHS') {
            // Home Help has no hard expiry — only a 6-month reassessment cadence.
            // Past the sheet end date → "Reassessment due" (amber), never "Expired"
            // (red), so service continuity and compliance stay open. Matches
            // CareDetail::effectiveStatusForProgram('DHS') and registry KPIs.
            if ($days < 0) {
                return ['label' => 'Reassessment due', 'tone' => 'amber', 'days' => $days];
            }
            if ($days <= 30) {
                return ['label' => "Reassess in {$days}d", 'tone' => 'amber', 'days' => $days];
            }

            return ['label' => 'Active', 'tone' => 'green', 'days' => $days];
        }

        // Unknown program (no coverage type on file): expiry semantics depend on
        // the program (DHS never expires), so don't claim "Expired" — flag the
        // missing data instead of misclassifying the client as on-hold.
        if ($this->program_label === '—' && $days < 0) {
            return ['label' => 'Verify program', 'tone' => 'amber', 'days' => $days];
        }

        if ($days < 0) {
            return ['label' => 'Expired', 'tone' => 'red', 'days' => $days];
        }
        if ($days <= 30) {
            return ['label' => "Expires {$days}d", 'tone' => 'amber', 'days' => $days];
        }

        return ['label' => 'Active', 'tone' => 'green', 'days' => $days];
    }

    /** The current active caregiver assignment record (not the employee), or null. */
    public function getActiveAssignmentAttribute(): ?CaregiverAssignment
    {
        $assignments = $this->relationLoaded('caregiverAssignments')
            ? $this->caregiverAssignments
            : $this->caregiverAssignments()->get();

        return $assignments
            ->where('status', 'Active')
            ->sortByDesc(fn (CaregiverAssignment $a) => optional($a->assigned_since)->timestamp ?? optional($a->created_at)->timestamp ?? 0)
            ->first();
    }

    /** Current active caregiver (employee), or null. */
    public function getPrimaryCaregiverAttribute(): ?Employee
    {
        $assignment = $this->relationLoaded('caregiverAssignments')
            ? $this->caregiverAssignments
                ->where('status', 'Active')
                ->sortByDesc(function (CaregiverAssignment $assignment) {
                    return optional($assignment->assigned_since)->timestamp ?? optional($assignment->created_at)->timestamp ?? 0;
                })
                ->first()
            : $this->caregiverAssignments()
                ->where('status', 'Active')
                ->orderByDesc('assigned_since')
                ->orderByDesc('id')
                ->first();

        if ($assignment?->employee_id) {
            // Prefer already-eager-loaded relations — Employee::find() here was an
            // N+1 on every client registry row (~400 queries with a live roster).
            if ($assignment->relationLoaded('employee') && $assignment->employee) {
                return $assignment->employee;
            }
            if ($this->relationLoaded('employees')) {
                $fromPivot = $this->employees->firstWhere('id', $assignment->employee_id);

                return $fromPivot ?? $this->employees->first();
            }

            return Employee::withoutGlobalScopes()->find($assignment->employee_id);
        }

        return $this->relationLoaded('employees')
            ? $this->employees->first()
            : $this->employees()->first();
    }

    /**
     * True when this client's hours are verified by the monthly compliance
     * (wellness) call rather than by EVV clock-ins — i.e. a live-in arrangement.
     * Reliable across all the places exemption can be recorded: the client's
     * own evv_status flag, an Approved live-in exemption on the active
     * assignment, or a live-in / EVV-exempt caregiver.
     */
    public function isEvvExempt(): bool
    {
        if (\Illuminate\Support\Str::contains(strtolower((string) ($this->evv_status ?? '')), 'exempt')) {
            return true;
        }

        if ($this->active_assignment?->isEvvExempt()) {
            return true;
        }

        return (bool) $this->primary_caregiver?->evv_exempt;
    }

    /** Resolve the case coordinator from linked contacts (pivot role or type). */
    public function caseCoordinator(): ?Contact
    {
        $contacts = $this->relationLoaded('contacts') ? $this->contacts : $this->contacts()->get();

        $coordinator = $contacts->first(function (Contact $c) {
            $role = strtolower($c->pivot->role ?? '');

            return str_contains($role, 'coordinator') || $c->type === 'Case Coordinator';
        });

        // Legacy fallback for role-less links — but never mislabel an
        // emergency contact, PCP or ASW as the coordinator.
        return $coordinator ?? $contacts->first(function (Contact $c) {
            $role = strtolower($c->pivot->role ?? '');

            return $role === ''
                && ! in_array($c->type, [Contact::TYPE_FAMILY_EMERGENCY, Contact::TYPE_PCP, Contact::TYPE_AGENCY_STAFF], true);
        });
    }

    /** Linked DHS Adult Services Worker (Directory → DHS ASWs). */
    public function aswContact(): ?Contact
    {
        $contacts = $this->relationLoaded('contacts') ? $this->contacts : $this->contacts()->get();

        return $contacts->first(function (Contact $c) {
            $role = strtolower($c->pivot->role ?? '');

            return str_contains($role, 'asw')
                || str_contains($role, 'adult services')
                || str_contains(strtolower($c->type ?? ''), 'asw');
        });
    }

    /** Resolve the primary care physician (doctor) contact for faxing the Medical Needs form. */
    public function pcpContact(): ?Contact
    {
        $contacts = $this->relationLoaded('contacts') ? $this->contacts : $this->contacts()->get();

        return $contacts->first(function (Contact $c) {
            $role = strtolower($c->pivot->role ?? '');

            return $c->type === Contact::TYPE_PCP
                || str_contains($role, 'pcp')
                || str_contains($role, 'physician')
                || str_contains($role, 'doctor')
                || str_contains($role, 'primary care');
        });
    }

    /**
     * The DHS supervisor to CC on reassessment requests: the linked ASW's
     * supervisor (their Directory parent), or the coordinator's, if set.
     */
    public function aswSupervisor(): ?Contact
    {
        $worker = $this->aswContact() ?? $this->caseCoordinator();

        return $worker?->parentContact;
    }

    /** Emergency contact from linked contacts (pivot role contains "emergency"). */
    public function emergencyContact(): ?Contact
    {
        $contacts = $this->relationLoaded('contacts') ? $this->contacts : $this->contacts()->get();

        return $contacts->first(function (Contact $c) {
            return str_contains(strtolower($c->pivot->role ?? ''), 'emergency');
        });
    }

    /** Pill tone for the client's current status. */
    public function getStatusToneAttribute(): string
    {
        $builtin = match (strtolower((string) ($this->statusRecord?->name ?? $this->status))) {
            'active'                  => 'green',
            'recovery'                => 'blue',
            'on hold', 'hold'         => 'amber',
            'pending'                 => 'blue',
            'denied'                  => 'red',
            'discharged', 'deceased', 'inactive' => 'gray',
            default                   => null,
        };

        if ($builtin !== null) {
            return $builtin;
        }

        // Admin-added statuses carry their configured tone in Status.color.
        $color = $this->statusRecord?->color;

        return in_array($color, ['gray', 'blue', 'green', 'amber', 'red'], true) ? $color : 'blue';
    }
}
