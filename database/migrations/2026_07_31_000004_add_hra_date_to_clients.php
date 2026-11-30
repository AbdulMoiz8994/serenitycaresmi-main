<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MICH Health Risk Assessment: store the date the HRA was received so it can
 * auto-populate the calendar + tasks, and drive the business-day-before prep
 * date. Prep is derived (previous business day) — not stored separately.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (! Schema::hasColumn('clients', 'hra_date_received')) {
                $table->date('hra_date_received')->nullable()->after('intake_date');
            }
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (Schema::hasColumn('clients', 'hra_date_received')) {
                $table->dropColumn('hra_date_received');
            }
        });
    }
};
