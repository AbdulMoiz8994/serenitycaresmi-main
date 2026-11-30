<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DHS payments come back on a Sigma report with an EFT reference number; store
 * it (and it shows alongside the paid date on the EOB reconciliation).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billings', function (Blueprint $table) {
            if (! Schema::hasColumn('billings', 'eft_reference')) {
                $table->string('eft_reference')->nullable()->after('paid_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('billings', function (Blueprint $table) {
            if (Schema::hasColumn('billings', 'eft_reference')) {
                $table->dropColumn('eft_reference');
            }
        });
    }
};
