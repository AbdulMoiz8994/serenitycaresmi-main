<?php

namespace Tests\Unit;

use App\Support\DocumentMigrationFileTypes;
use PHPUnit\Framework\TestCase;

class DocumentMigrationFileTypesTest extends TestCase
{
    public function test_extensionless_id_filename_is_allowed_as_image(): void
    {
        $allowed = ['pdf', 'jpg', 'jpeg', 'png', 'heic'];

        $this->assertTrue(DocumentMigrationFileTypes::isAllowed('Jerry Barfield Jr Id', null, null, $allowed));
        $this->assertSame('jpg', DocumentMigrationFileTypes::resolveExtension('Jerry Barfield Jr Id', null, null, $allowed));
    }

    public function test_mime_wins_when_extension_missing(): void
    {
        $allowed = ['pdf', 'jpg', 'jpeg', 'png'];

        $this->assertSame(
            'jpg',
            DocumentMigrationFileTypes::resolveExtension('Jerry Barfield Jr Id', 'image/jpeg', null, $allowed)
        );
        $this->assertSame(
            'pdf',
            DocumentMigrationFileTypes::resolveExtension('Client App', 'application/pdf', null, $allowed)
        );
    }

    public function test_normal_extensions_still_work(): void
    {
        $allowed = ['pdf', 'jpg'];
        $this->assertTrue(DocumentMigrationFileTypes::isAllowed('Jerry.pdf', null, null, $allowed));
        $this->assertFalse(DocumentMigrationFileTypes::isAllowed('notes.txt', null, null, $allowed));
    }

    /**
     * @dataProvider realExtensionlessDriveNames
     */
    public function test_real_extensionless_drive_names_are_allowed(string $name): void
    {
        $allowed = ['pdf', 'doc', 'docx', 'jpg', 'jpeg', 'png', 'gif', 'heic', 'webp', 'tif', 'tiff'];

        $this->assertTrue(
            DocumentMigrationFileTypes::isAllowed($name, null, null, $allowed),
            $name.' should be indexed'
        );
    }

    public static function realExtensionlessDriveNames(): array
    {
        return [
            ['Jerry Barfield Jr Id'],
            ['Nazma Akther SS'],
            ['Nazma Akther ID  Medicaid'],
            ['Nuzhat Ali ID'],
            ['Elizabeth Scott ID, Social & Insurance'],
            ['Valerie Bibb Medicaid   INS'],
            ['Carmen Wiggins ID SOCIAL MEDICAID'],
            ['Mahmoud El-zein Client Id'],
            ['Soumaya Sabbagh Aug invoice'],
            ['Scanned medical needs Homhoma Mohamed'],
            ['Khalil Darwich Id'],
            ['Jennifer Latten ID'],
        ];
    }

    public function test_html_stub_path_is_rejected(): void
    {
        $allowed = ['pdf', 'jpg', 'jpeg', 'png', 'heic'];
        $tmp = tempnam(sys_get_temp_dir(), 'dmhtml_');
        $this->assertNotFalse($tmp);
        file_put_contents($tmp, '<!doctype html><html><head><title>Adobe Acrobat</title></head></html>');

        try {
            $this->assertFalse(
                DocumentMigrationFileTypes::isAllowed('Lonita Gilstrap ID  Medicaid', 'text/html', $tmp, $allowed)
            );
            $this->assertSame(
                '',
                DocumentMigrationFileTypes::resolveExtension('Lonita Gilstrap ID  Medicaid', 'text/html', $tmp, $allowed)
            );
        } finally {
            @unlink($tmp);
        }
    }

    public function test_magic_bytes_detect_jpeg_without_extension(): void
    {
        $allowed = ['jpg', 'jpeg', 'png', 'heic'];
        $tmp = tempnam(sys_get_temp_dir(), 'dmjpg_');
        $this->assertNotFalse($tmp);
        // Minimal JPEG SOI + APP0-ish padding.
        file_put_contents($tmp, "\xFF\xD8\xFF\xE0".str_repeat("\0", 64));

        try {
            $this->assertSame(
                'jpg',
                DocumentMigrationFileTypes::resolveExtension('Someone ID', null, $tmp, $allowed)
            );
        } finally {
            @unlink($tmp);
        }
    }

    public function test_unreadable_or_empty_local_file_does_not_throw(): void
    {
        $allowed = ['jpg', 'jpeg', 'png', 'pdf', 'heic'];
        $tmp = tempnam(sys_get_temp_dir(), 'dmempty_');
        $this->assertNotFalse($tmp);
        file_put_contents($tmp, '');

        try {
            $this->assertSame('', DocumentMigrationFileTypes::sniffMagicExtension($tmp));
            // Name-based fallback still allows extensionless ID filenames.
            $this->assertTrue(
                DocumentMigrationFileTypes::isAllowed('Abrahim Elaghir Id', null, $tmp, $allowed)
            );
        } finally {
            @unlink($tmp);
        }
    }
}
