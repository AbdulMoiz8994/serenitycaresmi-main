<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IdPhotoAgentRunItem extends Model
{
    protected $fillable = [
        'run_id',
        'subject_type',
        'subject_id',
        'subject_name',
        'subject_status',
        'outcome',
        'document_id',
        'document_name',
        'photo_path',
        'detail',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(IdPhotoAgentRun::class, 'run_id');
    }

    public function outcomeLabel(): string
    {
        return match ($this->outcome) {
            'updated' => 'Photo set',
            'would_update' => 'Would update',
            'no_image' => 'ID found — cannot read image',
            'file_missing' => 'ID listed — file missing from storage',
            'back_id_only' => 'Back ID only (skipped)',
            'no_id' => 'No ID on chart',
            'failed' => 'Failed',
            default => ucfirst(str_replace('_', ' ', (string) $this->outcome)),
        };
    }

    public function chartKind(): string
    {
        return $this->subject_type === 'Employee' ? 'Caregiver' : 'Client';
    }
}
