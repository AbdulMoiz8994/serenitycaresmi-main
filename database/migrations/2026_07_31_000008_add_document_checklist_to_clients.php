<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-client document-checklist state: which checklist items staff have ticked
 * off. The list of items themselves is admin-configured (Settings → Document
 * Checklist); this just stores the checked keys for each client.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (! Schema::hasColumn('clients', 'document_checklist')) {
                $table->json('document_checklist')->nullable()->after('reassessment_date');
            }
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (Schema::hasColumn('clients', 'document_checklist')) {
                $table->dropColumn('document_checklist');
            }
        });
    }
};
