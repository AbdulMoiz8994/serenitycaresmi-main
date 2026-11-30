<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

use App\Traits\BelongsToOrganization;

class Document extends Model
{
    use HasFactory, BelongsToOrganization;

    protected $fillable = [
        'documentable_type',
        'documentable_id',
        'name',
        'path',
        'disk',
        'mime_type',
        'file_size',
        'original_filename',
        'type',
        'category',
        'folder',
        'archived_at',
        'expires_at',
        'verification_status',
        'is_signed',
        'uploaded_by',
        'signed_at',
        'organization_id',
    ];

    protected $casts = [
        'is_signed' => 'boolean',
        'signed_at' => 'datetime',
        'expires_at' => 'date',
        'archived_at' => 'datetime',
    ];

    /**
     * Document types whose expiry is NOT tracked (Ali, Sep 26 2026):
     * Medicaid ID cards don't expire, and skilled-nursing papers (physician
     * orders, plans of care, nursing licenses, CPR certificates) aren't
     * required for non-skilled home care. The expires_at value is kept.
     */
    public const NON_EXPIRING_PATTERNS = ['medicaid', 'physician order', 'plan of care', 'nursing license', 'cpr certif'];

    public function tracksExpiry(): bool
    {
        $hay = mb_strtolower(trim((string) $this->name.' '.(string) $this->type));
        foreach (self::NON_EXPIRING_PATTERNS as $p) {
            if (str_contains($hay, $p)) {
                return false;
            }
        }

        return true;
    }

    public function isExpired()
    {
        return $this->tracksExpiry() && $this->expires_at && $this->expires_at->isPast();
    }

    public function isExpiringSoon()
    {
        return $this->tracksExpiry() && $this->expires_at &&
            $this->expires_at->isFuture() &&
            $this->expires_at->diffInDays(now()) <= 30;
    }

    public function documentable()
    {
        return $this->morphTo();
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
