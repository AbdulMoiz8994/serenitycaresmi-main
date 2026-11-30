<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApiKey extends Model
{
    use HasFactory;

    public const SCOPE_ESIGN = 'esign';

    protected $fillable = [
        'organization_id',
        'name',
        'key',
        'active',
        'scopes',
        'last_used_at',
    ];

    protected $casts = [
        'active' => 'boolean',
        'scopes' => 'array',
        'last_used_at' => 'datetime',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function hasScope(string $scope): bool
    {
        $scopes = $this->scopes ?? [];

        return in_array($scope, $scopes, true);
    }

    public function isEsignPartnerKey(): bool
    {
        return $this->active
            && $this->organization_id !== null
            && $this->hasScope(self::SCOPE_ESIGN);
    }
}
