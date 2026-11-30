<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Caregiver "Forms details" (I-9, MSA-204, W-4, work history, bank, waiver) — encrypted JSON. Sep 2026. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('employees', 'application_details')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->text('application_details')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('employees', 'application_details')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropColumn('application_details');
            });
        }
    }
};
