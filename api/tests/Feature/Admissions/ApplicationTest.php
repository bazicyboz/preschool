<?php

require_once __DIR__.'/../Crm/CrmTestHelpers.php';

use App\Modules\Academics\Models\ClassSection;
use App\Modules\Academics\Models\Program;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->crm = crmSetup($this->tenant, $this->school);
    $this->officer = $this->userWithRole($this->tenant, 'admission_officer', $this->school->id);
    $this->principal = $this->userWithRole($this->tenant, 'principal', $this->school->id);

    $this->lead = $this->actingAsUser($this->officer)->postJson('/api/v1/leads', [
        'school_id' => $this->school->id, 'parent_first_name' => 'Khalid', 'parent_last_name' => 'Rahman',
        'phone' => '0507778899', 'email' => 'khalid@example.com',
        'children' => [['first_name' => 'Noor', 'date_of_birth' => '2022-11-20', 'gender' => 'FEMALE', 'program_id' => $this->crm['program']->id]],
    ])->assertCreated()->json('data');
});

function applyFromLead(object $test): array
{
    return $test->actingAsUser($test->officer)->postJson('/api/v1/applications', [
        'school_id' => $test->school->id,
        'academic_year_id' => $test->crm['year']->id,
        'lead_child_id' => $test->lead['children'][0]['id'],
        'status' => 'SUBMITTED',
    ])->assertCreated()->json('data');
}

it('creates an application from a lead child and moves the lead to applied', function () {
    $application = applyFromLead($this);

    expect($application['application_no'])->toStartWith('ADM-')
        ->and($application['child_first_name_en'])->toBe('Noor')
        ->and($application['status'])->toBe('SUBMITTED')
        ->and($application['status_history'])->toHaveCount(1);
    $this->actingAsUser($this->officer)->getJson("/api/v1/leads/{$this->lead['id']}")->assertJsonPath('data.stage.key', 'applied');
});

it('runs the admission flow from assessment to enrolment', function () {
    $application = applyFromLead($this);
    $officer = $this->actingAsUser($this->officer);

    $assessment = $officer->postJson("/api/v1/applications/{$application['id']}/assessments", ['scheduled_at' => now()->addDays(2)->toIso8601String()])
        ->assertCreated()->json('data');
    $officer->getJson("/api/v1/applications/{$application['id']}")->assertJsonPath('data.status', 'ASSESSMENT_SCHEDULED');
    $officer->patchJson("/api/v1/assessments/{$assessment['id']}", ['result' => 'RECOMMENDED', 'notes' => 'Settled well'])->assertOk();

    // Offering a place is a decision: the officer cannot, the principal can.
    $officer->postJson("/api/v1/applications/{$application['id']}/status", ['status' => 'OFFERED'])->assertForbidden();
    $this->actingAsUser($this->principal)->postJson("/api/v1/applications/{$application['id']}/status", ['status' => 'OFFERED'])
        ->assertOk()->assertJsonPath('data.decision_by_id', $this->principal->id);
    $this->actingAsUser($this->officer)->postJson("/api/v1/applications/{$application['id']}/status", ['status' => 'ACCEPTED', 'note' => 'Parent accepted by phone'])->assertOk();

    $result = $this->actingAsUser($this->principal)->postJson("/api/v1/applications/{$application['id']}/enroll", [
        'class_section_id' => $this->crm['section']->id, 'start_date' => '2026-08-31', 'guardian' => ['relation' => 'FATHER'],
    ])->assertCreated()->json('data');

    expect($result['application']['status'])->toBe('ENROLLED')
        ->and($result['student']['student_no'])->toStartWith('STU-')
        ->and($result['student']['first_name_en'])->toBe('Noor')
        ->and($result['student']['guardians'][0]['relation'])->toBe('FATHER')
        ->and($result['student']['enrollments'][0]['status'])->toBe('ACTIVE');
    $this->assertDatabaseHas('guardians', ['first_name_en' => 'Khalid', 'phone' => '+971507778899', 'tenant_id' => $this->tenant->id]);
    $this->actingAsUser($this->officer)->getJson("/api/v1/leads/{$this->lead['id']}")->assertJsonPath('data.status', 'CONVERTED')->assertJsonPath('data.stage.key', 'enrolled');

    $this->actingAsUser($this->principal)->postJson("/api/v1/applications/{$application['id']}/enroll", [
        'class_section_id' => $this->crm['section']->id, 'start_date' => '2026-08-31',
    ])->assertStatus(422);
});

it('refuses status moves that skip the flow', function () {
    $application = applyFromLead($this);

    $this->actingAsUser($this->officer)->postJson("/api/v1/applications/{$application['id']}/status", ['status' => 'ACCEPTED'])
        ->assertStatus(422)->assertJsonValidationErrors('status');
    $this->actingAsUser($this->principal)->postJson("/api/v1/applications/{$application['id']}/status", ['status' => 'REJECTED'])
        ->assertStatus(422)->assertJsonValidationErrors('rejection_reason');
});

it('does not enrol past the class capacity', function () {
    $section = $this->crm['section']; // capacity 2
    foreach (range(1, 2) as $i) {
        $studentId = (string) Str::uuid();
        DB::table('students')->insert(['id' => $studentId, 'tenant_id' => $this->tenant->id, 'school_id' => $this->school->id, 'student_no' => "S-$i", 'first_name_en' => "Kid $i", 'date_of_birth' => '2022-01-01', 'gender' => 'MALE', 'admission_date' => '2026-08-31', 'status' => 'ACTIVE']);
        DB::table('enrollments')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id, 'student_id' => $studentId, 'academic_year_id' => $section->academic_year_id, 'class_section_id' => $section->id, 'start_date' => '2026-08-31', 'status' => 'ACTIVE']);
    }
    $application = applyFromLead($this);
    $this->actingAsUser($this->principal)->postJson("/api/v1/applications/{$application['id']}/status", ['status' => 'OFFERED'])->assertOk();

    $this->actingAsUser($this->principal)->postJson("/api/v1/applications/{$application['id']}/enroll", [
        'class_section_id' => $section->id, 'start_date' => '2026-08-31',
    ])->assertStatus(422)->assertJsonValidationErrors('class_section_id');
});

it('keeps applications inside the tenant', function () {
    $application = applyFromLead($this);
    [$otherTenant] = $this->tenantWithSchool();

    $this->actingAsUser($this->userWithRole($otherTenant, 'school_admin'))
        ->getJson("/api/v1/applications/{$application['id']}")->assertNotFound();
});

it('approves a new application and adds the child to Students in one step', function () {
    $application = applyFromLead($this);

    // An officer cannot approve; the principal can, straight from Submitted.
    $this->actingAsUser($this->officer)->postJson("/api/v1/applications/{$application['id']}/enroll", ['class_section_id' => $this->crm['section']->id, 'start_date' => '2026-08-31'])->assertForbidden();
    $result = $this->actingAsUser($this->principal)->postJson("/api/v1/applications/{$application['id']}/enroll", [
        'class_section_id' => $this->crm['section']->id, 'start_date' => '2026-08-31',
    ])->assertCreated()->json('data');

    expect($result['application']['status'])->toBe('ENROLLED')->and($result['student']['first_name_en'])->toBe('Noor');
    $this->actingAsUser($this->principal)->getJson('/api/v1/students?search=Noor')->assertOk()->assertJsonCount(1, 'data');
    $this->assertDatabaseHas('application_status_history', ['application_id' => $application['id'], 'from_status' => 'SUBMITTED', 'to_status' => 'ENROLLED']);
});

it('approves a child into another program picked from Programs', function () {
    $application = applyFromLead($this);
    $t = ['tenant_id' => $this->tenant->id];
    $other = Program::factory()->create($t + ['code' => 'KG1']);
    $otherClass = ClassSection::factory()->create($t + ['school_id' => $this->school->id, 'academic_year_id' => $this->crm['year']->id, 'program_id' => $other->id, 'capacity' => 5]);
    $off = Program::factory()->create($t + ['code' => 'OLD', 'is_active' => false]);
    $principal = $this->actingAsUser($this->principal);

    // The class has to be one of the picked program's, and a turned-off program can't be picked.
    $principal->postJson("/api/v1/applications/{$application['id']}/enroll", ['program_id' => $other->id, 'class_section_id' => $this->crm['section']->id, 'start_date' => '2026-08-31'])->assertStatus(422)->assertJsonValidationErrors('class_section_id');
    $principal->postJson("/api/v1/applications/{$application['id']}/enroll", ['program_id' => $off->id, 'class_section_id' => $otherClass->id, 'start_date' => '2026-08-31'])->assertStatus(422)->assertJsonValidationErrors('program_id');

    $principal->postJson("/api/v1/applications/{$application['id']}/enroll", ['program_id' => $other->id, 'class_section_id' => $otherClass->id, 'start_date' => '2026-08-31'])->assertCreated();
    $this->assertDatabaseHas('admission_applications', ['id' => $application['id'], 'program_id' => $other->id, 'status' => 'ENROLLED']);
});
