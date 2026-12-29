<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fees for each service a child can join (a class's school fee, a daycare
 * package, a bus route), monthly and/or yearly, and each child's own
 * services with the amount they pay and any fee exemption.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_fees', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->uuid('academic_year_id');
            $table->enum('service', ['CLASS', 'DAYCARE', 'TRANSPORT']);
            $table->uuid('ref_id')->comment('program, daycare package or transport route');
            $table->decimal('monthly', 12, 2)->nullable();
            $table->decimal('yearly', 12, 2)->nullable();
            $table->datetimes(3);
            $table->unique(['school_id', 'academic_year_id', 'service', 'ref_id']);
            $table->index(['tenant_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });

        Schema::create('student_services', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_id');
            $table->uuid('academic_year_id');
            $table->enum('service', ['CLASS', 'DAYCARE', 'TRANSPORT']);
            $table->uuid('ref_id')->nullable()->comment('program, daycare package or transport route, when known');
            $table->enum('plan', ['MONTHLY', 'YEARLY'])->default('MONTHLY');
            $table->decimal('amount', 12, 2)->comment('what this child pays each month or year, before any exemption');
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->enum('exemption', ['NONE', 'FULL', 'PERCENT', 'FIXED'])->default('NONE');
            $table->decimal('exemption_value', 12, 2)->nullable()->comment('percent, or AED off each bill');
            $table->string('exemption_reason', 200)->nullable();
            $table->date('exemption_from')->nullable();
            $table->date('exemption_to')->nullable();
            $table->string('note', 200)->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'student_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('student_id')->references('id')->on('students')->cascadeOnDelete();
        });

        Schema::create('student_service_bills', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_service_id');
            $table->string('period', 7)->comment('YYYY-MM for monthly, YYYY for yearly');
            $table->uuid('invoice_id')->nullable()->comment('NULL when fully exempt');
            $table->datetimes(3);
            $table->unique(['student_service_id', 'period']);
            $table->foreign('student_service_id')->references('id')->on('student_services')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_service_bills');
        Schema::dropIfExists('student_services');
        Schema::dropIfExists('service_fees');
    }
};
