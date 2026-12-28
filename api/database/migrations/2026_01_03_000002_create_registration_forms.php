<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Public registration form: parents fill it in on the web, and each
     * submission becomes a submitted admission application.
     */
    public function up(): void
    {
        Schema::create('registration_forms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id');
            $table->uuid('academic_year_id');
            $table->string('public_key', 40)->comment('in the public link: /register?form=KEY');
            $table->string('intro_en', 1000)->nullable();
            $table->string('intro_ar', 1000)->nullable();
            $table->boolean('is_active')->default(true);
            $table->datetimes(3);
            $table->unique('public_key', 'registration_forms_public_key_unique');
            $table->index(['tenant_id', 'school_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('school_id')->references('id')->on('schools')->cascadeOnDelete();
            $table->foreign('academic_year_id')->references('id')->on('academic_years')->cascadeOnDelete();
        });

        Schema::table('admission_applications', function (Blueprint $table) {
            $table->string('source', 30)->nullable()->after('assigned_to_id')->comment('ONLINE_FORM when sent from the public registration form');
            $table->uuid('registration_form_id')->nullable()->after('source');
            $table->text('emirates_id_encrypted')->nullable()->after('registration_form_id');
            $table->char('emirates_id_last_4', 4)->nullable()->after('emirates_id_encrypted');
            $table->text('passport_encrypted')->nullable()->after('emirates_id_last_4');
            $table->index(['tenant_id', 'source']);
            $table->foreign('registration_form_id')->references('id')->on('registration_forms')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('admission_applications', function (Blueprint $table) {
            $table->dropForeign(['registration_form_id']);
            $table->dropIndex(['tenant_id', 'source']);
            $table->dropColumn(['source', 'registration_form_id', 'emirates_id_encrypted', 'emirates_id_last_4', 'passport_encrypted']);
        });
        Schema::dropIfExists('registration_forms');
    }
};
