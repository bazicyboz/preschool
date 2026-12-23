<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Attendance: student_attendance, staff_attendance */
    public function up(): void
    {
        Schema::create('student_attendance', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_id');
            $table->uuid('class_section_id');
            $table->date('date');
            $table->enum('status', ['PRESENT', 'ABSENT', 'LATE', 'EXCUSED', 'HALF_DAY', 'ON_LEAVE']);
            $table->dateTime('check_in_at', 3)->nullable();
            $table->dateTime('check_out_at', 3)->nullable();
            $table->string('dropped_off_by')->nullable();
            $table->string('picked_up_by')->nullable()->comment('name of the authorised adult');
            $table->uuid('picked_up_by_guardian_id')->nullable();
            $table->string('absence_reason')->nullable();
            $table->dateTime('notified_parent_at', 3)->nullable();
            $table->uuid('marked_by_id')->nullable();
            $table->datetimes(3);
            $table->unique(['student_id', 'date'], 'student_attendance_student_id_date_unique');
            $table->index(['tenant_id', 'class_section_id', 'date'], 'student_attendance_tenant_id_class_section_id_date_index');
            $table->index(['tenant_id', 'date', 'status'], 'student_attendance_tenant_id_date_status_index');
        });

        Schema::create('staff_attendance', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('staff_id');
            $table->date('date');
            $table->enum('status', ['PRESENT', 'ABSENT', 'LATE', 'EXCUSED', 'HALF_DAY', 'ON_LEAVE']);
            $table->dateTime('check_in_at', 3)->nullable();
            $table->dateTime('check_out_at', 3)->nullable();
            $table->text('note')->nullable();
            $table->datetimes(3);
            $table->unique(['staff_id', 'date'], 'staff_attendance_staff_id_date_unique');
            $table->index(['tenant_id', 'date'], 'staff_attendance_tenant_id_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_attendance');
        Schema::dropIfExists('student_attendance');
    }
};
