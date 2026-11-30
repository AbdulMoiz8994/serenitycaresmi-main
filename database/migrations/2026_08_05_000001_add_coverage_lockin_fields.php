<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Coverage lock-in.
 *
 * A client's insurance (MCO) or program can change mid-enrollment. Whatever was
 * billed for a given month must stay locked to the payer / program / rate it was
 * billed under; only future months follow the change.
 *
 *  • billings.coverage_snapshot — the payer, program, member id and rate a DHS
 *    invoice was generated under, captured once and never rewritten.
 *  • client_coverage_changes.effective_date — the date a program / insurance
 *    change takes effect, so the history is a real timeline (not just a log).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billings', function (Blueprint $table) {
            if (! Schema::hasColumn('billings', 'coverage_snapshot')) {
                $table->json('coverage_snapshot')->nullable()->after('hours');
            }
        });

        Schema::table('client_coverage_changes', function (Blueprint $table) {
            if (! Schema::hasColumn('client_coverage_changes', 'effective_date')) {
                $table->date('effective_date')->nullable()->after('new_value');
            }
        });
    }

    public function down(): void
    {
        Schema::table('billings', function (Blueprint $table) {
            if (Schema::hasColumn('billings', 'coverage_snapshot')) {
                $table->dropColumn('coverage_snapshot');
            }
        });

        Schema::table('client_coverage_changes', function (Blueprint $table) {
            if (Schema::hasColumn('client_coverage_changes', 'effective_date')) {
                $table->dropColumn('effective_date');
            }
        });
    }
};
