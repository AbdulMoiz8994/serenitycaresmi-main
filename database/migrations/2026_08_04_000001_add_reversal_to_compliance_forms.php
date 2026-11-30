<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets staff REVERSE a month's compliance for any reason. A reversed month is no
 * longer "Verified" — it drops out of billing (delivered hours revert) and off the
 * payroll Ready gate — until it is edited and re-verified (reopened). Records who
 * reversed it and why for the audit trail.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('compliance_forms', function (Blueprint $table) {
            if (! Schema::hasColumn('compliance_forms', 'reversed_at')) {
                $table->timestamp('reversed_at')->nullable()->after('submitted_at');
            }
            if (! Schema::hasColumn('compliance_forms', 'reversal_reason')) {
                $table->string('reversal_reason', 255)->nullable()->after('reversed_at');
            }
            if (! Schema::hasColumn('compliance_forms', 'reversed_by')) {
                $table->unsignedBigInteger('reversed_by')->nullable()->after('reversal_reason');
            }
        });
    }

    public function down(): void
    {
        Schema::table('compliance_forms', function (Blueprint $table) {
            foreach (['reversed_at', 'reversal_reason', 'reversed_by'] as $col) {
                if (Schema::hasColumn('compliance_forms', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
