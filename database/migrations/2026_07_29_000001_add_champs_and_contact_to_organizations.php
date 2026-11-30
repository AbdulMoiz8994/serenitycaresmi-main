<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            // CHAMPS Provider Number — the "Agency Provider Number" printed on
            // the MSA-1904 Home Help invoice. Distinct from the NPI / Medicaid
            // provider ID, so it gets its own column.
            if (! Schema::hasColumn('organizations', 'champs_provider_number')) {
                $table->string('champs_provider_number', 30)->nullable()->after('medicaid_provider_id');
            }
            // Contact Person — the agency contact printed on the invoice and
            // used on correspondence.
            if (! Schema::hasColumn('organizations', 'contact_person')) {
                $table->string('contact_person')->nullable()->after('champs_provider_number');
            }
        });
    }

    public function down(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->dropColumn(['champs_provider_number', 'contact_person']);
        });
    }
};
