<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1 of MICH (Mi Coordinated Health) 837P claims: capture the claim data
 * the software doesn't have yet.
 *  - Client: an ICD-10 diagnosis (required on every professional claim).
 *  - Organization: a rendering-provider NPI + taxonomy (agency-level default).
 *  - Employee: an NPI + taxonomy, for agencies that bill by individual caregiver.
 * (The MCO member ID is already captured as clients.health_plan_id, and the
 * prior-auth number lives on the authorization record — both reused as-is.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (! Schema::hasColumn('clients', 'diagnosis_code')) {
                $table->string('diagnosis_code', 10)->nullable()->after('health_plan_id');
            }
            if (! Schema::hasColumn('clients', 'diagnosis_description')) {
                $table->string('diagnosis_description')->nullable()->after('diagnosis_code');
            }
        });

        Schema::table('organizations', function (Blueprint $table) {
            if (! Schema::hasColumn('organizations', 'rendering_npi')) {
                $table->string('rendering_npi', 20)->nullable()->after('champs_provider_number');
            }
            if (! Schema::hasColumn('organizations', 'taxonomy_code')) {
                $table->string('taxonomy_code', 20)->nullable()->after('rendering_npi');
            }
        });

        Schema::table('employees', function (Blueprint $table) {
            if (! Schema::hasColumn('employees', 'npi')) {
                $table->string('npi', 20)->nullable();
            }
            if (! Schema::hasColumn('employees', 'taxonomy_code')) {
                $table->string('taxonomy_code', 20)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            $table->dropColumn(['diagnosis_code', 'diagnosis_description']);
        });
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['rendering_npi', 'taxonomy_code']);
        });
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn(['npi', 'taxonomy_code']);
        });
    }
};
