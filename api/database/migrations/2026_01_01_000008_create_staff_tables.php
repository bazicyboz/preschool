<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Staff: departments, staff, leave_types, leave_requests */
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('name');
            $table->datetimes(3);
            $table->unique(['tenant_id', 'name'], 'departments_tenant_id_name_unique');
        });

        Schema::create('staff', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->uuid('user_id')->nullable();
            $table->uuid('department_id')->nullable();
            $table->string('employee_no');
            $table->string('first_name_en');
            $table->string('last_name_en')->nullable();
            $table->string('first_name_ar')->nullable();
            $table->string('last_name_ar')->nullable();
            $table->string('designation')->comment('Teacher, Teaching Assistant, Nurse, Driver, Bus Supervisor, Accountant');
            $table->enum('gender', ['MALE', 'FEMALE'])->nullable();
            $table->date('date_of_birth')->nullable();
            $table->char('nationality', 2)->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->text('emirates_id_encrypted')->nullable();
            $table->char('emirates_id_last_4', 4)->nullable();
            $table->date('visa_expiry')->nullable();
            $table->string('teaching_license_no')->nullable();
            $table->date('license_expiry')->nullable();
            $table->date('driving_license_expiry')->nullable();
            $table->enum('employment_type', ['FULL_TIME', 'PART_TIME', 'CONTRACT'])->default('FULL_TIME');
            $table->date('join_date');
            $table->date('leave_date')->nullable();
            $table->enum('status', ['ACTIVE', 'ON_LEAVE', 'RESIGNED', 'TERMINATED'])->default('ACTIVE');
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->unique('user_id', 'staff_user_id_unique');
            $table->unique(['tenant_id', 'employee_no'], 'staff_tenant_id_employee_no_unique');
            $table->index(['tenant_id', 'school_id', 'status'], 'staff_tenant_id_school_id_status_index');
        });

        Schema::create('leave_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('name')->comment('Annual, Sick, Maternity, Unpaid');
            $table->integer('days_per_year')->nullable();
            $table->boolean('is_paid')->default(true);
            $table->datetimes(3);
            $table->unique(['tenant_id', 'name'], 'leave_types_tenant_id_name_unique');
        });

        Schema::create('leave_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('staff_id');
            $table->uuid('leave_type_id');
            $table->date('start_date');
            $table->date('end_date');
            $table->decimal('days', 5, 1);
            $table->text('reason')->nullable();
            $table->enum('status', ['PENDING', 'APPROVED', 'REJECTED', 'CANCELLED'])->default('PENDING');
            $table->uuid('approved_by_id')->nullable();
            $table->dateTime('decided_at', 3)->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'staff_id', 'start_date'], 'leave_requests_tenant_id_staff_id_start_date_index');
            $table->index(['tenant_id', 'status'], 'leave_requests_tenant_id_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
        Schema::dropIfExists('leave_types');
        Schema::dropIfExists('staff');
        Schema::dropIfExists('departments');
    }
};
