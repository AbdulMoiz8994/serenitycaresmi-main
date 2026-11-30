<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IdPhotoAgentRun extends Model
{
    protected $fillable = [
        'organization_id',
        'user_id',
        'source',
        'mode',
        'scope',
        'status',
        'filters',
        'candidates',
        'with_id',
        'updated',
        'no_image',
        'file_missing',
        'skipped_back_only',
        'no_id',
        'items_count',
        'error_message',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(IdPhotoAgentRunItem::class, 'run_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function isDryRun(): bool
    {
        return $this->mode === 'dry_run';
    }

    public function sourceLabel(): string
    {
        return match ($this->source) {
            'staff', 'settings' => 'Manual (Staff & AI Agents)',
            'artisan' => 'Manual (CLI)',
            'queue' => 'Queued job',
            'auto_scan' => 'Automatic (Scan ID)',
            'auto_upload' => 'Automatic (ID upload)',
            'auto_drive' => 'Automatic (Drive sync)',
            default => ucfirst(str_replace('_', ' ', (string) $this->source)),
        };
    }

    /**
     * Lightweight audit row for one-person automatic photo applies (no service DI).
     */
    public static function recordSingleAuto(
        \Illuminate\Database\Eloquent\Model $documentable,
        string $source,
        ?Document $document = null,
        ?string $photoPath = null,
        ?int $userId = null,
        ?string $detail = null,
    ): self {
        $subjectType = $documentable instanceof Employee ? 'Employee' : 'Client';
        $name = trim(($documentable->first_name ?? '').' '.($documentable->last_name ?? '')) ?: '#'.$documentable->getKey();
        $outcome = $photoPath ? 'updated' : 'no_image';

        $run = static::create([
            'organization_id' => $documentable->organization_id ?? null,
            'user_id' => $userId ?? auth()->id(),
            'source' => $source,
            'mode' => 'run',
            'scope' => 'single',
            'status' => 'completed',
            'candidates' => 1,
            'with_id' => 1,
            'updated' => $photoPath ? 1 : 0,
            'no_image' => $photoPath ? 0 : 1,
            'skipped_back_only' => 0,
            'no_id' => 0,
            'items_count' => 1,
            'started_at' => now(),
            'finished_at' => now(),
        ]);

        IdPhotoAgentRunItem::create([
            'run_id' => $run->id,
            'subject_type' => $subjectType,
            'subject_id' => (int) $documentable->getKey(),
            'subject_name' => $name,
            'subject_status' => (string) ($documentable->statusRecord?->name ?? $documentable->status ?? ''),
            'outcome' => $outcome,
            'document_id' => $document?->id,
            'document_name' => $document?->name,
            'photo_path' => $photoPath,
            'detail' => $detail ?? ($photoPath
                ? 'Profile photo set automatically from ID.'
                : 'ID filed but profile photo could not be derived.'),
        ]);

        return $run;
    }
}
