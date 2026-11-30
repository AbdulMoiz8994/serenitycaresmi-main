<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Makes the authorization (care_details) record program-specific (Batch B):
     *   • DHS  — Time & Task Sheet: no code, no units. Stores the approved-task
     *            schedule (task + time/day + frequency) as JSON and a monthly
     *            hours total. Auto-calculated but editable.
     *   • MICH — Prior Authorization: units-based. Adds authorization number,
     *            billing modifier, service-code description, units-per-period,
     *            frequency and diagnosis (code + description).
     * All columns are nullable so existing MICH-style rows keep working.
     */
    public function up(): void
    {
        Schema::table('care_details', function (Blueprint $table) {
            // MICH / Prior Authorization
            if (! Schema::hasColumn('care_details', 'authorization_number')) {
                $table->string('authorization_number', 100)->nullable()->after('billing_code');
            }
            if (! Schema::hasColumn('care_details', 'service_description')) {
                $table->string('service_description', 255)->nullable()->after('authorization_number');
            }
            if (! Schema::hasColumn('care_details', 'billing_modifier')) {
                $table->string('billing_modifier', 50)->nullable()->after('service_description');
            }
            if (! Schema::hasColumn('care_details', 'units_per_period')) {
                $table->integer('units_per_period')->nullable()->after('total_units');
            }
            if (! Schema::hasColumn('care_details', 'frequency')) {
                $table->string('frequency', 50)->nullable()->after('units_per_period');
            }
            if (! Schema::hasColumn('care_details', 'diagnosis_code')) {
                $table->string('diagnosis_code', 50)->nullable()->after('frequency');
            }
            if (! Schema::hasColumn('care_details', 'diagnosis_description')) {
                $table->string('diagnosis_description', 255)->nullable()->after('diagnosis_code');
            }

            // DHS / Time & Task Sheet
            if (! Schema::hasColumn('care_details', 'task_schedule')) {
                $table->json('task_schedule')->nullable()->after('diagnosis_description');
            }
            if (! Schema::hasColumn('care_details', 'monthly_hours')) {
                $table->decimal('monthly_hours', 6, 2)->nullable()->after('task_schedule');
            }
        });
    }

    public function down(): void
    {
        Schema::table('care_details', function (Blueprint $table) {
            foreach ([
                'authorization_number', 'service_description', 'billing_modifier',
                'units_per_period', 'frequency', 'diagnosis_code', 'diagnosis_description',
                'task_schedule', 'monthly_hours',
            ] as $col) {
                if (Schema::hasColumn('care_details', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
