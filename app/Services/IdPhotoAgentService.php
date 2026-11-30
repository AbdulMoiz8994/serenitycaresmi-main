<?php

namespace App\Services;

use App\Jobs\ProcessIdProfilePhotosJob;
use App\Models\Client;
use App\Models\Document;
use App\Models\Employee;
use App\Models\IdPhotoAgentRun;
use App\Models\IdPhotoAgentRunItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class IdPhotoAgentService
{
    public function __construct(protected DocumentStorageService $storage) {}

    /**
     * @param  array{
     *     org_id?: int|null,
     *     dry_run?: bool,
     *     all_statuses?: bool,
     *     clients_only?: bool,
     *     caregivers_only?: bool,
     *     statuses?: list<string>|null,
     *     source?: string,
     *     user_id?: int|null,
     *     queue?: bool
     * }  $options
     * @return array{run: IdPhotoAgentRun, result?: array<string,mixed>, queued?: bool}
     */
    public function runCatchUp(array $options = []): array
    {
        $source = (string) ($options['source'] ?? 'staff');
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $orgId = $options['org_id'] ?? null;
        $scope = 'both';
        if (! empty($options['clients_only'])) {
            $scope = 'clients';
        } elseif (! empty($options['caregivers_only'])) {
            $scope = 'caregivers';
        }

        if (! empty($options['queue']) && ! $dryRun) {
            $run = IdPhotoAgentRun::create([
                'organization_id' => $orgId,
                'user_id' => $options['user_id'] ?? null,
                'source' => 'queue',
                'mode' => 'run',
                'scope' => $scope,
                'status' => 'queued',
                'filters' => $this->filtersPayload($options),
                'started_at' => now(),
            ]);

            ProcessIdProfilePhotosJob::dispatch(array_merge($options, [
                'dry_run' => false,
                'run_id' => $run->id,
                'source' => 'queue',
                'queue' => false,
            ]));

            return ['run' => $run->fresh(), 'queued' => true];
        }

        $run = IdPhotoAgentRun::create([
            'organization_id' => $orgId,
            'user_id' => $options['user_id'] ?? null,
            'source' => $source,
            'mode' => $dryRun ? 'dry_run' : 'run',
            'scope' => $scope,
            'status' => 'running',
            'filters' => $this->filtersPayload($options),
            'started_at' => now(),
        ]);

        try {
            $result = $this->storage->backfillMissingProfilePhotos($orgId, $dryRun, array_merge($options, [
                'collect_items' => true,
            ]));
            $this->persistItems($run, $result['items'] ?? []);
            $run->update([
                'status' => 'completed',
                'candidates' => $result['candidates'] ?? 0,
                'with_id' => $result['with_id'] ?? 0,
                'updated' => $result['updated'] ?? 0,
                'no_image' => $result['no_image'] ?? 0,
                'file_missing' => $result['file_missing'] ?? 0,
                'skipped_back_only' => $result['skipped_back_only'] ?? 0,
                'no_id' => $result['no_id'] ?? 0,
                'items_count' => count($result['items'] ?? []),
                'finished_at' => now(),
            ]);

            return ['run' => $run->fresh(['items', 'user']), 'result' => $result, 'queued' => false];
        } catch (\Throwable $e) {
            $run->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ]);
            throw $e;
        }
    }

    /**
     * Continue a queued run (called from the job).
     *
     * @param  array<string, mixed>  $options
     */
    public function executeQueuedRun(IdPhotoAgentRun $run, array $options = []): array
    {
        $run->update([
            'status' => 'running',
            'started_at' => $run->started_at ?? now(),
        ]);

        try {
            $result = $this->storage->backfillMissingProfilePhotos(
                $options['org_id'] ?? $run->organization_id,
                false,
                array_merge($options, ['collect_items' => true, 'dry_run' => false]),
            );
            $this->persistItems($run, $result['items'] ?? []);
            $run->update([
                'status' => 'completed',
                'candidates' => $result['candidates'] ?? 0,
                'with_id' => $result['with_id'] ?? 0,
                'updated' => $result['updated'] ?? 0,
                'no_image' => $result['no_image'] ?? 0,
                'file_missing' => $result['file_missing'] ?? 0,
                'skipped_back_only' => $result['skipped_back_only'] ?? 0,
                'no_id' => $result['no_id'] ?? 0,
                'items_count' => count($result['items'] ?? []),
                'finished_at' => now(),
            ]);

            return ['run' => $run->fresh(['items']), 'result' => $result];
        } catch (\Throwable $e) {
            $run->update([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ]);
            throw $e;
        }
    }

    /**
     * One-person automatic audit row (scan / upload / drive).
     */
    public function recordAutoApply(
        Model $documentable,
        string $source,
        ?Document $document = null,
        ?string $photoPath = null,
        ?int $userId = null,
        ?string $detail = null,
    ): IdPhotoAgentRun {
        $subjectType = $documentable instanceof Employee ? 'Employee' : 'Client';
        $name = trim(($documentable->first_name ?? '').' '.($documentable->last_name ?? '')) ?: '#'.$documentable->getKey();
        $outcome = $photoPath ? 'updated' : 'no_image';

        return DB::transaction(function () use ($documentable, $source, $document, $photoPath, $userId, $detail, $subjectType, $name, $outcome) {
            $run = IdPhotoAgentRun::create([
                'organization_id' => $documentable->organization_id ?? null,
                'user_id' => $userId,
                'source' => $source,
                'mode' => 'run',
                'scope' => 'single',
                'status' => 'completed',
                'filters' => null,
                'candidates' => 1,
                'with_id' => 1,
                'updated' => $photoPath ? 1 : 0,
                'no_image' => $photoPath ? 0 : 1,
                'skipped_back_only' => 0,
                'no_id' => 0,
                'items_count' => 1,
                'started_at' => now(),
                'finished_at' => now(),
            ]);

            IdPhotoAgentRunItem::create([
                'run_id' => $run->id,
                'subject_type' => $subjectType,
                'subject_id' => (int) $documentable->getKey(),
                'subject_name' => $name,
                'subject_status' => (string) ($documentable->statusRecord?->name ?? $documentable->status ?? ''),
                'outcome' => $outcome,
                'document_id' => $document?->id,
                'document_name' => $document?->name,
                'photo_path' => $photoPath,
                'detail' => $detail ?? ($photoPath
                    ? 'Profile photo set automatically from ID.'
                    : 'ID filed but profile photo could not be derived.'),
            ]);

            return $run;
        });
    }

    /**
     * @return array{runs: \Illuminate\Contracts\Pagination\LengthAwarePaginator}
     */
    public function history(?int $orgId, int $perPage = 20): array
    {
        $runs = IdPhotoAgentRun::query()
            ->with(['user:id,name,email'])
            ->withCount('items')
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->orderByDesc('id')
            ->paginate($perPage);

        return ['runs' => $runs];
    }

    public function runDetail(int $runId, ?int $orgId = null): IdPhotoAgentRun
    {
        return IdPhotoAgentRun::query()
            ->with(['user:id,name,email', 'items' => fn ($q) => $q->orderBy('id')])
            ->when($orgId, fn ($q) => $q->where('organization_id', $orgId))
            ->findOrFail($runId);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function persistItems(IdPhotoAgentRun $run, array $items): void
    {
        if ($items === []) {
            return;
        }

        $now = now();
        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                'run_id' => $run->id,
                'subject_type' => (string) ($item['subject_type'] ?? 'Client'),
                'subject_id' => (int) ($item['subject_id'] ?? 0),
                'subject_name' => $item['subject_name'] ?? null,
                'subject_status' => $item['subject_status'] ?? null,
                'outcome' => (string) ($item['outcome'] ?? 'failed'),
                'document_id' => $item['document_id'] ?? null,
                'document_name' => $item['document_name'] ?? null,
                'photo_path' => $item['photo_path'] ?? null,
                'detail' => $item['detail'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            IdPhotoAgentRunItem::insert($chunk);
        }
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    protected function filtersPayload(array $options): array
    {
        return [
            'all_statuses' => (bool) ($options['all_statuses'] ?? false),
            'clients_only' => (bool) ($options['clients_only'] ?? false),
            'caregivers_only' => (bool) ($options['caregivers_only'] ?? false),
            'client_tabs' => $options['client_tabs'] ?? null,
            'caregiver_tabs' => $options['caregiver_tabs'] ?? null,
            'statuses' => $options['statuses'] ?? null,
            'dry_run' => (bool) ($options['dry_run'] ?? false),
        ];
    }
}
