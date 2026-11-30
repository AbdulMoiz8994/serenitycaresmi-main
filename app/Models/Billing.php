<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use App\Traits\BelongsToOrganization;

class Billing extends Model
{
    use HasFactory, BelongsToOrganization;

    protected $fillable = [
        'client_id',
        'invoice_number',
        'invoice_document_id',
        'period_start',
        'period_end',
        'total_amount',
        'hours',
        'coverage_snapshot',
        'paid_amount',
        'paid_at',
        'eft_reference',
        'status',
        'eob_status',
        'flagged',
        'flag_reason',
        'eob_path',
        'organization_id',
    ];

    protected $casts = [
        'period_start' => 'date',
        'period_end' => 'date',
        'paid_at' => 'date',
        'total_amount' => 'decimal:2',
        'hours' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'flagged' => 'boolean',
        'coverage_snapshot' => 'array',
    ];

    public function invoiceDocument()
    {
        return $this->belongsTo(Document::class, 'invoice_document_id');
    }

    /** EOB outcomes the reconciliation flow can record. */
    public const EOB_PAID = 'Paid in full';

    public const EOB_SHORT = 'Short-paid';

    public const EOB_OVER = 'Overpaid';

    public const EOB_DENIED = 'Denied';

    public function client()
    {
        return $this->belongsTo(Client::class);
    }
}
