<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Daycare facility: rooms with staff-to-child ratios, staff in each room,
     * care entries (nappies, toilet, sleep checks), incident and accident
     * reports, safety checks and drills, repairs, and equipment servicing.
     */
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->uuid('class_section_id')->nullable()->comment('Children in this class count as being in the room');
            $table->string('name_en', 100);
            $table->string('name_ar', 100)->nullable();
            $table->string('age_group', 60)->nullable();
            $table->unsignedTinyInteger('children_per_staff')->comment('Ratio set by the school, e.g. 5 means 1:5');
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->index(['tenant_id', 'school_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('school_id')->references('id')->on('schools')->cascadeOnDelete();
            $table->foreign('class_section_id')->references('id')->on('class_sections')->nullOnDelete();
        });

        Schema::create('room_staff_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('room_id');
            $table->uuid('staff_id');
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->datetimes(3);
            $table->index(['room_id', 'ended_at']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('room_id')->references('id')->on('rooms')->cascadeOnDelete();
            $table->foreign('staff_id')->references('id')->on('staff')->cascadeOnDelete();
        });

        Schema::create('care_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_id');
            $table->uuid('room_id')->nullable();
            $table->enum('kind', ['NAPPY_WET', 'NAPPY_DIRTY', 'NAPPY_DRY', 'POTTY', 'SLEEP_START', 'SLEEP_END', 'SLEEP_CHECK', 'MEDICINE', 'OTHER']);
            $table->dateTime('occurred_at');
            $table->string('note', 500)->nullable();
            $table->uuid('recorded_by_id')->nullable();
            $table->datetimes(3);
            $table->index(['student_id', 'occurred_at']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('student_id')->references('id')->on('students')->cascadeOnDelete();
            $table->foreign('room_id')->references('id')->on('rooms')->nullOnDelete();
            $table->foreign('recorded_by_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('incidents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->uuid('student_id');
            $table->uuid('room_id')->nullable();
            $table->enum('kind', ['ACCIDENT', 'INCIDENT', 'ILLNESS']);
            $table->dateTime('occurred_at');
            $table->string('location', 150)->nullable();
            $table->text('description');
            $table->string('injury', 255)->nullable();
            $table->text('first_aid')->nullable();
            $table->string('witness', 150)->nullable();
            $table->uuid('reported_by_id')->nullable();
            $table->dateTime('parent_notified_at')->nullable();
            $table->string('parent_notified_how', 30)->nullable();
            $table->dateTime('parent_acknowledged_at')->nullable();
            $table->uuid('parent_acknowledged_by_id')->nullable();
            $table->uuid('reviewed_by_id')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->enum('status', ['OPEN', 'REVIEWED'])->default('OPEN');
            $table->datetimes(3);
            $table->index(['tenant_id', 'school_id', 'occurred_at']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('school_id')->references('id')->on('schools')->cascadeOnDelete();
            $table->foreign('student_id')->references('id')->on('students')->cascadeOnDelete();
            $table->foreign('room_id')->references('id')->on('rooms')->nullOnDelete();
            $table->foreign('reported_by_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('parent_acknowledged_by_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('reviewed_by_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('safety_checks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->uuid('room_id')->nullable();
            $table->enum('kind', ['OPENING', 'DRILL', 'CLEANING', 'INSPECTION']);
            $table->string('title', 150);
            $table->date('check_date');
            $table->json('items')->nullable()->comment('[{label, done}]');
            $table->enum('drill_type', ['FIRE', 'EVACUATION', 'LOCKDOWN', 'OTHER'])->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->unsignedSmallInteger('people_count')->nullable();
            $table->text('notes')->nullable();
            $table->uuid('done_by_id')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'school_id', 'check_date']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('school_id')->references('id')->on('schools')->cascadeOnDelete();
            $table->foreign('room_id')->references('id')->on('rooms')->nullOnDelete();
            $table->foreign('done_by_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('maintenance_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->uuid('room_id')->nullable();
            $table->string('title', 150);
            $table->text('details')->nullable();
            $table->enum('priority', ['LOW', 'MEDIUM', 'HIGH', 'URGENT'])->default('MEDIUM');
            $table->enum('status', ['REPORTED', 'IN_PROGRESS', 'FIXED'])->default('REPORTED');
            $table->uuid('reported_by_id')->nullable();
            $table->dateTime('fixed_at')->nullable();
            $table->string('resolution', 500)->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'school_id', 'status']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('school_id')->references('id')->on('schools')->cascadeOnDelete();
            $table->foreign('room_id')->references('id')->on('rooms')->nullOnDelete();
            $table->foreign('reported_by_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('equipment', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->uuid('room_id')->nullable();
            $table->string('name', 150);
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->date('last_service_on')->nullable();
            $table->date('next_service_on')->nullable();
            $table->enum('status', ['OK', 'NEEDS_SERVICE', 'OUT_OF_ORDER'])->default('OK');
            $table->string('notes', 500)->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'school_id', 'next_service_on']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('school_id')->references('id')->on('schools')->cascadeOnDelete();
            $table->foreign('room_id')->references('id')->on('rooms')->nullOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['equipment', 'maintenance_requests', 'safety_checks', 'incidents', 'care_entries', 'room_staff_sessions', 'rooms'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
