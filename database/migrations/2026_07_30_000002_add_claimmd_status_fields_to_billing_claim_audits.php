<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_claim_audits', function (Blueprint $table) {
            $table->string('claimmd_reference_id')->nullable()->after('availity_status_checked_at');
            $table->string('claimmd_era_id')->nullable()->after('claimmd_reference_id');
            $table->string('claimmd_status')->nullable()->after('claimmd_era_id');
            $table->json('claimmd_status_payload')->nullable()->after('claimmd_status');
            $table->timestamp('claimmd_status_checked_at')->nullable()->after('claimmd_status_payload');
        });
    }

    public function down(): void
    {
        Schema::table('billing_claim_audits', function (Blueprint $table) {
            $table->dropColumn([
                'claimmd_reference_id',
                'claimmd_era_id',
                'claimmd_status',
                'claimmd_status_payload',
                'claimmd_status_checked_at',
            ]);
        });
    }
};
