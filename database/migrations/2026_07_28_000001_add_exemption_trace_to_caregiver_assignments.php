<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Live-In Exemption trace: who the letter went to, the sent/approval dates,
 * and links to the two filed documents (letter sent + approval reply).
 * Reuses live_in_exemption (status) and exemption_renew_at (renewal) that
 * already exist; ensures the sent/approved date columns exist too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('caregiver_assignments', function (Blueprint $table) {
            if (! Schema::hasColumn('caregiver_assignments', 'exemption_sent_to')) {
                $table->string('exemption_sent_to')->nullable()->after('live_in_exemption');
            }
            if (! Schema::hasColumn('caregiver_assignments', 'live_in_exemption_submitted_at')) {
                $table->date('live_in_exemption_submitted_at')->nullable()->after('exemption_sent_to');
            }
            if (! Schema::hasColumn('caregiver_assignments', 'live_in_exemption_approved_at')) {
                $table->date('live_in_exemption_approved_at')->nullable()->after('live_in_exemption_submitted_at');
            }
            if (! Schema::hasColumn('caregiver_assignments', 'exemption_letter_doc_id')) {
                $table->unsignedBigInteger('exemption_letter_doc_id')->nullable()->after('exemption_renew_at');
            }
            if (! Schema::hasColumn('caregiver_assignments', 'exemption_approval_doc_id')) {
                $table->unsignedBigInteger('exemption_approval_doc_id')->nullable()->after('exemption_letter_doc_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('caregiver_assignments', function (Blueprint $table) {
            foreach ([
                'exemption_sent_to',
                'exemption_letter_doc_id',
                'exemption_approval_doc_id',
            ] as $col) {
                if (Schema::hasColumn('caregiver_assignments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
