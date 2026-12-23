<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Communication: message_templates, announcements, announcement_audiences, notifications, conversations, conversation_participants, messages */
    public function up(): void
    {
        Schema::create('message_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->nullable()->comment('NULL = platform default');
            $table->string('event')->comment('followup.due, invoice.issued, invoice.overdue, attendance.absent, otp.login');
            $table->enum('channel', ['EMAIL', 'SMS', 'WHATSAPP', 'IN_APP', 'PUSH']);
            $table->enum('locale', ['en', 'ar']);
            $table->string('subject')->nullable();
            $table->text('body')->comment('Handlebars template');
            $table->string('provider_template_id')->nullable()->comment('approved WhatsApp template name');
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
        });

        Schema::create('announcements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id')->nullable();
            $table->string('title_en');
            $table->string('title_ar')->nullable();
            $table->text('body_en');
            $table->text('body_ar')->nullable();
            $table->json('channels');
            $table->dateTime('publish_at', 3)->nullable();
            $table->dateTime('expires_at', 3)->nullable();
            $table->boolean('is_pinned')->default(false);
            $table->uuid('created_by_id')->nullable();
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->index(['tenant_id', 'school_id', 'publish_at'], 'announcements_tenant_id_school_id_publish_at_index');
        });

        Schema::create('announcement_audiences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('announcement_id');
            $table->enum('audience_type', ['ALL', 'SCHOOL', 'PROGRAM', 'SECTION', 'STAFF', 'PARENTS', 'ROLE']);
            $table->uuid('target_id')->nullable()->comment('school, program, section or role id');
            $table->dateTime('created_at', 3)->useCurrent();
            $table->index(['tenant_id', 'announcement_id'], 'announcement_audiences_tenant_id_announcement_id_index');
        });

        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->nullable();
            $table->uuid('user_id')->nullable();
            $table->string('recipient')->comment('email address, phone or user id');
            $table->enum('channel', ['EMAIL', 'SMS', 'WHATSAPP', 'IN_APP', 'PUSH']);
            $table->string('event');
            $table->uuid('template_id')->nullable();
            $table->string('subject')->nullable();
            $table->text('body');
            $table->json('data')->nullable();
            $table->enum('status', ['QUEUED', 'SENT', 'DELIVERED', 'READ', 'FAILED'])->default('QUEUED');
            $table->string('provider_message_id')->nullable();
            $table->text('error')->nullable();
            $table->dateTime('sent_at', 3)->nullable();
            $table->dateTime('delivered_at', 3)->nullable();
            $table->dateTime('read_at', 3)->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'user_id', 'read_at'], 'notifications_tenant_id_user_id_read_at_index');
            $table->index(['status', 'created_at'], 'notifications_status_created_at_index');
            $table->index(['provider_message_id'], 'notifications_provider_message_id_index');
        });

        Schema::create('conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_id')->nullable()->comment('conversation about a child');
            $table->string('subject')->nullable();
            $table->dateTime('last_message_at', 3)->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'last_message_at'], 'conversations_tenant_id_last_message_at_index');
        });

        Schema::create('conversation_participants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('conversation_id');
            $table->uuid('user_id');
            $table->dateTime('last_read_at', 3)->nullable();
            $table->dateTime('created_at', 3)->useCurrent();
            $table->unique(['conversation_id', 'user_id'], 'conversation_participants_conversation_id_user_id_unique');
            $table->index(['tenant_id', 'user_id'], 'conversation_participants_tenant_id_user_id_index');
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('conversation_id');
            $table->uuid('sender_id');
            $table->text('body');
            $table->json('attachment_ids');
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->index(['tenant_id', 'conversation_id', 'created_at'], 'messages_tenant_id_conversation_id_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::dropIfExists('conversation_participants');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('announcement_audiences');
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('message_templates');
    }
};
