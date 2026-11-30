<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->boolean('reminder_enabled')->default(false)->after('all_day');
            $table->string('reminder_recipient')->nullable()->after('reminder_enabled');
            $table->timestamp('reminder_sent_at')->nullable()->after('reminder_recipient');
            $table->string('reminder_status')->nullable()->after('reminder_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->dropColumn(['reminder_enabled', 'reminder_recipient', 'reminder_sent_at', 'reminder_status']);
        });
    }
};
