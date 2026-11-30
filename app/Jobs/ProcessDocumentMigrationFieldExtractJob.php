<?php

namespace App\Jobs;

use App\Models\DocumentMigrationRun;
use App\Models\User;
use App\Services\Ai\OpenAiService;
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
 * Orchestrator: splits matched people into short field-extract chunk jobs.
 * Keeps this job under the queue retry_after window even for large Drive runs.
 */
class ProcessDocumentMigrationFieldExtractJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 300;

    public int $uniqueFor = 3600;

    /**
     * @param  list<int>|null  $personIds
     * @param  'extract_only'|'fill_empty'|'overwrite'  $applyMode
     */
    public function __construct(
        public int $runId,
        public int $actorId,
        public ?array $personIds = null,
        public bool $autoApplyEmpties = true,
        public string $applyMode = 'fill_empty',
        public string $uniqueToken = '',
    ) {
        $this->onQueue((string) config('document_migration.queue', 'default'));
    }

    public function uniqueId(): string
    {
        // Include apply mode + token so Re-run Extract / skip_ai passes are not dropped
        // while a prior unique lock (up to uniqueFor) is still held.
        $token = $this->uniqueToken !== '' ? $this->uniqueToken : 'default';

        return 'doc-mig-field-extract-'.$this->runId.'-'.$this->applyMode.'-'.$token;
    }

    public function handle(DocumentMigrationService $service, OpenAiService $openAi): void
    {
        $run = DocumentMigrationRun::query()->findOrFail($this->runId);
        $actor = User::query()->findOrFail($this->actorId);
        $applyMode = in_array($this->applyMode, ['extract_only', 'fill_empty', 'overwrite'], true)
            ? $this->applyMode
            : ($this->autoApplyEmpties ? 'fill_empty' : 'extract_only');

        if (! $service->isLocalEnvironmentAllowed()) {
            Log::info('Field extract skipped — environment blocked', ['run_id' => $this->runId]);
            $service->markFieldExtractFinished($run, 'Import complete · form fill skipped (environment)', [
                'status' => 'skipped',
                'reason' => 'environment_blocked',
            ]);

            return;
        }

        try {
            $chunks = $service->queueFieldExtractChunks(
                $run,
                $actor,
                $this->personIds,
                $applyMode,
                $openAi->isConfigured()
                    ? 'Reading Client Application, Medicaid, Medical Needs, Live-In, Referral, caregiver forms…'
                    : 'OPENAI_API_KEY missing — scanned forms cannot be read',
                $applyMode
            );
        } catch (\Throwable $e) {
            Log::warning('Field extract orchestrator error — recorded without stopping migration data', [
                'run_id' => $this->runId,
                'error' => $e->getMessage(),
            ]);
            $service->markFieldExtractFinished($run->fresh(), 'Form fill reported an error: '.$e->getMessage(), [
                'status' => 'completed',
                'error' => $e->getMessage(),
            ]);

            return;
        }

        Log::info('ProcessDocumentMigrationFieldExtractJob dispatched chunks', [
            'run_id' => $this->runId,
            'chunks' => $chunks,
            'apply_mode' => $applyMode,
            'person_filter' => $this->personIds !== null ? count($this->personIds) : null,
        ]);
    }

    public function failed(?\Throwable $e): void
    {
        if ($e instanceof MaxAttemptsExceededException) {
            Log::warning('Field extract orchestrator MaxAttemptsExceededException ignored', [
                'run_id' => $this->runId,
                'error' => $e->getMessage(),
            ]);

            return;
        }

        $run = DocumentMigrationRun::query()->find($this->runId);
        if (! $run) {
            return;
        }

        $existing = $run->summary['field_extract']['status'] ?? null;
        if (in_array($existing, ['completed', 'skipped', 'running'], true)) {
            // Chunks may already be in flight or finished — do not clobber them.
            return;
        }

        app(DocumentMigrationService::class)->markFieldExtractFinished(
            $run,
            'Form fill reported an error: '.($e?->getMessage() ?: 'unknown error'),
            [
                'status' => 'completed',
                'error' => $e?->getMessage() ?: 'unknown error',
            ]
        );
    }
}
