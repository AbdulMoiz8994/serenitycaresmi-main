<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentMigrationRun extends Model
{
    protected $fillable = [
        'initiated_by',
        'organization_id',
        'excel_filename',
        'excel_disk_path',
        'selected_sheets',
        'status_mode',
        'drive_root',
        'drive_source',
        'mode',
        'status',
        'progress_percent',
        'progress_stage',
        'progress_message',
        'progress_log',
        'people_processed',
        'people_total',
        'people_cursor',
        'people_matched',
        'people_missing',
        'folders_found',
        'folders_not_found',
        'folders_ambiguous',
        'documents_discovered',
        'documents_ready',
        'documents_already_exists',
        'documents_review',
        'documents_imported',
        'documents_failed',
        'documents_skipped',
        'summary',
        'error_message',
        'started_at',
        'completed_at',
        'cancel_requested_at',
    ];

    protected $casts = [
        'summary' => 'array',
        'progress_log' => 'array',
        'selected_sheets' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'cancel_requested_at' => 'datetime',
    ];

    public function setProgress(string $stage, string $message, int $percent, ?array $logLine = null): void
    {
        $log = $this->progress_log ?? [];
        if ($logLine !== null) {
            $log[] = array_merge(['at' => now()->toIso8601String()], $logLine);
            if (count($log) > 80) {
                $log = array_slice($log, -80);
            }
        }

        $this->forceFill([
            'progress_stage' => $stage,
            'progress_message' => $message,
            'progress_percent' => max(0, min(100, $percent)),
            'progress_log' => $log,
        ])->save();
    }

    public function progressPayload(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'mode' => $this->mode,
            'progress_percent' => (int) $this->progress_percent,
            'progress_stage' => $this->progress_stage,
            'progress_message' => $this->progress_message,
            'progress_log' => $this->progress_log ?? [],
            'people_total' => (int) $this->people_total,
            'people_cursor' => (int) $this->people_cursor,
            'people_on_run' => (int) $this->people()->count(),
            'people_clients_on_run' => (int) $this->people()->where('entity_type', 'client')->count(),
            'people_caregivers_on_run' => (int) $this->people()->where('entity_type', 'caregiver')->count(),
            'people_label' => $this->peopleProgressLabel(),
            'people_processed' => (int) $this->people_processed,
            'people_matched' => (int) $this->people_matched,
            'people_missing' => (int) $this->people_missing,
            'folders_found' => (int) $this->folders_found,
            'folders_not_found' => (int) $this->folders_not_found,
            'folders_ambiguous' => (int) $this->folders_ambiguous,
            'documents_discovered' => (int) $this->documents_discovered,
            'documents_ready' => (int) $this->documents_ready,
            'documents_already_exists' => (int) $this->documents_already_exists,
            'documents_review' => (int) $this->documents_review,
            'documents_imported' => (int) $this->documents_imported,
            'documents_failed' => (int) $this->documents_failed,
            'documents_skipped' => (int) $this->documents_skipped,
            'error_message' => $this->error_message,
            // Omit per-person reconciliation from live JSON (paginated in the report UI).
            'summary' => is_array($this->summary)
                ? collect($this->summary)->except('reconciliation')->all()
                : $this->summary,
            'selected_sheets' => $this->selected_sheets,
            'status_mode' => $this->status_mode,
            'drive_source' => $this->drive_source ?? 'desktop',
            'drive_root' => $this->drive_root,
            'cancel_requested' => (bool) $this->cancel_requested_at,
            'done' => in_array($this->status, ['completed', 'failed', 'cancelled'], true),
            'field_extract_pending' => (int) data_get($this->summary, 'field_extract.chunks_pending', 0),
            'field_extract_last_chunk' => (int) data_get($this->summary, 'field_extract.last_chunk', 0),
            'field_extract_chunks_total' => (int) data_get($this->summary, 'field_extract.chunks_total', 0),
        ];
    }

    /** Staff-facing people counter: plan size vs rows actually on the run. */
    public function peopleProgressLabel(): string
    {
        $plan = (int) $this->people_total;
        $onRun = (int) $this->people()->count();
        $clients = (int) $this->people()->where('entity_type', 'client')->count();
        $caregivers = (int) $this->people()->where('entity_type', 'caregiver')->count();

        if ($onRun <= 0) {
            return $plan.' planned';
        }

        return $plan.' planned · '.$onRun.' on run ('.$clients.' clients + '.$caregivers.' caregivers)';
    }

    public function initiator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }

    public function people(): HasMany
    {
        return $this->hasMany(DocumentMigrationPerson::class, 'migration_run_id');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(DocumentMigrationDocument::class, 'migration_run_id');
    }

    public function refreshCounters(): void
    {
        $docs = $this->documents();
        $people = $this->people();

        $this->forceFill([
            'people_processed' => (clone $people)->count(),
            'people_matched' => (clone $people)->whereNotNull('laravel_entity_id')->whereIn('laravel_match_confidence', ['exact', 'high'])->count(),
            'people_missing' => (clone $people)->where(function ($q) {
                $q->whereNull('laravel_entity_id')->orWhere('laravel_match_confidence', 'not_found');
            })->count(),
            'folders_found' => (clone $people)->whereIn('drive_folder_confidence', ['exact', 'high'])->count(),
            'folders_not_found' => (clone $people)->where('drive_folder_confidence', 'not_found')->count(),
            'folders_ambiguous' => (clone $people)->where('drive_folder_confidence', 'ambiguous')->count(),
            'documents_discovered' => (clone $docs)->count(),
            'documents_ready' => (clone $docs)->where('status', 'ready')->count(),
            'documents_already_exists' => (clone $docs)->where('status', 'already_exists')->count(),
            'documents_review' => (clone $docs)->whereIn('status', ['ambiguous', 'discovered'])->count(),
            'documents_imported' => (clone $docs)->where('status', 'imported')->count(),
            'documents_failed' => (clone $docs)->where('status', 'failed')->count(),
            'documents_skipped' => (clone $docs)->where('status', 'skipped')->count(),
        ])->save();
    }
}
