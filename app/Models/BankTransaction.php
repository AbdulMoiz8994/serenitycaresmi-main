<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line from the bank (Plaid feed or an imported statement). + deposit, - withdrawal. */
class BankTransaction extends Model
{
    protected $fillable = [
        'organization_id', 'bank_connection_id', 'source', 'external_id', 'account_name',
        'posted_on', 'amount', 'description', 'category', 'status', 'matched_group',
        'confirmed_by', 'confirmed_at',
    ];

    protected $casts = [
        'posted_on' => 'date',
        'amount' => 'decimal:2',
        'confirmed_at' => 'datetime',
    ];

    public function isDeposit(): bool
    {
        return (float) $this->amount > 0;
    }
}
