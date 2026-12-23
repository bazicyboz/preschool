<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Platform & tenancy: tenants, schools, academic_years, terms, holidays, settings, number_sequences */
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('slug');
            $table->string('legal_name')->nullable();
            $table->string('trn')->nullable()->comment('UAE VAT tax registration number');
            $table->enum('status', ['TRIAL', 'ACTIVE', 'SUSPENDED', 'CANCELLED'])->default('TRIAL');
            $table->enum('default_locale', ['en', 'ar'])->default('en');
            $table->char('default_currency', 3)->default('AED');
            $table->string('timezone')->default('Asia/Dubai');
            $table->char('country', 2)->default('AE');
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->unique('slug', 'tenants_slug_unique');
        });

        Schema::create('schools', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('code');
            $table->string('name_en');
            $table->string('name_ar')->nullable();
            $table->string('emirate')->nullable()->comment('DXB, AUH, SHJ, AJM, UAQ, RAK, FUJ');
            $table->string('regulator')->nullable()->comment('KHDA, ADEK, MOE');
            $table->string('license_no')->nullable();
            $table->string('address_line')->nullable();
            $table->string('city')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->integer('capacity')->nullable();
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->unique(['tenant_id', 'code'], 'schools_tenant_id_code_unique');
            $table->index(['tenant_id'], 'schools_tenant_id_index');
        });

        Schema::create('academic_years', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('name')->comment('e.g. 2026-2027');
            $table->date('start_date');
            $table->date('end_date');
            $table->boolean('is_current')->default(false);
            $table->datetimes(3);
            $table->unique(['tenant_id', 'name'], 'academic_years_tenant_id_name_unique');
            $table->index(['tenant_id', 'is_current'], 'academic_years_tenant_id_is_current_index');
        });

        Schema::create('terms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('academic_year_id');
            $table->string('name')->comment('Term 1, Term 2, Term 3');
            $table->integer('sequence');
            $table->date('start_date');
            $table->date('end_date');
            $table->datetimes(3);
            $table->unique(['academic_year_id', 'sequence'], 'terms_academic_year_id_sequence_unique');
            $table->index(['tenant_id'], 'terms_tenant_id_index');
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id')->nullable();
            $table->string('name');
            $table->date('start_date');
            $table->date('end_date');
            $table->datetimes(3);
            $table->index(['tenant_id', 'start_date'], 'holidays_tenant_id_start_date_index');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id')->nullable();
            $table->string('key')->comment('e.g. finance.invoice_due_days, attendance.cutoff_time');
            $table->json('value');
            $table->datetimes(3);
            $table->index(['tenant_id', 'key'], 'settings_tenant_id_key_index');
        });

        Schema::create('number_sequences', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('name')->comment('invoice, receipt, admission, student, refund');
            $table->string('prefix')->comment('e.g. INV-2026-');
            $table->integer('next_value')->default(1);
            $table->integer('padding')->default(5);
            $table->datetimes(3);
            $table->unique(['tenant_id', 'name'], 'number_sequences_tenant_id_name_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('number_sequences');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('holidays');
        Schema::dropIfExists('terms');
        Schema::dropIfExists('academic_years');
        Schema::dropIfExists('schools');
        Schema::dropIfExists('tenants');
    }
};
