<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_migration_runs', function (Blueprint $table) {
            $table->json('selected_sheets')->nullable()->after('excel_disk_path');
            $table->string('status_mode', 30)->default('active')->after('selected_sheets');
            $table->timestamp('cancel_requested_at')->nullable()->after('completed_at');
        });
    }

    public function down(): void
    {
        Schema::table('document_migration_runs', function (Blueprint $table) {
            $table->dropColumn(['selected_sheets', 'status_mode', 'cancel_requested_at']);
        });
    }
};
