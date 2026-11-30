<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stored Sigma remittance PDFs (Checks/EFT advice). Payments still come from CSV;
 * the PDF is the human-readable approval statement tied to an EFT/check.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sigma_statements')) {
            return;
        }

        Schema::create('sigma_statements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->string('document_id')->nullable()->index();      // e.g. EFT 491 260001035963
            $table->string('check_eft_no')->nullable()->index();     // e.g. 202609016772973
            $table->date('check_eft_date')->nullable();
            $table->decimal('check_eft_amount', 12, 2)->nullable();
            $table->string('original_name');
            $table->string('disk', 32)->default('local');
            $table->string('path');
            $table->string('mime', 64)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->unsignedBigInteger('uploaded_by')->nullable();
            $table->string('source', 32)->default('api'); // api | import | web
            $table->json('meta')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sigma_statements');
    }
};
