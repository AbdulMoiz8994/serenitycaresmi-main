<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds an explicit ordering column to the shared lookup `statuses` table so
     * client statuses can be reordered from Admin Settings → Client Statuses
     * (item A5). Nullable/default-0 so Employee/Intake/Schedule statuses are
     * untouched. Built-in client statuses are backfilled with a sensible order.
     */
    public function up(): void
    {
        Schema::table('statuses', function (Blueprint $table) {
            if (! Schema::hasColumn('statuses', 'sort_order')) {
                $table->integer('sort_order')->default(0)->after('color');
            }
        });

        // Backfill the canonical order for the built-in client statuses so the
        // settings list and the Change Status modal render them in a stable,
        // familiar sequence. Admin-added statuses append after these.
        $order = [
            'Pending' => 1,
            'Active' => 2,
            'On Hold' => 3,
            'Recovery' => 4,
            'Discharged' => 5,
            'Deceased' => 6,
            'Denied' => 7,
        ];

        foreach ($order as $name => $position) {
            DB::table('statuses')
                ->where('entity_type', 'Client')
                ->where('name', $name)
                ->update(['sort_order' => $position]);
        }
    }

    public function down(): void
    {
        Schema::table('statuses', function (Blueprint $table) {
            if (Schema::hasColumn('statuses', 'sort_order')) {
                $table->dropColumn('sort_order');
            }
        });
    }
};
