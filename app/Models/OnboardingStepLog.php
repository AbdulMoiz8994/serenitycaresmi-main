<?php

namespace App\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

class OnboardingStepLog extends Model
{
    use BelongsToOrganization;

    protected $guarded = [];

    protected $casts = [
        'changed_at' => 'datetime',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }
}
