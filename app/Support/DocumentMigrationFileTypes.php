<?php

namespace App\Support;

/**
 * Resolve usable file extensions for Drive migration indexing.
 * Real Drive files often omit extensions (e.g. "Jerry Barfield Jr Id").
 */
class DocumentMigrationFileTypes
{
    /**
     * @param  list<string>  $allowed
     */
    public static function resolveExtension(string $filename, ?string $mime = null, ?string $absolutePath = null, array $allowed = []): string
    {
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if ($ext !== '' && ($allowed === [] || in_array($ext, $allowed, true))) {
            return $ext;
        }

        // Prefer magic bytes over MIME — Drive Desktop sometimes reports HTML shells
        // or mislabels phone photos.
        $fromMagic = self::sniffMagicExtension($absolutePath);
        if ($fromMagic === 'html') {
            // Adobe/Drive offline stub — not a real ID/PDF on disk.
            return '';
        }
        if ($fromMagic !== '' && ($allowed === [] || self::allowedContains($allowed, $fromMagic))) {
            return self::normalizeAllowedExt($fromMagic, $allowed);
        }

        $mime = strtolower(trim((string) $mime));
        if ($mime === '' && $absolutePath && is_file($absolutePath)) {
            $mime = strtolower((string) (@mime_content_type($absolutePath) ?: ''));
        }

        if (str_contains($mime, 'html') || $mime === 'text/plain') {
            // Name-only fallback below may still help Google API listings (no local bytes yet).
            if ($absolutePath && is_file($absolutePath)) {
                return '';
            }
        }

        $fromMime = self::extensionFromMime($mime);
        if ($fromMime !== '' && ($allowed === [] || self::allowedContains($allowed, $fromMime))) {
            return self::normalizeAllowedExt($fromMime, $allowed);
        }

        // Extensionless identity / chart filenames when MIME unknown (API name-only).
        $base = DocumentMigrationNormalizer::fold(pathinfo($filename, PATHINFO_FILENAME));
        if ($base !== '' && self::looksLikeChartDocumentName($base)) {
            $fallback = $fromMime !== '' ? $fromMime : 'jpg';
            if ($allowed === [] || self::allowedContains($allowed, $fallback)) {
                return self::normalizeAllowedExt($fallback, $allowed);
            }
        }

        return $ext;
    }

    /**
     * @param  list<string>  $allowed
     */
    public static function isAllowed(string $filename, ?string $mime = null, ?string $absolutePath = null, array $allowed = []): bool
    {
        if ($allowed === []) {
            return true;
        }

        $ext = self::resolveExtension($filename, $mime, $absolutePath, $allowed);

        return $ext !== '' && self::allowedContains($allowed, $ext);
    }

    public static function looksLikeChartDocumentName(string $foldedBase): bool
    {
        return (bool) preg_match(
            '/(?:^|[\s._\-])(id|ids|ssn|ss|social|medicaid|mihealth|medicare|license|licence|dl|ins|insurance|insurace|invoice|photo)(?:[\s._\-]|$)|medical\s*needs|monthly\s*compliance/',
            $foldedBase
        );
    }

    public static function extensionFromMime(string $mime): string
    {
        $mime = strtolower(trim($mime));

        return match (true) {
            str_contains($mime, 'pdf') => 'pdf',
            str_contains($mime, 'jpeg') || $mime === 'image/jpg' => 'jpg',
            str_contains($mime, 'png') => 'png',
            str_contains($mime, 'gif') => 'gif',
            str_contains($mime, 'webp') => 'webp',
            str_contains($mime, 'heic') || str_contains($mime, 'heif') => 'heic',
            str_contains($mime, 'tiff') || $mime === 'image/tif' => 'tiff',
            str_contains($mime, 'msword') && ! str_contains($mime, 'openxml') => 'doc',
            str_contains($mime, 'wordprocessingml') => 'docx',
            default => '',
        };
    }

    /**
     * Read file header — reliable for extensionless Drive Desktop files.
     * Online-only / placeholder files on Google Drive for Desktop (Windows) can
     * throw errno=22 Invalid argument on fread — treat those as unreadable.
     */
    public static function sniffMagicExtension(?string $absolutePath): string
    {
        if (! $absolutePath || ! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return '';
        }

        // Zero-byte / unreadable size → skip (common for cloud-only stubs).
        $size = @filesize($absolutePath);
        if ($size === false || $size <= 0) {
            return '';
        }

        // Swallow PHP warnings so Laravel does not convert them to ErrorException
        // (queue workers keep old handlers; @ alone is not always enough here).
        $previous = set_error_handler(static fn () => true);
        $fh = null;
        $head = '';
        try {
            $fh = fopen($absolutePath, 'rb');
            if ($fh !== false) {
                $read = fread($fh, 32);
                $head = is_string($read) ? $read : '';
            }
        } catch (\Throwable) {
            $head = '';
        } finally {
            if (is_resource($fh)) {
                fclose($fh);
            }
            restore_error_handler();
            if ($previous !== null) {
                // restore_error_handler() already restored $previous
            }
        }

        if ($head === '') {
            return '';
        }

        if (str_starts_with($head, "\xFF\xD8\xFF")) {
            return 'jpg';
        }
        if (str_starts_with($head, "\x89PNG\r\n\x1a\n")) {
            return 'png';
        }
        if (str_starts_with($head, '%PDF')) {
            return 'pdf';
        }
        if (str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a')) {
            return 'gif';
        }
        if (str_starts_with($head, 'RIFF') && strlen($head) >= 12 && substr($head, 8, 4) === 'WEBP') {
            return 'webp';
        }
        // HEIC/HEIF: ....ftypheic / ftypheif / ftypmif1 / ftypmsf1
        if (strlen($head) >= 12 && substr($head, 4, 4) === 'ftyp') {
            $brand = strtolower(substr($head, 8, 4));
            if (in_array($brand, ['heic', 'heif', 'mif1', 'msf1', 'heim', 'heis'], true)) {
                return 'heic';
            }
        }
        $trim = ltrim($head);
        if (str_starts_with(strtolower($trim), '<!doctype html') || str_starts_with(strtolower($trim), '<html')) {
            return 'html';
        }

        return '';
    }

    /**
     * @param  list<string>  $allowed
     */
    protected static function allowedContains(array $allowed, string $ext): bool
    {
        $ext = strtolower($ext);
        if (in_array($ext, $allowed, true)) {
            return true;
        }
        // jpeg↔jpg, tif↔tiff aliases in config.
        if ($ext === 'jpg' && in_array('jpeg', $allowed, true)) {
            return true;
        }
        if ($ext === 'jpeg' && in_array('jpg', $allowed, true)) {
            return true;
        }
        if ($ext === 'tif' && in_array('tiff', $allowed, true)) {
            return true;
        }
        if ($ext === 'tiff' && in_array('tif', $allowed, true)) {
            return true;
        }

        return false;
    }

    /**
     * @param  list<string>  $allowed
     */
    protected static function normalizeAllowedExt(string $ext, array $allowed): string
    {
        $ext = strtolower($ext);
        if ($allowed === [] || in_array($ext, $allowed, true)) {
            return $ext;
        }
        if ($ext === 'jpg' && in_array('jpeg', $allowed, true)) {
            return 'jpeg';
        }
        if ($ext === 'jpeg' && in_array('jpg', $allowed, true)) {
            return 'jpg';
        }
        if ($ext === 'tiff' && in_array('tif', $allowed, true)) {
            return 'tif';
        }
        if ($ext === 'tif' && in_array('tiff', $allowed, true)) {
            return 'tiff';
        }

        return $ext;
    }
}
