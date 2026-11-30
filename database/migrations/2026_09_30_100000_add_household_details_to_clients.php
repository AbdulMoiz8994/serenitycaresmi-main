<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Household & benefits answers for the state forms (Enroll Client step 6). Additive only.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('clients', 'household_details')) {
            Schema::table('clients', function (Blueprint $table) {
                $table->text('household_details')->nullable();
            });
        }
    }

    public function down(): void
    {
        // Intentionally left in place — never drop captured client data.
    }
};
