<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** CRM: lead_sources, pipeline_stages, enquiry_forms, leads, lead_children, lead_activities, follow_ups */
    public function up(): void
    {
        Schema::create('lead_sources', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('key')->comment('website, walk_in, phone, instagram, google_ads, referral, event');
            $table->string('name_en');
            $table->string('name_ar')->nullable();
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->unique(['tenant_id', 'key'], 'lead_sources_tenant_id_key_unique');
        });

        Schema::create('pipeline_stages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('key')->comment('new, contacted, tour_scheduled, toured, applied, won, lost');
            $table->string('name_en');
            $table->string('name_ar')->nullable();
            $table->integer('sequence');
            $table->boolean('is_won')->default(false);
            $table->boolean('is_lost')->default(false);
            $table->string('color')->nullable();
            $table->datetimes(3);
            $table->unique(['tenant_id', 'key'], 'pipeline_stages_tenant_id_key_unique');
            $table->index(['tenant_id', 'sequence'], 'pipeline_stages_tenant_id_sequence_index');
        });

        Schema::create('enquiry_forms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id')->nullable();
            $table->string('name');
            $table->string('public_key')->comment('used by the website embed / POST /public/enquiries/:publicKey');
            $table->json('allowed_origins');
            $table->uuid('default_source_id')->nullable();
            $table->json('fields')->comment('which optional fields to show');
            $table->text('consent_text');
            $table->string('consent_version');
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->unique('public_key', 'enquiry_forms_public_key_unique');
            $table->index(['tenant_id'], 'enquiry_forms_tenant_id_index');
        });

        Schema::create('leads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id')->nullable();
            $table->string('lead_no');
            $table->string('parent_first_name');
            $table->string('parent_last_name')->nullable();
            $table->string('parent_name_ar')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable()->comment('as entered');
            $table->string('phone_normalized')->nullable()->comment('E.164 for duplicate detection');
            $table->boolean('whatsapp_opt_in')->default(false);
            $table->enum('preferred_locale', ['en', 'ar'])->default('en');
            $table->char('nationality', 2)->nullable();
            $table->string('area')->nullable();
            $table->uuid('source_id')->nullable();
            $table->uuid('enquiry_form_id')->nullable();
            $table->string('campaign')->nullable();
            $table->json('utm')->nullable();
            $table->uuid('stage_id');
            $table->enum('status', ['OPEN', 'CONVERTED', 'LOST', 'DUPLICATE'])->default('OPEN');
            $table->uuid('assigned_to_id')->nullable();
            $table->uuid('duplicate_of_id')->nullable();
            $table->text('lost_reason')->nullable();
            $table->date('expected_start_date')->nullable();
            $table->integer('score')->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('next_follow_up_at', 3)->nullable();
            $table->dateTime('last_contacted_at', 3)->nullable();
            $table->dateTime('converted_at', 3)->nullable();
            $table->uuid('created_by_id')->nullable();
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->unique(['tenant_id', 'lead_no'], 'leads_tenant_id_lead_no_unique');
            $table->index(['tenant_id', 'stage_id'], 'leads_tenant_id_stage_id_index');
            $table->index(['tenant_id', 'status', 'created_at'], 'leads_tenant_id_status_created_at_index');
            $table->index(['tenant_id', 'assigned_to_id', 'next_follow_up_at'], 'leads_tenant_id_assigned_to_id_next_follow_up_at_index');
            $table->index(['tenant_id', 'phone_normalized'], 'leads_tenant_id_phone_normalized_index');
            $table->index(['tenant_id', 'email'], 'leads_tenant_id_email_index');
            $table->index(['tenant_id', 'source_id'], 'leads_tenant_id_source_id_index');
        });

        Schema::create('lead_children', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('lead_id');
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->enum('gender', ['MALE', 'FEMALE'])->nullable();
            $table->uuid('program_id')->nullable();
            $table->string('current_school')->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'lead_id'], 'lead_children_tenant_id_lead_id_index');
        });

        Schema::create('lead_activities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('lead_id');
            $table->enum('type', ['CALL', 'EMAIL', 'SMS', 'WHATSAPP', 'VISIT', 'MEETING', 'NOTE', 'STAGE_CHANGE', 'ASSIGNMENT']);
            $table->string('direction')->nullable()->comment('inbound / outbound');
            $table->string('subject')->nullable();
            $table->text('body')->nullable();
            $table->text('outcome')->nullable();
            $table->uuid('from_stage_id')->nullable();
            $table->uuid('to_stage_id')->nullable();
            $table->json('metadata')->nullable();
            $table->uuid('actor_id')->nullable();
            $table->dateTime('occurred_at', 3)->useCurrent();
            $table->datetimes(3);
            $table->index(['tenant_id', 'lead_id', 'occurred_at'], 'lead_activities_tenant_id_lead_id_occurred_at_index');
        });

        Schema::create('follow_ups', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('lead_id');
            $table->uuid('assigned_to_id');
            $table->dateTime('due_at', 3);
            $table->enum('type', ['CALL', 'EMAIL', 'SMS', 'WHATSAPP', 'VISIT', 'MEETING', 'NOTE', 'STAGE_CHANGE', 'ASSIGNMENT'])->default('CALL');
            $table->text('purpose')->nullable();
            $table->enum('status', ['PENDING', 'DONE', 'MISSED', 'CANCELLED'])->default('PENDING');
            $table->dateTime('remind_at', 3)->nullable();
            $table->dateTime('reminder_sent_at', 3)->nullable();
            $table->dateTime('completed_at', 3)->nullable();
            $table->text('outcome')->nullable();
            $table->uuid('created_by_id')->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'assigned_to_id', 'status', 'due_at'], 'follow_ups_tenant_id_assigned_to_id_status_due_at_index');
            $table->index(['tenant_id', 'lead_id'], 'follow_ups_tenant_id_lead_id_index');
            $table->index(['status', 'remind_at'], 'follow_ups_status_remind_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_ups');
        Schema::dropIfExists('lead_activities');
        Schema::dropIfExists('lead_children');
        Schema::dropIfExists('leads');
        Schema::dropIfExists('enquiry_forms');
        Schema::dropIfExists('pipeline_stages');
        Schema::dropIfExists('lead_sources');
    }
};
