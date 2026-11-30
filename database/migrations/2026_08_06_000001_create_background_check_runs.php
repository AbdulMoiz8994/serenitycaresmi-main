<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('background_check_runs')) {
            Schema::create('background_check_runs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('organization_id')->nullable();
                $table->unsignedBigInteger('employee_id')->index();
                $table->string('type', 40);
                $table->string('status', 40);
                $table->string('result', 160)->nullable();
                $table->date('run_date')->nullable();
                $table->date('next_due')->nullable();
                $table->string('run_by', 120)->nullable();
                $table->string('source', 60)->nullable();
                $table->unsignedBigInteger('report_document_id')->nullable();
                $table->text('note')->nullable();
                $table->timestamps();
            });
        }

        // Backfill one history run from each existing background check so the
        // history isn't empty for caregivers who already have checks on file.
        if (Schema::hasTable('background_checks') && DB::table('background_check_runs')->count() === 0) {
            $now = now();
            $rows = DB::table('background_checks')->get();
            foreach ($rows as $r) {
                DB::table('background_check_runs')->insert([
                    'organization_id'    => $r->organization_id ?? null,
                    'employee_id'        => $r->employee_id,
                    'type'               => $r->type,
                    'status'             => $r->status,
                    'result'             => $r->result ?? null,
                    'run_date'           => $r->last_run ?? null,
                    'next_due'           => $r->next_due ?? null,
                    'run_by'             => $r->approved_by ?? null,
                    'source'             => ($r->is_custom ?? false) ? 'Manual entry' : 'Checks agent',
                    'report_document_id' => $r->report_document_id ?? null,
                    'note'               => null,
                    'created_at'         => $r->updated_at ?? $now,
                    'updated_at'         => $r->updated_at ?? $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('background_check_runs');
    }
};
