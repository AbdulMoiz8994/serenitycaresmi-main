<?php

namespace Database\Seeders;

use App\Models\Employee;
use Illuminate\Database\Seeder;

/**
 * Replaces the generic "Demo Caregiver 1-9" placeholder employees (ids 78-86,
 * zero pay records, no AccountantsWorld setup) with realistic names. These are
 * the "not yet in AccountantsWorld" pool used by the Add-to-AW demo, so they
 * stay as records - they just get real names. Idempotent: only renames rows
 * still carrying a "Caregiver N" last name.
 */
class DemoCaregiverRenameSeeder extends Seeder
{
    public function run(): void
    {
        $names = [
            78 => ['Naomi', 'Foster'],
            79 => ['Andre', 'Wallace'],
            80 => ['Priscilla', 'Adeyemi'],
            81 => ['Hana', 'Kim'],
            82 => ['Marcus', 'Bell'],
            83 => ['Lucia', 'Moreno'],
            84 => ['Ibrahim', 'Sesay'],
            85 => ['Grace', 'Okonkwo'],
            86 => ['Tyler', 'Brennan'],
        ];

        $n = 0;
        foreach ($names as $id => $name) {
            $emp = Employee::withoutGlobalScopes()->find($id);
            if ($emp && str_starts_with((string) $emp->last_name, 'Caregiver')) {
                $emp->first_name = $name[0];
                $emp->last_name = $name[1];
                $emp->save();
                $n++;
            }
        }

        $this->command?->info("DemoCaregiverRename — renamed {$n} placeholder caregivers.");
    }
}
