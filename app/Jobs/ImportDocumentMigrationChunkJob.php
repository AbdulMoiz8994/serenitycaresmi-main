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

class ImportDocumentMigrationChunkJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 1800;

    /**
     * @param  list<int>  $documentIds
     */
    public function __construct(
        public int $runId,
        public int $actorId,
        public array $documentIds,
        public int $chunkIndex = 0,
        public int $chunkTotal = 1,
    ) {
        $this->onQueue((string) config('document_migration.queue', 'default'));
    }

    public function handle(DocumentMigrationService $service): void
    {
        try {
            $actor = User::query()->findOrFail($this->actorId);
            $service->importChunk($this->runId, $actor, $this->documentIds, $this->chunkIndex, $this->chunkTotal);

            Log::info('ImportDocumentMigrationChunkJob finished', [
                'run_id' => $this->runId,
                'chunk' => $this->chunkIndex.'/'.$this->chunkTotal,
                'ids' => count($this->documentIds),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Import chunk exception swallowed — run continues', [
                'run_id' => $this->runId,
                'chunk' => $this->chunkIndex.'/'.$this->chunkTotal,
                'error' => $e->getMessage(),
            ]);
            $service->markImportChunkFailed(
                $this->runId,
                $this->actorId,
                $this->chunkIndex,
                $this->chunkTotal,
                $e->getMessage()
            );
        }
    }

    public function failed(?\Throwable $e): void
    {
        if ($e instanceof MaxAttemptsExceededException) {
            Log::warning('Import chunk MaxAttemptsExceededException ignored', [
                'run_id' => $this->runId,
                'chunk' => $this->chunkIndex.'/'.$this->chunkTotal,
                'error' => $e->getMessage(),
            ]);

            return;
        }

        Log::warning('Import chunk failed callback — continuing run', [
            'run_id' => $this->runId,
            'chunk' => $this->chunkIndex.'/'.$this->chunkTotal,
            'error' => $e?->getMessage(),
        ]);

        app(DocumentMigrationService::class)->markImportChunkFailed(
            $this->runId,
            $this->actorId,
            $this->chunkIndex,
            $this->chunkTotal,
            $e?->getMessage() ?: 'chunk failed'
        );
    }
}
