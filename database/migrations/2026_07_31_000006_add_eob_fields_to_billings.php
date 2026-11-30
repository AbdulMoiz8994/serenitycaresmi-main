<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EOB reconciliation on billing: record the payment received, the EOB outcome
 * (paid in full / short-paid / overpaid / denied) and flag anything that needs
 * a human to rework it (short/over/denied). The AI can later read the EOB and
 * fill these in automatically.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billings', function (Blueprint $table) {
            if (! Schema::hasColumn('billings', 'paid_amount')) {
                $table->decimal('paid_amount', 10, 2)->nullable()->after('total_amount');
            }
            if (! Schema::hasColumn('billings', 'paid_at')) {
                $table->date('paid_at')->nullable()->after('paid_amount');
            }
            if (! Schema::hasColumn('billings', 'eob_status')) {
                $table->string('eob_status')->nullable()->after('status');
            }
            if (! Schema::hasColumn('billings', 'flagged')) {
                $table->boolean('flagged')->default(false)->after('eob_status');
            }
            if (! Schema::hasColumn('billings', 'flag_reason')) {
                $table->string('flag_reason')->nullable()->after('flagged');
            }
        });
    }

    public function down(): void
    {
        Schema::table('billings', function (Blueprint $table) {
            foreach (['paid_amount', 'paid_at', 'eob_status', 'flagged', 'flag_reason'] as $col) {
                if (Schema::hasColumn('billings', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
