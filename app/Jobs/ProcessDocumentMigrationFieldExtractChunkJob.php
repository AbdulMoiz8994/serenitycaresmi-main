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
 * Extracts + fills chart fields for a small batch of matched people.
 * Sized so each job finishes well under the database queue retry_after.
 * One chunk/person failure never stops the rest of the migration run.
 */
class ProcessDocumentMigrationFieldExtractChunkJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 900;

    /**
     * @param  list<int>  $personIds
     * @param  'extract_only'|'fill_empty'|'overwrite'  $applyMode
     */
    public function __construct(
        public int $runId,
        public int $actorId,
        public array $personIds,
        public int $chunkIndex = 1,
        public int $chunkTotal = 1,
        public bool $autoApplyEmpties = true,
        public string $applyMode = 'fill_empty',
    ) {
        $this->onQueue((string) config('document_migration.queue', 'default'));
    }

    public function handle(DocumentMigrationService $service): void
    {
        try {
            $actor = User::query()->findOrFail($this->actorId);
            $applyMode = in_array($this->applyMode, ['extract_only', 'fill_empty', 'overwrite'], true)
                ? $this->applyMode
                : ($this->autoApplyEmpties ? 'fill_empty' : 'extract_only');

            $service->processFieldExtractChunk(
                $this->runId,
                $actor,
                $this->personIds,
                $this->chunkIndex,
                $this->chunkTotal,
                $applyMode,
                $applyMode
            );

            Log::info('ProcessDocumentMigrationFieldExtractChunkJob finished', [
                'run_id' => $this->runId,
                'chunk' => $this->chunkIndex.'/'.$this->chunkTotal,
                'people' => count($this->personIds),
                'apply_mode' => $applyMode,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Field extract chunk exception swallowed — run continues', [
                'run_id' => $this->runId,
                'chunk' => $this->chunkIndex.'/'.$this->chunkTotal,
                'error' => $e->getMessage(),
            ]);
            $service->markFieldExtractChunkFailed(
                $this->runId,
                $this->chunkIndex,
                $this->chunkTotal,
                $e->getMessage()
            );
        }
    }

    public function failed(?\Throwable $e): void
    {
        if ($e instanceof MaxAttemptsExceededException) {
            Log::warning('Field extract chunk MaxAttemptsExceededException ignored', [
                'run_id' => $this->runId,
                'chunk' => $this->chunkIndex.'/'.$this->chunkTotal,
                'error' => $e->getMessage(),
            ]);

            return;
        }

        Log::warning('Field extract chunk failed callback — continuing run', [
            'run_id' => $this->runId,
            'chunk' => $this->chunkIndex.'/'.$this->chunkTotal,
            'error' => $e?->getMessage(),
        ]);

        app(DocumentMigrationService::class)->markFieldExtractChunkFailed(
            $this->runId,
            $this->chunkIndex,
            $this->chunkTotal,
            $e?->getMessage() ?: 'chunk failed'
        );
    }
}
