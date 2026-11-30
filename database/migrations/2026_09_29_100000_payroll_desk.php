<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Payroll desk (Sep 29 2026): weekly Wednesday batches, duplicate checks,
 * admin overrides, register matching, taxes, deduction approvals and
 * Payroll Relief setup tracking. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        $add = function (string $table, array $cols) {
            foreach ($cols as $name => $def) {
                if (! Schema::hasColumn($table, $name)) {
                    Schema::table($table, function (Blueprint $t) use ($name, $def) {
                        $def($t, $name);
                    });
                }
            }
        };
        $str = fn ($len = 191) => fn (Blueprint $t, $n) => $t->string($n, $len)->nullable();
        $big = fn () => fn (Blueprint $t, $n) => $t->unsignedBigInteger($n)->nullable();
        $ts = fn () => fn (Blueprint $t, $n) => $t->timestamp($n)->nullable();
        $dec = fn ($p = 10) => fn (Blueprint $t, $n) => $t->decimal($n, $p, 2)->nullable();
        $txt = fn () => fn (Blueprint $t, $n) => $t->text($n)->nullable();

        $add('pay_records', [
            'line_type' => $str(16),
            'dup_flag' => $str(16),
            'dup_of_id' => $big(),
            'dup_reason' => $str(),
            'dup_reason_by' => $big(),
            'dup_reason_at' => $ts(),
            'override_reason' => $str(),
            'override_by' => $big(),
            'override_at' => $ts(),
            'employee_tax' => $dec(),
            'employer_tax' => $dec(),
            'pay_method' => $str(20),
            'check_number' => $str(40),
            'register_status' => $str(16),
            'register_hours' => $dec(8),
            'register_gross' => $dec(),
            'stub_emailed_at' => $ts(),
        ]);

        $add('payroll_batches', [
            'kind' => $str(16),
            'months' => $str(),
            'total_hours' => $dec(12),
            'total_employer_tax' => $dec(12),
            'file_path' => $str(),
            'file_built_at' => $ts(),
            'uploaded_at' => $ts(),
            'pr_approved_at' => $ts(),
            'register_imported_at' => $ts(),
            'stubs_done_at' => $ts(),
            'match_summary' => $txt(),
            'source' => $str(16),
        ]);

        $add('caregiver_deduction_applications', [
            'status' => fn (Blueprint $t, $n) => $t->string($n, 16)->default('approved'),
            'decided_by' => $big(),
            'decided_at' => $ts(),
        ]);

        $add('employees', [
            'payroll_setup_steps' => $txt(),
            'payroll_setup_started_at' => $ts(),
            'payroll_setup_agent_at' => $ts(),
        ]);
    }

    public function down(): void
    {
        // Additive; columns are left in place.
    }
};
