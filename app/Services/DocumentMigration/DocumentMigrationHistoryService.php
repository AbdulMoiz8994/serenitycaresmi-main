<?php

namespace App\Services\DocumentMigration;

use App\Models\DocumentMigrationDocument;
use App\Models\DocumentMigrationRun;
use Illuminate\Support\Collection;

/**
 * Unified migration history for Settings Excel runs and Clients Sync runs.
 */
class DocumentMigrationHistoryService
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function recentRuns(int $limit = 40, ?string $originFilter = null): Collection
    {
        $query = DocumentMigrationRun::query()
            ->with('initiator:id,name,email')
            ->latest('id')
            ->limit(max(1, min(100, $limit)));

        if ($originFilter === 'client_sync') {
            $query->where(function ($q) {
                $q->where('mode', 'client_sync')
                    ->orWhere('summary->origin', 'client_sync')
                    ->orWhere('summary->client_sync', true);
            });
        } elseif ($originFilter === 'settings') {
            $query->where(function ($q) {
                $q->whereNull('summary->origin')
                    ->orWhere('summary->origin', '!=', 'client_sync');
            })->where(function ($q) {
                $q->whereNull('summary->client_sync')
                    ->orWhere('summary->client_sync', false);
            })->where(function ($q) {
                $q->whereNull('mode')
                    ->orWhere('mode', '!=', 'client_sync');
            });
        }

        return $query->get()->map(fn (DocumentMigrationRun $run) => $this->summarizeRun($run));
    }

    /**
     * Outcome buckets for a single run (docs + field fill + photo).
     *
     * @return array<string, mixed>
     */
    public function summarizeRun(DocumentMigrationRun $run): array
    {
        $origin = $this->resolveOrigin($run);
        $outcomes = $this->outcomeBuckets($run);

        return [
            'id' => $run->id,
            'origin' => $origin,
            'origin_label' => $origin === 'client_sync' ? 'Clients selection' : 'Settings migration',
            'excel_filename' => $run->excel_filename,
            'mode' => $run->mode,
            'status' => $run->status,
            'successful_run' => in_array($run->status, ['completed'], true),
            'failed_run' => in_array($run->status, ['failed', 'cancelled'], true),
            'drive_source' => $run->drive_source,
            'people_total' => (int) $run->people_total,
            'people_processed' => (int) $run->people_processed,
            'people_matched' => (int) $run->people_matched,
            'people_missing' => (int) $run->people_missing,
            'documents_ready' => (int) $run->documents_ready,
            'documents_imported' => (int) $run->documents_imported,
            'documents_failed' => (int) $run->documents_failed,
            'documents_skipped' => (int) $run->documents_skipped,
            'documents_review' => (int) $run->documents_review,
            'initiated_by' => $run->initiator?->name ?? $run->initiator?->email,
            'started_at' => optional($run->started_at)->toIso8601String(),
            'completed_at' => optional($run->completed_at)->toIso8601String(),
            'url' => $origin === 'client_sync'
                ? route('clients.index', ['drive_sync_run' => $run->id])
                : route('settings.document-migration', ['run' => $run->id]),
            'settings_url' => route('settings.document-migration', ['run' => $run->id]),
            'outcomes' => $outcomes,
        ];
    }

    /**
     * @return array{
     *   correctly_filled: int,
     *   incorrect_or_conflict: int,
     *   not_filled: int,
     *   needs_ai: int,
     *   openai_quota: int,
     *   photo_ok: int,
     *   photo_failed: int,
     *   docs_imported: int,
     *   docs_missing_or_review: int,
     *   docs_failed_or_corrupted: int,
     *   people_missing_laravel: int,
     *   folders_missing: int
     * }
     */
    public function outcomeBuckets(DocumentMigrationRun $run): array
    {
        $people = $run->people()->get([
            'id',
            'field_extract_status',
            'field_fills',
            'field_conflicts',
            'field_extract_sources',
            'laravel_entity_id',
            'laravel_match_confidence',
            'drive_folder_confidence',
            'missing_docs_count',
            'review_reason',
        ]);

        $correctlyFilled = 0;
        $incorrect = 0;
        $notFilled = 0;
        $needsAi = 0;
        $quota = 0;
        $photoOk = 0;
        $photoFailed = 0;

        foreach ($people as $person) {
            $status = (string) ($person->field_extract_status ?? 'none');
            $fills = is_array($person->field_fills) ? $person->field_fills : [];
            $conflicts = is_array($person->field_conflicts) ? $person->field_conflicts : [];

            if ($status === 'applied' || ($status === 'proposed' && $fills !== [] && $conflicts === [])) {
                $correctlyFilled++;
            } elseif ($status === 'partial' || $conflicts !== []) {
                $incorrect++;
            } elseif ($status === 'needs_ai') {
                $needsAi++;
            } elseif ($status === 'openai_quota') {
                $quota++;
            } elseif (in_array($status, ['none', ''], true)) {
                $notFilled++;
            }

            $sources = is_array($person->field_extract_sources) ? $person->field_extract_sources : [];
            foreach ($sources as $src) {
                $method = (string) ($src['method'] ?? '');
                if ($method === 'profile_photo') {
                    $photoOk++;
                } elseif ($method === 'profile_photo_failed') {
                    $photoFailed++;
                }
            }
        }

        $docsFailed = (int) $run->documents()
            ->where('status', DocumentMigrationDocument::STATUS_FAILED)
            ->count();
        $docsCorrupted = (int) $run->documents()
            ->where(function ($q) {
                $q->where('status', DocumentMigrationDocument::STATUS_FAILED)
                    ->orWhere('status', DocumentMigrationDocument::STATUS_SKIPPED);
            })
            ->where(function ($q) {
                $q->where('error_message', 'like', '%corrupt%')
                    ->orWhere('error_message', 'like', '%empty%')
                    ->orWhere('error_message', 'like', '%unreadable%')
                    ->orWhere('error_message', 'like', '%invalid%')
                    ->orWhere('error_message', 'like', '%html stub%');
            })
            ->count();

        return [
            'correctly_filled' => $correctlyFilled,
            'incorrect_or_conflict' => $incorrect,
            'not_filled' => $notFilled,
            'needs_ai' => $needsAi,
            'openai_quota' => $quota,
            'photo_ok' => $photoOk,
            'photo_failed' => $photoFailed,
            'docs_imported' => (int) $run->documents_imported,
            'docs_missing_or_review' => (int) $run->documents_review + (int) $people->sum('missing_docs_count'),
            'docs_failed_or_corrupted' => max($docsFailed, $docsCorrupted) + ((int) $run->documents_skipped),
            'people_missing_laravel' => (int) $run->people_missing,
            'folders_missing' => (int) $run->folders_not_found,
        ];
    }

    public function resolveOrigin(DocumentMigrationRun $run): string
    {
        if ($run->mode === 'client_sync'
            || (bool) data_get($run->summary, 'client_sync', false)
            || data_get($run->summary, 'origin') === 'client_sync') {
            return 'client_sync';
        }

        return 'settings';
    }
}
