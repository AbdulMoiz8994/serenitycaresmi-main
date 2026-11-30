<?php

namespace App\Services\DocumentMigration;

use App\Models\DocumentMigrationDocument;
use App\Models\DocumentMigrationRun;
use App\Support\DocumentMigrationFileTypes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Resolves a migration document to a local absolute path.
 * Desktop source: join drive_root + relative path.
 * Google API source: download once into a run-scoped cache directory.
 */
class DocumentMigrationFileMaterializer
{
    public function __construct(
        protected DocumentMigrationGoogleDriveClient $google
    ) {}

    public function isGoogleApi(DocumentMigrationRun $run): bool
    {
        return ($run->drive_source ?? 'desktop') === 'google_api';
    }

    /**
     * @param  array<string, mixed>|DocumentMigrationDocument  $file
     */
    public function absolutePath(DocumentMigrationRun $run, array|DocumentMigrationDocument $file): string
    {
        if ($file instanceof DocumentMigrationDocument) {
            $file = [
                'drive_relative_path' => $file->drive_relative_path,
                'original_filename' => $file->original_filename,
                'drive_file_id' => $file->drive_file_id,
                'absolute_path' => null,
            ];
        }

        $cached = (string) ($file['absolute_path'] ?? '');
        if ($cached !== '' && is_file($cached)) {
            return $cached;
        }

        if (! $this->isGoogleApi($run)) {
            $rel = (string) ($file['drive_relative_path'] ?? '');
            if ($rel === '') {
                throw new \RuntimeException('Missing drive relative path for desktop file.');
            }

            return rtrim((string) $run->drive_root, '\\/').DIRECTORY_SEPARATOR
                .str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $rel);
        }

        $fileId = trim((string) ($file['drive_file_id'] ?? ''));
        if ($fileId === '') {
            throw new \RuntimeException(
                'Missing Google Drive file id for '.(string) ($file['drive_relative_path'] ?? 'document')
            );
        }

        $filename = (string) ($file['original_filename'] ?? basename((string) ($file['drive_relative_path'] ?? 'file.bin')));
        $safeName = Str::slug(pathinfo($filename, PATHINFO_FILENAME)) ?: 'file';
        $ext = strtolower((string) ($file['file_extension'] ?? pathinfo($filename, PATHINFO_EXTENSION)));
        if ($ext === '') {
            $ext = DocumentMigrationFileTypes::resolveExtension($filename);
        }
        $dest = $this->cacheDir($run).DIRECTORY_SEPARATOR.$fileId.'_'.$safeName.($ext !== '' ? '.'.$ext : '');

        $expectedSize = (int) ($file['file_size'] ?? 0);
        if ($this->cacheHit($dest, $expectedSize)) {
            return $dest;
        }

        $slot = $this->acquireDownloadSlot($run->id);
        try {
            // Another worker may have finished while we waited for a slot.
            if ($this->cacheHit($dest, $expectedSize)) {
                return $dest;
            }
            $this->google->downloadTo($fileId, $dest);
            if ($expectedSize > 0 && is_file($dest) && filesize($dest) > 0
                && filesize($dest) !== $expectedSize) {
                // Size mismatch can be OK (Drive size vs local); keep file if non-empty.
                Log::info('Document migration cache size differs from Drive metadata', [
                    'run_id' => $run->id,
                    'file_id' => $fileId,
                    'expected' => $expectedSize,
                    'actual' => filesize($dest),
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('Document migration Google Drive download failed', [
                'run_id' => $run->id,
                'file_id' => $fileId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        } finally {
            $this->releaseDownloadSlot($slot);
        }

        return $dest;
    }

    protected function cacheHit(string $dest, int $expectedSize): bool
    {
        if (! is_file($dest) || filesize($dest) <= 0) {
            return false;
        }
        // Reuse when non-empty; if metadata size is known and matches, even better.
        if ($expectedSize > 0 && filesize($dest) === $expectedSize) {
            return true;
        }

        return $expectedSize <= 0 || filesize($dest) > 0;
    }

    /**
     * Limit concurrent Drive downloads across queue workers.
     *
     * @return string|null Slot lock key to release, or null when uncapped / unavailable
     */
    protected function acquireDownloadSlot(int $runId): ?string
    {
        $max = max(0, (int) config('document_migration.field_extract_max_parallel', 4));
        if ($max <= 0) {
            return null;
        }

        $deadline = microtime(true) + 180;
        while (microtime(true) < $deadline) {
            for ($i = 0; $i < $max; $i++) {
                $key = 'document_migration.drive_slot.'.$runId.'.'.$i;
                if (Cache::add($key, getmypid() ?: 1, 300)) {
                    return $key;
                }
            }
            usleep(150_000);
        }

        // Proceed without a slot rather than deadlocking the queue.
        Log::warning('Document migration Drive download slot wait timed out', ['run_id' => $runId]);

        return null;
    }

    protected function releaseDownloadSlot(?string $key): void
    {
        if ($key) {
            Cache::forget($key);
        }
    }

    /**
     * Ensure each file array has absolute_path populated when possible.
     *
     * @param  list<array<string, mixed>>  $files
     * @return list<array<string, mixed>>
     */
    public function hydrateFiles(DocumentMigrationRun $run, array $files): array
    {
        $out = [];
        foreach ($files as $file) {
            if (! is_array($file)) {
                continue;
            }
            try {
                $file['absolute_path'] = $this->absolutePath($run, $file);
            } catch (\Throwable) {
                $file['absolute_path'] = null;
            }
            $out[] = $file;
        }

        return $out;
    }

    public function cacheDir(DocumentMigrationRun $run): string
    {
        $base = (string) config('document_migration.google.cache_path', storage_path('app/document-migration-drive-cache'));
        $dir = rtrim($base, '\\/').DIRECTORY_SEPARATOR.'run_'.$run->id;
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new \RuntimeException('Unable to create Drive cache directory: '.$dir);
        }

        return $dir;
    }
}
