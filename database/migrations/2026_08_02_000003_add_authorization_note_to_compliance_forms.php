<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('compliance_forms', function (Blueprint $table) {
            // Audit trail for authorization-driven changes to this month's hours
            // (suspension, resume, new authorization) — the "why" behind a proration.
            $table->text('authorization_note')->nullable()->after('wellness_call_note');
        });
    }

    public function down(): void
    {
        Schema::table('compliance_forms', function (Blueprint $table) {
            $table->dropColumn('authorization_note');
        });
    }
};
