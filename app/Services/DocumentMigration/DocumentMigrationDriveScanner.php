<?php

namespace App\Services\DocumentMigration;

use App\Support\DocumentMigrationFileTypes;
use App\Support\DocumentMigrationNormalizer;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

class DocumentMigrationDriveScanner
{
    /**
     * @param  callable(array{folders: int, files: int, queue_remaining: int, current_path: string, folders_listed: int}): (bool|void)|null  $onProgress
     * @return array{
     *   folders: list<array{relative: string, name: string, normalized: string, absolute: string}>,
     *   files_by_folder: array<string, list<array<string, mixed>>>
     * }
     */
    public function scan(string $root, ?callable $onProgress = null): array
    {
        $root = $this->normalizeRoot($root);
        if (! is_dir($root)) {
            throw new \InvalidArgumentException('Drive migration root is not a readable directory: '.$root);
        }

        $allowed = array_map('strtolower', config('document_migration.allowed_extensions', []));
        $folders = [];
        $filesByFolder = [];
        $fileCount = 0;
        $foldersListed = 0;
        $lastReportAt = 0.0;

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        /** @var SplFileInfo $item */
        foreach ($iterator as $item) {
            $absolute = $item->getPathname();
            if ($this->isSkippedPath($absolute)) {
                continue;
            }

            $relative = ltrim(str_replace('\\', '/', substr($absolute, strlen($root))), '/');
            if ($relative === false || $relative === '') {
                continue;
            }

            if ($item->isDir()) {
                $name = $item->getFilename();
                $folders[] = [
                    'relative' => $relative,
                    'name' => $name,
                    'normalized' => DocumentMigrationNormalizer::folderNameKey($name),
                    'absolute' => $absolute,
                ];
                $foldersListed++;
            } elseif ($item->isFile()) {
                $name = $item->getFilename();
                // Drive Desktop often drops extensions ("Jerry Barfield Jr Id").
                // Online-only placeholders can throw on size/mtime/fread — skip those.
                try {
                    if (! DocumentMigrationFileTypes::isAllowed($name, null, $absolute, $allowed)) {
                        continue;
                    }
                    $ext = DocumentMigrationFileTypes::resolveExtension($name, null, $absolute, $allowed);
                    $size = (int) ($item->getSize() ?: 0);
                    $mtime = (int) ($item->getMTime() ?: time());
                } catch (\Throwable) {
                    continue;
                }

                $folderRel = str_contains($relative, '/')
                    ? substr($relative, 0, (int) strrpos($relative, '/'))
                    : '';

                $filesByFolder[$folderRel][] = [
                    'drive_relative_path' => $relative,
                    'original_filename' => $name,
                    'file_extension' => $ext,
                    'file_size' => $size,
                    'drive_modified_at' => date('Y-m-d H:i:s', $mtime),
                    'absolute_path' => $absolute,
                    'folder_relative' => $folderRel,
                ];
                $fileCount++;
            } else {
                continue;
            }

            if ($onProgress) {
                $now = microtime(true);
                $totalTouched = count($folders) + $fileCount;
                $shouldReport = $totalTouched === 1
                    || $totalTouched % 50 === 0
                    || ($now - $lastReportAt) >= 2.0;
                if ($shouldReport) {
                    $lastReportAt = $now;
                    $continue = $onProgress([
                        'folders' => count($folders),
                        'files' => $fileCount,
                        'queue_remaining' => 0,
                        'current_path' => $relative,
                        'folders_listed' => max(1, $foldersListed),
                    ]);
                    if ($continue === false) {
                        throw new \RuntimeException('Drive scan cancelled.');
                    }
                }
            }
        }

        // Also index immediate child folders even if empty (via directory walk above).
        usort($folders, fn ($a, $b) => strlen($a['relative']) <=> strlen($b['relative']));

        return [
            'folders' => $folders,
            'files_by_folder' => $filesByFolder,
            'root' => $root,
        ];
    }

    public function normalizeRoot(string $root): string
    {
        $root = trim($root);
        $root = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $root);

        return rtrim($root, DIRECTORY_SEPARATOR);
    }

    public function verify(string $root): array
    {
        $root = $this->normalizeRoot($root);

        // Google Drive for Desktop often returns false from is_readable() even when
        // the virtual folder can be listed and scanned — use scandir as the real check.
        $listing = is_dir($root) ? @scandir($root) : false;
        $ok = is_array($listing);

        $childHint = '';
        if ($ok) {
            $children = array_values(array_filter($listing, fn ($n) => $n !== '.' && $n !== '..'));
            if ($children !== []) {
                $childHint = ' Contains: '.implode(', ', array_slice($children, 0, 5))
                    .(count($children) > 5 ? '…' : '').'.';
            }
        }

        return [
            'ok' => $ok,
            'path' => $root,
            'message' => $ok
                ? 'Drive folder is accessible.'.$childHint
                : 'Path is missing or cannot be listed. Keep Google Drive for Desktop running and set DRIVE_MIGRATION_ROOT to the shared folder under G:\\.',
        ];
    }

    protected function isSkippedPath(string $path): bool
    {
        $norm = str_replace('\\', '/', $path);
        // Do NOT skip .shortcut-targets-by-id — shared Drive folders often live there.
        foreach (['/.tmp.drivedownload', '/.tmp.driveupload', '/System Volume Information', '/$RECYCLE.BIN'] as $skip) {
            if (str_contains($norm, $skip)) {
                return true;
            }
        }

        return false;
    }
}
