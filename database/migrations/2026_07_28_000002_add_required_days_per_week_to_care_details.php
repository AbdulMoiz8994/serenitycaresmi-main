<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DHS Time & Task Sheets set a required number of service days per week
 * (a flexible COUNT on any days, not fixed weekdays). Compliance checks the
 * served day-count each week against this. MICH stays purely hours-based.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('care_details', function (Blueprint $table) {
            if (! Schema::hasColumn('care_details', 'required_days_per_week')) {
                $table->unsignedTinyInteger('required_days_per_week')->nullable()->after('hours_per_week');
            }
        });
    }

    public function down(): void
    {
        Schema::table('care_details', function (Blueprint $table) {
            if (Schema::hasColumn('care_details', 'required_days_per_week')) {
                $table->dropColumn('required_days_per_week');
            }
        });
    }
};
