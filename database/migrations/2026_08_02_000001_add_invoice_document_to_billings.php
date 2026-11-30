<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A generated DHS Home Help invoice (MSA-1904) now persists as a Billing history
 * record. Store the billed hours and a pointer to the generated invoice PDF
 * (a Document id) so the history row can show the hours and link "View invoice".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billings', function (Blueprint $table) {
            if (! Schema::hasColumn('billings', 'invoice_document_id')) {
                $table->unsignedBigInteger('invoice_document_id')->nullable()->after('invoice_number');
            }
            if (! Schema::hasColumn('billings', 'hours')) {
                $table->decimal('hours', 8, 2)->nullable()->after('total_amount');
            }
        });
    }

    public function down(): void
    {
        Schema::table('billings', function (Blueprint $table) {
            foreach (['invoice_document_id', 'hours'] as $col) {
                if (Schema::hasColumn('billings', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
