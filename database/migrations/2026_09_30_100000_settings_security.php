<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Settings rebuild (Sep 30 2026). Additive only.
 *  - settings_changes: who changed which setting, old → new, with undo.
 *  - bell_reads: which bell items a person has read.
 *  - user_devices: signed-in devices shown on My account (sign out a device).
 *  - users.notification_prefs: what reaches the person's bell / email.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings_changes')) {
            Schema::create('settings_changes', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $t->string('section', 60)->index();
                $t->string('section_label', 120)->nullable();
                $t->string('event', 20)->default('updated');
                $t->string('model_type', 120)->nullable();
                $t->unsignedBigInteger('model_id')->nullable();
                $t->string('attribute', 80)->nullable();
                $t->string('label', 190);
                $t->longText('old_value')->nullable();
                $t->longText('new_value')->nullable();
                $t->string('summary', 500);
                $t->boolean('is_secret')->default(false);
                $t->boolean('undoable')->default(false);
                $t->timestamp('undone_at')->nullable();
                $t->foreignId('undone_by')->nullable()->constrained('users')->nullOnDelete();
                $t->unsignedBigInteger('undo_of_id')->nullable();
                $t->string('ip', 45)->nullable();
                $t->timestamps();
                $t->index(['section', 'created_at']);
                $t->index(['model_type', 'model_id']);
            });
        }

        if (! Schema::hasTable('bell_reads')) {
            Schema::create('bell_reads', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $t->string('item_key', 150);
                $t->timestamp('read_at')->useCurrent();
                $t->unique(['user_id', 'item_key']);
            });
        }

        if (! Schema::hasTable('user_devices')) {
            Schema::create('user_devices', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $t->string('session_hash', 64)->unique();
                $t->text('session_ref');
                $t->string('user_agent', 255)->nullable();
                $t->string('ip', 45)->nullable();
                $t->timestamp('last_active_at')->nullable();
                $t->timestamps();
                $t->index(['user_id', 'last_active_at']);
            });
        }

        if (! Schema::hasColumn('users', 'notification_prefs')) {
            Schema::table('users', function (Blueprint $t) {
                $t->json('notification_prefs')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_devices');
        Schema::dropIfExists('bell_reads');
        Schema::dropIfExists('settings_changes');
        if (Schema::hasColumn('users', 'notification_prefs')) {
            Schema::table('users', function (Blueprint $t) {
                $t->dropColumn('notification_prefs');
            });
        }
    }
};
