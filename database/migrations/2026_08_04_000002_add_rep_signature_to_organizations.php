<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agency authorized-representative signature kept on file (Admin Settings →
 * Agency Profile). Auto-stamped at the signature line on the MSA-1904 Home Help
 * invoice and the MICH CMS-1500 claim so staff don't hand-sign every one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            if (! Schema::hasColumn('organizations', 'rep_signature_path')) {
                $table->string('rep_signature_path')->nullable()->after('contact_person');
            }
            if (! Schema::hasColumn('organizations', 'rep_signature_name')) {
                $table->string('rep_signature_name')->nullable()->after('rep_signature_path');
            }
            if (! Schema::hasColumn('organizations', 'rep_signature_title')) {
                $table->string('rep_signature_title')->nullable()->after('rep_signature_name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            foreach (['rep_signature_path', 'rep_signature_name', 'rep_signature_title'] as $col) {
                if (Schema::hasColumn('organizations', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
