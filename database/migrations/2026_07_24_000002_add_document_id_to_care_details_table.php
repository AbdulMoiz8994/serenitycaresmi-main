<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Links an authorization (care_detail) to the uploaded source document —
     * the signed DHS Time & Task Sheet or the MICH PA letter — so "Download
     * Task Sheet / PA letter" streams the real file that was attached when the
     * authorization was logged (Batch C, items 3 & 4).
     */
    public function up(): void
    {
        Schema::table('care_details', function (Blueprint $table) {
            if (! Schema::hasColumn('care_details', 'document_id')) {
                $table->unsignedBigInteger('document_id')->nullable()->after('authorized_by');
                $table->index('document_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('care_details', function (Blueprint $table) {
            if (Schema::hasColumn('care_details', 'document_id')) {
                $table->dropIndex(['document_id']);
                $table->dropColumn('document_id');
            }
        });
    }
};
