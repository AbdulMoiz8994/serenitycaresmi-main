<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->string('eligibility_status')->nullable()->after('eligibility_result');
            $table->string('eligibility_source')->nullable()->after('eligibility_status');
            $table->json('eligibility_payload')->nullable()->after('eligibility_source');
            $table->timestamp('eligibility_checked_at')->nullable()->after('eligibility_payload');
            $table->unsignedBigInteger('eligibility_checked_by')->nullable()->after('eligibility_checked_at');
            $table->boolean('eligibility_coverage_issue')->default(false)->after('eligibility_checked_by');
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn([
                'eligibility_status',
                'eligibility_source',
                'eligibility_payload',
                'eligibility_checked_at',
                'eligibility_checked_by',
                'eligibility_coverage_issue',
            ]);
        });
    }
};
