<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;

/**
 * Best-effort HEIC/HEIF → JPEG for ID profile photos and OpenAI vision.
 * Prefers Imagick; falls back to magick / heif-convert on PATH.
 */
class HeicJpegConverter
{
    public static function isHeic(string $absolutePath, ?string $mime = null, ?string $ext = null): bool
    {
        $ext = strtolower((string) ($ext ?? pathinfo($absolutePath, PATHINFO_EXTENSION)));
        if (in_array($ext, ['heic', 'heif'], true)) {
            return true;
        }
        $mime = strtolower((string) ($mime ?? (@mime_content_type($absolutePath) ?: '')));
        if (str_contains($mime, 'heic') || str_contains($mime, 'heif')) {
            return true;
        }

        return DocumentMigrationFileTypes::sniffMagicExtension($absolutePath) === 'heic';
    }

    /**
     * @return string|null JPEG binary
     */
    public static function toJpeg(string $absolutePath): ?string
    {
        if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return null;
        }

        if (extension_loaded('imagick') && class_exists(\Imagick::class)) {
            try {
                $im = new \Imagick($absolutePath);
                $im->setImageFormat('jpeg');
                $im->setImageCompressionQuality(90);
                $blob = $im->getImageBlob();
                $im->clear();
                $im->destroy();
                if (is_string($blob) && str_starts_with($blob, "\xFF\xD8\xFF")) {
                    return $blob;
                }
            } catch (\Throwable $e) {
                Log::info('HEIC Imagick convert failed', ['error' => $e->getMessage()]);
            }
        }

        $tmpOut = tempnam(sys_get_temp_dir(), 'heic2jpg_');
        if ($tmpOut === false) {
            return null;
        }
        @unlink($tmpOut);
        $tmpJpg = $tmpOut.'.jpg';

        try {
            foreach (self::cliCommands($absolutePath, $tmpJpg) as $cmd) {
                $out = [];
                $code = 0;
                @exec($cmd.' 2>&1', $out, $code);
                if ($code === 0 && is_file($tmpJpg) && filesize($tmpJpg) > 0) {
                    $bytes = @file_get_contents($tmpJpg);
                    if (is_string($bytes) && str_starts_with($bytes, "\xFF\xD8\xFF")) {
                        return $bytes;
                    }
                }
            }
        } finally {
            if (is_file($tmpJpg)) {
                @unlink($tmpJpg);
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    protected static function cliCommands(string $absolutePath, string $tmpJpg): array
    {
        $in = escapeshellarg($absolutePath);
        $out = escapeshellarg($tmpJpg);

        return [
            'magick '.$in.' -quality 90 '.$out,
            'heif-convert '.$in.' '.$out,
        ];
    }
}
