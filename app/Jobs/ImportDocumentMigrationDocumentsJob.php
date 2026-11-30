<?php

namespace App\Jobs;

use App\Models\DocumentMigrationRun;
use App\Models\User;
use App\Services\DocumentMigration\DocumentMigrationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Orchestrator: splits READY documents into chunk jobs for parallel workers.
 */
class ImportDocumentMigrationDocumentsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(
        public int $runId,
        public int $actorId,
    ) {
        $this->onQueue((string) config('document_migration.queue', 'default'));
    }

    public function handle(DocumentMigrationService $service): void
    {
        $run = DocumentMigrationRun::query()->findOrFail($this->runId);
        $actor = User::query()->findOrFail($this->actorId);

        $chunks = $service->queueImportChunks($run, $actor);

        Log::info('ImportDocumentMigrationDocumentsJob dispatched chunks', [
            'run_id' => $this->runId,
            'chunks' => $chunks,
        ]);
    }

    public function failed(?\Throwable $e): void
    {
        $run = DocumentMigrationRun::query()->find($this->runId);
        if (! $run || $run->status === 'completed') {
            return;
        }

        $run->forceFill([
            'status' => 'failed',
            'error_message' => $e?->getMessage() ?: 'Import orchestration failed',
            'progress_stage' => 'failed',
            'progress_message' => 'Failed: '.($e?->getMessage() ?: 'Import orchestration failed'),
            'completed_at' => now(),
        ])->save();
    }
}
