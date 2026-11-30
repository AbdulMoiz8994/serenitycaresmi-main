<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Caregiver hours owed + EVV reminders (VELORA, Sep 28 2026). Additive only.
 *
 *  - caregiver_deductions: hours a caregiver owes back when a bill was underpaid
 *    or rejected and couldn't be fixed. Deducted from the caregiver's next
 *    month(s) of payroll hours (carried forward until paid off), or requested as
 *    a repayment the office confirms, or written off.
 *  - caregiver_deduction_applications: which pay record took how many hours.
 *  - pay_records.deducted_hours: hours taken off that record (display).
 *  - care_details.evv_rule / evv_set_days: how EVV is measured for the client
 *    (monthly hours, N days a week on any days, or set days).
 *  - evv_reminders: one row per EVV issue with its app -> text -> call ladder.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('caregiver_deductions')) {
            Schema::create('caregiver_deductions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('organization_id')->nullable()->index();
                $table->unsignedBigInteger('employee_id')->index();
                $table->unsignedBigInteger('client_id')->nullable()->index();
                $table->unsignedBigInteger('billing_claim_audit_id')->nullable()->index();
                $table->string('source', 20);          // underpaid | rejected | manual
                $table->string('method', 20);          // payroll | repayment | write_off
                $table->decimal('hours_owed', 8, 2);
                $table->decimal('amount_owed', 12, 2)->nullable(); // billed dollars behind the hours (reference)
                $table->string('start_period', 7)->nullable();     // first payroll month it can come out of (Y-m)
                $table->string('status', 24)->default('open');     // open | paid_off | repayment_requested | repaid | written_off | cancelled
                $table->text('reason')->nullable();
                $table->text('note')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->unsignedBigInteger('resolved_by')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('caregiver_deduction_applications')) {
            Schema::create('caregiver_deduction_applications', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('caregiver_deduction_id')->index();
                $table->unsignedBigInteger('pay_record_id')->index();
                $table->string('period_key', 7)->nullable();
                $table->decimal('hours', 8, 2);
                $table->timestamps();
                $table->unique(['caregiver_deduction_id', 'pay_record_id'], 'cda_deduction_record_unique');
            });
        }

        if (! Schema::hasColumn('pay_records', 'deducted_hours')) {
            Schema::table('pay_records', function (Blueprint $table) {
                $table->decimal('deducted_hours', 8, 2)->nullable();
            });
        }

        if (! Schema::hasColumn('care_details', 'evv_rule')) {
            Schema::table('care_details', function (Blueprint $table) {
                $table->string('evv_rule', 20)->nullable();   // monthly_hours | days_per_week | set_days (null = program default)
                $table->text('evv_set_days')->nullable();     // JSON weekdays, e.g. ["mon","wed","fri"]
            });
        }

        if (! Schema::hasTable('evv_reminders')) {
            Schema::create('evv_reminders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('organization_id')->nullable()->index();
                $table->unsignedBigInteger('employee_id')->index();
                $table->unsignedBigInteger('client_id')->nullable()->index();
                $table->string('issue_type', 24);     // open_visit | set_day_missed | days_behind | hours_behind
                $table->string('issue_key', 40);      // visit id, date, week or month key
                $table->string('title');
                $table->text('detail')->nullable();
                $table->unsignedTinyInteger('step')->default(0); // 1 app, 2 text, 3 call
                $table->timestamp('app_sent_at')->nullable();
                $table->string('app_status', 24)->nullable();
                $table->timestamp('text_sent_at')->nullable();
                $table->string('text_status', 24)->nullable();
                $table->timestamp('call_placed_at')->nullable();
                $table->string('call_status', 24)->nullable();
                $table->string('call_id')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->string('resolved_reason')->nullable();
                $table->timestamps();
                $table->unique(['employee_id', 'client_id', 'issue_type', 'issue_key'], 'evv_rem_issue_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('evv_reminders');
        Schema::dropIfExists('caregiver_deduction_applications');
        Schema::dropIfExists('caregiver_deductions');
    }
};
