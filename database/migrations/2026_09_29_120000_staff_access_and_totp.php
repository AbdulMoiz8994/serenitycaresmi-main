<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff access + authenticator sign-in (Sep 29 2026). Additive only.
 * After migrating run: php artisan db:seed --class=StaffAccessSeeder --force
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            if (! Schema::hasColumn('users', 'two_factor_secret')) {
                $t->text('two_factor_secret')->nullable();
            }
            if (! Schema::hasColumn('users', 'two_factor_confirmed_at')) {
                $t->timestamp('two_factor_confirmed_at')->nullable();
            }
            if (! Schema::hasColumn('users', 'two_factor_recovery_codes')) {
                $t->text('two_factor_recovery_codes')->nullable();
            }
            if (! Schema::hasColumn('users', 'two_factor_last_step')) {
                $t->unsignedBigInteger('two_factor_last_step')->nullable();
            }
            if (! Schema::hasColumn('users', 'two_factor_required')) {
                $t->boolean('two_factor_required')->nullable()->comment('null = follow sign-in setting, 0 = not required (never for Owner)');
            }
            if (! Schema::hasColumn('users', 'access_expires_at')) {
                $t->timestamp('access_expires_at')->nullable();
            }
        });

        if (! Schema::hasTable('permission_user')) {
            Schema::create('permission_user', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $t->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
                $t->boolean('granted')->default(true);
                $t->timestamps();
                $t->unique(['user_id', 'permission_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_user');
        Schema::table('users', function (Blueprint $t) {
            foreach (['two_factor_secret', 'two_factor_confirmed_at', 'two_factor_recovery_codes', 'two_factor_last_step', 'two_factor_required', 'access_expires_at'] as $c) {
                if (Schema::hasColumn('users', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
