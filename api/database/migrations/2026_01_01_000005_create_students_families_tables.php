<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Students & families: families, guardians, students, student_guardians, emergency_contacts, medical_profiles, allergies, enrollments, student_status_changes, development_domains, development_observations */
    public function up(): void
    {
        Schema::create('families', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('family_no');
            $table->string('name')->comment('e.g. "Al Mansoori family"');
            $table->string('address_line')->nullable();
            $table->string('area')->nullable();
            $table->string('city')->nullable();
            $table->string('emirate')->nullable();
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->unique(['tenant_id', 'family_no'], 'families_tenant_id_family_no_unique');
        });

        Schema::create('guardians', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('family_id')->nullable();
            $table->uuid('user_id')->nullable()->comment('portal login');
            $table->string('first_name_en');
            $table->string('last_name_en')->nullable();
            $table->string('first_name_ar')->nullable();
            $table->string('last_name_ar')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->comment('E.164');
            $table->string('alt_phone')->nullable();
            $table->char('nationality', 2)->nullable();
            $table->text('emirates_id_encrypted')->nullable()->comment('AES-256-GCM, never returned unmasked');
            $table->char('emirates_id_last_4', 4)->nullable();
            $table->string('occupation')->nullable();
            $table->string('employer')->nullable();
            $table->enum('preferred_locale', ['en', 'ar'])->default('en');
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->unique('user_id', 'guardians_user_id_unique');
            $table->index(['tenant_id', 'phone'], 'guardians_tenant_id_phone_index');
            $table->index(['tenant_id', 'email'], 'guardians_tenant_id_email_index');
            $table->index(['tenant_id', 'family_id'], 'guardians_tenant_id_family_id_index');
        });

        Schema::create('students', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->uuid('family_id')->nullable();
            $table->string('student_no');
            $table->string('first_name_en');
            $table->string('middle_name_en')->nullable();
            $table->string('last_name_en')->nullable();
            $table->string('first_name_ar')->nullable();
            $table->string('middle_name_ar')->nullable();
            $table->string('last_name_ar')->nullable();
            $table->string('preferred_name')->nullable();
            $table->date('date_of_birth');
            $table->enum('gender', ['MALE', 'FEMALE']);
            $table->char('nationality', 2)->nullable();
            $table->string('religion')->nullable();
            $table->text('emirates_id_encrypted')->nullable();
            $table->char('emirates_id_last_4', 4)->nullable();
            $table->text('passport_encrypted')->nullable();
            $table->uuid('photo_document_id')->nullable();
            $table->string('home_language')->nullable();
            $table->date('admission_date');
            $table->enum('status', ['ACTIVE', 'ON_HOLD', 'TRANSFERRED', 'WITHDRAWN', 'GRADUATED'])->default('ACTIVE');
            $table->date('left_date')->nullable();
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->unique(['tenant_id', 'student_no'], 'students_tenant_id_student_no_unique');
            $table->index(['tenant_id', 'school_id', 'status'], 'students_tenant_id_school_id_status_index');
            $table->index(['tenant_id', 'family_id'], 'students_tenant_id_family_id_index');
            $table->index(['tenant_id', 'last_name_en', 'first_name_en'], 'students_tenant_id_last_name_en_first_name_en_index');
        });

        Schema::create('student_guardians', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_id');
            $table->uuid('guardian_id');
            $table->enum('relation', ['MOTHER', 'FATHER', 'GUARDIAN', 'GRANDPARENT', 'SIBLING', 'OTHER']);
            $table->boolean('is_primary')->default(false);
            $table->boolean('is_billing_contact')->default(false);
            $table->boolean('can_pickup')->default(true);
            $table->boolean('has_custody')->default(true);
            $table->boolean('receives_notices')->default(true);
            $table->datetimes(3);
            $table->unique(['student_id', 'guardian_id'], 'student_guardians_student_id_guardian_id_unique');
            $table->index(['tenant_id', 'guardian_id'], 'student_guardians_tenant_id_guardian_id_index');
        });

        Schema::create('emergency_contacts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_id');
            $table->string('name');
            $table->string('relation');
            $table->string('phone');
            $table->string('alt_phone')->nullable();
            $table->boolean('can_pickup')->default(false);
            $table->integer('priority')->default(1);
            $table->datetimes(3);
            $table->index(['tenant_id', 'student_id'], 'emergency_contacts_tenant_id_student_id_index');
        });

        Schema::create('medical_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_id');
            $table->string('blood_group')->nullable();
            $table->text('conditions')->nullable();
            $table->text('medications')->nullable();
            $table->text('dietary_needs')->nullable();
            $table->text('special_needs')->nullable();
            $table->string('doctor_name')->nullable();
            $table->string('doctor_phone')->nullable();
            $table->string('insurance_provider')->nullable();
            $table->string('insurance_policy_no')->nullable();
            $table->boolean('vaccination_up_to_date')->nullable();
            $table->dateTime('last_reviewed_at', 3)->nullable();
            $table->datetimes(3);
            $table->unique('student_id', 'medical_profiles_student_id_unique');
            $table->index(['tenant_id'], 'medical_profiles_tenant_id_index');
        });

        Schema::create('allergies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_id');
            $table->string('allergen');
            $table->string('reaction')->nullable();
            $table->enum('severity', ['MILD', 'MODERATE', 'SEVERE', 'LIFE_THREATENING']);
            $table->text('action_plan')->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'student_id'], 'allergies_tenant_id_student_id_index');
        });

        Schema::create('enrollments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_id');
            $table->uuid('academic_year_id');
            $table->uuid('class_section_id');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->enum('status', ['ACTIVE', 'COMPLETED', 'TRANSFERRED', 'WITHDRAWN'])->default('ACTIVE');
            $table->datetimes(3);
            $table->index(['tenant_id', 'class_section_id', 'status'], 'enrollments_tenant_id_class_section_id_status_index');
            $table->index(['tenant_id', 'student_id', 'academic_year_id'], 'enrollments_tenant_id_student_id_academic_year_id_index');
        });

        Schema::create('student_status_changes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_id');
            $table->enum('type', ['CLASS_TRANSFER', 'SCHOOL_TRANSFER', 'WITHDRAWAL', 'READMISSION', 'HOLD', 'GRADUATION']);
            $table->date('effective_date');
            $table->uuid('from_section_id')->nullable();
            $table->uuid('to_section_id')->nullable();
            $table->uuid('from_school_id')->nullable();
            $table->uuid('to_school_id')->nullable();
            $table->string('destination_school')->nullable()->comment('for withdrawals to another institution');
            $table->text('reason')->nullable();
            $table->uuid('approved_by_id')->nullable();
            $table->dateTime('approved_at', 3)->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'student_id', 'effective_date'], 'student_status_changes_tenant_id_student_id_effective_date_index');
        });

        Schema::create('development_domains', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('key')->comment('communication_language, physical, psed, literacy, mathematics, understanding_world, expressive_arts');
            $table->string('name_en');
            $table->string('name_ar')->nullable();
            $table->integer('sequence')->default(0);
            $table->datetimes(3);
            $table->unique(['tenant_id', 'key'], 'development_domains_tenant_id_key_unique');
        });

        Schema::create('development_observations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_id');
            $table->uuid('domain_id');
            $table->uuid('term_id')->nullable();
            $table->date('observed_on');
            $table->string('milestone')->nullable();
            $table->enum('rating', ['EMERGING', 'DEVELOPING', 'SECURE', 'EXCEEDING'])->nullable();
            $table->text('note');
            $table->boolean('shared_with_parent')->default(false);
            $table->uuid('observer_id');
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->index(['tenant_id', 'student_id', 'observed_on'], 'development_observations_tenant_id_student_id_observed_on_index');
            $table->index(['tenant_id', 'domain_id'], 'development_observations_tenant_id_domain_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('development_observations');
        Schema::dropIfExists('development_domains');
        Schema::dropIfExists('student_status_changes');
        Schema::dropIfExists('enrollments');
        Schema::dropIfExists('allergies');
        Schema::dropIfExists('medical_profiles');
        Schema::dropIfExists('emergency_contacts');
        Schema::dropIfExists('student_guardians');
        Schema::dropIfExists('students');
        Schema::dropIfExists('guardians');
        Schema::dropIfExists('families');
    }
};
