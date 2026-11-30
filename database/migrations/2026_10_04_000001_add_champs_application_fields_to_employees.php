<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * CHAMPS enrollment tracking. Staff finish a caregiver's CHAMPS application on their behalf and keep
 * the Application ID: it is what they quote to the state when the Provider ID has not appeared after
 * 24–48 business hours. The date the application was submitted starts the "stalled" clock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            if (! Schema::hasColumn('employees', 'champs_application_id')) {
                $table->string('champs_application_id', 40)->nullable();
            }
            if (! Schema::hasColumn('employees', 'champs_submitted_at')) {
                $table->date('champs_submitted_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            foreach (['champs_application_id', 'champs_submitted_at'] as $column) {
                if (Schema::hasColumn('employees', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
