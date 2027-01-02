<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* A child away on vacation: from the first day away until the day they come back. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_vacations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('student_id');
            $table->date('from_date')->comment('first day away');
            $table->date('return_date')->comment('first day back at school');
            $table->string('note', 255)->nullable();
            $table->uuid('created_by_id')->nullable();
            $table->datetimes(3);
            $table->index(['tenant_id', 'from_date', 'return_date']);
            $table->index(['student_id', 'from_date']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('student_id')->references('id')->on('students')->cascadeOnDelete();
            $table->foreign('created_by_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_vacations');
    }
};
