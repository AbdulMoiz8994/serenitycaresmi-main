<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documents are auto-filed into folders derived from their category/type/name.
 * This adds an explicit `folder` override so a user can re-file a document into
 * a different folder when the auto-classification put it in the wrong place.
 * Null = fall back to the derived folder (unchanged behaviour).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            if (! Schema::hasColumn('documents', 'folder')) {
                $table->string('folder')->nullable()->after('category');
            }
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            if (Schema::hasColumn('documents', 'folder')) {
                $table->dropColumn('folder');
            }
        });
    }
};
