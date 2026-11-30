<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Hours a caregiver owes back for an underpaid or unfixable rejected bill. */
class CaregiverDeduction extends Model
{
    public const SOURCE_UNDERPAID = 'underpaid';
    public const SOURCE_REJECTED = 'rejected';

    public const METHOD_PAYROLL = 'payroll';
    public const METHOD_REPAYMENT = 'repayment';
    public const METHOD_WRITE_OFF = 'write_off';

    public const STATUS_OPEN = 'open';
    public const STATUS_PAID_OFF = 'paid_off';
    public const STATUS_REPAYMENT_REQUESTED = 'repayment_requested';
    public const STATUS_REPAID = 'repaid';
    public const STATUS_WRITTEN_OFF = 'written_off';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'organization_id', 'employee_id', 'client_id', 'billing_claim_audit_id',
        'source', 'method', 'hours_owed', 'amount_owed', 'start_period', 'status',
        'reason', 'note', 'created_by', 'resolved_by', 'resolved_at',
    ];

    protected $casts = [
        'hours_owed' => 'decimal:2',
        'amount_owed' => 'decimal:2',
        'resolved_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function bill()
    {
        return $this->belongsTo(BillingClaimAudit::class, 'billing_claim_audit_id');
    }

    public function applications()
    {
        return $this->hasMany(CaregiverDeductionApplication::class);
    }

    public function appliedHours(): float
    {
        return round((float) $this->applications->filter(fn ($a) => ($a->status ?: 'approved') === 'approved')->sum('hours'), 2);
    }

    public function remainingHours(): float
    {
        return max(0, round((float) $this->hours_owed - $this->appliedHours(), 2));
    }

    public function isActive(): bool
    {
        return in_array($this->status, [self::STATUS_OPEN, self::STATUS_REPAYMENT_REQUESTED], true);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_OPEN => 'Deducting from pay (each time with an OK)',
'decide' => 'Needs a decision',
            self::STATUS_PAID_OFF => 'Paid off (deducted)',
            self::STATUS_REPAYMENT_REQUESTED => 'Repayment requested',
            self::STATUS_REPAID => 'Repaid · confirmed',
            self::STATUS_WRITTEN_OFF => 'Written off · loss',
            self::STATUS_CANCELLED => 'Cancelled',
            default => ucfirst((string) $this->status),
        };
    }

    public function sourceLabel(): string
    {
        return $this->source === self::SOURCE_REJECTED ? 'Rejected bill' : 'Underpaid bill';
    }
}
