<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Organization;
use Database\Seeders\Concerns\SeedsOrganizationContext;
use Illuminate\Database\Seeder;

/**
 * HHAX MI QA dummy patients from Serenity's EDI PatDemV4 export
 * (Payer MI73 / Agency Tax ID 393517913). Safe to re-run.
 */
class HhaMiTestPatientsSeeder extends Seeder
{
    use SeedsOrganizationContext;

    public function run(): void
    {
        $org = Organization::query()->first() ?? $this->organization();
        $location = $this->location();
        $activeStatusId = $this->statusId('client', 'Active');

        $patients = [
            [
                'member_id' => '911111111',
                'first_name' => 'Elton',
                'last_name' => 'John',
                'gender' => 'Male',
                'dob' => '1978-01-01',
                'phone' => '228-111-1111',
                'address' => '4705 11th St #1',
                'city' => 'Gulfport',
                'state' => 'MI',
                'zip' => '39501',
                'admission_id' => '911111111-A',
            ],
            [
                'member_id' => '922222222',
                'first_name' => 'Alicia',
                'last_name' => 'Keys',
                'gender' => 'Female',
                'dob' => '1988-02-02',
                'phone' => '601-211-1111',
                'address' => '514 Old Country Club Road APT E1',
                'city' => 'Marion',
                'state' => 'MI',
                'zip' => '39342',
                'admission_id' => '922222222-A',
            ],
            [
                'member_id' => '933333333',
                'first_name' => 'Amelia',
                'last_name' => 'Pond',
                'gender' => 'Female',
                'dob' => '1987-03-03',
                'phone' => '662-333-3333',
                'address' => '658 Bluecutt Road',
                'city' => 'Starkville',
                'state' => 'MI',
                'zip' => '39759',
                'admission_id' => '933333333-A',
            ],
            [
                'member_id' => '944444444',
                'first_name' => 'Billie',
                'last_name' => 'Armstrong',
                'gender' => 'Male',
                'dob' => '1976-04-04',
                'phone' => '662-444-4444',
                'address' => '325 Crenshaw Sledge Rd APT 4',
                'city' => 'Crenshaw',
                'state' => 'MI',
                'zip' => '38621',
                'admission_id' => '944444444-A',
            ],
            [
                'member_id' => '955555555',
                'first_name' => 'Rose',
                'last_name' => 'Tyler',
                'gender' => 'Female',
                'dob' => '1990-05-05',
                'phone' => '662-555-5555',
                'address' => '20 Pickens St',
                'city' => 'Belmont',
                'state' => 'MI',
                'zip' => '38827',
                'admission_id' => '955555555-A',
            ],
        ];

        foreach ($patients as $row) {
            unset($row['admission_id']);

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
                    'mco_name' => 'HHAX MI QA (MI73)',
                ])
            );
        }

        $this->command?->info('Seeded '.count($patients).' HHAX MI QA dummy patients (member_id 911111111–955555555).');
    }
}
