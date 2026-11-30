<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The first production deploy created this table but failed adding the composite index (MySQL's
        // 1000-byte key limit), leaving it half-built and this migration unrecorded. It holds no data yet.
        Schema::dropIfExists('agent_actions');

        Schema::create('agent_actions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('agent')->nullable();               // agent code (e.g. EN-07) when the orchestrator sends it
            $table->string('table_name', 64)->index();
            $table->string('record_key', 100);                 // (64 + 100) * 4 bytes keeps the composite index under MySQL's 1000-byte key limit
            $table->string('outcome', 20)->index();            // pending_review | applied
            $table->json('fields')->nullable();
            $table->string('applied_type')->nullable();        // model the write created (tasks → App\Models\Task)
            $table->unsignedBigInteger('applied_id')->nullable();
            $table->char('idempotency_hash', 64);
            $table->string('ip', 45)->nullable();
            $table->timestamps();

            $table->unique(['organization_id', 'idempotency_hash']);
            $table->index(['table_name', 'record_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_actions');
    }
};
