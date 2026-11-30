<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Let a background-check result carry the uploaded report document (the ICHAT
 * result PDF, the SAM.gov / OIG screenshot, etc.) so the evidence is filed
 * alongside the Clear / Flagged status.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('background_checks', function (Blueprint $table) {
            if (! Schema::hasColumn('background_checks', 'report_document_id')) {
                $table->unsignedBigInteger('report_document_id')->nullable()->after('result');
            }
        });
    }

    public function down(): void
    {
        Schema::table('background_checks', function (Blueprint $table) {
            if (Schema::hasColumn('background_checks', 'report_document_id')) {
                $table->dropColumn('report_document_id');
            }
        });
    }
};
