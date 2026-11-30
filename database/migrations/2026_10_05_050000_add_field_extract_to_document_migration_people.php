<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('document_migration_people', function (Blueprint $table) {
            $table->json('field_fills')->nullable()->after('person_status');
            $table->json('field_conflicts')->nullable()->after('field_fills');
            $table->json('field_extract_sources')->nullable()->after('field_conflicts');
            $table->string('field_extract_status', 40)->default('none')->after('field_extract_sources');
        });
    }

    public function down(): void
    {
        Schema::table('document_migration_people', function (Blueprint $table) {
            $table->dropColumn([
                'field_fills',
                'field_conflicts',
                'field_extract_sources',
                'field_extract_status',
            ]);
        });
    }
};
