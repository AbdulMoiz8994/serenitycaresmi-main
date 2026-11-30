<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DocumentMigrationPerson extends Model
{
    protected $fillable = [
        'migration_run_id',
        'entity_type',
        'excel_key',
        'source_excel_row',
        'source_sheet',
        'first_name',
        'last_name',
        'normalized_name',
        'dob',
        'phone_normalized',
        'email_normalized',
        'medicaid_id',
        'medicare_id',
        'champs_provider_id',
        'excel_status',
        'laravel_entity_type',
        'laravel_entity_id',
        'laravel_match_method',
        'laravel_match_confidence',
        'drive_folder_relative',
        'drive_folder_confidence',
        'needs_review',
        'review_reason',
        'drive_docs_count',
        'existing_docs_count',
        'missing_docs_count',
        'person_status',
        'field_fills',
        'field_conflicts',
        'field_extract_sources',
        'field_extract_status',
        'field_provenance',
    ];

    protected $casts = [
        'dob' => 'date',
        'needs_review' => 'boolean',
        'field_fills' => 'array',
        'field_conflicts' => 'array',
        'field_extract_sources' => 'array',
        'field_provenance' => 'array',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(DocumentMigrationRun::class, 'migration_run_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(DocumentMigrationDocument::class, 'migration_person_id');
    }

    public function laravelEntity(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'laravel_entity_type', 'laravel_entity_id');
    }

    public function displayName(): string
    {
        return trim(($this->first_name ?? '').' '.($this->last_name ?? '')) ?: ($this->excel_key ?: 'Unknown');
    }

    /** Safe length for review_reason (TEXT column; keep messages bounded). */
    public const REVIEW_REASON_MAX = 2000;

    public static function clipReviewReason(?string $reason): ?string
    {
        if ($reason === null) {
            return null;
        }
        $reason = trim($reason);
        if ($reason === '') {
            return null;
        }

        return mb_strlen($reason) <= self::REVIEW_REASON_MAX
            ? $reason
            : mb_substr($reason, 0, self::REVIEW_REASON_MAX - 1).'…';
    }

    public static function appendReviewReason(?string $existing, string $add): string
    {
        $existing = trim((string) $existing);
        $add = trim($add);
        $combined = $existing === '' ? $add : $existing.' | '.$add;

        return (string) self::clipReviewReason($combined);
    }
}
