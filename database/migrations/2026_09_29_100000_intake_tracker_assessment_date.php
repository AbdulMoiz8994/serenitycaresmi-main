<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('clients', 'intake_assessment_date')) {
            Schema::table('clients', function (Blueprint $t) {
                $t->date('intake_assessment_date')->nullable()->after('hra_date_received');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('clients', 'intake_assessment_date')) {
            Schema::table('clients', function (Blueprint $t) {
                $t->dropColumn('intake_assessment_date');
            });
        }
    }
};
