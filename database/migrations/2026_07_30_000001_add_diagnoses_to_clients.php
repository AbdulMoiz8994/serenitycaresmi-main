<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds a `diagnoses` JSON column so a client can carry more than one ICD-10
 * diagnosis (code + description). The existing single diagnosis_code /
 * diagnosis_description columns are kept as the PRIMARY code (the first row),
 * which is what claims currently use.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (! Schema::hasColumn('clients', 'diagnoses')) {
                $table->json('diagnoses')->nullable()->after('diagnosis_description');
            }
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (Schema::hasColumn('clients', 'diagnoses')) {
                $table->dropColumn('diagnoses');
            }
        });
    }
};
