<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('id_photo_agent_runs')) {
            return;
        }
        if (! Schema::hasColumn('id_photo_agent_runs', 'file_missing')) {
            Schema::table('id_photo_agent_runs', function (Blueprint $table) {
                $table->unsignedInteger('file_missing')->default(0)->after('no_image');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('id_photo_agent_runs') && Schema::hasColumn('id_photo_agent_runs', 'file_missing')) {
            Schema::table('id_photo_agent_runs', function (Blueprint $table) {
                $table->dropColumn('file_missing');
            });
        }
    }
};
