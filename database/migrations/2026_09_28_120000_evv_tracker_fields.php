<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EVV tracker (VELORA, Sep 28 2026). Additive only.
 *
 * care_details.evv_day_units: units on specific weekdays for DAAA / Compass
 * authorizations, JSON like {"mon":5,"thu":5}. Visit fixes and 8-hour
 * overrides live in schedules.metadata (no new columns).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('care_details', 'evv_day_units')) {
            Schema::table('care_details', function (Blueprint $table) {
                $table->text('evv_day_units')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('care_details', 'evv_day_units')) {
            Schema::table('care_details', function (Blueprint $table) {
                $table->dropColumn('evv_day_units');
            });
        }
    }
};
