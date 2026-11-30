<?php

namespace Tests\Unit;

use App\Support\HeicJpegConverter;
use PHPUnit\Framework\TestCase;

class HeicJpegConverterTest extends TestCase
{
    public function test_detects_heic_magic_bytes(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'heic_');
        $this->assertNotFalse($tmp);
        // ISO BMFF ftypheic header (size + ftyp + brand).
        file_put_contents($tmp, "\x00\x00\x00\x18ftypheic\x00\x00\x00\x00".str_repeat("\0", 32));

        try {
            $this->assertTrue(HeicJpegConverter::isHeic($tmp));
            // Without Imagick/CLI this returns null — still must not throw.
            $converted = HeicJpegConverter::toJpeg($tmp);
            $this->assertTrue($converted === null || is_string($converted));
        } finally {
            @unlink($tmp);
        }
    }

    public function test_jpeg_is_not_heic(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'jpg_');
        $this->assertNotFalse($tmp);
        file_put_contents($tmp, "\xFF\xD8\xFF\xE0".str_repeat("\0", 32));

        try {
            $this->assertFalse(HeicJpegConverter::isHeic($tmp, 'image/jpeg', 'jpg'));
        } finally {
            @unlink($tmp);
        }
    }
}
