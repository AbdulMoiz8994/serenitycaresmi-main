<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('id_photo_agent_runs')) {
            Schema::create('id_photo_agent_runs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('organization_id')->nullable()->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('source', 40)->index(); // settings, artisan, queue, auto_scan, auto_upload, auto_drive
                $table->string('mode', 20)->default('run'); // dry_run, run
                $table->string('scope', 20)->default('both'); // both, clients, caregivers, single
                $table->string('status', 20)->default('running')->index(); // running, completed, failed, queued
                $table->json('filters')->nullable();
                $table->unsignedInteger('candidates')->default(0);
                $table->unsignedInteger('with_id')->default(0);
                $table->unsignedInteger('updated')->default(0);
                $table->unsignedInteger('no_image')->default(0);
                $table->unsignedInteger('skipped_back_only')->default(0);
                $table->unsignedInteger('no_id')->default(0);
                $table->unsignedInteger('items_count')->default(0);
                $table->text('error_message')->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('id_photo_agent_run_items')) {
            Schema::create('id_photo_agent_run_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('run_id')->index();
                $table->string('subject_type', 40); // Client, Employee
                $table->unsignedBigInteger('subject_id')->index();
                $table->string('subject_name', 255)->nullable();
                $table->string('subject_status', 80)->nullable();
                $table->string('outcome', 40)->index(); // updated, would_update, no_image, back_id_only, no_id, failed
                $table->unsignedBigInteger('document_id')->nullable();
                $table->string('document_name', 255)->nullable();
                $table->string('photo_path', 500)->nullable();
                $table->string('detail', 500)->nullable();
                $table->timestamps();

                $table->foreign('run_id')
                    ->references('id')
                    ->on('id_photo_agent_runs')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('id_photo_agent_run_items');
        Schema::dropIfExists('id_photo_agent_runs');
    }
};
