<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Stamp each authorization with the program it was created under, so a
        // mid-enrollment program switch keeps old authorizations attributed to
        // their original program (DHS vs MICH) instead of deriving from the
        // client's *current* program.
        Schema::table('care_details', function (Blueprint $table) {
            if (! Schema::hasColumn('care_details', 'program')) {
                $table->string('program', 10)->nullable()->after('client_id');
            }
        });

        // Backfill existing authorizations from each client's current program.
        if (Schema::hasColumn('care_details', 'program')) {
            $clients = DB::table('clients')
                ->leftJoin('coverage_types', 'clients.coverage_type_id', '=', 'coverage_types.id')
                ->select('clients.id', 'coverage_types.name as coverage_name')
                ->get();

            foreach ($clients as $c) {
                $name = (string) ($c->coverage_name ?? '');
                $program = (stripos($name, 'DHS') !== false || stripos($name, 'Home Help') !== false) ? 'DHS' : 'MICH';
                if ($name === '') {
                    continue;
                }
                DB::table('care_details')
                    ->where('client_id', $c->id)
                    ->whereNull('program')
                    ->update(['program' => $program]);
            }
        }

        // Append-only history for onboarding / screening step status changes, so
        // the chart can show what a step was before (the steps live in a JSON
        // column that is otherwise overwritten with no trail).
        if (! Schema::hasTable('onboarding_step_logs')) {
            Schema::create('onboarding_step_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->nullable()->index();
                $table->foreignId('client_id')->index();
                $table->string('step_key');
                $table->string('step_label')->nullable();
                $table->string('from_status')->nullable();
                $table->string('to_status')->nullable();
                $table->string('changed_by_name')->nullable();
                $table->unsignedBigInteger('changed_by')->nullable();
                $table->timestamp('changed_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::table('care_details', function (Blueprint $table) {
            if (Schema::hasColumn('care_details', 'program')) {
                $table->dropColumn('program');
            }
        });

        Schema::dropIfExists('onboarding_step_logs');
    }
};
