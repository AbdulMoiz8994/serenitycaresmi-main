<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Capture the address as split parts on intake (street / city / state / zip /
 * county) — the same shape the client chart uses — so the scan-first wizard
 * collects them once and they flow straight to the client on conversion.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('intakes', function (Blueprint $table) {
            if (! Schema::hasColumn('intakes', 'city')) {
                $table->string('city', 120)->nullable()->after('address');
            }
            if (! Schema::hasColumn('intakes', 'state')) {
                $table->string('state', 20)->nullable()->after('city');
            }
            if (! Schema::hasColumn('intakes', 'zip')) {
                $table->string('zip', 20)->nullable()->after('state');
            }
            if (! Schema::hasColumn('intakes', 'county')) {
                $table->string('county', 120)->nullable()->after('zip');
            }
        });
    }

    public function down(): void
    {
        Schema::table('intakes', function (Blueprint $table) {
            foreach (['city', 'state', 'zip', 'county'] as $col) {
                if (Schema::hasColumn('intakes', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
