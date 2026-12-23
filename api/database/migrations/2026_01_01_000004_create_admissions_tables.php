<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Admissions: admission_applications, application_status_history, admission_assessments */
    public function up(): void
    {
        Schema::create('admission_applications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->string('application_no');
            $table->uuid('lead_id')->nullable();
            $table->uuid('lead_child_id')->nullable();
            $table->uuid('family_id')->nullable();
            $table->uuid('academic_year_id');
            $table->uuid('program_id');
            $table->string('child_first_name_en');
            $table->string('child_last_name_en')->nullable();
            $table->string('child_first_name_ar')->nullable();
            $table->string('child_last_name_ar')->nullable();
            $table->date('date_of_birth');
            $table->enum('gender', ['MALE', 'FEMALE']);
            $table->char('nationality', 2)->nullable();
            $table->date('preferred_start_date')->nullable();
            $table->enum('status', ['DRAFT', 'SUBMITTED', 'UNDER_REVIEW', 'ASSESSMENT_SCHEDULED', 'OFFERED', 'ACCEPTED', 'WAITLISTED', 'REJECTED', 'WITHDRAWN', 'ENROLLED'])->default('DRAFT');
            $table->dateTime('submitted_at', 3)->nullable();
            $table->dateTime('decision_at', 3)->nullable();
            $table->uuid('decision_by_id')->nullable();
            $table->dateTime('offer_expires_at', 3)->nullable();
            $table->uuid('registration_fee_invoice_id')->nullable();
            $table->uuid('student_id')->nullable()->comment('set when enrolled');
            $table->json('form_data')->nullable()->comment('extra answers configured per school');
            $table->text('rejection_reason')->nullable();
            $table->uuid('assigned_to_id')->nullable();
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->unique('student_id', 'admission_applications_student_id_unique');
            $table->unique(['tenant_id', 'application_no'], 'admission_applications_tenant_id_application_no_unique');
            $table->index(['tenant_id', 'school_id', 'status'], 'admission_applications_tenant_id_school_id_status_index');
            $table->index(['tenant_id', 'academic_year_id', 'program_id'], 'admission_applications_index_11826909');
            $table->index(['tenant_id', 'lead_id'], 'admission_applications_tenant_id_lead_id_index');
        });

        Schema::create('application_status_history', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('application_id');
            $table->enum('from_status', ['DRAFT', 'SUBMITTED', 'UNDER_REVIEW', 'ASSESSMENT_SCHEDULED', 'OFFERED', 'ACCEPTED', 'WAITLISTED', 'REJECTED', 'WITHDRAWN', 'ENROLLED'])->nullable();
            $table->enum('to_status', ['DRAFT', 'SUBMITTED', 'UNDER_REVIEW', 'ASSESSMENT_SCHEDULED', 'OFFERED', 'ACCEPTED', 'WAITLISTED', 'REJECTED', 'WITHDRAWN', 'ENROLLED']);
            $table->text('note')->nullable();
            $table->uuid('changed_by_id')->nullable();
            $table->dateTime('created_at', 3)->useCurrent();
            $table->index(['tenant_id', 'application_id', 'created_at'], 'application_status_history_index_3ecf7f35');
        });

        Schema::create('admission_assessments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('application_id');
            $table->dateTime('scheduled_at', 3);
            $table->uuid('assessor_id')->nullable();
            $table->enum('result', ['PENDING', 'RECOMMENDED', 'NOT_RECOMMENDED', 'NO_SHOW'])->default('PENDING');
            $table->text('notes')->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'scheduled_at'], 'admission_assessments_tenant_id_scheduled_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admission_assessments');
        Schema::dropIfExists('application_status_history');
        Schema::dropIfExists('admission_applications');
    }
};
