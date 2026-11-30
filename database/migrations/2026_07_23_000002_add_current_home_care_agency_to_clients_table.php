<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (! Schema::hasColumn('clients', 'current_home_care_agency')) {
                $table->string('current_home_care_agency', 255)->nullable()->after('currently_receiving_care');
            }
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (Schema::hasColumn('clients', 'current_home_care_agency')) {
                $table->dropColumn('current_home_care_agency');
            }
        });
    }
};
