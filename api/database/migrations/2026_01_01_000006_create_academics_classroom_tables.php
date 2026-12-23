<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Academics & classroom: programs, class_sections, class_teachers, learning_areas, lesson_plans, activities, daily_logs */
    public function up(): void
    {
        Schema::create('programs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('code')->comment('NUR, FS1, FS2, KG1, KG2');
            $table->string('name_en');
            $table->string('name_ar')->nullable();
            $table->integer('min_age_months')->nullable();
            $table->integer('max_age_months')->nullable();
            $table->string('age_cutoff_date')->nullable()->comment('MM-DD used for age eligibility, e.g. 08-31');
            $table->integer('sequence')->default(0);
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->unique(['tenant_id', 'code'], 'programs_tenant_id_code_unique');
        });

        Schema::create('class_sections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->uuid('academic_year_id');
            $table->uuid('program_id');
            $table->string('name')->comment('e.g. FS1 Sunflowers');
            $table->string('room')->nullable();
            $table->integer('capacity');
            $table->string('session_type')->nullable()->comment('morning, full_day, after_school');
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->unique(['school_id', 'academic_year_id', 'name'], 'class_sections_school_id_academic_year_id_name_unique');
            $table->index(['tenant_id', 'school_id', 'academic_year_id'], 'class_sections_tenant_id_school_id_academic_year_id_index');
            $table->index(['tenant_id', 'program_id'], 'class_sections_tenant_id_program_id_index');
        });

        Schema::create('class_teachers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('class_section_id');
            $table->uuid('staff_id');
            $table->enum('role', ['LEAD', 'ASSISTANT', 'SUBJECT'])->default('LEAD');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->datetimes(3);
            $table->unique(['class_section_id', 'staff_id', 'role'], 'class_teachers_class_section_id_staff_id_role_unique');
            $table->index(['tenant_id', 'staff_id'], 'class_teachers_tenant_id_staff_id_index');
        });

        Schema::create('learning_areas', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('code')->comment('ENG, ARB, ISL, MATH, ART, PE, MUSIC');
            $table->string('name_en');
            $table->string('name_ar')->nullable();
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->unique(['tenant_id', 'code'], 'learning_areas_tenant_id_code_unique');
        });

        Schema::create('lesson_plans', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('class_section_id');
            $table->uuid('learning_area_id')->nullable();
            $table->date('week_start');
            $table->string('title');
            $table->text('objectives')->nullable();
            $table->json('content')->nullable()->comment('day-by-day plan');
            $table->text('resources')->nullable();
            $table->string('status')->default('draft')->comment('draft, submitted, approved');
            $table->uuid('author_id');
            $table->uuid('approved_by_id')->nullable();
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->index(['tenant_id', 'class_section_id', 'week_start'], 'lesson_plans_tenant_id_class_section_id_week_start_index');
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->uuid('class_section_id')->nullable()->comment('NULL = whole-school event');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('category')->nullable()->comment('circle_time, outdoor, art, field_trip, celebration');
            $table->dateTime('starts_at', 3);
            $table->dateTime('ends_at', 3)->nullable();
            $table->string('location')->nullable();
            $table->boolean('requires_consent')->default(false);
            $table->uuid('created_by_id')->nullable();
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->index(['tenant_id', 'school_id', 'starts_at'], 'activities_tenant_id_school_id_starts_at_index');
            $table->index(['tenant_id', 'class_section_id', 'starts_at'], 'activities_tenant_id_class_section_id_starts_at_index');
        });

        Schema::create('daily_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_id');
            $table->date('log_date');
            $table->string('mood')->nullable();
            $table->json('meals')->nullable()->comment('[{meal: "snack", eaten: "most"}]');
            $table->dateTime('nap_start', 3)->nullable();
            $table->dateTime('nap_end', 3)->nullable();
            $table->json('toileting')->nullable();
            $table->text('activities')->nullable();
            $table->text('teacher_note')->nullable();
            $table->json('photo_document_ids');
            $table->dateTime('published_at', 3)->nullable();
            $table->uuid('author_id');
            $table->datetimes(3);
            $table->unique(['student_id', 'log_date'], 'daily_logs_student_id_log_date_unique');
            $table->index(['tenant_id', 'log_date'], 'daily_logs_tenant_id_log_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_logs');
        Schema::dropIfExists('activities');
        Schema::dropIfExists('lesson_plans');
        Schema::dropIfExists('learning_areas');
        Schema::dropIfExists('class_teachers');
        Schema::dropIfExists('class_sections');
        Schema::dropIfExists('programs');
    }
};
