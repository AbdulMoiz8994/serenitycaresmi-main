<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_activities', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            // Which fleet agent acted (matches config/staff_ai_agents.php slugs,
            // or a descriptive slug for assistant-type actions).
            $table->string('agent_slug', 64)->index();
            $table->string('action', 160);
            // success = handled cleanly · miss = wrong/failed · escalated = handed to a human
            $table->string('status', 16)->default('success');
            // Optional estimate of staff minutes this action saved (feeds "hrs saved").
            $table->unsignedInteger('minutes_saved')->nullable();
            // Optional subject the action touched (client, caregiver, billing, ...).
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->text('detail')->nullable();
            $table->timestamps();

            $table->index(['organization_id', 'agent_slug', 'created_at'], 'agent_activities_org_slug_time');
            $table->index(['organization_id', 'status', 'created_at'], 'agent_activities_org_status_time');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_activities');
    }
};
