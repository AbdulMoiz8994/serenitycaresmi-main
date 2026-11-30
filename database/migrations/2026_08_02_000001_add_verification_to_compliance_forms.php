<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('compliance_forms', function (Blueprint $table) {
            // Exact missed / hospital dates captured on the monthly compliance
            // (wellness) call — drive proration and the red X on the calendar.
            $table->json('missed_dates')->nullable()->after('days');
            // Which half-month verification calls have been logged this month.
            // Both present → the month is fully verified for month-end payroll.
            $table->json('verification_periods')->nullable()->after('missed_dates');
        });
    }

    public function down(): void
    {
        Schema::table('compliance_forms', function (Blueprint $table) {
            $table->dropColumn(['missed_dates', 'verification_periods']);
        });
    }
};
