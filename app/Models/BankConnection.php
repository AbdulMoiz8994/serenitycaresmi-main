<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A linked bank (Plaid item). The access token is stored encrypted. */
class BankConnection extends Model
{
    protected $fillable = [
        'organization_id', 'provider', 'institution', 'item_id', 'access_token',
        'sync_cursor', 'last_synced_at', 'status', 'created_by',
    ];

    protected $casts = [
        'access_token' => 'encrypted',
        'last_synced_at' => 'datetime',
    ];

    protected $hidden = ['access_token'];
}
