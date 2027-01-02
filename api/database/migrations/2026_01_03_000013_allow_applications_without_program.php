<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* An application can wait without a program, for example after programs are set up again; staff pick one when they approve it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admission_applications', function (Blueprint $table) {
            $table->uuid('program_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('admission_applications', function (Blueprint $table) {
            $table->uuid('program_id')->nullable(false)->change();
        });
    }
};
