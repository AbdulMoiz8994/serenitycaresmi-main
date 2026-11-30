<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Response tracking for authorization requests — closes the loop. When a
 * reassessment / prior-auth reply comes back, the outcome, date, a short note,
 * and the filed response document are recorded on the request, so the
 * Authorizations page can show "Approved · Aug 12" instead of just "awaiting".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('client_requests', function (Blueprint $table) {
            $table->string('response_status')->nullable()->after('status');   // approved|updated|denied|info
            $table->timestamp('responded_at')->nullable()->after('response_status');
            $table->text('response_note')->nullable()->after('responded_at');
            $table->unsignedBigInteger('response_doc_id')->nullable()->after('response_note');
        });
    }

    public function down(): void
    {
        Schema::table('client_requests', function (Blueprint $table) {
            $table->dropColumn(['response_status', 'responded_at', 'response_note', 'response_doc_id']);
        });
    }
};
