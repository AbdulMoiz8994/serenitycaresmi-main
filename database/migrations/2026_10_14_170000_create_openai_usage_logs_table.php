<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('openai_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->string('source', 64)->default('openai')->index();
            $table->string('purpose', 64)->nullable()->index();
            $table->unsignedBigInteger('migration_run_id')->nullable()->index();
            $table->string('model', 80)->nullable();
            $table->unsignedInteger('prompt_tokens')->default(0);
            $table->unsignedInteger('completion_tokens')->default(0);
            $table->unsignedInteger('total_tokens')->default(0);
            $table->decimal('estimated_cost_usd', 12, 6)->default(0);
            $table->boolean('success')->default(true);
            $table->string('error_code', 80)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('openai_usage_logs');
    }
};
