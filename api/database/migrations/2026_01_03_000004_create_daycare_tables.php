<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daycare enrolment: packages with prices, a child's place in a room on
 * chosen weekdays, drop-in visits, and the invoices each enrolment produces.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('daycare_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->decimal('registration_fee', 12, 2)->default(0);
            $table->decimal('deposit', 12, 2)->default(0);
            $table->decimal('late_pickup_fee', 12, 2)->default(0)->comment('charged per started block after the usual pick-up time');
            $table->unsignedSmallInteger('late_pickup_block_minutes')->default(15);
            $table->unsignedSmallInteger('late_pickup_grace_minutes')->default(5);
            $table->decimal('extra_day_fee', 12, 2)->default(0)->comment('a day attended outside a part-week package');
            $table->unsignedSmallInteger('invoice_due_days')->default(7);
            $table->datetimes(3);
            $table->unique(['tenant_id', 'school_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('school_id')->references('id')->on('schools')->cascadeOnDelete();
        });

        Schema::create('daycare_packages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->string('name_en', 100);
            $table->string('name_ar', 100)->nullable();
            $table->enum('billing', ['MONTHLY', 'PER_DAY', 'PER_HOUR']);
            $table->unsignedTinyInteger('days_per_week')->nullable()->comment('MONTHLY only: 5 = every weekday, fewer = parent picks the days');
            $table->time('start_time');
            $table->time('end_time');
            $table->decimal('price', 12, 2);
            $table->unsignedTinyInteger('min_hours')->nullable()->comment('PER_HOUR only');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sequence')->default(0);
            $table->datetimes(3);
            $table->index(['tenant_id', 'school_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('school_id')->references('id')->on('schools')->cascadeOnDelete();
        });

        Schema::create('daycare_enrolments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->uuid('student_id');
            $table->uuid('package_id');
            $table->uuid('room_id');
            $table->uuid('application_id')->nullable();
            $table->json('weekdays')->comment('ISO weekdays, 1 = Monday');
            $table->time('drop_off')->nullable();
            $table->time('pick_up')->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->enum('status', ['ACTIVE', 'ENDED'])->default('ACTIVE');
            $table->uuid('created_by_id')->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'school_id', 'status']);
            $table->index(['room_id', 'status']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('school_id')->references('id')->on('schools')->cascadeOnDelete();
            $table->foreign('student_id')->references('id')->on('students')->cascadeOnDelete();
            $table->foreign('package_id')->references('id')->on('daycare_packages')->restrictOnDelete();
            $table->foreign('room_id')->references('id')->on('rooms')->restrictOnDelete();
            $table->foreign('application_id')->references('id')->on('admission_applications')->nullOnDelete();
            $table->foreign('created_by_id')->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('daycare_visits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('enrolment_id');
            $table->date('date');
            $table->decimal('hours', 4, 2)->nullable();
            $table->uuid('invoice_id')->nullable();
            $table->datetimes(3);
            $table->unique(['enrolment_id', 'date']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('enrolment_id')->references('id')->on('daycare_enrolments')->cascadeOnDelete();
            $table->foreign('invoice_id')->references('id')->on('invoices')->nullOnDelete();
        });

        Schema::create('daycare_invoices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('enrolment_id');
            $table->char('period', 7)->nullable()->comment('YYYY-MM for a monthly invoice, NULL for enrolment or visit invoices');
            $table->enum('kind', ['ENROLMENT', 'MONTHLY', 'VISIT']);
            $table->uuid('invoice_id');
            $table->datetimes(3);
            $table->unique(['enrolment_id', 'period']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('enrolment_id')->references('id')->on('daycare_enrolments')->cascadeOnDelete();
            $table->foreign('invoice_id')->references('id')->on('invoices')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daycare_invoices');
        Schema::dropIfExists('daycare_visits');
        Schema::dropIfExists('daycare_enrolments');
        Schema::dropIfExists('daycare_packages');
        Schema::dropIfExists('daycare_settings');
    }
};
