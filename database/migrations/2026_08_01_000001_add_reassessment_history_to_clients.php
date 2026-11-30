<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A running log of a client's reassessments. Each entry is
 * ['date' => 'Y-m-d', 'logged_at' => ISO, 'logged_by' => name]. The single
 * reassessment_date column stays as the "active / upcoming" one that drives the
 * calendar + reminder; this keeps the full history so past reassessments aren't lost.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (! Schema::hasColumn('clients', 'reassessment_history')) {
                $table->json('reassessment_history')->nullable()->after('reassessment_date');
            }
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (Schema::hasColumn('clients', 'reassessment_history')) {
                $table->dropColumn('reassessment_history');
            }
        });
    }
};
