<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SigmaImportRun extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_RUNNING = 'running';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'organization_id',
        'user_id',
        'original_filename',
        'disk_path',
        'status',
        'progress_percent',
        'progress_stage',
        'progress_message',
        'lines_total',
        'lines_processed',
        'posted',
        'skipped',
        'review',
        'posted_amount',
        'cancel_requested_at',
        'error_message',
        'summary',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'summary' => 'array',
        'posted_amount' => 'decimal:2',
        'cancel_requested_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function setProgress(string $stage, string $message, int $percent): void
    {
        $this->forceFill([
            'progress_stage' => $stage,
            'progress_message' => $message,
            'progress_percent' => max(0, min(100, $percent)),
        ])->save();
    }

    public function progressPayload(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'progress_percent' => (int) $this->progress_percent,
            'progress_stage' => $this->progress_stage,
            'progress_message' => $this->progress_message,
            'lines_total' => (int) $this->lines_total,
            'lines_processed' => (int) $this->lines_processed,
            'posted' => (int) $this->posted,
            'skipped' => (int) $this->skipped,
            'review' => (int) $this->review,
            'posted_amount' => round((float) $this->posted_amount, 2),
            'cancel_requested' => (bool) $this->cancel_requested_at,
            'done' => in_array($this->status, [
                self::STATUS_COMPLETED,
                self::STATUS_FAILED,
                self::STATUS_CANCELLED,
            ], true),
            'error_message' => $this->error_message,
            'original_filename' => $this->original_filename,
            'summary' => is_array($this->summary)
                ? collect($this->summary)->except('lines')->all()
                : $this->summary,
        ];
    }
}
