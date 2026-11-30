<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('client_notes')) {
            return;
        }

        Schema::create('client_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete();
            $table->unsignedBigInteger('organization_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_name')->nullable();
            $table->text('body');
            $table->string('category', 40)->default('General');
            $table->boolean('is_pinned')->default(false);
            $table->timestamps();

            $table->index(['client_id', 'is_pinned']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_notes');
    }
};
