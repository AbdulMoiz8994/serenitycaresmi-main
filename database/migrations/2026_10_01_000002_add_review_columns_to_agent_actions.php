<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_actions', function (Blueprint $table) {
            // The client / caregiver the agent's write is about (resolved by name inside the organization).
            $table->string('subject_type', 40)->nullable()->after('record_key');
            $table->unsignedBigInteger('subject_id')->nullable()->after('subject_type');
            // Human review of a proposed change.
            $table->unsignedBigInteger('reviewed_by')->nullable()->after('outcome');
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
            $table->string('review_note')->nullable()->after('reviewed_at');
            $table->string('apply_error')->nullable()->after('review_note');

            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::table('agent_actions', function (Blueprint $table) {
            $table->dropIndex(['subject_type', 'subject_id']);
            $table->dropColumn(['subject_type', 'subject_id', 'reviewed_by', 'reviewed_at', 'review_note', 'apply_error']);
        });
    }
};
