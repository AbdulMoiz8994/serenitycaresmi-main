<?php

namespace App\Services\DocumentMigration;

use App\Support\DocumentMigrationFileTypes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Google Drive API for document migration — dedicated OAuth client.
 *
 * Uses DRIVE_MIGRATION_GOOGLE_* only (not GOOGLE_WORKSPACE_*).
 * Expected scope: https://www.googleapis.com/auth/drive
 */
class DocumentMigrationGoogleDriveClient
{
    protected ?string $lastError = null;

    public function isConfigured(): bool
    {
        $cfg = $this->oauthConfig();

        return filled($cfg['client_id'])
            && filled($cfg['client_secret'])
            && filled($cfg['refresh_token']);
    }

    public function folderIdConfigured(): bool
    {
        return filled($this->folderId());
    }

    public function folderId(): string
    {
        return trim((string) config('document_migration.google.folder_id', ''));
    }

    public function accountLabel(): string
    {
        $label = trim((string) config('document_migration.google.account_label', ''));

        return $label !== '' ? $label : 'Google Drive account';
    }

    public function expectedScope(): string
    {
        return trim((string) config('document_migration.google.scope', 'https://www.googleapis.com/auth/drive'))
            ?: 'https://www.googleapis.com/auth/drive';
    }

    /**
     * Dedicated Drive OAuth credentials from DRIVE_MIGRATION_GOOGLE_* only.
     *
     * @return array{client_id: string, client_secret: string, refresh_token: string, timeout: int}
     */
    public function oauthConfig(): array
    {
        $timeout = (int) config('document_migration.google.timeout', 60);

        return [
            'client_id' => trim((string) config('document_migration.google.client_id', '')),
            'client_secret' => trim((string) config('document_migration.google.client_secret', '')),
            'refresh_token' => trim((string) config('document_migration.google.refresh_token', '')),
            'timeout' => $timeout > 0 ? $timeout : 60,
        ];
    }

    public function lastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * @return array{ok: bool, message: string, account: ?string, folder_id: ?string, folder_name: ?string}
     */
    public function verify(?string $folderId = null): array
    {
        $folderId = trim((string) ($folderId ?: $this->folderId()));

        if (! $this->isConfigured()) {
            return [
                'ok' => false,
                'message' => 'Drive OAuth is not configured. Set DRIVE_MIGRATION_GOOGLE_CLIENT_ID, CLIENT_SECRET, and REFRESH_TOKEN (scope: '.$this->expectedScope().').',
                'account' => null,
                'folder_id' => $folderId !== '' ? $folderId : null,
                'folder_name' => null,
            ];
        }

        if ($folderId === '') {
            return [
                'ok' => false,
                'message' => 'DRIVE_MIGRATION_GOOGLE_FOLDER_ID is not set.',
                'account' => $this->accountLabel(),
                'folder_id' => null,
                'folder_name' => null,
            ];
        }

        $token = $this->accessToken();
        if (! $token) {
            return [
                'ok' => false,
                'message' => $this->lastError ?? 'Could not refresh Google access token.',
                'account' => $this->accountLabel(),
                'folder_id' => $folderId,
                'folder_name' => null,
            ];
        }

        $meta = $this->getFileMeta($folderId);
        if ($meta === null) {
            return [
                'ok' => false,
                'message' => $this->lastError ?? 'Could not read the configured Drive folder.',
                'account' => $this->accountLabel(),
                'folder_id' => $folderId,
                'folder_name' => null,
            ];
        }

        $mime = (string) ($meta['mimeType'] ?? '');
        if ($mime !== 'application/vnd.google-apps.folder' && $mime !== 'application/vnd.google-apps.shortcut') {
            // Allow shared-drive roots / shortcuts; only reject obvious files.
            if (! str_contains($mime, 'folder') && ! str_contains($mime, 'shortcut')) {
                return [
                    'ok' => false,
                    'message' => 'Configured ID is not a Drive folder.',
                    'account' => $this->accountLabel(),
                    'folder_id' => $folderId,
                    'folder_name' => $meta['name'] ?? null,
                ];
            }
        }

        return [
            'ok' => true,
            'message' => 'Google Drive connected — folder "'.($meta['name'] ?? $folderId).'" accessible as '.$this->accountLabel().'.',
            'account' => $this->accountLabel(),
            'folder_id' => $folderId,
            'folder_name' => $meta['name'] ?? null,
        ];
    }

    /**
     * Recursively list folders/files under a Drive folder into the same shape as the desktop scanner.
     *
     * @param  callable(array{folders: int, files: int, queue_remaining: int, current_path: string, folders_listed: int}): (bool|void)|null  $onProgress
     *         Return false to cancel the scan.
     * @return array{
     *   folders: list<array{relative: string, name: string, normalized: string, absolute: string, drive_file_id: string}>,
     *   files_by_folder: array<string, list<array<string, mixed>>>,
     *   root: string
     * }
     */
    public function scan(string $folderId, ?callable $onProgress = null, bool $forceRefresh = false): array
    {
        if (! $this->isConfigured()) {
            throw new \RuntimeException('Google OAuth is not configured for Drive API migration.');
        }

        $folderId = trim($folderId);
        if ($folderId === '') {
            throw new \InvalidArgumentException('Google Drive folder ID is required.');
        }

        $rootMeta = $this->getFileMeta($folderId);
        if ($rootMeta === null) {
            throw new \RuntimeException($this->lastError ?? 'Unable to read Google Drive folder '.$folderId);
        }

        // Resolve shortcut targets to the real folder.
        if (($rootMeta['mimeType'] ?? '') === 'application/vnd.google-apps.shortcut') {
            $target = (string) data_get($rootMeta, 'shortcutDetails.targetId', '');
            if ($target !== '') {
                $folderId = $target;
                $rootMeta = $this->getFileMeta($folderId) ?? $rootMeta;
            }
        }

        if (! $forceRefresh) {
            $cached = $this->loadTreeCache($folderId);
            if ($cached !== null) {
                $fileCount = 0;
                foreach ($cached['files_by_folder'] ?? [] as $files) {
                    $fileCount += count($files);
                }
                if ($onProgress) {
                    $onProgress([
                        'folders' => count($cached['folders'] ?? []),
                        'files' => $fileCount,
                        'queue_remaining' => 0,
                        'current_path' => '(cache)',
                        'folders_listed' => count($cached['folders'] ?? []),
                        'from_cache' => true,
                        'cache_age_seconds' => $cached['_cache_age_seconds'] ?? null,
                    ]);
                }
                unset($cached['_cache_age_seconds'], $cached['_cached_at']);

                return $cached;
            }
        }

        $allowed = array_map('strtolower', config('document_migration.allowed_extensions', []));
        $folders = [];
        $filesByFolder = [];
        $fileCount = 0;

        $queue = [['id' => $folderId, 'relative' => '']];
        $seenFolders = [$folderId => true];
        $foldersListed = 0;
        $lastReportAt = 0.0;
        $listParallel = max(1, min(12, (int) config('document_migration.google.list_max_parallel', 8)));

        while ($queue !== []) {
            $batch = [];
            while ($queue !== [] && count($batch) < $listParallel) {
                $batch[] = array_shift($queue);
            }

            $listedById = $this->listChildrenForFolders(array_map(
                fn (array $row) => (string) $row['id'],
                $batch
            ));

            $lastPath = '(root)';
            foreach ($batch as $current) {
                $parentId = (string) $current['id'];
                $parentRel = (string) $current['relative'];
                $foldersListed++;
                $lastPath = $parentRel !== '' ? $parentRel : '(root)';

                foreach ($listedById[$parentId] ?? [] as $item) {
                    $id = (string) ($item['id'] ?? '');
                    $name = (string) ($item['name'] ?? '');
                    $mime = (string) ($item['mimeType'] ?? '');
                    if ($id === '' || $name === '') {
                        continue;
                    }

                    // Follow folder shortcuts.
                    if ($mime === 'application/vnd.google-apps.shortcut') {
                        $targetId = (string) data_get($item, 'shortcutDetails.targetId', '');
                        $targetMime = (string) data_get($item, 'shortcutDetails.targetMimeType', '');
                        if ($targetId !== '' && str_contains($targetMime, 'folder')) {
                            $id = $targetId;
                            $mime = 'application/vnd.google-apps.folder';
                        } else {
                            continue;
                        }
                    }

                    $relative = $parentRel === '' ? $name : $parentRel.'/'.$name;

                    if ($mime === 'application/vnd.google-apps.folder') {
                        if (isset($seenFolders[$id])) {
                            continue;
                        }
                        $seenFolders[$id] = true;
                        $folders[] = [
                            'relative' => $relative,
                            'name' => $name,
                            'normalized' => \App\Support\DocumentMigrationNormalizer::folderNameKey($name),
                            'absolute' => 'gdrive://'.$id,
                            'drive_file_id' => $id,
                        ];
                        $queue[] = ['id' => $id, 'relative' => $relative];
                        continue;
                    }

                    // Skip native Google Docs without export for now (migration expects PDF/images).
                    if (str_starts_with($mime, 'application/vnd.google-apps.')) {
                        continue;
                    }

                    // Drive files often omit extensions ("Jerry Barfield Jr Id"); use MIME.
                    if (! DocumentMigrationFileTypes::isAllowed($name, $mime, null, $allowed)) {
                        continue;
                    }
                    $ext = DocumentMigrationFileTypes::resolveExtension($name, $mime, null, $allowed);

                    $folderRel = $parentRel;
                    $filesByFolder[$folderRel][] = [
                        'drive_relative_path' => $relative,
                        'original_filename' => $name,
                        'file_extension' => $ext,
                        'file_size' => (int) ($item['size'] ?? 0),
                        'drive_modified_at' => isset($item['modifiedTime'])
                            ? date('Y-m-d H:i:s', strtotime((string) $item['modifiedTime']) ?: time())
                            : null,
                        'absolute_path' => null,
                        'folder_relative' => $folderRel,
                        'drive_file_id' => $id,
                    ];
                    $fileCount++;
                }
            }

            if ($onProgress) {
                $now = microtime(true);
                // Fewer UI/DB ticks — listing is API-bound; progress writes were adding latency.
                $shouldReport = $foldersListed === 1
                    || count($queue) === 0
                    || ($now - $lastReportAt) >= 3.0
                    || $foldersListed % 25 === 0;
                if ($shouldReport) {
                    $lastReportAt = $now;
                    $continue = $onProgress([
                        'folders' => count($folders),
                        'files' => $fileCount,
                        'queue_remaining' => count($queue),
                        'current_path' => $lastPath,
                        'folders_listed' => $foldersListed,
                        'from_cache' => false,
                    ]);
                    if ($continue === false) {
                        throw new \RuntimeException('Drive scan cancelled.');
                    }
                }
            }
        }

        usort($folders, fn ($a, $b) => strlen($a['relative']) <=> strlen($b['relative']));

        $result = [
            'folders' => $folders,
            'files_by_folder' => $filesByFolder,
            'root' => 'gdrive://'.$folderId,
            'root_name' => (string) ($rootMeta['name'] ?? $folderId),
        ];
        $this->saveTreeCache($folderId, $result);

        return $result;
    }

    public function treeCachePath(string $folderId): string
    {
        $base = (string) config('document_migration.google.cache_path', storage_path('app/document-migration-drive-cache'));

        return rtrim($base, '/\\').DIRECTORY_SEPARATOR.'tree-index-'.hash('sha256', $folderId).'.json';
    }

    public function clearTreeCache(?string $folderId = null): void
    {
        if ($folderId !== null && trim($folderId) !== '') {
            $path = $this->treeCachePath(trim($folderId));
            if (is_file($path)) {
                @unlink($path);
            }

            return;
        }

        $base = (string) config('document_migration.google.cache_path', storage_path('app/document-migration-drive-cache'));
        if (! is_dir($base)) {
            return;
        }
        foreach (glob($base.DIRECTORY_SEPARATOR.'tree-index-*.json') ?: [] as $file) {
            @unlink($file);
        }
    }

    /**
     * @return array{
     *   folders: list<array<string, mixed>>,
     *   files_by_folder: array<string, list<array<string, mixed>>>,
     *   root: string,
     *   root_name?: string,
     *   _cache_age_seconds?: int,
     *   _cached_at?: int
     * }|null
     */
    public function loadTreeCache(string $folderId): ?array
    {
        $ttl = (int) config('document_migration.google.tree_cache_ttl_seconds', 43200);
        if ($ttl <= 0) {
            return null;
        }

        $path = $this->treeCachePath($folderId);
        if (! is_file($path)) {
            return null;
        }

        $mtime = (int) filemtime($path);
        $age = max(0, time() - $mtime);
        if ($age > $ttl) {
            return null;
        }

        $raw = @file_get_contents($path);
        if ($raw === false || $raw === '') {
            return null;
        }

        $data = json_decode($raw, true);
        if (! is_array($data) || ! isset($data['folders'], $data['files_by_folder'], $data['root'])) {
            return null;
        }

        $data['_cache_age_seconds'] = $age;
        $data['_cached_at'] = $mtime;

        return $data;
    }

    /**
     * @param  array{
     *   folders: list<array<string, mixed>>,
     *   files_by_folder: array<string, list<array<string, mixed>>>,
     *   root: string,
     *   root_name?: string
     * }  $scan
     */
    public function saveTreeCache(string $folderId, array $scan): void
    {
        $ttl = (int) config('document_migration.google.tree_cache_ttl_seconds', 43200);
        if ($ttl <= 0) {
            return;
        }

        $path = $this->treeCachePath($folderId);
        $dir = dirname($path);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return;
        }

        $payload = [
            'folders' => array_values($scan['folders'] ?? []),
            'files_by_folder' => $scan['files_by_folder'] ?? [],
            'root' => (string) ($scan['root'] ?? 'gdrive://'.$folderId),
            'root_name' => (string) ($scan['root_name'] ?? ''),
            'cached_at' => time(),
        ];

        $json = json_encode($payload, JSON_INVALID_UTF8_SUBSTITUTE);
        if (! is_string($json) || $json === '') {
            return;
        }

        $tmp = $path.'.tmp.'.Str::random(6);
        if (@file_put_contents($tmp, $json) === false) {
            return;
        }
        if (! @rename($tmp, $path)) {
            @unlink($path);
            @rename($tmp, $path);
        }
        if (is_file($tmp)) {
            @unlink($tmp);
        }
    }

    /**
     * Download a Drive file to a local path (retries on timeout / 429 / 5xx).
     */
    public function downloadTo(string $fileId, string $destinationAbsolute): void
    {
        $token = $this->accessToken();
        if (! $token) {
            throw new \RuntimeException($this->lastError ?? 'Google access token unavailable.');
        }

        $dir = dirname($destinationAbsolute);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new \RuntimeException('Unable to create cache directory: '.$dir);
        }

        $this->withRetries(function () use ($token, $fileId, $destinationAbsolute) {
            if (is_file($destinationAbsolute)) {
                @unlink($destinationAbsolute);
            }

            $response = Http::withToken($token)
                ->withOptions(['sink' => $destinationAbsolute])
                ->timeout(max(120, $this->oauthConfig()['timeout']))
                ->get('https://www.googleapis.com/drive/v3/files/'.rawurlencode($fileId), [
                    'alt' => 'media',
                    'supportsAllDrives' => 'true',
                ]);

            if (! $response->successful()) {
                @unlink($destinationAbsolute);
                $this->lastError = $this->parseError($response);
                $status = $response->status();
                if ($this->shouldRetryStatus($status)) {
                    throw new \RuntimeException('retryable:'.$this->lastError, $status);
                }
                throw new \RuntimeException($this->lastError);
            }

            if (! is_file($destinationAbsolute) || filesize($destinationAbsolute) <= 0) {
                @unlink($destinationAbsolute);
                throw new \RuntimeException('retryable:empty download for '.$fileId);
            }
        }, 'download '.$fileId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getFileMeta(string $fileId): ?array
    {
        $token = $this->accessToken();
        if (! $token) {
            return null;
        }

        try {
            return $this->withRetries(function () use ($token, $fileId) {
                $response = Http::withToken($token)
                    ->acceptJson()
                    ->timeout($this->oauthConfig()['timeout'])
                    ->get('https://www.googleapis.com/drive/v3/files/'.rawurlencode($fileId), [
                        'fields' => 'id,name,mimeType,shortcutDetails,size,modifiedTime',
                        'supportsAllDrives' => 'true',
                    ]);

                if (! $response->successful()) {
                    $this->lastError = $this->parseError($response);
                    if ($this->shouldRetryStatus($response->status())) {
                        throw new \RuntimeException('retryable:'.$this->lastError, $response->status());
                    }

                    return null;
                }

                return (array) $response->json();
            }, 'meta '.$fileId);
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();

            return null;
        }
    }

    /**
     * Client sync: prefer full tree cache; otherwise search Drive for the few
     * people on the run and only index those folder subtrees (not the whole Drive).
     *
     * @param  list<array<string, mixed>>  $people
     * @param  callable(array{folders: int, files: int, queue_remaining: int, current_path: string, folders_listed: int, from_cache?: bool, scoped?: bool}): (bool|void)|null  $onProgress
     * @return array{
     *   folders: list<array{relative: string, name: string, normalized: string, absolute: string, drive_file_id: string}>,
     *   files_by_folder: array<string, list<array<string, mixed>>>,
     *   root: string,
     *   root_name?: string
     * }
     */
    public function scanForPeople(string $folderId, array $people, ?callable $onProgress = null, bool $forceRefresh = false): array
    {
        if (! $forceRefresh) {
            $cached = $this->loadTreeCache($folderId);
            if ($cached !== null) {
                $fileCount = 0;
                foreach ($cached['files_by_folder'] ?? [] as $files) {
                    $fileCount += count($files);
                }
                if ($onProgress) {
                    $onProgress([
                        'folders' => count($cached['folders'] ?? []),
                        'files' => $fileCount,
                        'queue_remaining' => 0,
                        'current_path' => '(cache)',
                        'folders_listed' => count($cached['folders'] ?? []),
                        'from_cache' => true,
                        'scoped' => false,
                        'cache_age_seconds' => $cached['_cache_age_seconds'] ?? null,
                    ]);
                }
                unset($cached['_cache_age_seconds'], $cached['_cached_at']);

                return $cached;
            }
        }

        $terms = $this->peopleSearchTerms($people);
        if ($terms === []) {
            // No names/IDs to search — fall back to full scan.
            return $this->scan($folderId, $onProgress, $forceRefresh);
        }

        if ($onProgress) {
            $onProgress([
                'folders' => 0,
                'files' => 0,
                'queue_remaining' => count($terms),
                'current_path' => 'searching by name / ID',
                'folders_listed' => 0,
                'from_cache' => false,
                'scoped' => true,
            ]);
        }

        $seedFolders = []; // id => ['id','name','relative']
        foreach ($terms as $term) {
            foreach ($this->searchFoldersByName($term) as $hit) {
                $id = (string) ($hit['id'] ?? '');
                $name = (string) ($hit['name'] ?? '');
                if ($id === '' || $name === '' || isset($seedFolders[$id])) {
                    continue;
                }
                $rel = $this->relativePathUnderRoot($id, $folderId) ?? $name;
                $seedFolders[$id] = [
                    'id' => $id,
                    'name' => $name,
                    'relative' => $rel,
                ];
            }
            if ($onProgress) {
                $continue = $onProgress([
                    'folders' => count($seedFolders),
                    'files' => 0,
                    'queue_remaining' => 0,
                    'current_path' => 'search: '.$term,
                    'folders_listed' => count($seedFolders),
                    'from_cache' => false,
                    'scoped' => true,
                ]);
                if ($continue === false) {
                    throw new \RuntimeException('Drive scan cancelled.');
                }
            }
        }

        if ($seedFolders === []) {
            if ($onProgress) {
                $onProgress([
                    'folders' => 0,
                    'files' => 0,
                    'queue_remaining' => 0,
                    'current_path' => 'no matching folders',
                    'folders_listed' => 0,
                    'from_cache' => false,
                    'scoped' => true,
                ]);
            }

            return [
                'folders' => [],
                'files_by_folder' => [],
                'root' => 'gdrive://'.$folderId,
                'root_name' => '',
                'scoped' => true,
            ];
        }

        // Index only the matched person folders (+ their subfolders).
        return $this->scanFromSeeds($folderId, array_values($seedFolders), $onProgress);
    }

    /**
     * @param  list<array<string, mixed>>  $people
     * @return list<string>
     */
    public function peopleSearchTerms(array $people): array
    {
        $terms = [];
        foreach ($people as $person) {
            if (! is_array($person)) {
                continue;
            }
            $first = trim((string) ($person['first_name'] ?? ''));
            $last = trim((string) ($person['last_name'] ?? ''));
            if ($first !== '' && $last !== '') {
                $terms[] = $first.' '.$last;
                $terms[] = $last.', '.$first;
            } elseif ($last !== '') {
                $terms[] = $last;
            } elseif ($first !== '') {
                $terms[] = $first;
            }
            foreach (['medicaid_id', 'medicare_id', 'champs_provider_id', 'excel_key'] as $key) {
                $id = trim((string) ($person[$key] ?? ''));
                if ($id !== '' && ! preg_match('/^(CL|CG)-/i', $id)) {
                    $terms[] = $id;
                }
            }
        }

        $terms = array_values(array_unique(array_filter(array_map(
            fn ($t) => trim((string) $t),
            $terms
        ), fn ($t) => $t !== '' && mb_strlen($t) >= 2)));

        // Cap so a large multi-select sync still stays bounded.
        return array_slice($terms, 0, 40);
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    public function searchFoldersByName(string $nameFragment): array
    {
        $nameFragment = trim($nameFragment);
        if ($nameFragment === '') {
            return [];
        }

        $token = $this->accessToken();
        if (! $token) {
            throw new \RuntimeException($this->lastError ?? 'Google access token unavailable.');
        }

        $escaped = str_replace("'", "\\'", $nameFragment);
        $query = sprintf(
            "mimeType = 'application/vnd.google-apps.folder' and name contains '%s' and trashed = false",
            $escaped
        );

        $items = [];
        $pageToken = null;
        do {
            $page = $this->withRetries(function () use ($token, $query, $pageToken) {
                $params = [
                    'q' => $query,
                    'spaces' => 'drive',
                    'corpora' => 'allDrives',
                    'includeItemsFromAllDrives' => 'true',
                    'supportsAllDrives' => 'true',
                    'pageSize' => '50',
                    'fields' => 'nextPageToken,files(id,name,mimeType)',
                ];
                if (is_string($pageToken) && $pageToken !== '') {
                    $params['pageToken'] = $pageToken;
                }
                $response = Http::withToken($token)
                    ->acceptJson()
                    ->timeout($this->oauthConfig()['timeout'])
                    ->get('https://www.googleapis.com/drive/v3/files', $params);

                if (! $response->successful()) {
                    $this->lastError = $this->parseError($response);
                    if ($this->shouldRetryStatus($response->status())) {
                        throw new \RuntimeException('retryable:'.$this->lastError, $response->status());
                    }
                    throw new \RuntimeException($this->lastError);
                }

                return [
                    'files' => $response->json('files', []),
                    'nextPageToken' => $response->json('nextPageToken'),
                ];
            }, 'search '.$nameFragment);

            foreach ($page['files'] ?? [] as $file) {
                if (! is_array($file)) {
                    continue;
                }
                $id = (string) ($file['id'] ?? '');
                $name = (string) ($file['name'] ?? '');
                if ($id !== '' && $name !== '') {
                    $items[] = ['id' => $id, 'name' => $name];
                }
            }
            $pageToken = $page['nextPageToken'] ?? null;
            // One page is enough for person-name search (avoid huge result sets).
            break;
        } while (is_string($pageToken) && $pageToken !== '');

        return $items;
    }

    /**
     * Build folder relative path under migration root, or null if not a descendant.
     */
    public function relativePathUnderRoot(string $folderId, string $rootId): ?string
    {
        $folderId = trim($folderId);
        $rootId = trim($rootId);
        if ($folderId === '' || $rootId === '') {
            return null;
        }
        if ($folderId === $rootId) {
            return '';
        }

        $parts = [];
        $current = $folderId;
        $guard = 0;
        while ($current !== '' && $current !== $rootId && $guard < 40) {
            $guard++;
            $meta = $this->getFileMetaWithParents($current);
            if ($meta === null) {
                return null;
            }
            $parts[] = (string) ($meta['name'] ?? '');
            $parents = $meta['parents'] ?? [];
            if (! is_array($parents) || $parents === []) {
                // Not under configured root (or shared-drive edge).
                return count($parts) === 1 ? $parts[0] : implode('/', array_reverse(array_filter($parts)));
            }
            $current = (string) $parents[0];
            if ($current === $rootId) {
                break;
            }
        }

        if ($current !== $rootId && $guard >= 40) {
            return null;
        }

        $parts = array_values(array_filter($parts, fn ($p) => $p !== ''));

        return implode('/', array_reverse($parts));
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function getFileMetaWithParents(string $fileId): ?array
    {
        $token = $this->accessToken();
        if (! $token) {
            return null;
        }

        try {
            return $this->withRetries(function () use ($token, $fileId) {
                $response = Http::withToken($token)
                    ->acceptJson()
                    ->timeout($this->oauthConfig()['timeout'])
                    ->get('https://www.googleapis.com/drive/v3/files/'.rawurlencode($fileId), [
                        'fields' => 'id,name,mimeType,parents,shortcutDetails',
                        'supportsAllDrives' => 'true',
                    ]);

                if (! $response->successful()) {
                    $this->lastError = $this->parseError($response);
                    if ($this->shouldRetryStatus($response->status())) {
                        throw new \RuntimeException('retryable:'.$this->lastError, $response->status());
                    }

                    return null;
                }

                return (array) $response->json();
            }, 'meta-parents '.$fileId);
        } catch (\Throwable $e) {
            $this->lastError = $e->getMessage();

            return null;
        }
    }

    /**
     * BFS from seed person folders only (does not walk the whole Drive root).
     *
     * @param  list<array{id: string, name: string, relative: string}>  $seeds
     * @param  callable(array<string, mixed>): (bool|void)|null  $onProgress
     * @return array{
     *   folders: list<array{relative: string, name: string, normalized: string, absolute: string, drive_file_id: string}>,
     *   files_by_folder: array<string, list<array<string, mixed>>>,
     *   root: string,
     *   root_name?: string,
     *   scoped?: bool
     * }
     */
    protected function scanFromSeeds(string $rootFolderId, array $seeds, ?callable $onProgress = null): array
    {
        $allowed = array_map('strtolower', config('document_migration.allowed_extensions', []));
        $folders = [];
        $filesByFolder = [];
        $fileCount = 0;
        $seenFolders = [];
        $queue = [];
        $foldersListed = 0;
        $lastReportAt = 0.0;
        $listParallel = max(1, min(12, (int) config('document_migration.google.list_max_parallel', 8)));

        foreach ($seeds as $seed) {
            $id = (string) ($seed['id'] ?? '');
            $name = (string) ($seed['name'] ?? '');
            $rel = (string) ($seed['relative'] ?? $name);
            if ($id === '' || isset($seenFolders[$id])) {
                continue;
            }
            $seenFolders[$id] = true;
            $folders[] = [
                'relative' => $rel,
                'name' => $name !== '' ? $name : basename(str_replace('\\', '/', $rel)),
                'normalized' => \App\Support\DocumentMigrationNormalizer::folderNameKey(
                    $name !== '' ? $name : basename(str_replace('\\', '/', $rel))
                ),
                'absolute' => 'gdrive://'.$id,
                'drive_file_id' => $id,
            ];
            $queue[] = ['id' => $id, 'relative' => $rel];
        }

        while ($queue !== []) {
            $batch = [];
            while ($queue !== [] && count($batch) < $listParallel) {
                $batch[] = array_shift($queue);
            }

            $listedById = $this->listChildrenForFolders(array_map(
                fn (array $row) => (string) $row['id'],
                $batch
            ));

            $lastPath = '(scoped)';
            foreach ($batch as $current) {
                $parentId = (string) $current['id'];
                $parentRel = (string) $current['relative'];
                $foldersListed++;
                $lastPath = $parentRel !== '' ? $parentRel : '(scoped)';

                foreach ($listedById[$parentId] ?? [] as $item) {
                    $id = (string) ($item['id'] ?? '');
                    $name = (string) ($item['name'] ?? '');
                    $mime = (string) ($item['mimeType'] ?? '');
                    if ($id === '' || $name === '') {
                        continue;
                    }

                    if ($mime === 'application/vnd.google-apps.shortcut') {
                        $targetId = (string) data_get($item, 'shortcutDetails.targetId', '');
                        $targetMime = (string) data_get($item, 'shortcutDetails.targetMimeType', '');
                        if ($targetId !== '' && str_contains($targetMime, 'folder')) {
                            $id = $targetId;
                            $mime = 'application/vnd.google-apps.folder';
                        } else {
                            continue;
                        }
                    }

                    $relative = $parentRel === '' ? $name : $parentRel.'/'.$name;

                    if ($mime === 'application/vnd.google-apps.folder') {
                        if (isset($seenFolders[$id])) {
                            continue;
                        }
                        $seenFolders[$id] = true;
                        $folders[] = [
                            'relative' => $relative,
                            'name' => $name,
                            'normalized' => \App\Support\DocumentMigrationNormalizer::folderNameKey($name),
                            'absolute' => 'gdrive://'.$id,
                            'drive_file_id' => $id,
                        ];
                        $queue[] = ['id' => $id, 'relative' => $relative];
                        continue;
                    }

                    if (str_starts_with($mime, 'application/vnd.google-apps.')) {
                        continue;
                    }
                    if (! DocumentMigrationFileTypes::isAllowed($name, $mime, null, $allowed)) {
                        continue;
                    }
                    $ext = DocumentMigrationFileTypes::resolveExtension($name, $mime, null, $allowed);
                    $folderRel = $parentRel;
                    $filesByFolder[$folderRel][] = [
                        'drive_relative_path' => $relative,
                        'original_filename' => $name,
                        'file_extension' => $ext,
                        'file_size' => (int) ($item['size'] ?? 0),
                        'drive_modified_at' => isset($item['modifiedTime'])
                            ? date('Y-m-d H:i:s', strtotime((string) $item['modifiedTime']) ?: time())
                            : null,
                        'absolute_path' => null,
                        'folder_relative' => $folderRel,
                        'drive_file_id' => $id,
                    ];
                    $fileCount++;
                }
            }

            if ($onProgress) {
                $now = microtime(true);
                $shouldReport = $foldersListed === 1
                    || count($queue) === 0
                    || ($now - $lastReportAt) >= 2.0
                    || $foldersListed % 10 === 0;
                if ($shouldReport) {
                    $lastReportAt = $now;
                    $continue = $onProgress([
                        'folders' => count($folders),
                        'files' => $fileCount,
                        'queue_remaining' => count($queue),
                        'current_path' => $lastPath,
                        'folders_listed' => $foldersListed,
                        'from_cache' => false,
                        'scoped' => true,
                    ]);
                    if ($continue === false) {
                        throw new \RuntimeException('Drive scan cancelled.');
                    }
                }
            }
        }

        usort($folders, fn ($a, $b) => strlen($a['relative']) <=> strlen($b['relative']));

        return [
            'folders' => $folders,
            'files_by_folder' => $filesByFolder,
            'root' => 'gdrive://'.$rootFolderId,
            'root_name' => '',
            'scoped' => true,
        ];
    }

    /**
     * Find a direct child folder by exact name (case-insensitive).
     */
    public function findChildFolderId(string $parentId, string $folderName): ?string
    {
        $needle = mb_strtolower(trim($folderName));
        if ($needle === '') {
            return null;
        }

        foreach ($this->listChildren($parentId) as $item) {
            $mime = (string) ($item['mimeType'] ?? '');
            if ($mime === 'application/vnd.google-apps.shortcut') {
                $mime = (string) ($item['shortcutDetails']['targetMimeType'] ?? '');
                $id = (string) ($item['shortcutDetails']['targetId'] ?? '');
            } else {
                $id = (string) ($item['id'] ?? '');
            }
            if ($mime !== 'application/vnd.google-apps.folder' || $id === '') {
                continue;
            }
            if (mb_strtolower(trim((string) ($item['name'] ?? ''))) === $needle) {
                return $id;
            }
        }

        return null;
    }

    /**
     * List children for many folders (first pages pooled when count > 1).
     *
     * @param  list<string>  $folderIds
     * @return array<string, list<array<string, mixed>>>
     */
    public function listChildrenForFolders(array $folderIds): array
    {
        $folderIds = array_values(array_unique(array_filter($folderIds, fn ($id) => is_string($id) && $id !== '')));
        if ($folderIds === []) {
            return [];
        }
        if (count($folderIds) === 1) {
            $id = $folderIds[0];

            return [$id => $this->listChildren($id)];
        }

        $token = $this->accessToken();
        if (! $token) {
            throw new \RuntimeException($this->lastError ?? 'Google access token unavailable.');
        }

        $timeout = $this->oauthConfig()['timeout'];
        $out = [];
        foreach ($folderIds as $id) {
            $out[$id] = [];
        }

        // First page for each folder in one HTTP pool round-trip.
        $responses = Http::pool(function (\Illuminate\Http\Client\Pool $pool) use ($token, $folderIds, $timeout) {
            foreach ($folderIds as $folderId) {
                $pool->as($folderId)
                    ->withToken($token)
                    ->acceptJson()
                    ->timeout($timeout)
                    ->get('https://www.googleapis.com/drive/v3/files', $this->listChildrenQuery($folderId));
            }
        });

        $needMore = [];
        foreach ($folderIds as $folderId) {
            $response = $responses[$folderId] ?? null;
            if (! is_object($response) || ! method_exists($response, 'successful')) {
                // Connection/pool failure — fall back to full serial list with retries.
                $out[$folderId] = $this->listChildren($folderId);
                continue;
            }
            if (! $response->successful()) {
                $this->lastError = $this->parseError($response);
                // Any non-success: serial listChildren (includes backoff on 429/5xx).
                $out[$folderId] = $this->listChildren($folderId);
                continue;
            }
            foreach ($response->json('files', []) as $file) {
                if (is_array($file)) {
                    $out[$folderId][] = $file;
                }
            }
            $next = $response->json('nextPageToken');
            if (is_string($next) && $next !== '') {
                $needMore[$folderId] = $next;
            }
        }

        // Remaining pages stay sequential per folder (rare for typical person folders).
        foreach ($needMore as $folderId => $pageToken) {
            do {
                $token = $this->accessToken();
                if (! $token) {
                    throw new \RuntimeException($this->lastError ?? 'Google access token unavailable.');
                }
                $page = $this->withRetries(function () use ($token, $folderId, $pageToken, $timeout) {
                    $response = Http::withToken($token)
                        ->acceptJson()
                        ->timeout($timeout)
                        ->get('https://www.googleapis.com/drive/v3/files', $this->listChildrenQuery($folderId, $pageToken));

                    if (! $response->successful()) {
                        $this->lastError = $this->parseError($response);
                        if ($this->shouldRetryStatus($response->status())) {
                            throw new \RuntimeException('retryable:'.$this->lastError, $response->status());
                        }
                        throw new \RuntimeException($this->lastError);
                    }

                    return [
                        'files' => $response->json('files', []),
                        'nextPageToken' => $response->json('nextPageToken'),
                    ];
                }, 'list '.$folderId);

                foreach ($page['files'] ?? [] as $file) {
                    if (is_array($file)) {
                        $out[$folderId][] = $file;
                    }
                }
                $pageToken = $page['nextPageToken'] ?? null;
            } while (is_string($pageToken) && $pageToken !== '');
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    protected function listChildren(string $folderId): array
    {
        $token = $this->accessToken();
        if (! $token) {
            throw new \RuntimeException($this->lastError ?? 'Google access token unavailable.');
        }

        $items = [];
        $pageToken = null;
        do {
            $page = $this->withRetries(function () use ($token, $folderId, $pageToken) {
                $response = Http::withToken($token)
                    ->acceptJson()
                    ->timeout($this->oauthConfig()['timeout'])
                    ->get('https://www.googleapis.com/drive/v3/files', $this->listChildrenQuery($folderId, $pageToken));

                if (! $response->successful()) {
                    $this->lastError = $this->parseError($response);
                    if ($this->shouldRetryStatus($response->status())) {
                        throw new \RuntimeException('retryable:'.$this->lastError, $response->status());
                    }
                    throw new \RuntimeException($this->lastError);
                }

                return [
                    'files' => $response->json('files', []),
                    'nextPageToken' => $response->json('nextPageToken'),
                ];
            }, 'list '.$folderId);

            foreach ($page['files'] ?? [] as $file) {
                if (is_array($file)) {
                    $items[] = $file;
                }
            }
            $pageToken = $page['nextPageToken'] ?? null;
        } while (is_string($pageToken) && $pageToken !== '');

        return $items;
    }

    /**
     * @return array<string, string>
     */
    protected function listChildrenQuery(string $folderId, ?string $pageToken = null): array
    {
        $query = [
            'q' => sprintf("'%s' in parents and trashed = false", str_replace("'", "\\'", $folderId)),
            'spaces' => 'drive',
            'corpora' => 'allDrives',
            'includeItemsFromAllDrives' => 'true',
            'supportsAllDrives' => 'true',
            'pageSize' => (string) max(100, min(1000, (int) config('document_migration.google.list_page_size', 1000))),
            'fields' => 'nextPageToken,files(id,name,mimeType,size,modifiedTime,shortcutDetails)',
        ];
        if (is_string($pageToken) && $pageToken !== '') {
            $query['pageToken'] = $pageToken;
        }

        return $query;
    }

    /**
     * Run a Drive HTTP operation with exponential backoff on timeouts / 429 / 5xx.
     *
     * @template T
     *
     * @param  callable(): T  $operation
     * @return T
     */
    public function withRetries(callable $operation, string $label = 'drive')
    {
        $max = max(1, (int) config('document_migration.google.max_retries', 4));
        $baseMs = max(100, (int) config('document_migration.google.retry_base_ms', 500));
        $attempt = 0;
        $last = null;

        while ($attempt < $max) {
            $attempt++;
            try {
                return $operation();
            } catch (\Throwable $e) {
                $last = $e;
                $retryable = str_starts_with($e->getMessage(), 'retryable:')
                    || $this->shouldRetryStatus((int) $e->getCode())
                    || str_contains(strtolower($e->getMessage()), 'timed out')
                    || str_contains(strtolower($e->getMessage()), 'curl error 28')
                    || str_contains(strtolower($e->getMessage()), 'connection reset');

                if (! $retryable || $attempt >= $max) {
                    $msg = preg_replace('/^retryable:/', '', $e->getMessage()) ?: $e->getMessage();
                    throw new \RuntimeException($msg, (int) $e->getCode(), $e);
                }

                $sleepMs = $baseMs * (2 ** ($attempt - 1)) + random_int(0, 250);
                Log::info('Document migration Drive retry', [
                    'label' => $label,
                    'attempt' => $attempt,
                    'sleep_ms' => $sleepMs,
                    'error' => $e->getMessage(),
                ]);
                usleep($sleepMs * 1000);
            }
        }

        throw $last ?? new \RuntimeException('Drive request failed: '.$label);
    }

    public function shouldRetryStatus(int $status): bool
    {
        return $status === 429 || $status === 408 || ($status >= 500 && $status <= 599);
    }

    public function accessToken(): ?string
    {
        $cfg = $this->oauthConfig();
        $cacheKey = 'document_migration.google.access_token.'.md5($cfg['client_id']);

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        if ($cfg['refresh_token'] === '') {
            $this->lastError = 'Google refresh token is not configured.';

            return null;
        }

        $response = Http::asForm()
            ->timeout($cfg['timeout'])
            ->post('https://oauth2.googleapis.com/token', [
                'client_id' => $cfg['client_id'],
                'client_secret' => $cfg['client_secret'],
                'refresh_token' => $cfg['refresh_token'],
                'grant_type' => 'refresh_token',
            ]);

        if (! $response->successful()) {
            $this->lastError = $this->parseError($response);
            Log::warning('Document migration Google token refresh failed', [
                'error' => $this->lastError,
            ]);
            // Never cache a failed refresh — Cache::remember would stick null for ~50m.
            Cache::forget($cacheKey);

            return null;
        }

        $token = $response->json('access_token');
        if (! is_string($token) || $token === '') {
            $this->lastError = 'Google token refresh returned an empty access_token.';
            Cache::forget($cacheKey);

            return null;
        }

        Cache::put($cacheKey, $token, 3000);

        return $token;
    }

    public function forgetToken(): void
    {
        $cfg = $this->oauthConfig();
        Cache::forget('document_migration.google.access_token.'.md5($cfg['client_id']));
    }

    protected function parseError(\Illuminate\Http\Client\Response $response): string
    {
        $code = $response->json('error');
        $message = $response->json('error_description')
            ?? $response->json('error.message')
            ?? $code
            ?? $response->body();

        $text = is_string($message) ? $message : (string) json_encode($message);
        if ($code === 'invalid_grant') {
            $text = 'Drive refresh token is invalid or expired (invalid_grant). Re-authorize the Drive OAuth client and update DRIVE_MIGRATION_GOOGLE_REFRESH_TOKEN.';
        } elseif ($code === 'unauthorized_client') {
            $text = 'DRIVE_MIGRATION_GOOGLE_CLIENT_ID / CLIENT_SECRET do not match this refresh token (unauthorized_client). Use the OAuth client that issued the Drive-scoped token.';
        }

        return Str::limit($text, 500);
    }
}
