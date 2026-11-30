<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpenAiUsageLog extends Model
{
    protected $table = 'openai_usage_logs';

    protected $fillable = [
        'source',
        'purpose',
        'migration_run_id',
        'model',
        'prompt_tokens',
        'completion_tokens',
        'total_tokens',
        'estimated_cost_usd',
        'success',
        'error_code',
    ];

    protected $casts = [
        'prompt_tokens' => 'integer',
        'completion_tokens' => 'integer',
        'total_tokens' => 'integer',
        'estimated_cost_usd' => 'float',
        'success' => 'boolean',
    ];

    public function migrationRun(): BelongsTo
    {
        return $this->belongsTo(DocumentMigrationRun::class, 'migration_run_id');
    }
}
