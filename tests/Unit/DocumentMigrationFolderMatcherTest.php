<?php

namespace Tests\Unit;

use App\Services\DocumentMigration\DocumentMigrationFolderMatcher;
use PHPUnit\Framework\TestCase;

class DocumentMigrationFolderMatcherTest extends TestCase
{
    public function test_exact_name_match(): void
    {
        $matcher = new DocumentMigrationFolderMatcher;
        $result = $matcher->match(
            ['normalized_name' => 'jane example', 'excel_key' => 'CL-1', 'medicaid_id' => null, 'medicare_id' => null, 'champs_provider_id' => null],
            [
                ['relative' => 'Jane Example', 'name' => 'Jane Example', 'normalized' => 'jane example', 'absolute' => '/tmp/Jane Example'],
                ['relative' => 'Other Person', 'name' => 'Other Person', 'normalized' => 'other person', 'absolute' => '/tmp/Other Person'],
            ]
        );

        $this->assertSame('exact', $result['confidence']);
        $this->assertSame('Jane Example', $result['relative']);
    }

    public function test_ambiguous_folders_are_not_auto_selected(): void
    {
        $matcher = new DocumentMigrationFolderMatcher;
        $result = $matcher->match(
            ['normalized_name' => 'jane example', 'excel_key' => null, 'medicaid_id' => null, 'medicare_id' => null, 'champs_provider_id' => null],
            [
                ['relative' => 'Clients/Jane Example', 'name' => 'Jane Example', 'normalized' => 'jane example', 'absolute' => '/a'],
                ['relative' => 'Archive/Jane Example', 'name' => 'Jane Example', 'normalized' => 'jane example', 'absolute' => '/b'],
            ]
        );

        $this->assertSame('ambiguous', $result['confidence']);
        $this->assertNull($result['relative']);
    }

    public function test_id_in_folder_name_is_exact(): void
    {
        $matcher = new DocumentMigrationFolderMatcher;
        $result = $matcher->match(
            ['normalized_name' => 'someone else', 'excel_key' => 'CL-42', 'medicaid_id' => null, 'medicare_id' => null, 'champs_provider_id' => null],
            [
                ['relative' => 'CL-42 Jane', 'name' => 'CL-42 Jane', 'normalized' => 'cl 42 jane', 'absolute' => '/tmp/CL-42 Jane'],
            ]
        );

        $this->assertSame('exact', $result['confidence']);
    }

    public function test_hyphen_variant_folder_matches(): void
    {
        $matcher = new DocumentMigrationFolderMatcher;
        $result = $matcher->match(
            [
                'first_name' => 'Saliha',
                'last_name' => 'Almherat',
                'normalized_name' => 'saliha almherat',
                'excel_key' => null,
                'medicaid_id' => null,
                'medicare_id' => null,
                'champs_provider_id' => null,
            ],
            [
                [
                    'relative' => 'Patient Folder/Saliha Al-Merhat',
                    'name' => 'Saliha Al-Merhat',
                    'normalized' => 'saliha al merhat',
                    'absolute' => '/tmp/Saliha Al-Merhat',
                ],
            ]
        );

        $this->assertContains($result['confidence'], ['exact', 'high']);
        $this->assertSame('Patient Folder/Saliha Al-Merhat', $result['relative']);
    }
}
