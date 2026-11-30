<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class SigmaStatement extends Model
{
    protected $fillable = [
        'organization_id',
        'document_id',
        'check_eft_no',
        'check_eft_date',
        'check_eft_amount',
        'original_name',
        'disk',
        'path',
        'mime',
        'size',
        'uploaded_by',
        'source',
        'meta',
    ];

    protected $casts = [
        'check_eft_date' => 'date',
        'check_eft_amount' => 'float',
        'meta' => 'array',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function absolutePath(): string
    {
        return Storage::disk($this->disk)->path($this->path);
    }

    public function existsOnDisk(): bool
    {
        return Storage::disk($this->disk)->exists($this->path);
    }
}
