<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Identity & access: users, roles, permissions, role_permissions, user_roles, refresh_tokens, otp_codes, auth_tokens, audit_logs, consents, retention_policies, data_requests */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->nullable()->comment('NULL only for platform Super Admins');
            $table->string('email')->nullable();
            $table->string('phone')->nullable()->comment('E.164, e.g. +9715XXXXXXXX');
            $table->string('password_hash')->nullable();
            $table->string('first_name');
            $table->string('last_name')->nullable();
            $table->enum('preferred_locale', ['en', 'ar'])->default('en');
            $table->enum('status', ['INVITED', 'ACTIVE', 'SUSPENDED', 'DISABLED'])->default('INVITED');
            $table->boolean('is_platform_admin')->default(false);
            $table->boolean('two_factor_enabled')->default(false);
            $table->dateTime('email_verified_at', 3)->nullable();
            $table->dateTime('phone_verified_at', 3)->nullable();
            $table->dateTime('last_login_at', 3)->nullable();
            $table->integer('failed_login_count')->default(0);
            $table->dateTime('locked_until', 3)->nullable();
            $table->uuid('avatar_document_id')->nullable();
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->index(['tenant_id', 'email'], 'users_tenant_id_email_index');
            $table->index(['tenant_id', 'phone'], 'users_tenant_id_phone_index');
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->nullable()->comment('NULL = system template role');
            $table->string('key')->comment('super_admin, school_admin, principal, admission_officer, accountant, teacher, receptionist, parent, driver');
            $table->string('name_en');
            $table->string('name_ar')->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_system')->default(false);
            $table->datetimes(3);
        });

        Schema::create('permissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('key')->comment('module.resource.action, e.g. finance.invoice.create');
            $table->string('module');
            $table->text('description')->nullable();
            $table->boolean('is_sensitive')->default(false)->comment('medical, safeguarding, ID numbers');
            $table->datetimes(3);
            $table->unique('key', 'permissions_key_unique');
            $table->index(['module'], 'permissions_module_index');
        });

        Schema::create('role_permissions', function (Blueprint $table) {
            $table->uuid('role_id');
            $table->uuid('permission_id');
            $table->dateTime('created_at', 3)->useCurrent();
            $table->primary(['role_id', 'permission_id'], 'role_permissions_role_id_permission_id_primary');
            $table->index(['permission_id'], 'role_permissions_permission_id_index');
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->nullable();
            $table->uuid('user_id');
            $table->uuid('role_id');
            $table->uuid('school_id')->nullable()->comment('NULL = all schools in tenant');
            $table->datetimes(3);
            $table->index(['tenant_id'], 'user_roles_tenant_id_index');
            $table->index(['role_id'], 'user_roles_role_id_index');
        });

        Schema::create('refresh_tokens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->uuid('family_id');
            $table->string('token_hash');
            $table->text('user_agent')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->dateTime('expires_at', 3);
            $table->dateTime('revoked_at', 3)->nullable();
            $table->uuid('replaced_by')->nullable();
            $table->datetimes(3);
            $table->unique('token_hash', 'refresh_tokens_token_hash_unique');
            $table->index(['user_id'], 'refresh_tokens_user_id_index');
            $table->index(['family_id'], 'refresh_tokens_family_id_index');
        });

        Schema::create('otp_codes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id')->nullable();
            $table->string('destination')->comment('phone (E.164) or email');
            $table->enum('channel', ['EMAIL', 'SMS', 'WHATSAPP', 'IN_APP', 'PUSH']);
            $table->enum('purpose', ['LOGIN', 'VERIFY_PHONE', 'VERIFY_EMAIL', 'TWO_FACTOR']);
            $table->string('code_hash');
            $table->integer('attempts')->default(0);
            $table->integer('max_attempts')->default(5);
            $table->dateTime('expires_at', 3);
            $table->dateTime('consumed_at', 3)->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->datetimes(3);
            $table->index(['destination', 'purpose', 'created_at'], 'otp_codes_destination_purpose_created_at_index');
        });

        Schema::create('auth_tokens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('user_id');
            $table->enum('type', ['INVITE', 'PASSWORD_RESET', 'EMAIL_VERIFY']);
            $table->string('token_hash');
            $table->dateTime('expires_at', 3);
            $table->dateTime('consumed_at', 3)->nullable();
            $table->datetimes(3);
            $table->unique('token_hash', 'auth_tokens_token_hash_unique');
            $table->index(['user_id', 'type'], 'auth_tokens_user_id_type_index');
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('tenant_id')->nullable();
            $table->uuid('actor_user_id')->nullable();
            $table->enum('action', ['CREATE', 'UPDATE', 'DELETE', 'RESTORE', 'LOGIN', 'LOGIN_FAILED', 'LOGOUT', 'EXPORT', 'VIEW_SENSITIVE', 'PERMISSION_CHANGE', 'IMPERSONATE']);
            $table->string('entity_type')->comment('e.g. Student, Invoice');
            $table->string('entity_id')->nullable();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->string('request_id')->nullable();
            $table->dateTime('created_at', 3)->useCurrent();
            $table->index(['tenant_id', 'entity_type', 'entity_id'], 'audit_logs_tenant_id_entity_type_entity_id_index');
            $table->index(['tenant_id', 'actor_user_id', 'created_at'], 'audit_logs_tenant_id_actor_user_id_created_at_index');
            $table->index(['tenant_id', 'created_at'], 'audit_logs_tenant_id_created_at_index');
        });

        Schema::create('consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->enum('type', ['DATA_PROCESSING', 'MARKETING', 'PHOTO_MEDIA', 'MEDICAL_EMERGENCY', 'TRANSPORT']);
            $table->uuid('lead_id')->nullable();
            $table->uuid('guardian_id')->nullable();
            $table->uuid('student_id')->nullable();
            $table->boolean('granted');
            $table->string('text_version')->comment('version of the consent wording shown');
            $table->string('source')->comment('web_form, portal, paper, staff');
            $table->ipAddress('ip_address')->nullable();
            $table->uuid('recorded_by_id')->nullable();
            $table->dateTime('granted_at', 3)->useCurrent();
            $table->dateTime('withdrawn_at', 3)->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'guardian_id'], 'consents_tenant_id_guardian_id_index');
            $table->index(['tenant_id', 'lead_id'], 'consents_tenant_id_lead_id_index');
        });

        Schema::create('retention_policies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('category')->comment('lost_leads, withdrawn_students, documents, audit_logs, otp_codes');
            $table->integer('retain_days');
            $table->enum('action', ['ANONYMIZE', 'DELETE'])->default('ANONYMIZE');
            $table->boolean('is_active')->default(true);
            $table->dateTime('last_run_at', 3)->nullable();
            $table->datetimes(3);
            $table->unique(['tenant_id', 'category'], 'retention_policies_tenant_id_category_unique');
        });

        Schema::create('data_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('guardian_id')->nullable();
            $table->enum('type', ['ACCESS', 'CORRECTION', 'ERASURE', 'RESTRICTION']);
            $table->enum('status', ['OPEN', 'IN_PROGRESS', 'COMPLETED', 'REJECTED'])->default('OPEN');
            $table->text('details')->nullable();
            $table->dateTime('due_at', 3);
            $table->uuid('handled_by_id')->nullable();
            $table->text('resolution_note')->nullable();
            $table->dateTime('completed_at', 3)->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'status'], 'data_requests_tenant_id_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('data_requests');
        Schema::dropIfExists('retention_policies');
        Schema::dropIfExists('consents');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('auth_tokens');
        Schema::dropIfExists('otp_codes');
        Schema::dropIfExists('refresh_tokens');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('users');
    }
};
