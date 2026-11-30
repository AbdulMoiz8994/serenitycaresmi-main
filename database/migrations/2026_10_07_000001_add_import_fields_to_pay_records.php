<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shared payroll import (paystubs.csv / future API): strong paycheck idempotency
 * and period/earnings metadata for historical Payroll Relief rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pay_records', function (Blueprint $table) {
            if (! Schema::hasColumn('pay_records', 'external_paycheck_id')) {
                $table->string('external_paycheck_id', 191)->nullable()->after('adjustment_reason');
            }
            if (! Schema::hasColumn('pay_records', 'earnings_detail')) {
                $table->text('earnings_detail')->nullable()->after('external_paycheck_id');
            }
            if (! Schema::hasColumn('pay_records', 'pay_period_start')) {
                $table->date('pay_period_start')->nullable()->after('period_key');
            }
            if (! Schema::hasColumn('pay_records', 'pay_period_end')) {
                $table->date('pay_period_end')->nullable()->after('pay_period_start');
            }
        });

        // Partial uniqueness: MySQL allows multiple NULLs in a unique composite.
        $index = 'pay_records_org_external_paycheck_unique';
        $indexes = Schema::getIndexes('pay_records');
        $exists = collect($indexes)->contains(fn (array $i) => ($i['name'] ?? '') === $index);
        if (! $exists) {
            Schema::table('pay_records', function (Blueprint $table) use ($index) {
                $table->unique(['organization_id', 'external_paycheck_id'], $index);
            });
        }
    }

    public function down(): void
    {
        $index = 'pay_records_org_external_paycheck_unique';
        $indexes = Schema::getIndexes('pay_records');
        $exists = collect($indexes)->contains(fn (array $i) => ($i['name'] ?? '') === $index);
        if ($exists) {
            Schema::table('pay_records', function (Blueprint $table) use ($index) {
                $table->dropUnique($index);
            });
        }

        Schema::table('pay_records', function (Blueprint $table) {
            foreach (['external_paycheck_id', 'earnings_detail', 'pay_period_start', 'pay_period_end'] as $col) {
                if (Schema::hasColumn('pay_records', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
