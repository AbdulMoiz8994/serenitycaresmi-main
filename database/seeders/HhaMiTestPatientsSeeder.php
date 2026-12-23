<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Organization;
use App\Services\HHA\HHAPhase1DummyData;
use Database\Seeders\Concerns\SeedsOrganizationContext;
use Illuminate\Database\Seeder;

/**
 * HHAX MI QA dummy patients from Serenity's EDI PatDemV4 export
 * (Payer MI73 / Agency Tax ID 393517913). Safe to re-run.
 *
 * Local/test databases only. On a live server use `php artisan hha:phase1-prepare`
 * instead: db:seed is forbidden there, and the SeedsOrganizationContext trait can
 * create another agency's organization and a 'Michigan Main' location.
 */
class HhaMiTestPatientsSeeder extends Seeder
{
    use SeedsOrganizationContext;

    public function run(): void
    {
        $org = Organization::query()->first() ?? $this->organization();
        $location = $this->location();
        $activeStatusId = $this->statusId('client', 'Active');

        // Data lives in HHAPhase1DummyData so hha:phase1-prepare uses the same rows.
        $patients = HHAPhase1DummyData::patients();

        foreach ($patients as $row) {
            $row = HHAPhase1DummyData::clientColumns($row);

            Client::withoutGlobalScopes()->updateOrCreate(
                [
                    'organization_id' => $org->id,
                    'member_id' => $row['member_id'],
                ],
                array_merge($row, [
                    'organization_id' => $org->id,
                    'location_id' => $location->id,
                    'status' => 'Active',
                    'status_id' => $activeStatusId,
                    'office_location' => $location->name,
                    'mco_name' => HHAPhase1DummyData::CLIENT_MARKER,
                ])
            );
        }

        $this->command?->info('Seeded '.count($patients).' HHAX MI QA dummy patients (member_id 911111111–955555555).');
    }
}
