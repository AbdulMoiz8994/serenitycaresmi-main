<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_migration_runs', function (Blueprint $table) {
            $table->unsignedTinyInteger('progress_percent')->default(0)->after('status');
            $table->string('progress_stage', 60)->nullable()->after('progress_percent');
            $table->string('progress_message', 500)->nullable()->after('progress_stage');
            $table->json('progress_log')->nullable()->after('progress_message');
            $table->unsignedInteger('people_total')->default(0)->after('people_processed');
            $table->unsignedInteger('people_cursor')->default(0)->after('people_total');
        });
    }

    public function down(): void
    {
        Schema::table('document_migration_runs', function (Blueprint $table) {
            $table->dropColumn([
                'progress_percent',
                'progress_stage',
                'progress_message',
                'progress_log',
                'people_total',
                'people_cursor',
            ]);
        });
    }
};
