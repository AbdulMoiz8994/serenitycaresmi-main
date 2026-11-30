<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Coverage verification log — one row per eligibility check for a client, MICH or
 * DHS alike. This is the history behind the client's coverage status
 * (Pending Coverage Verification → Verified Coverage → Coverage Inactive) and the
 * clickable log on the Demographics tab. Written on every Stedi check, manual
 * record/override, and monthly re-check.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coverage_verifications', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->unsignedBigInteger('client_id')->index();
            $table->timestamp('checked_at');
            $table->string('method')->default('manual');      // stedi | discovery | manual | override | system
            $table->boolean('coverage_active')->nullable();    // true = active, false = inactive/not found, null = pending/unknown
            $table->string('result')->nullable();              // human label: Active, Inactive, Not found, Override, etc.
            $table->string('program')->nullable();             // MICH | DHS at time of check
            $table->string('checked_by')->nullable();          // user name or "System (automatic)"
            $table->string('note')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->index(['client_id', 'checked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coverage_verifications');
    }
};
