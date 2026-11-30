<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\DocumentMigration\DocumentMigrationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Matches a slice of Excel people to Laravel + Drive for one dry-scan run.
 * Sized so several workers can process people in parallel after Drive indexing.
 */
class ProcessDocumentMigrationDryScanChunkJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 1800;

    /**
     * @param  list<int>  $personIndexes  Indexes into the cached people list
     */
    public function __construct(
        public int $runId,
        public int $actorId,
        public array $personIndexes,
        public int $chunkIndex = 1,
        public int $chunkTotal = 1,
    ) {
        $this->onQueue((string) config('document_migration.queue', 'default'));
    }

    public function handle(DocumentMigrationService $service): void
    {
        try {
            $actor = User::query()->findOrFail($this->actorId);
            $service->processDryScanChunk(
                $this->runId,
                $actor,
                $this->personIndexes,
                $this->chunkIndex,
                $this->chunkTotal
            );

            Log::info('ProcessDocumentMigrationDryScanChunkJob finished', [
                'run_id' => $this->runId,
                'chunk' => $this->chunkIndex.'/'.$this->chunkTotal,
                'people' => count($this->personIndexes),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Dry scan chunk exception — marking chunk finished so run can continue', [
                'run_id' => $this->runId,
                'chunk' => $this->chunkIndex.'/'.$this->chunkTotal,
                'error' => $e->getMessage(),
            ]);
            $service->markDryScanChunkFinished($this->runId, User::query()->find($this->actorId));
        }
    }

    public function failed(?\Throwable $e): void
    {
        if ($e instanceof MaxAttemptsExceededException) {
            Log::warning('Dry scan chunk MaxAttemptsExceededException ignored (likely retry_after race)', [
                'run_id' => $this->runId,
                'chunk' => $this->chunkIndex.'/'.$this->chunkTotal,
                'error' => $e->getMessage(),
            ]);

            return;
        }

        Log::warning('Dry scan chunk failed callback — continuing run', [
            'run_id' => $this->runId,
            'chunk' => $this->chunkIndex.'/'.$this->chunkTotal,
            'error' => $e?->getMessage(),
        ]);

        $actor = User::query()->find($this->actorId);
        if ($actor) {
            app(DocumentMigrationService::class)->markDryScanChunkFinished($this->runId, $actor);
        }
    }
}
