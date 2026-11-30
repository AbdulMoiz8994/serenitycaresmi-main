<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('caregiver_assignments', function (Blueprint $table) {
            if (! Schema::hasColumn('caregiver_assignments', 'ended_reason')) {
                $table->string('ended_reason', 255)->nullable()->after('ended_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('caregiver_assignments', function (Blueprint $table) {
            if (Schema::hasColumn('caregiver_assignments', 'ended_reason')) {
                $table->dropColumn('ended_reason');
            }
        });
    }
};
