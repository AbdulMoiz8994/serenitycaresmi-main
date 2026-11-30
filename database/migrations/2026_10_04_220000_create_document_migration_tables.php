<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('document_migration_documents');
        Schema::dropIfExists('document_migration_people');
        Schema::dropIfExists('document_migration_runs');

        Schema::create('document_migration_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('initiated_by')->nullable()->index();
            $table->unsignedBigInteger('organization_id')->nullable()->index();
            $table->string('excel_filename')->nullable();
            $table->string('excel_disk_path')->nullable();
            $table->string('drive_root');
            $table->string('mode', 20)->default('dry_run');
            $table->string('status', 40)->default('pending');
            $table->unsignedInteger('people_processed')->default(0);
            $table->unsignedInteger('people_matched')->default(0);
            $table->unsignedInteger('people_missing')->default(0);
            $table->unsignedInteger('folders_found')->default(0);
            $table->unsignedInteger('folders_not_found')->default(0);
            $table->unsignedInteger('folders_ambiguous')->default(0);
            $table->unsignedInteger('documents_discovered')->default(0);
            $table->unsignedInteger('documents_ready')->default(0);
            $table->unsignedInteger('documents_already_exists')->default(0);
            $table->unsignedInteger('documents_review')->default(0);
            $table->unsignedInteger('documents_imported')->default(0);
            $table->unsignedInteger('documents_failed')->default(0);
            $table->unsignedInteger('documents_skipped')->default(0);
            $table->json('summary')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('document_migration_people', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('migration_run_id')->index();
            $table->string('entity_type', 40);
            $table->string('excel_key')->nullable()->index();
            $table->unsignedInteger('source_excel_row')->nullable();
            $table->string('source_sheet')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('normalized_name')->nullable()->index();
            $table->date('dob')->nullable();
            $table->string('phone_normalized', 20)->nullable();
            $table->string('email_normalized')->nullable();
            $table->string('medicaid_id')->nullable();
            $table->string('medicare_id')->nullable();
            $table->string('champs_provider_id')->nullable();
            $table->string('excel_status')->nullable();
            $table->string('laravel_entity_type')->nullable();
            $table->unsignedBigInteger('laravel_entity_id')->nullable();
            $table->string('laravel_match_method')->nullable();
            $table->string('laravel_match_confidence', 40)->nullable();
            $table->string('drive_folder_relative')->nullable();
            $table->string('drive_folder_confidence', 40)->nullable();
            $table->boolean('needs_review')->default(false);
            $table->string('review_reason')->nullable();
            $table->unsignedInteger('drive_docs_count')->default(0);
            $table->unsignedInteger('existing_docs_count')->default(0);
            $table->unsignedInteger('missing_docs_count')->default(0);
            $table->string('person_status', 40)->default('discovered');
            $table->timestamps();

            $table->index(['migration_run_id', 'entity_type']);
            $table->index(['laravel_entity_type', 'laravel_entity_id'], 'doc_mig_people_laravel_entity_idx');
        });

        Schema::create('document_migration_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('migration_run_id')->index();
            $table->unsignedBigInteger('migration_person_id')->nullable()->index();
            $table->string('entity_type', 40)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('laravel_entity_type')->nullable();
            $table->unsignedBigInteger('laravel_entity_id')->nullable();
            $table->unsignedInteger('source_excel_row')->nullable();
            $table->string('drive_relative_path', 500);
            $table->string('original_filename');
            $table->string('file_extension', 20)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('file_hash', 64)->nullable()->index();
            $table->timestamp('drive_modified_at')->nullable();
            $table->string('detected_document_type')->nullable();
            $table->string('intended_folder', 40)->nullable();
            $table->string('intended_destination')->nullable();
            $table->string('match_confidence', 40)->nullable();
            $table->string('status', 40)->default('discovered')->index();
            $table->text('error_message')->nullable();
            $table->unsignedBigInteger('imported_document_id')->nullable()->index();
            $table->timestamps();

            $table->unique(['migration_run_id', 'file_hash', 'drive_relative_path'], 'doc_mig_docs_run_hash_path_uq');
            $table->index(['migration_run_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_migration_documents');
        Schema::dropIfExists('document_migration_people');
        Schema::dropIfExists('document_migration_runs');
    }
};
