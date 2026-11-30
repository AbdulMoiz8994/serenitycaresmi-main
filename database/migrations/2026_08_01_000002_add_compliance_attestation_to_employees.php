<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            // Real record of the caregiver's monthly compliance attestation:
            // { signed_at, initials, signed_by, method, acks: [...snapshot...] }
            // Null = not yet signed (UI shows "Awaiting signature").
            $table->json('compliance_attestation')->nullable()->after('attestation_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('compliance_attestation');
        });
    }
};
