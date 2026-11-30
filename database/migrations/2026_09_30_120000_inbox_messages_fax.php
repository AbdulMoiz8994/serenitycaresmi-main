<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inbox (Gmail mirror + fax), Messages (caregiver app + RingCentral texts) and
 * agent drafts — Sep 30 2026. New tables only; nothing existing is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('mail_labels')) {
            Schema::create('mail_labels', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('organization_id')->nullable()->index();
                $t->string('gmail_id', 120)->nullable();
                $t->string('name', 191);
                $t->string('color', 16)->nullable();
                $t->string('type', 12)->default('user'); // user | system | local
                $t->unsignedInteger('unread')->default(0);
                $t->timestamps();
                $t->unique(['organization_id', 'gmail_id']);
            });
        }

        if (! Schema::hasTable('mail_threads')) {
            Schema::create('mail_threads', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('organization_id')->nullable()->index();
                $t->string('gmail_thread_id', 64)->nullable()->unique();
                $t->string('source', 12)->default('gmail'); // gmail | log | velora
                $t->string('subject', 500)->nullable();
                $t->string('snippet', 500)->nullable();
                $t->string('party_name', 191)->nullable();
                $t->string('party_email', 191)->nullable();
                $t->timestamp('last_message_at')->nullable()->index();
                $t->string('folder', 12)->default('inbox')->index(); // inbox archive sent drafts spam trash
                $t->boolean('is_unread')->default(false);
                $t->boolean('is_starred')->default(false);
                $t->text('label_ids')->nullable(); // json array of mail_labels.id
                $t->string('related_type', 120)->nullable();
                $t->unsignedBigInteger('related_id')->nullable();
                $t->unsignedBigInteger('owner_user_id')->nullable();
                $t->string('follow_up_rule', 8)->nullable(); // 2d 3d 7d
                $t->timestamp('follow_up_at')->nullable();
                $t->string('agent_key', 40)->nullable();
                $t->string('agent_did', 500)->nullable();
                $t->text('agent_summary')->nullable(); // json list of lines
                $t->boolean('needs_person')->default(false);
                $t->unsignedBigInteger('viewing_user_id')->nullable();
                $t->timestamp('viewing_at')->nullable();
                $t->boolean('is_fax_copy')->default(false);
                $t->unsignedBigInteger('fax_communication_id')->nullable();
                $t->timestamps();
                $t->index(['related_type', 'related_id']);
            });
        }

        if (! Schema::hasTable('mail_messages')) {
            Schema::create('mail_messages', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('thread_id')->index();
                $t->string('gmail_message_id', 64)->nullable()->unique();
                $t->string('rfc_message_id', 500)->nullable();
                $t->string('direction', 8)->default('in'); // in | out
                $t->string('from_name', 191)->nullable();
                $t->string('from_email', 191)->nullable();
                $t->text('to_emails')->nullable();
                $t->text('cc_emails')->nullable();
                $t->string('subject', 500)->nullable();
                $t->longText('body_text')->nullable();
                $t->longText('body_html')->nullable();
                $t->timestamp('sent_at')->nullable();
                $t->unsignedBigInteger('sender_user_id')->nullable();
                $t->text('signature_text')->nullable();
                $t->string('status', 12)->default('received'); // received sent test failed draft
                $t->string('failure_reason', 500)->nullable();
                $t->unsignedBigInteger('communication_id')->nullable()->unique();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('mail_attachments')) {
            Schema::create('mail_attachments', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('message_id')->index();
                $t->text('gmail_attachment_id')->nullable();
                $t->string('filename', 255);
                $t->string('mime_type', 120)->nullable();
                $t->unsignedBigInteger('size')->nullable();
                $t->string('disk', 20)->nullable();
                $t->string('stored_path', 500)->nullable();
                $t->string('sha256', 64)->nullable();
                $t->unsignedBigInteger('filed_document_id')->nullable();
                $t->string('filed_name', 255)->nullable();
                $t->timestamp('filed_at')->nullable();
                $t->unsignedBigInteger('filed_by')->nullable();
                $t->text('suggest')->nullable(); // json {person_type, person_id, category, type, period}
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('agent_drafts')) {
            Schema::create('agent_drafts', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('organization_id')->nullable()->index();
                $t->string('target', 20); // mail_thread | conversation
                $t->unsignedBigInteger('target_id');
                $t->string('agent_key', 40);
                $t->string('category', 60)->nullable();
                $t->string('subject', 500)->nullable();
                $t->text('body');
                $t->string('reason', 255)->nullable();
                $t->string('status', 12)->default('pending'); // pending sent discarded
                $t->unsignedBigInteger('decided_by')->nullable();
                $t->timestamp('decided_at')->nullable();
                $t->timestamps();
                $t->index(['target', 'target_id', 'status']);
            });
        }

        if (! Schema::hasTable('conversations')) {
            Schema::create('conversations', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('organization_id')->nullable()->index();
                $t->string('channel', 8); // app | sms
                $t->string('conv_key', 120);
                $t->string('person_type', 120)->nullable();
                $t->unsignedBigInteger('person_id')->nullable();
                $t->string('display_name', 191)->nullable();
                $t->string('phone', 32)->nullable();
                $t->unsignedBigInteger('secure_thread_id')->nullable();
                $t->string('status', 8)->default('need'); // need wait done
                $t->boolean('urgent')->default(false);
                $t->string('expect_note', 191)->nullable();
                $t->timestamp('last_message_at')->nullable()->index();
                $t->timestamp('last_inbound_at')->nullable();
                $t->timestamp('last_outbound_at')->nullable();
                $t->timestamp('status_changed_at')->nullable();
                $t->string('addressed_by', 191)->nullable();
                $t->timestamp('followup_sent_at')->nullable();
                $t->unsignedInteger('unread')->default(0);
                $t->string('last_text', 300)->nullable();
                $t->string('last_from', 8)->nullable(); // them you agent
                $t->timestamps();
                $t->unique(['organization_id', 'channel', 'conv_key']);
            });
        }

        if (! Schema::hasTable('inbox_settings')) {
            Schema::create('inbox_settings', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('organization_id')->nullable();
                $t->string('key', 60);
                $t->text('value')->nullable();
                $t->timestamps();
                $t->unique(['organization_id', 'key']);
            });
        }
    }

    public function down(): void
    {
        // New tables only; left in place.
    }
};
