<?php

namespace Tests\Unit;

use App\Services\DocumentMigration\ChartFieldCompareService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChartFieldCompareServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_becomes_fill_equal_skips_and_different_conflicts(): void
    {
        $org = $this->createOrganization();
        $client = $this->createClient($org->id, [
            'phone' => null,
            'city' => 'Detroit',
            'member_id' => '987654321',
            'first_name' => 'Amal',
            'last_name' => 'Abbas',
        ]);

        $service = app(ChartFieldCompareService::class);
        $result = $service->compare($client, 'Client Application (signed)', [
            'phone' => '3135551212',
            'city' => 'Detroit',
            'member_id' => '876543219',
            'first_name' => 'Other',
        ], 'Patient Folder/Amal/app.pdf');

        $fillKeys = collect($result['fills'])->pluck('key')->all();
        $conflictKeys = collect($result['conflicts'])->pluck('key')->all();
        $skipKeys = collect($result['skipped'])->pluck('key')->all();

        $this->assertContains('phone', $fillKeys);
        $this->assertContains('city', $skipKeys);
        $this->assertContains('member_id', $conflictKeys);
        $this->assertContains('first_name', $conflictKeys);
    }

    public function test_invalid_or_placeholder_member_ids_are_not_staged(): void
    {
        $org = $this->createOrganization();
        $client = $this->createClient($org->id, ['member_id' => '987654321']);
        $service = app(ChartFieldCompareService::class);

        foreach (['NEW999', '111111111', '1234567890', 'UNKNOWN'] as $invalid) {
            $result = $service->compare($client, 'Client Application (signed)', [
                'member_id' => $invalid,
            ]);

            $this->assertSame(['fills' => [], 'conflicts' => [], 'skipped' => []], $result);
        }
    }

    public function test_merge_prefers_fills_over_conflicts_for_same_path(): void
    {
        $service = app(ChartFieldCompareService::class);
        $merged = $service->merge([
            [
                'fills' => [],
                'conflicts' => [[
                    'key' => 'phone',
                    'path' => 'client.phone',
                    'proposed' => '111',
                    'current' => '222',
                ]],
                'skipped' => [],
            ],
            [
                'fills' => [[
                    'key' => 'phone',
                    'path' => 'client.phone',
                    'proposed' => '3135551212',
                    'current' => null,
                ]],
                'conflicts' => [],
                'skipped' => [],
            ],
        ]);

        $this->assertCount(1, $merged['fills']);
        $this->assertSame('3135551212', $merged['fills'][0]['proposed']);
        $this->assertSame([], $merged['conflicts']);
    }
}
