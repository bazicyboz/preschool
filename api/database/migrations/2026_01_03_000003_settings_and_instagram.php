<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nursery profile fields on the tenant, the channel an online registration
     * came from (such as Instagram), and Meta lead ads connections.
     */
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('name_ar')->nullable()->after('name');
            $table->string('logo_path')->nullable()->after('legal_name');
            $table->string('trade_licence_no', 60)->nullable()->after('trn');
            $table->string('phone', 30)->nullable()->after('trade_licence_no');
            $table->string('email')->nullable()->after('phone');
            $table->string('website')->nullable()->after('email');
            $table->string('address', 300)->nullable()->after('website');
        });

        Schema::table('admission_applications', function (Blueprint $table) {
            $table->string('channel', 30)->nullable()->after('source')->comment('where the parent found the form: instagram, facebook, whatsapp, website');
        });

        Schema::create('meta_lead_connections', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('school_id')->nullable();
            $table->string('page_id', 40)->comment('Facebook page linked to the Instagram account');
            $table->string('page_name')->nullable();
            $table->string('verify_token', 64);
            $table->text('app_secret_encrypted')->nullable();
            $table->text('page_access_token_encrypted')->nullable();
            $table->boolean('is_active')->default(true);
            $table->dateTime('last_lead_at', 3)->nullable();
            $table->string('last_error', 500)->nullable();
            $table->unsignedInteger('leads_received')->default(0);
            $table->datetimes(3);
            $table->unique('page_id', 'meta_lead_connections_page_id_unique');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('school_id')->references('id')->on('schools')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meta_lead_connections');
        Schema::table('admission_applications', fn (Blueprint $table) => $table->dropColumn('channel'));
        Schema::table('tenants', fn (Blueprint $table) => $table->dropColumn(['name_ar', 'logo_path', 'trade_licence_no', 'phone', 'email', 'website', 'address']));
    }
};
