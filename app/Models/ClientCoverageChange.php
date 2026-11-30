<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientCoverageChange extends Model
{
    protected $fillable = [
        'client_id',
        'organization_id',
        'user_id',
        'field',
        'old_value',
        'new_value',
        'effective_date',
    ];

    protected $casts = [
        'effective_date' => 'date',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Human label for the field that changed. */
    public function fieldLabel(): string
    {
        return match ($this->field) {
            'program' => 'Program',
            'insurance' => 'Insurance',
            default => ucfirst((string) $this->field),
        };
    }
}
