<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What the child is enrolling in: any of CLASS, DAYCARE and TRANSPORT, chosen by staff. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admission_applications', function (Blueprint $table) {
            $table->json('enrol_services')->nullable()->after('enrol_route')->comment('CLASS, DAYCARE and/or TRANSPORT');
        });
        DB::table('admission_applications')->whereNotNull('enrol_route')->orderBy('id')->each(function ($row) {
            DB::table('admission_applications')->where('id', $row->id)->update(['enrol_services' => json_encode([$row->enrol_route])]);
        });
    }

    public function down(): void
    {
        Schema::table('admission_applications', function (Blueprint $table) {
            $table->dropColumn('enrol_services');
        });
    }
};
