<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sigma_import_runs')) {
            return;
        }

        Schema::create('sigma_import_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('original_filename', 255)->nullable();
            $table->string('disk_path', 500)->nullable();
            $table->string('status', 32)->default('queued')->index();
            $table->unsignedTinyInteger('progress_percent')->default(0);
            $table->string('progress_stage', 60)->nullable();
            $table->string('progress_message', 500)->nullable();
            $table->unsignedInteger('lines_total')->default(0);
            $table->unsignedInteger('lines_processed')->default(0);
            $table->unsignedInteger('posted')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->unsignedInteger('review')->default(0);
            $table->decimal('posted_amount', 12, 2)->default(0);
            $table->timestamp('cancel_requested_at')->nullable();
            $table->text('error_message')->nullable();
            $table->json('summary')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sigma_import_runs');
    }
};
