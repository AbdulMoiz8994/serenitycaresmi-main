<?php

namespace Tests\Unit;

use App\Models\Client;
use App\Models\Employee;
use App\Models\User;
use App\Services\DocumentMigration\DocumentMigrationMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentMigrationMatcherTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_matches_medicaid_before_name(): void
    {
        $org = $this->createOrganization();
        $this->createClient($org->id, [
            'first_name' => 'Wrong',
            'last_name' => 'Name',
            'member_id' => 'MED123',
            'dob' => '1950-01-01',
        ]);
        $target = $this->createClient($org->id, [
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'member_id' => 'MED999',
            'dob' => '1950-04-12',
        ]);

        $matcher = app(DocumentMigrationMatcher::class);
        $result = $matcher->match([
            'entity_type' => 'client',
            'normalized_name' => 'jane example',
            'medicaid_id' => 'MED999',
            'medicare_id' => null,
            'dob' => '1950-04-12',
            'phone_normalized' => null,
            'email_normalized' => null,
            'excel_status' => 'Active',
        ], $org->id);

        $this->assertSame(Client::class, $result['entity_type']);
        $this->assertSame($target->id, $result['entity_id']);
        $this->assertSame('medicaid_id', $result['method']);
        $this->assertSame('exact', $result['confidence']);
    }

    public function test_unique_name_only_matches_high_confidence(): void
    {
        $org = $this->createOrganization();
        $target = $this->createClient($org->id, [
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'dob' => '1950-04-12',
        ]);

        $matcher = app(DocumentMigrationMatcher::class);
        $result = $matcher->match([
            'entity_type' => 'client',
            'normalized_name' => 'jane example',
            'medicaid_id' => null,
            'medicare_id' => null,
            'dob' => null,
            'phone_normalized' => null,
            'email_normalized' => null,
            'excel_status' => 'Active',
        ], $org->id);

        $this->assertSame(Client::class, $result['entity_type']);
        $this->assertSame($target->id, $result['entity_id']);
        $this->assertSame('name_unique', $result['method']);
        $this->assertSame('high', $result['confidence']);
    }

    public function test_duplicate_name_only_is_ambiguous(): void
    {
        $org = $this->createOrganization();
        $this->createClient($org->id, [
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'dob' => '1950-04-12',
        ]);
        $this->createClient($org->id, [
            'first_name' => 'Jane',
            'last_name' => 'Example',
            'dob' => '1960-01-01',
        ]);

        $matcher = app(DocumentMigrationMatcher::class);
        $result = $matcher->match([
            'entity_type' => 'client',
            'normalized_name' => 'jane example',
            'medicaid_id' => null,
            'medicare_id' => null,
            'dob' => null,
            'phone_normalized' => null,
            'email_normalized' => null,
            'excel_status' => 'Active',
        ], $org->id);

        $this->assertNull($result['entity_id']);
        $this->assertSame('ambiguous', $result['confidence']);
    }

    public function test_caregiver_unique_name_only_matches_high_confidence(): void
    {
        $org = $this->createOrganization();
        $employee = $this->createEmployee($org->id, [
            'first_name' => 'Pat',
            'last_name' => 'Helper',
        ]);

        $matcher = app(DocumentMigrationMatcher::class);
        $result = $matcher->match([
            'entity_type' => 'caregiver',
            'normalized_name' => 'pat helper',
            'champs_provider_id' => null,
            'phone_normalized' => null,
            'email_normalized' => null,
            'dob' => null,
            'excel_status' => 'Active',
        ], $org->id);

        $this->assertSame(Employee::class, $result['entity_type']);
        $this->assertSame($employee->id, $result['entity_id']);
        $this->assertSame('name_unique', $result['method']);
        $this->assertSame('high', $result['confidence']);
    }

    public function test_ambiguous_medicaid_goes_to_review(): void
    {
        $org = $this->createOrganization();
        $this->createClient($org->id, ['member_id' => 'DUP1', 'first_name' => 'A', 'last_name' => 'One']);
        $this->createClient($org->id, ['member_id' => 'DUP1', 'first_name' => 'B', 'last_name' => 'Two']);

        $matcher = app(DocumentMigrationMatcher::class);
        $result = $matcher->match([
            'entity_type' => 'client',
            'normalized_name' => 'a one',
            'medicaid_id' => 'DUP1',
            'medicare_id' => null,
            'dob' => null,
            'phone_normalized' => null,
            'email_normalized' => null,
            'excel_status' => 'Active',
        ], $org->id);

        $this->assertNull($result['entity_id']);
        $this->assertSame('ambiguous', $result['confidence']);
    }

    public function test_caregiver_matches_champs_provider_id(): void
    {
        $org = $this->createOrganization();
        $employee = $this->createEmployee($org->id, [
            'first_name' => 'John',
            'last_name' => 'Example',
            'champs_provider_id' => '1234567',
        ]);

        $matcher = app(DocumentMigrationMatcher::class);
        $result = $matcher->match([
            'entity_type' => 'caregiver',
            'normalized_name' => 'john example',
            'champs_provider_id' => '1234567',
            'phone_normalized' => null,
            'email_normalized' => null,
            'dob' => null,
            'excel_status' => 'Active',
        ], $org->id);

        $this->assertSame(Employee::class, $result['entity_type']);
        $this->assertSame($employee->id, $result['entity_id']);
        $this->assertSame('champs_provider_id', $result['method']);
    }

    public function test_status_field_not_sheet_name_used_for_pending_intake_path(): void
    {
        $org = $this->createOrganization();
        // No client; pending status should allow Intake fallback
        $intake = \App\Models\Intake::withoutGlobalScopes()->create([
            'organization_id' => $org->id,
            'first_name' => 'Pat',
            'last_name' => 'Pending',
            'dob' => '1990-01-02',
            'status' => 'Pending',
        ]);

        $matcher = app(DocumentMigrationMatcher::class);
        $result = $matcher->match([
            'entity_type' => 'client',
            'normalized_name' => 'pat pending',
            'medicaid_id' => null,
            'medicare_id' => null,
            'dob' => '1990-01-02',
            'phone_normalized' => null,
            'email_normalized' => null,
            'excel_status' => 'Pending',
        ], $org->id);

        // Name+DOB matches Client first — none exist, then Intake via pending status
        // Actually name+DOB on clients returns empty, then pending tries intake
        $this->assertSame(\App\Models\Intake::class, $result['entity_type']);
        $this->assertSame($intake->id, $result['entity_id']);
    }
}
