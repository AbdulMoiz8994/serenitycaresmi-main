<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Timestamped history of a client's program / insurance changes.
 *
 * When coverage flips (e.g. DHS Home Help ↔ MICH waiver, or the MCO changes)
 * the program-dependent fields the app shows switch automatically because they
 * derive from coverage_type_id — this table records WHAT changed, WHEN, and by
 * WHOM so staff can review the worker assignment (Adult Services Worker vs Case
 * Coordinator) and re-verify eligibility.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_coverage_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('field');            // 'program' | 'insurance'
            $table->string('old_value')->nullable();
            $table->string('new_value')->nullable();
            $table->timestamps();

            $table->index(['client_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_coverage_changes');
    }
};
