<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CaregiverAssignment extends Model
{
    protected $guarded = [];

    protected $casts = [
        'live_in'                        => 'boolean',
        'assigned_since'                 => 'date',
        'ended_at'                       => 'date',
        'exemption_renew_at'             => 'date',
        'live_in_exemption_submitted_at' => 'date',
        'live_in_exemption_approved_at'  => 'date',
    ];

    /** The two filed exemption documents (letter sent + approval reply). */
    public function exemptionLetter()
    {
        return $this->belongsTo(Document::class, 'exemption_letter_doc_id');
    }

    public function exemptionApproval()
    {
        return $this->belongsTo(Document::class, 'exemption_approval_doc_id');
    }

    /** Live-in exemption is EVV-exempt only once it's actually Approved. */
    public function isEvvExempt(): bool
    {
        return strcasecmp((string) $this->live_in_exemption, 'Approved') === 0;
    }

    /**
     * An approved exemption is EXPIRED once its renewal date has passed. We keep
     * the stored status as "Approved" and surface expiry as a derived flag so a
     * lapsed renewal date never silently flips EVV / payroll — a human re-verifies
     * (new signed form uploaded → new request sent → re-approved) and only then do
     * the trace dates move. This is the single source of truth for "needs renewal".
     */
    public function isExemptionExpired(?\Carbon\Carbon $asOf = null): bool
    {
        if (! $this->isEvvExempt() || ! $this->exemption_renew_at) {
            return false;
        }

        return $this->exemption_renew_at->lt($asOf ?: \Carbon\Carbon::today());
    }

    /**
     * Whether a fresh, signed exemption has been uploaded on/after the renewal
     * date — i.e. the renewal paperwork is in hand, so a new request may be sent.
     * Reads the primary "letter sent" doc and any supporting docs filed on the
     * client under the Live-In Exemption category.
     */
    public function hasRenewalOnFile(): bool
    {
        if (! $this->exemption_renew_at) {
            return false;
        }
        $renew = $this->exemption_renew_at->copy()->startOfDay();

        $letter = $this->exemptionLetter; // may be null
        if ($letter && $letter->created_at && $letter->created_at->gte($renew)) {
            return true;
        }

        // Any Live-In Exemption document on the client filed on/after the renewal
        // date counts as the renewal paperwork (supporting uploads included).
        $client = $this->relationLoaded('client') ? $this->client : $this->client()->first();
        if ($client) {
            $docs = $client->relationLoaded('documents') ? $client->documents : $client->documents()->get();
            foreach ($docs as $d) {
                if (strcasecmp((string) $d->category, 'Live-In Exemption') === 0
                    && $d->created_at && $d->created_at->gte($renew)) {
                    return true;
                }
            }
        }

        return false;
    }

    /** The client.evv_status string this exemption implies (drives Compliance). */
    public function evvStatusForClient(): string
    {
        return $this->isEvvExempt()
            ? 'Exempt — no clock in / out required'
            : 'Required — clock in / out';
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }
}
