<?php

require_once __DIR__.'/../SchoolSetup.php';

use App\Modules\Staff\Models\LeaveType;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->s = schoolSetup($this, $this->tenant, $this->school);
    $this->principal = $this->userWithRole($this->tenant, 'principal', $this->school->id);
    $this->annual = LeaveType::query()->forceCreate(['tenant_id' => $this->tenant->id, 'name' => 'Annual', 'days_per_year' => 30, 'is_paid' => true]);
});

it('creates staff records with encrypted Emirates ID', function () {
    $admin = $this->userWithRole($this->tenant, 'school_admin');

    $this->actingAsUser($admin)->postJson('/api/v1/staff', [
        'school_id' => $this->school->id, 'employee_no' => 'EMP-0100', 'first_name_en' => 'Lina', 'designation' => 'Assistant teacher',
        'join_date' => '2026-08-20', 'phone' => '0521234567', 'emirates_id' => '784-1990-1234567-2', 'visa_expiry' => now()->addDays(20)->toDateString(),
    ])->assertCreated()->assertJsonPath('data.emirates_id_last_4', '5672')->assertJsonPath('data.phone', '+971521234567');

    $this->actingAsUser($admin)->getJson('/api/v1/staff?expiring=1')->assertJsonCount(1, 'data');
    $this->actingAsUser($admin)->postJson('/api/v1/staff', [
        'school_id' => $this->school->id, 'employee_no' => 'EMP-0100', 'first_name_en' => 'Dup', 'designation' => 'X', 'join_date' => '2026-08-20',
    ])->assertStatus(422)->assertJsonValidationErrors('employee_no');
});

it('lets a teacher request leave and a principal approve it', function () {
    $monday = now()->next('Monday')->toDateString();
    $nextMonday = now()->next('Monday')->addWeek()->toDateString();

    $leave = $this->actingAsUser($this->s->teacherUser)->postJson('/api/v1/leave-requests', [
        'leave_type_id' => $this->annual->id, 'start_date' => $monday, 'end_date' => $nextMonday, 'reason' => 'Family visit',
    ])->assertCreated()->json('data');

    expect((float) $leave['days'])->toBe(6.0); // Monday to Friday, then the next Monday

    $this->actingAsUser($this->s->teacherUser)->postJson("/api/v1/leave-requests/{$leave['id']}/decision", ['decision' => 'APPROVED'])->assertForbidden();
    $this->actingAsUser($this->principal)->postJson("/api/v1/leave-requests/{$leave['id']}/decision", ['decision' => 'APPROVED'])
        ->assertOk()->assertJsonPath('data.status', 'APPROVED');

    $this->actingAsUser($this->s->teacherUser)->postJson('/api/v1/leave-requests', [
        'leave_type_id' => $this->annual->id, 'start_date' => $monday, 'end_date' => $monday,
    ])->assertStatus(422)->assertJsonValidationErrors('start_date');
    $this->actingAsUser($this->s->teacherUser)->getJson('/api/v1/leave-requests')->assertJsonCount(1, 'data');
});

it('refuses leave that falls only on a weekend', function () {
    $saturday = now()->next('Saturday')->toDateString();
    $sunday = now()->next('Saturday')->addDay()->toDateString();

    $this->actingAsUser($this->s->teacherUser)->postJson('/api/v1/leave-requests', [
        'leave_type_id' => $this->annual->id, 'start_date' => $saturday, 'end_date' => $sunday,
    ])->assertStatus(422);
});
