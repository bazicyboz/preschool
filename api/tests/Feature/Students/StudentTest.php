<?php

use App\Modules\Academics\Models\ClassSection;
use App\Modules\Academics\Models\Program;
use App\Modules\Staff\Models\Staff;
use App\Modules\Tenancy\Models\AcademicYear;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $t = ['tenant_id' => $this->tenant->id];
    $this->year = AcademicYear::factory()->create($t);
    $this->program = Program::factory()->create($t + ['code' => 'FS2']);
    $section = fn ($name, $capacity = 10) => ClassSection::factory()->create($t + [
        'school_id' => $this->school->id, 'academic_year_id' => $this->year->id, 'program_id' => $this->program->id, 'name' => $name, 'capacity' => $capacity,
    ]);
    $this->classA = $section('FS2 A');
    $this->classB = $section('FS2 B', 1);

    $this->admin = $this->userWithRole($this->tenant, 'school_admin');
    $this->family = $this->actingAsUser($this->admin)->postJson('/api/v1/families', ['name' => 'Al Hashimi family', 'emirate' => 'DXB'])
        ->assertCreated()->json('data');
    $this->guardian = $this->actingAsUser($this->admin)->postJson("/api/v1/families/{$this->family['id']}/guardians", [
        'first_name_en' => 'Reem', 'phone' => '0509990001', 'email' => 'reem@example.com', 'emirates_id' => '784-1985-1234567-1',
    ])->assertCreated()->json('data');
});

function addStudent(object $test, array $overrides = []): array
{
    return $test->actingAsUser($test->admin)->postJson('/api/v1/students', $overrides + [
        'school_id' => $test->school->id, 'family_id' => $test->family['id'], 'class_section_id' => $test->classA->id,
        'first_name_en' => 'Yousef', 'first_name_ar' => 'يوسف', 'date_of_birth' => '2021-05-02', 'gender' => 'MALE', 'admission_date' => '2026-08-31',
    ])->assertCreated()->json('data');
}

it('registers a child into a class and links a guardian', function () {
    $student = addStudent($this);

    expect($student['student_no'])->toStartWith('STU-')
        ->and($student['active_enrollment']['class_section']['id'])->toBe($this->classA->id);

    $this->actingAsUser($this->admin)->putJson("/api/v1/students/{$student['id']}/guardians/{$this->guardian['id']}", [
        'relation' => 'MOTHER', 'is_primary' => true, 'can_pickup' => true,
    ])->assertOk()->assertJsonPath('data.guardians.0.guardian.first_name_en', 'Reem');

    expect($this->guardian['phone'])->toBe('+971509990001')
        ->and($this->guardian['emirates_id_last_4'])->toBe('5671')
        ->and($this->guardian)->not->toHaveKey('emirates_id_encrypted');
    $raw = DB::table('guardians')->where('id', $this->guardian['id'])->value('emirates_id_encrypted');
    expect($raw)->not->toContain('784198512345671');
});

it('lists the class roster and enforces capacity', function () {
    addStudent($this, ['class_section_id' => $this->classB->id]);

    $this->actingAsUser($this->admin)->getJson("/api/v1/class-sections/{$this->classB->id}/roster")->assertJsonCount(1, 'data');
    $this->actingAsUser($this->admin)->getJson('/api/v1/class-sections')->assertJsonFragment(['enrolled_count' => 1]);
    $this->actingAsUser($this->admin)->postJson('/api/v1/students', [
        'school_id' => $this->school->id, 'family_id' => $this->family['id'], 'class_section_id' => $this->classB->id,
        'first_name_en' => 'Sara', 'date_of_birth' => '2021-06-01', 'gender' => 'FEMALE', 'admission_date' => '2026-08-31',
    ])->assertStatus(422)->assertJsonValidationErrors('class_section_id');
});

it('shows a teacher only the children in their own classes', function () {
    $inA = addStudent($this);
    $inB = addStudent($this, ['first_name_en' => 'Mansour', 'class_section_id' => $this->classB->id]);
    $teacherUser = $this->userWithRole($this->tenant, 'teacher', $this->school->id);
    $staff = Staff::factory()->create(['tenant_id' => $this->tenant->id, 'school_id' => $this->school->id, 'user_id' => $teacherUser->id]);

    $this->actingAsUser($this->admin)->putJson("/api/v1/class-sections/{$this->classA->id}/teachers", ['teachers' => [['staff_id' => $staff->id, 'role' => 'LEAD']]])
        ->assertOk();

    $teacher = $this->actingAsUser($teacherUser);
    $teacher->getJson('/api/v1/students')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $inA['id']);
    $teacher->getJson("/api/v1/students/{$inB['id']}")->assertNotFound();
    $teacher->getJson("/api/v1/class-sections/{$this->classB->id}/roster")->assertNotFound();
    $teacher->getJson('/api/v1/class-sections')->assertJsonCount(1, 'data');
});

it('keeps medical data behind its own permission and logs every read', function () {
    $student = addStudent($this);
    $admin = $this->actingAsUser($this->admin);

    $admin->putJson("/api/v1/students/{$student['id']}/medical", ['blood_group' => 'O+', 'conditions' => 'Mild asthma'])->assertOk();
    $admin->postJson("/api/v1/students/{$student['id']}/allergies", ['allergen' => 'Peanuts', 'severity' => 'LIFE_THREATENING', 'action_plan' => 'EpiPen in the office'])->assertCreated();
    $admin->getJson("/api/v1/students/{$student['id']}/medical")->assertOk()->assertJsonPath('data.profile.blood_group', 'O+');

    $this->assertDatabaseHas('audit_logs', ['action' => 'VIEW_SENSITIVE', 'entity_type' => 'MedicalProfile', 'entity_id' => $student['id']]);

    $reception = $this->actingAsUser($this->userWithRole($this->tenant, 'receptionist', $this->school->id));
    $reception->getJson("/api/v1/students/{$student['id']}/medical")->assertForbidden();
    expect($reception->getJson("/api/v1/students/{$student['id']}")->assertOk()->json('data'))->not->toHaveKey('allergies');
});

it('stores identity numbers encrypted and shows only the last four digits', function () {
    $student = addStudent($this);
    $admin = $this->actingAsUser($this->admin);

    $admin->putJson("/api/v1/students/{$student['id']}/identity", ['emirates_id' => '784-2021-7654321-9', 'passport_no' => 'P1234567'])
        ->assertOk()->assertJsonPath('data.emirates_id_last_4', '3219');
    expect($admin->getJson("/api/v1/students/{$student['id']}")->json('data'))->not->toHaveKey('passport_encrypted');
    $admin->getJson("/api/v1/students/{$student['id']}/identity")->assertJsonPath('data.passport_no', 'P1234567');

    expect(DB::table('students')->where('id', $student['id'])->value('passport_encrypted'))->not->toBe('P1234567');
    $this->actingAsUser($this->userWithRole($this->tenant, 'teacher', $this->school->id))
        ->getJson("/api/v1/students/{$student['id']}/identity")->assertForbidden();
});

it('transfers a child between classes and records it', function () {
    $student = addStudent($this);

    $moved = $this->actingAsUser($this->admin)->postJson("/api/v1/students/{$student['id']}/transfer", [
        'class_section_id' => $this->classB->id, 'effective_date' => '2026-10-01', 'reason' => 'Parent request',
    ])->assertOk()->json('data');

    expect($moved['active_enrollment']['class_section_id'])->toBe($this->classB->id)
        ->and($moved['status_changes'][0]['type'])->toBe('CLASS_TRANSFER');
    $this->assertDatabaseHas('enrollments', ['student_id' => $student['id'], 'class_section_id' => $this->classA->id, 'status' => 'TRANSFERRED']);
});

it('withdraws a child and frees the seat', function () {
    $student = addStudent($this, ['class_section_id' => $this->classB->id]);

    $this->actingAsUser($this->admin)->postJson("/api/v1/students/{$student['id']}/withdraw", ['effective_date' => '2026-12-15', 'reason' => 'Relocating to Abu Dhabi'])
        ->assertOk()->assertJsonPath('data.status', 'WITHDRAWN');

    addStudent($this, ['first_name_en' => 'Next', 'class_section_id' => $this->classB->id]);
});

it('does not show one tenant\'s students to another', function () {
    $student = addStudent($this);
    [$other] = $this->tenantWithSchool();

    $this->actingAsUser($this->userWithRole($other, 'school_admin'))->getJson("/api/v1/students/{$student['id']}")->assertNotFound();
    $this->actingAsUser($this->userWithRole($other, 'school_admin'))->getJson("/api/v1/families/{$this->family['id']}")->assertNotFound();
});
