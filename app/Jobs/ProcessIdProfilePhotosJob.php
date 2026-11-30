<?php

namespace App\Jobs;

use App\Models\IdPhotoAgentRun;
use App\Services\IdPhotoAgentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Valora ID Photo agent — catch-up pass: set chart avatars from front ID docs.
 * Not an AWS portal agent; runs inside Valora only.
 */
class ProcessIdProfilePhotosJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 3600;

    /**
     * @param  array{
     *     org_id?: int|null,
     *     dry_run?: bool,
     *     all_statuses?: bool,
     *     clients_only?: bool,
     *     caregivers_only?: bool,
     *     statuses?: list<string>|null,
     *     run_id?: int|null,
     *     source?: string,
     *     user_id?: int|null
     * }  $options
     */
    public function __construct(public array $options = []) {}

    public function handle(IdPhotoAgentService $agent): void
    {
        $runId = $this->options['run_id'] ?? null;
        if ($runId) {
            $run = IdPhotoAgentRun::query()->find($runId);
            if (! $run) {
                return;
            }
            $out = $agent->executeQueuedRun($run, $this->options);
            Log::info('id_photo_agent.queued_finished', [
                'run_id' => $run->id,
                'updated' => $out['result']['updated'] ?? 0,
            ]);

            return;
        }

        $out = $agent->runCatchUp(array_merge($this->options, [
            'source' => $this->options['source'] ?? 'queue',
            'queue' => false,
            'dry_run' => false,
        ]));
        Log::info('id_photo_agent.backfill_finished', [
            'run_id' => $out['run']->id,
            'updated' => $out['result']['updated'] ?? 0,
        ]);
    }
}
