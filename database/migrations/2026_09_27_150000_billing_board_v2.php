<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Billing & Claims v2 (VELORA, Sep 2026).
 *
 * Additive only: new columns on billing_claim_audits and four new tables.
 * The one change to an existing column is units int -> decimal(10,2), so
 * MICH / DAAA units can be fractional (hours x 4, e.g. 316.4). Existing whole
 * numbers keep their value.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('billing_claim_audits', function (Blueprint $table) {
            $table->decimal('units', 10, 2)->nullable()->change();

            if (! Schema::hasColumn('billing_claim_audits', 'duplicate_override_reason')) {
                $table->text('duplicate_override_reason')->nullable();
                $table->unsignedBigInteger('duplicate_overridden_by')->nullable();
                $table->timestamp('duplicate_overridden_at')->nullable();
            }
            if (! Schema::hasColumn('billing_claim_audits', 'status_requested_at')) {
                $table->timestamp('status_requested_at')->nullable();
                $table->unsignedSmallInteger('status_request_count')->default(0);
            }
            if (! Schema::hasColumn('billing_claim_audits', 'paid_hours')) {
                $table->decimal('paid_hours', 8, 2)->nullable();
            }
            if (! Schema::hasColumn('billing_claim_audits', 'variance_resolution')) {
                $table->string('variance_resolution', 30)->nullable();
                $table->text('variance_note')->nullable();
                $table->unsignedBigInteger('variance_resolved_by')->nullable();
                $table->timestamp('variance_resolved_at')->nullable();
            }
            if (! Schema::hasColumn('billing_claim_audits', 'deposit_confirmed_at')) {
                $table->timestamp('deposit_confirmed_at')->nullable();
                $table->unsignedBigInteger('deposit_confirmed_by')->nullable();
                $table->unsignedBigInteger('bank_transaction_id')->nullable();
            }
        });

        if (! Schema::hasTable('payment_match_reviews')) {
            Schema::create('payment_match_reviews', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('organization_id')->nullable()->index();
                $table->string('source', 20);            // sigma | claimmd | manual
                $table->string('reference')->nullable(); // advice / check / claim line
                $table->string('raw_name')->nullable();
                $table->string('raw_claim')->nullable();
                $table->string('raw_period')->nullable();
                $table->decimal('amount', 12, 2)->nullable();
                $table->decimal('paid_hours', 8, 2)->nullable();
                $table->string('reason');
                $table->json('candidate_ids')->nullable();
                $table->json('raw_row')->nullable();
                $table->string('status', 20)->default('open'); // open | linked | not_ours
                $table->unsignedBigInteger('billing_claim_audit_id')->nullable();
                $table->unsignedBigInteger('resolved_by')->nullable();
                $table->timestamp('resolved_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('payment_aliases')) {
            Schema::create('payment_aliases', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('organization_id')->nullable()->index();
                $table->string('source', 20);
                $table->string('alias');
                $table->unsignedBigInteger('client_id');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->unique(['organization_id', 'source', 'alias']);
            });
        }

        if (! Schema::hasTable('bank_connections')) {
            Schema::create('bank_connections', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('organization_id')->nullable()->index();
                $table->string('provider', 20)->default('plaid');
                $table->string('institution')->nullable();
                $table->string('item_id')->nullable();
                $table->text('access_token')->nullable(); // encrypted cast
                $table->text('sync_cursor')->nullable();
                $table->timestamp('last_synced_at')->nullable();
                $table->string('status', 20)->default('active');
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('bank_transactions')) {
            Schema::create('bank_transactions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('organization_id')->nullable()->index();
                $table->unsignedBigInteger('bank_connection_id')->nullable();
                $table->string('source', 20);           // plaid | import
                $table->string('external_id')->nullable();
                $table->string('account_name')->nullable();
                $table->date('posted_on');
                $table->decimal('amount', 12, 2);       // + deposit, - withdrawal
                $table->string('description', 500)->nullable();
                $table->string('category')->nullable();
                $table->string('status', 20)->default('unmatched'); // unmatched | matched
                $table->string('matched_group')->nullable();
                $table->unsignedBigInteger('confirmed_by')->nullable();
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamps();
                $table->unique(['organization_id', 'source', 'external_id']);
                $table->index(['posted_on', 'amount']);
            });
        }
    }

    public function down(): void
    {
        // Additive migration: new tables can be dropped; columns are kept so no
        // recorded decisions are lost.
        Schema::dropIfExists('bank_transactions');
        Schema::dropIfExists('bank_connections');
        Schema::dropIfExists('payment_aliases');
        Schema::dropIfExists('payment_match_reviews');
    }
};
