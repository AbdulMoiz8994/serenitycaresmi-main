<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_migration_people', function (Blueprint $table) {
            $table->json('field_provenance')->nullable()->after('field_extract_status');
        });
    }

    public function down(): void
    {
        Schema::table('document_migration_people', function (Blueprint $table) {
            $table->dropColumn('field_provenance');
        });
    }
};
