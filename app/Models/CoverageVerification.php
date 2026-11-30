<?php

namespace App\Models;

use App\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/**
 * A single coverage/eligibility check for a client (MICH or DHS). The newest row
 * drives the client's displayed coverage status; the full set is the coverage log.
 */
class CoverageVerification extends Model
{
    use BelongsToOrganization;

    public const METHOD_STEDI = 'stedi';

    public const METHOD_CLAIMMD = 'claimmd';

    public const METHOD_DISCOVERY = 'discovery';

    public const METHOD_MANUAL = 'manual';

    public const METHOD_OVERRIDE = 'override';

    public const METHOD_SYSTEM = 'system';

    protected $fillable = [
        'organization_id',
        'client_id',
        'checked_at',
        'method',
        'coverage_active',
        'result',
        'program',
        'checked_by',
        'note',
        'payload',
    ];

    protected $casts = [
        'checked_at' => 'datetime',
        'coverage_active' => 'boolean',
        'payload' => 'array',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    /** How this check was run, in words, for the log. */
    public function methodLabel(): string
    {
        return match ($this->method) {
            self::METHOD_STEDI => 'Stedi eligibility',
            self::METHOD_CLAIMMD => 'Claim.MD eligibility',
            self::METHOD_DISCOVERY => 'Insurance Discovery',
            self::METHOD_OVERRIDE => 'Manual override',
            self::METHOD_SYSTEM => 'Automatic monthly check',
            default => 'Manual entry',
        };
    }
}
