<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * DHS Time & Task Sheets have no billing code, but `care_details.billing_code`
     * was created NOT NULL (default 'T019'). Saving a DHS authorization passes
     * billing_code = null, which failed with a 1048 "Column 'billing_code' cannot
     * be null" integrity violation. Make it nullable so DHS rows store null and
     * MICH rows keep their real service code.
     */
    public function up(): void
    {
        Schema::table('care_details', function (Blueprint $table) {
            $table->string('billing_code')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('care_details', function (Blueprint $table) {
            $table->string('billing_code')->default('T019')->nullable(false)->change();
        });
    }
};
