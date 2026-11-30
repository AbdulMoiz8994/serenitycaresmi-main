<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (! Schema::hasColumn('clients', 'reassessment_unknown')) {
                $table->boolean('reassessment_unknown')->default(false)->after('reassessment_date');
            }
        });

        // Existing wellness/compliance call recordings were filed under General —
        // move them into Compliance Forms so staff can download them from the base.
        if (Schema::hasTable('documents') && Schema::hasColumn('documents', 'folder')) {
            DB::table('documents')
                ->where(function ($q) {
                    $q->where('category', 'like', '%Wellness%')
                        ->orWhere('name', 'like', 'Wellness call recording%');
                })
                ->where(function ($q) {
                    $q->whereNull('folder')->orWhere('folder', '')->orWhere('folder', 'general');
                })
                ->update(['folder' => 'compliance']);
        }
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table) {
            if (Schema::hasColumn('clients', 'reassessment_unknown')) {
                $table->dropColumn('reassessment_unknown');
            }
        });
    }
};
