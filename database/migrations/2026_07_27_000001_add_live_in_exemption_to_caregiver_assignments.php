<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A single source-of-truth "live-in exemption" status on the caregiver
     * assignment. It drives EVV automatically (Approved → EVV exempt, no clock
     * in/out required) which the Compliance tab reads, consolidating the several
     * overlapping live-in / EVV fields that were previously spread across the
     * client and caregiver records. Assignment is authoritative for this client.
     */
    public function up(): void
    {
        Schema::table('caregiver_assignments', function (Blueprint $table) {
            if (! Schema::hasColumn('caregiver_assignments', 'live_in_exemption')) {
                // 'Not exempt' | 'Applied — pending' | 'Approved' | 'Denied'
                $table->string('live_in_exemption')->nullable()->after('live_in');
            }
            if (! Schema::hasColumn('caregiver_assignments', 'exemption_renew_at')) {
                $table->date('exemption_renew_at')->nullable()->after('live_in_exemption');
            }
        });
    }

    public function down(): void
    {
        Schema::table('caregiver_assignments', function (Blueprint $table) {
            foreach (['live_in_exemption', 'exemption_renew_at'] as $col) {
                if (Schema::hasColumn('caregiver_assignments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
