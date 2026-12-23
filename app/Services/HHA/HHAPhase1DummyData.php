<?php

namespace App\Services\HHA;

use App\Models\Client;
use App\Models\Employee;
use App\Models\Schedule;

/**
 * The fixed, obviously-fake rows used for HHAeXchange Phase 1 sandbox testing.
 *
 * HHAX supplied five QA patients (payer MI73, agency tax id 393517913). The
 * HHAX data is kept exactly as given, including the "MI" state on Mississippi
 * towns. Nothing here is real caregiver/client data. Everything the prepare
 * command creates can be recognised again from this class, which is what
 * hha:phase1-cleanup and the phase 1 safety guard rely on.
 */
class HHAPhase1DummyData
{
    /** Stored in metadata on dummy employees and schedules. */
    public const MARKER = 'hhax_phase1_dummy';

    /** Stored in clients.mco_name (clients have no metadata column). */
    public const CLIENT_MARKER = 'HHAX MI QA (MI73)';

    public const CAREGIVER_EMAIL = 'hhax.qa.caregiver@example.invalid';

    /** Member that 4-001..8-001 visits are written for first. */
    public const PRIMARY_MEMBER_ID = '911111111';

    /**
     * @return list<array<string, string>>
     */
    public static function patients(): array
    {
        return [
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
    }

    /**
     * @return list<string>
     */
    public static function memberIds(): array
    {
        return array_column(self::patients(), 'member_id');
    }

    /**
     * Client columns for one patient (admission_id is not a client column).
     *
     * @param  array<string, string>  $patient
     * @return array<string, string>
     */
    public static function clientColumns(array $patient): array
    {
        unset($patient['admission_id']);

        return $patient;
    }

    /**
     * Caregiver columns. Address is one line in the format HHASyncService::parseAddress
     * reads ("Street, City, ST ZIP"); city/state/zip_code columns are filled too because
     * buildCaregiverPayload prefers them.
     *
     * Safety choices, all checked against the scheduled jobs:
     *  - status Inactive keeps it out of the monthly background-check batch/reminders.
     *  - evv_exempt true keeps it out of the hourly hha:sync-evv caregiver sync.
     *
     * @return array<string, mixed>
     */
    public static function caregiverColumns(): array
    {
        return [
            'first_name' => 'HHAX',
            'last_name' => 'QA Caregiver',
            'position' => 'Caregiver',
            'email' => self::CAREGIVER_EMAIL,
            'phone' => '3135550142',
            'gender' => 'Female',
            'date_of_birth' => '1985-09-19',
            'hire_date' => '2020-10-01',
            'address' => '111 Park St, Detroit, MI 48201',
            'city' => 'Detroit',
            'state' => 'MI',
            'zip_code' => '48201',
            'status' => 'Inactive',
            'evv_exempt' => true,
            'notes' => 'HHAX Phase 1 sandbox dummy. Safe to delete with: php artisan hha:phase1-cleanup',
        ];
    }

    public static function isDummyClient(?Client $client): bool
    {
        return $client !== null
            && $client->mco_name === self::CLIENT_MARKER
            && in_array((string) $client->member_id, self::memberIds(), true);
    }

    public static function isDummyEmployee(?Employee $employee): bool
    {
        return $employee !== null
            && $employee->email === self::CAREGIVER_EMAIL
            && (bool) data_get($employee->metadata, self::MARKER);
    }

    public static function isDummySchedule(?Schedule $schedule): bool
    {
        return $schedule !== null
            && (bool) data_get($schedule->metadata, self::MARKER)
            && self::isDummyEmployee(Employee::withoutGlobalScopes()->find($schedule->employee_id))
            && self::isDummyClient(Client::withoutGlobalScopes()->find($schedule->client_id));
    }
}
