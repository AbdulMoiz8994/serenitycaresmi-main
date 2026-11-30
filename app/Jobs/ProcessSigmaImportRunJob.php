<?php

namespace App\Jobs;

use App\Models\SigmaImportRun;
use App\Services\SigmaBulkImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessSigmaImportRunJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 7200;

    public int $uniqueFor = 7200;

    public function __construct(public int $runId)
    {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return 'sigma-import-run-'.$this->runId;
    }

    public function handle(SigmaBulkImportService $service): void
    {
        $run = SigmaImportRun::query()->find($this->runId);
        if (! $run) {
            return;
        }

        try {
            $service->processRun($run, 25);
        } catch (\Throwable $e) {
            Log::error('Sigma import run failed', [
                'run_id' => $this->runId,
                'message' => $e->getMessage(),
            ]);
            $run->refresh();
            if (! in_array($run->status, [
                SigmaImportRun::STATUS_COMPLETED,
                SigmaImportRun::STATUS_CANCELLED,
            ], true)) {
                $summary = $run->summary ?? [];
                unset($summary['lines']);
                $run->forceFill([
                    'status' => SigmaImportRun::STATUS_FAILED,
                    'progress_stage' => 'failed',
                    'progress_message' => 'Import failed: '.$e->getMessage(),
                    'error_message' => $e->getMessage(),
                    'summary' => $summary,
                    'completed_at' => now(),
                ])->save();
            }
            throw $e;
        }
    }
}
