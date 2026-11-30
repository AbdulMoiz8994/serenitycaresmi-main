<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pending clients → Intake board (Oct 2026).
 * One row per pending client: which simple step the client is on, the small
 * facts each step needs (requested? packet sent? visit date?) and the clocks
 * (when the step started, when anything last happened).
 * Notes keep using client_notes; each note now remembers the step it was
 * written at (intake_step) so the history reads "Step 2 · Medical Needs".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('intake_board_states')) {
            Schema::create('intake_board_states', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('organization_id')->nullable()->index();
                $table->unsignedBigInteger('client_id')->unique();
                $table->string('step', 32);
                $table->json('flags')->nullable();
                $table->json('history')->nullable();
                $table->date('visit_date')->nullable();
                $table->timestamp('packet_sent_at')->nullable();
                $table->timestamp('step_started_at')->nullable();
                $table->timestamp('last_activity_at')->nullable();
                $table->timestamp('done_at')->nullable();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('client_notes') && ! Schema::hasColumn('client_notes', 'intake_step')) {
            Schema::table('client_notes', function (Blueprint $table) {
                $table->string('intake_step', 64)->nullable()->after('category');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('intake_board_states');
        if (Schema::hasTable('client_notes') && Schema::hasColumn('client_notes', 'intake_step')) {
            Schema::table('client_notes', function (Blueprint $table) {
                $table->dropColumn('intake_step');
            });
        }
    }
};