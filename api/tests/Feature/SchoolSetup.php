<?php

use App\Modules\Academics\Models\ClassSection;
use App\Modules\Academics\Models\Program;
use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Enrollment;
use App\Modules\Students\Models\Family;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentGuardian;
use App\Modules\Tenancy\Models\AcademicYear;
use App\Modules\Tenancy\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Str;

/**
 * A school with a year, a program, two classes, a teacher who teaches class
 * A, and a family with one child in each class. Rows are written directly
 * (forceCreate with tenant_id) so tests do not depend on other endpoints.
 */
function schoolSetup(object $test, Tenant $tenant, School $school): object
{
    $t = ['tenant_id' => $tenant->id];
    $year = AcademicYear::factory()->create($t);
    $program = Program::factory()->create($t + ['code' => 'FS1-'.Str::random(3)]);
    $classA = ClassSection::factory()->create($t + ['school_id' => $school->id, 'academic_year_id' => $year->id, 'program_id' => $program->id, 'name' => 'FS1 A']);
    $classB = ClassSection::factory()->create($t + ['school_id' => $school->id, 'academic_year_id' => $year->id, 'program_id' => $program->id, 'name' => 'FS1 B']);

    $teacherUser = $test->userWithRole($tenant, 'teacher', $school->id);
    $teacher = Staff::factory()->create($t + ['school_id' => $school->id, 'user_id' => $teacherUser->id]);
    $classA->teachers()->forceCreate($t + ['class_section_id' => $classA->id, 'staff_id' => $teacher->id, 'role' => 'LEAD']);

    $family = Family::query()->forceCreate($t + ['family_no' => 'FAM-'.Str::random(5), 'name' => 'Al Nuaimi family']);
    $mother = Guardian::query()->forceCreate($t + ['family_id' => $family->id, 'first_name_en' => 'Amna', 'phone' => '+971501110000', 'email' => 'amna@example.com', 'preferred_locale' => 'ar']);
    $grandpa = Guardian::query()->forceCreate($t + ['family_id' => $family->id, 'first_name_en' => 'Saeed', 'phone' => '+971501110001']);

    $child = function (string $name, ClassSection $class) use ($t, $school, $family, $year, $mother, $grandpa) {
        $student = Student::query()->forceCreate($t + ['school_id' => $school->id, 'family_id' => $family->id, 'student_no' => 'STU-'.Str::random(6), 'first_name_en' => $name, 'date_of_birth' => '2022-04-01', 'gender' => 'FEMALE', 'admission_date' => '2026-08-31', 'status' => 'ACTIVE']);
        StudentGuardian::query()->forceCreate($t + ['student_id' => $student->id, 'guardian_id' => $mother->id, 'relation' => 'MOTHER', 'is_primary' => true, 'is_billing_contact' => true, 'can_pickup' => true, 'receives_notices' => true]);
        StudentGuardian::query()->forceCreate($t + ['student_id' => $student->id, 'guardian_id' => $grandpa->id, 'relation' => 'GRANDPARENT', 'can_pickup' => false]);
        Enrollment::query()->forceCreate($t + ['student_id' => $student->id, 'academic_year_id' => $year->id, 'class_section_id' => $class->id, 'start_date' => '2026-08-31', 'status' => 'ACTIVE']);

        return $student;
    };

    return (object) [
        'year' => $year, 'program' => $program, 'classA' => $classA, 'classB' => $classB,
        'teacherUser' => $teacherUser, 'teacher' => $teacher, 'family' => $family, 'mother' => $mother, 'grandpa' => $grandpa,
        'childA' => $child('Maitha', $classA), 'childB' => $child('Hessa', $classB),
    ];
}
