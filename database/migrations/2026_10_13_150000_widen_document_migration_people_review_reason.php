<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Drive / OpenAI error messages were truncated into VARCHAR(255) and caused
 * SQLSTATE[22001] during field extract (run #2). TEXT is additive-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('document_migration_people')) {
            return;
        }
        if (! Schema::hasColumn('document_migration_people', 'review_reason')) {
            return;
        }

        Schema::table('document_migration_people', function (Blueprint $table) {
            $table->text('review_reason')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('document_migration_people')) {
            return;
        }
        if (! Schema::hasColumn('document_migration_people', 'review_reason')) {
            return;
        }

        Schema::table('document_migration_people', function (Blueprint $table) {
            $table->string('review_reason')->nullable()->change();
        });
    }
};
