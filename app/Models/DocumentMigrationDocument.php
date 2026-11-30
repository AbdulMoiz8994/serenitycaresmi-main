<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentMigrationDocument extends Model
{
    public const STATUS_DISCOVERED = 'discovered';

    public const STATUS_READY = 'ready';

    public const STATUS_ALREADY_EXISTS = 'already_exists';

    public const STATUS_AMBIGUOUS = 'ambiguous';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_IMPORTED = 'imported';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'migration_run_id',
        'migration_person_id',
        'entity_type',
        'entity_id',
        'laravel_entity_type',
        'laravel_entity_id',
        'source_excel_row',
        'drive_relative_path',
        'drive_file_id',
        'original_filename',
        'file_extension',
        'file_size',
        'file_hash',
        'drive_modified_at',
        'detected_document_type',
        'intended_folder',
        'intended_destination',
        'match_confidence',
        'status',
        'error_message',
        'imported_document_id',
    ];

    protected $casts = [
        'drive_modified_at' => 'datetime',
        'file_size' => 'integer',
    ];

    public function run(): BelongsTo
    {
        return $this->belongsTo(DocumentMigrationRun::class, 'migration_run_id');
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(DocumentMigrationPerson::class, 'migration_person_id');
    }

    public function importedDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'imported_document_id');
    }
}
