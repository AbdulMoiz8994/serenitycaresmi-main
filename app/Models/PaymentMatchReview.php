<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A payment line from Claim.MD (835) or a Sigma remittance that could not be
 * matched to exactly one bill. Someone links it once; the alias is learned.
 */
class PaymentMatchReview extends Model
{
    public const STATUS_OPEN = 'open';
    public const STATUS_LINKED = 'linked';
    public const STATUS_NOT_OURS = 'not_ours';

    protected $fillable = [
        'organization_id', 'source', 'reference', 'raw_name', 'raw_claim', 'raw_period',
        'amount', 'paid_hours', 'reason', 'candidate_ids', 'raw_row', 'status',
        'billing_claim_audit_id', 'resolved_by', 'resolved_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'paid_hours' => 'decimal:2',
        'candidate_ids' => 'array',
        'raw_row' => 'array',
        'resolved_at' => 'datetime',
    ];

    public function audit()
    {
        return $this->belongsTo(BillingClaimAudit::class, 'billing_claim_audit_id');
    }

    public function sourceLabel(): string
    {
        return match ($this->source) {
            'claimmd' => 'Claim.MD EOB (835)',
            'sigma' => 'Sigma remittance',
            default => 'Manual import',
        };
    }
}
