<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reassessments (typically every 6 months): store the scheduled reassessment
 * date so it can auto-populate the calendar and drive a business-day-before
 * reminder.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (! Schema::hasColumn('clients', 'reassessment_date')) {
                $table->date('reassessment_date')->nullable()->after('hra_date_received');
            }
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (Schema::hasColumn('clients', 'reassessment_date')) {
                $table->dropColumn('reassessment_date');
            }
        });
    }
};
