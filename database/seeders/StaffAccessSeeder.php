<?php

namespace Database\Seeders;

use App\Support\Access;
use Illuminate\Database\Seeder;

/** Idempotent: adds the new permissions and staff types. Safe to run again. */
class StaffAccessSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Access::syncCatalog() as $line) {
            $this->command?->info($line);
        }
    }
}
