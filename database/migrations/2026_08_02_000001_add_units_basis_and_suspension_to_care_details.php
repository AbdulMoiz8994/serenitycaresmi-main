<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('care_details', function (Blueprint $table) {
            // How total_units should be read:
            //   'weekly'       → total_units is units PER WEEK (the standard MICH entry)
            //   'period_total' → total_units is the TOTAL for the whole start..end period
            //                    (spread evenly across the period days to derive weekly/daily).
            $table->string('units_basis')->default('weekly')->after('total_units');

            // Mid-period suspension (payer suspends services as of a date). The auth
            // stays the reference authorization; days on/after suspended_at (until
            // resumed_at, if set) simply stop counting toward authorized hours.
            $table->date('suspended_at')->nullable()->after('status_note');
            $table->date('resumed_at')->nullable()->after('suspended_at');
        });
    }

    public function down(): void
    {
        Schema::table('care_details', function (Blueprint $table) {
            $table->dropColumn(['units_basis', 'suspended_at', 'resumed_at']);
        });
    }
};
