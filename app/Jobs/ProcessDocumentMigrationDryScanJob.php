<?php

namespace App\Jobs;

use App\Models\DocumentMigrationRun;
use App\Models\User;
use App\Services\DocumentMigration\DocumentMigrationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Orchestrator: Drive index once, then fan out people-matching chunk jobs.
 */
class ProcessDocumentMigrationDryScanJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    /** Indexing + dispatch only; people matching runs in chunk jobs. */
    public int $timeout = 3600;

    public int $uniqueFor = 3600;

    public function __construct(
        public int $runId,
        public int $actorId,
    ) {
        $this->onQueue((string) config('document_migration.queue', 'default'));
    }

    public function uniqueId(): string
    {
        return 'doc-mig-dry-'.$this->runId;
    }

    public function handle(DocumentMigrationService $service): void
    {
        $run = DocumentMigrationRun::query()->findOrFail($this->runId);
        $actor = User::query()->findOrFail($this->actorId);

        $service->runQueuedDryScan($run, $actor);

        $fresh = $run->fresh();
        Log::info('ProcessDocumentMigrationDryScanJob finished (chunks dispatched or finalized)', [
            'run_id' => $this->runId,
            'status' => $fresh?->status,
            'people_cursor' => $fresh?->people_cursor,
            'chunks_pending' => $fresh?->summary['dry_scan_chunks_pending'] ?? null,
        ]);
    }

    public function failed(?\Throwable $e): void
    {
        // Same retry_after race as field extract: ignore ghost max-attempts failures.
        if ($e instanceof MaxAttemptsExceededException) {
            Log::warning('Dry scan MaxAttemptsExceededException ignored (likely retry_after race)', [
                'run_id' => $this->runId,
                'error' => $e->getMessage(),
            ]);

            return;
        }

        $run = DocumentMigrationRun::query()->find($this->runId);
        if (! $run || in_array($run->status, ['completed', 'cancelled'], true)) {
            return;
        }

        $run->forceFill([
            'status' => 'failed',
            'error_message' => $e?->getMessage() ?: 'Dry scan job failed',
            'progress_stage' => 'failed',
            'progress_message' => 'Failed: '.($e?->getMessage() ?: 'Dry scan job failed'),
            'completed_at' => now(),
        ])->save();
    }
}
