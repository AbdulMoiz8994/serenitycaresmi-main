<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Authorization status is now "newest-saved-wins": saving/editing an
 * authorization makes it the sole Active one and Supersedes the rest, unless a
 * record is manually Suspended (paused) or Overridden (pinned active). To make
 * those manual actions auditable, record who changed the status, when, and why.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('care_details', function (Blueprint $table) {
            if (! Schema::hasColumn('care_details', 'status_changed_at')) {
                $table->timestamp('status_changed_at')->nullable()->after('status');
            }
            if (! Schema::hasColumn('care_details', 'status_changed_by')) {
                $table->string('status_changed_by')->nullable()->after('status_changed_at');
            }
            if (! Schema::hasColumn('care_details', 'status_note')) {
                $table->string('status_note')->nullable()->after('status_changed_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('care_details', function (Blueprint $table) {
            foreach (['status_changed_at', 'status_changed_by', 'status_note'] as $col) {
                if (Schema::hasColumn('care_details', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
