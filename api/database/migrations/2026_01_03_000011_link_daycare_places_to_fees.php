<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A child can be in a class and in daycare on top. The daycare place can carry
 * the child's own daycare fee (set on their Fees tab), in place of the
 * package price, and knows the child also has a class, so class days are not
 * counted as extra daycare days.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('daycare_enrolments', function (Blueprint $table) {
            $table->uuid('student_service_id')->nullable()->after('application_id')->comment('the child\'s DAYCARE fee; when set it is billed in place of the package price');
            $table->boolean('with_class')->default(false)->after('student_service_id')->comment('the child is also in a class of their own');
            $table->foreign('student_service_id')->references('id')->on('student_services')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('daycare_enrolments', function (Blueprint $table) {
            $table->dropForeign(['student_service_id']);
            $table->dropColumn(['student_service_id', 'with_class']);
        });
    }
};
