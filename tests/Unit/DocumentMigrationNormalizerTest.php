<?php

namespace Tests\Unit;

use App\Support\DocumentMigrationNormalizer;
use PHPUnit\Framework\TestCase;

class DocumentMigrationNormalizerTest extends TestCase
{
    public function test_name_normalization_collapses_punctuation_and_case(): void
    {
        $this->assertSame('jane example', DocumentMigrationNormalizer::name('Jane', 'Example'));
        $this->assertSame('jane example', DocumentMigrationNormalizer::name('  JANE ', ' Example! '));
    }

    public function test_phone_keeps_last_ten_digits(): void
    {
        $this->assertSame('3135550100', DocumentMigrationNormalizer::phone('(313) 555-0100'));
        $this->assertSame('3135550100', DocumentMigrationNormalizer::phone('1-313-555-0100'));
        $this->assertNull(DocumentMigrationNormalizer::phone('123'));
    }

    public function test_email_and_id_helpers(): void
    {
        $this->assertSame('a@b.com', DocumentMigrationNormalizer::email('  A@B.com '));
        $this->assertNull(DocumentMigrationNormalizer::email('not-an-email'));
        $this->assertSame('ABC123', DocumentMigrationNormalizer::id(' ABC 123 '));
        $this->assertNull(DocumentMigrationNormalizer::id('n/a'));
    }

    public function test_dob_parses_common_strings(): void
    {
        $this->assertSame('1950-04-12', DocumentMigrationNormalizer::dob('1950-04-12'));
        $this->assertSame('1950-04-12', DocumentMigrationNormalizer::dob('04/12/1950'));
    }
}

