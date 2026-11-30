<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Live-in exemption audit (Compliance & Documents, Sep 28 2026). Additive only,
 * on the caregiver-client pair (caregiver_assignments = the exemption's source
 * of truth): denial, AI follow-ups, and the "not live-in" answer for an address
 * match (keyed to both addresses, so it re-flags if either address changes).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('caregiver_assignments', function (Blueprint $table) {
            if (! Schema::hasColumn('caregiver_assignments', 'exemption_denied_at')) {
                $table->date('exemption_denied_at')->nullable();
                $table->text('exemption_denied_reason')->nullable();
            }
            if (! Schema::hasColumn('caregiver_assignments', 'exemption_followups')) {
                $table->text('exemption_followups')->nullable(); // JSON list of dates
            }
            if (! Schema::hasColumn('caregiver_assignments', 'address_review')) {
                $table->string('address_review', 20)->nullable();      // not_live_in
                $table->string('address_review_key', 64)->nullable();  // hash of both addresses
                $table->timestamp('address_reviewed_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Additive; columns are kept so no recorded decisions are lost.
    }
};
