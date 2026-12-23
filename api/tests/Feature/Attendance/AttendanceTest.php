<?php

require_once __DIR__.'/../SchoolSetup.php';

use App\Modules\Attendance\Notifications\AbsenceAlert;
use App\Modules\Students\Models\EmergencyContact;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->s = schoolSetup($this, $this->tenant, $this->school);
    $this->reception = $this->userWithRole($this->tenant, 'receptionist', $this->school->id);
    $this->today = now('Asia/Dubai')->toDateString();
});

it('marks a class and emails parents about unexplained absences', function () {
    Notification::fake();

    $rows = $this->actingAsUser($this->s->teacherUser)->putJson('/api/v1/attendance/students', [
        'class_section_id' => $this->s->classA->id, 'date' => $this->today,
        'records' => [['student_id' => $this->s->childA->id, 'status' => 'ABSENT']],
    ])->assertOk()->json('data');

    expect($rows[0]['attendance']['status'])->toBe('ABSENT')->and($rows[0]['attendance']['notified_parent_at'])->not->toBeNull();
    Notification::assertSentTo(new AnonymousNotifiable, AbsenceAlert::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'amna@example.com' && $n->language === 'ar');
});

it('does not email parents when a reason is on file', function () {
    Notification::fake();

    $this->actingAsUser($this->s->teacherUser)->putJson('/api/v1/attendance/students', [
        'class_section_id' => $this->s->classA->id, 'date' => $this->today,
        'records' => [['student_id' => $this->s->childA->id, 'status' => 'ABSENT', 'absence_reason' => 'Fever']],
    ])->assertOk();

    Notification::assertNothingSent();
});

it('keeps teachers to their own classes and refuses children from another class', function () {
    $this->actingAsUser($this->s->teacherUser)->putJson('/api/v1/attendance/students', [
        'class_section_id' => $this->s->classB->id, 'date' => $this->today,
        'records' => [['student_id' => $this->s->childB->id, 'status' => 'PRESENT']],
    ])->assertNotFound();

    $this->actingAsUser($this->s->teacherUser)->putJson('/api/v1/attendance/students', [
        'class_section_id' => $this->s->classA->id, 'date' => $this->today,
        'records' => [['student_id' => $this->s->childB->id, 'status' => 'PRESENT']],
    ])->assertStatus(422);
});

it('checks a child in and lets only an authorised person collect them', function () {
    $as = fn () => $this->actingAsUser($this->reception);

    $as()->postJson('/api/v1/attendance/check-in', ['student_id' => $this->s->childA->id, 'dropped_off_by' => 'Mother'])
        ->assertCreated()->assertJsonPath('data.status', 'PRESENT');

    // Grandfather is a guardian but not allowed to collect.
    $as()->postJson('/api/v1/attendance/check-out', ['student_id' => $this->s->childA->id, 'guardian_id' => $this->s->grandpa->id])
        ->assertStatus(422);

    $as()->postJson('/api/v1/attendance/check-out', ['student_id' => $this->s->childA->id, 'guardian_id' => $this->s->mother->id])
        ->assertOk()->assertJsonPath('data.picked_up_by', 'Amna');
    $as()->postJson('/api/v1/attendance/check-out', ['student_id' => $this->s->childA->id, 'guardian_id' => $this->s->mother->id])
        ->assertStatus(422);
});

it('lets an emergency contact marked for pickup collect the child', function () {
    $contact = EmergencyContact::query()->forceCreate([
        'tenant_id' => $this->tenant->id, 'student_id' => $this->s->childA->id, 'name' => 'Aunt Mariam', 'relation' => 'Aunt', 'phone' => '+971501112233', 'can_pickup' => true,
    ]);
    $this->actingAsUser($this->reception)->postJson('/api/v1/attendance/check-in', ['student_id' => $this->s->childA->id])->assertCreated();

    $this->actingAsUser($this->reception)->postJson('/api/v1/attendance/check-out', ['student_id' => $this->s->childA->id, 'emergency_contact_id' => $contact->id])
        ->assertOk()->assertJsonPath('data.picked_up_by', 'Aunt Mariam');
});

it('marks late arrivals after the branch cut-off time', function () {
    $admin = $this->userWithRole($this->tenant, 'school_admin');
    $this->actingAsUser($admin)->putJson('/api/v1/settings', ['settings' => ['attendance.late_after' => '00:00']])->assertOk();

    $this->travelTo(now('Asia/Dubai')->setTime(9, 15));
    $this->actingAsUser($this->reception)->postJson('/api/v1/attendance/check-in', ['student_id' => $this->s->childA->id])
        ->assertCreated()->assertJsonPath('data.status', 'LATE');
});

it('records staff attendance for a branch', function () {
    $principal = $this->userWithRole($this->tenant, 'principal', $this->school->id);

    $this->actingAsUser($principal)->putJson('/api/v1/attendance/staff', [
        'school_id' => $this->school->id, 'date' => $this->today,
        'records' => [['staff_id' => $this->s->teacher->id, 'status' => 'PRESENT', 'check_in_at' => now()->toIso8601String()]],
    ])->assertOk()->assertJsonPath('data.0.attendance.status', 'PRESENT');
});
