<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_migration_runs', function (Blueprint $table) {
            if (! Schema::hasColumn('document_migration_runs', 'drive_source')) {
                $table->string('drive_source', 20)->default('desktop')->after('drive_root');
            }
        });

        Schema::table('document_migration_documents', function (Blueprint $table) {
            if (! Schema::hasColumn('document_migration_documents', 'drive_file_id')) {
                $table->string('drive_file_id', 128)->nullable()->after('drive_relative_path')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('document_migration_runs', function (Blueprint $table) {
            if (Schema::hasColumn('document_migration_runs', 'drive_source')) {
                $table->dropColumn('drive_source');
            }
        });

        Schema::table('document_migration_documents', function (Blueprint $table) {
            if (Schema::hasColumn('document_migration_documents', 'drive_file_id')) {
                $table->dropColumn('drive_file_id');
            }
        });
    }
};
