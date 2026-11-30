<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            // Full SSN, stored encrypted (Laravel 'encrypted' cast) — matches clients.
            if (! Schema::hasColumn('employees', 'ssn_encrypted')) {
                $table->text('ssn_encrypted')->nullable();
            }
            // MILogin portal password, stored encrypted, shown masked with reveal.
            if (! Schema::hasColumn('employees', 'milogin_password')) {
                $table->text('milogin_password')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            foreach (['ssn_encrypted', 'milogin_password'] as $col) {
                if (Schema::hasColumn('employees', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
