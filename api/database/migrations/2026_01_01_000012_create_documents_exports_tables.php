<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Documents & exports: documents, export_jobs */
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->enum('owner_type', ['STUDENT', 'GUARDIAN', 'STAFF', 'APPLICATION', 'LEAD', 'INVOICE', 'TENANT']);
            $table->uuid('owner_id');
            $table->string('category')->comment('birth_certificate, passport, emirates_id, vaccination, photo, medical_report, transfer_certificate, contract');
            $table->string('file_name');
            $table->string('mime_type');
            $table->integer('size_bytes');
            $table->string('storage_key')->comment('s3 object key');
            $table->string('checksum_sha_256');
            $table->boolean('is_sensitive')->default(false);
            $table->string('scan_status')->default('pending')->comment('pending, clean, infected');
            $table->date('expires_on')->nullable()->comment('e.g. passport / visa expiry');
            $table->date('retain_until')->nullable();
            $table->uuid('verified_by_id')->nullable();
            $table->dateTime('verified_at', 3)->nullable();
            $table->uuid('uploaded_by_id')->nullable();
            $table->datetimes(3);
            $table->softDeletesDatetime('deleted_at', 3);
            $table->unique('storage_key', 'documents_storage_key_unique');
            $table->index(['tenant_id', 'owner_type', 'owner_id'], 'documents_tenant_id_owner_type_owner_id_index');
            $table->index(['tenant_id', 'category'], 'documents_tenant_id_category_index');
            $table->index(['tenant_id', 'expires_on'], 'documents_tenant_id_expires_on_index');
        });

        Schema::create('export_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('requested_by_id');
            $table->string('report')->comment('e.g. finance.outstanding, crm.conversion');
            $table->string('format')->comment('xlsx, pdf, csv');
            $table->json('filters')->nullable();
            $table->enum('status', ['QUEUED', 'RUNNING', 'DONE', 'FAILED', 'EXPIRED'])->default('QUEUED');
            $table->string('storage_key')->nullable();
            $table->integer('row_count')->nullable();
            $table->text('error')->nullable();
            $table->dateTime('expires_at', 3)->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'requested_by_id', 'created_at'], 'export_jobs_tenant_id_requested_by_id_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('export_jobs');
        Schema::dropIfExists('documents');
    }
};
