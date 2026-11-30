<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Profile photo captured from a scanned ID (or uploaded headshot) for clients
     * and caregivers/employees. Stored as a path on the local disk; served through
     * an authenticated route so the image stays private to the agency.
     */
    public function up(): void
    {
        foreach (['clients', 'employees'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'photo_path')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->string('photo_path')->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['clients', 'employees'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'photo_path')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropColumn('photo_path');
                });
            }
        }
    }
};
