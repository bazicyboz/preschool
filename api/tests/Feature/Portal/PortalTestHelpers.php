<?php

use App\Modules\Iam\Models\User;
use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Enrollment;
use App\Modules\Students\Models\Family;
use App\Modules\Students\Models\Student;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Gives the mother of schoolSetup() a parent login through the real endpoint and returns that user. */
function giveMotherPortalAccess(object $test, object $s, User $admin): User
{
    $userId = $test->actingAsUser($admin)->postJson("/api/v1/guardians/{$s->mother->id}/portal-access")->assertCreated()->json('data.user_id');
    $user = TenantContext::current()->withoutTenancy(fn () => User::query()->findOrFail($userId));
    $user->forceFill(['status' => 'ACTIVE'])->save();

    return $user;
}

/** An issued invoice for the family, written directly. */
function issuedInvoice(object $test, object $s, string $amount = '1500.00', string $status = 'ISSUED'): string
{
    $studentId = $s->childA->id;
    $id = (string) Str::uuid();
    DB::table('invoices')->insert([
        'id' => $id, 'tenant_id' => $test->tenant->id, 'school_id' => $test->school->id, 'family_id' => $s->family->id, 'student_id' => $studentId,
        'invoice_no' => 'INV-'.Str::random(6), 'issue_date' => '2026-09-01', 'due_date' => '2026-09-15', 'status' => $status,
        'subtotal' => $amount, 'discount_total' => '0.00', 'tax_total' => '0.00', 'total' => $amount, 'amount_paid' => '0.00', 'balance_due' => $amount, 'currency' => 'AED',
    ]);

    return $id;
}

/** Another family in the same school with one child in class B, and a teacher for class B. */
function otherFamily(object $test, object $s): object
{
    $t = ['tenant_id' => $test->tenant->id];
    $family = Family::query()->forceCreate($t + ['family_no' => 'FAM-'.Str::random(5), 'name' => 'Other family']);
    $child = Student::query()->forceCreate($t + ['school_id' => $test->school->id, 'family_id' => $family->id, 'student_no' => 'STU-'.Str::random(6), 'first_name_en' => 'Noor', 'date_of_birth' => '2022-05-01', 'gender' => 'FEMALE', 'admission_date' => '2026-08-31', 'status' => 'ACTIVE']);
    Enrollment::query()->forceCreate($t + ['student_id' => $child->id, 'academic_year_id' => $s->year->id, 'class_section_id' => $s->classB->id, 'start_date' => '2026-08-31', 'status' => 'ACTIVE']);
    $teacherUser = $test->userWithRole($test->tenant, 'teacher', $test->school->id);
    $teacher = Staff::factory()->create($t + ['school_id' => $test->school->id, 'user_id' => $teacherUser->id]);
    $s->classB->teachers()->forceCreate($t + ['class_section_id' => $s->classB->id, 'staff_id' => $teacher->id, 'role' => 'LEAD']);

    return (object) ['family' => $family, 'childA' => $child, 'teacherUser' => $teacherUser];
}
