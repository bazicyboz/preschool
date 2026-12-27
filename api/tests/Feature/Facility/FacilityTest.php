<?php

require_once __DIR__.'/../SchoolSetup.php';

use App\Modules\Attendance\Models\StudentAttendance;
use App\Modules\Facility\Models\Room;
use App\Modules\Staff\Models\Staff;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->s = schoolSetup($this, $this->tenant, $this->school);
    $this->principal = $this->userWithRole($this->tenant, 'principal', $this->school->id);
    $this->parent = $this->userWithRole($this->tenant, 'parent');
    $this->s->mother->forceFill(['user_id' => $this->parent->id])->save();
    $t = ['tenant_id' => $this->tenant->id];
    $this->roomA = Room::query()->forceCreate($t + ['school_id' => $this->school->id, 'class_section_id' => $this->s->classA->id, 'name_en' => 'Toddlers', 'children_per_staff' => 5]);
    $this->roomB = Room::query()->forceCreate($t + ['school_id' => $this->school->id, 'class_section_id' => $this->s->classB->id, 'name_en' => 'FS1 B', 'children_per_staff' => 10]);
    StudentAttendance::query()->forceCreate($t + ['student_id' => $this->s->childA->id, 'class_section_id' => $this->s->classA->id, 'date' => now()->toDateString(), 'status' => 'PRESENT', 'check_in_at' => now()->subHour()]);
});

it('shows each room with children, staff and whether it is short of staff', function () {
    $rooms = $this->actingAsUser($this->principal)->getJson('/api/v1/facility/rooms')->assertOk()->json('data');
    $toddlers = collect($rooms)->firstWhere('name_en', 'Toddlers');
    expect($toddlers['children'])->toBe(1)->and($toddlers['staff_needed'])->toBe(1)->and($toddlers['short'])->toBeTrue();

    $row = $this->actingAsUser($this->s->teacherUser)->postJson("/api/v1/facility/rooms/{$this->roomA->id}/staff", ['staff_id' => $this->s->teacher->id, 'action' => 'IN'])
        ->assertOk()->json('data');
    expect($row['staff'])->toBe(1)->and($row['short'])->toBeFalse();

    // Going into another room ends the first session.
    $this->actingAsUser($this->s->teacherUser)->postJson("/api/v1/facility/rooms/{$this->roomB->id}/staff", ['staff_id' => $this->s->teacher->id, 'action' => 'IN'])->assertOk();
    $toddlers = collect($this->actingAsUser($this->principal)->getJson('/api/v1/facility/rooms')->json('data'))->firstWhere('name_en', 'Toddlers');
    expect($toddlers['staff'])->toBe(0)->and($toddlers['short'])->toBeTrue();

    $this->actingAsUser($this->s->teacherUser)->postJson('/api/v1/facility/rooms', ['school_id' => $this->school->id, 'name_en' => 'X', 'children_per_staff' => 3])->assertForbidden();
    $this->actingAsUser($this->principal)->getJson('/api/v1/facility/summary')->assertOk()->assertJsonPath('data.rooms_short', 1)->assertJsonPath('data.children_in', 1);
});

it('records care entries for the teacher\'s own children and shows them to the parent', function () {
    $this->actingAsUser($this->s->teacherUser)->postJson('/api/v1/care-entries', ['student_id' => $this->s->childA->id, 'room_id' => $this->roomA->id, 'kind' => 'NAPPY_WET'])->assertCreated();
    $this->actingAsUser($this->s->teacherUser)->postJson('/api/v1/care-entries', ['student_id' => $this->s->childA->id, 'kind' => 'SLEEP_START'])->assertCreated();
    // Class B is not the teacher's class.
    $this->actingAsUser($this->s->teacherUser)->postJson('/api/v1/care-entries', ['student_id' => $this->s->childB->id, 'kind' => 'POTTY'])->assertStatus(422);

    $kids = $this->actingAsUser($this->s->teacherUser)->getJson("/api/v1/facility/rooms/{$this->roomA->id}/children")->assertOk()->json('data');
    expect($kids)->toHaveCount(1)->and($kids[0]['in_room'])->toBeTrue()->and($kids[0]['asleep'])->toBeTrue()->and($kids[0]['entries'])->toHaveCount(2);

    $this->actingAsUser($this->parent)->getJson("/api/v1/parent/children/{$this->s->childA->id}/care")->assertOk()->assertJsonCount(2, 'data');
});

it('reports an incident, lets the parent acknowledge it and the principal review it', function () {
    $incident = $this->actingAsUser($this->s->teacherUser)->postJson('/api/v1/incidents', [
        'student_id' => $this->s->childA->id, 'room_id' => $this->roomA->id, 'kind' => 'ACCIDENT', 'occurred_at' => now()->subMinutes(30)->toDateTimeString(),
        'location' => 'Garden', 'description' => 'Tripped on the slide steps', 'injury' => 'Small graze on knee', 'first_aid' => 'Cleaned and plaster', 'witness' => 'Ms Lina',
        'parent_notified_at' => now()->subMinutes(10)->toDateTimeString(), 'parent_notified_how' => 'PHONE',
    ])->assertCreated()->assertJsonPath('data.status', 'OPEN')->assertJsonPath('data.school_id', $this->school->id)->json('data');

    $this->actingAsUser($this->parent)->getJson("/api/v1/parent/children/{$this->s->childA->id}/incidents")->assertOk()->assertJsonCount(1, 'data');
    $this->actingAsUser($this->parent)->postJson("/api/v1/parent/incidents/{$incident['id']}/acknowledge")->assertOk();
    $other = $this->userWithRole($this->tenant, 'parent');
    $this->actingAsUser($other)->postJson("/api/v1/parent/incidents/{$incident['id']}/acknowledge")->assertNotFound();

    $this->actingAsUser($this->s->teacherUser)->postJson("/api/v1/incidents/{$incident['id']}/review")->assertForbidden();
    $this->actingAsUser($this->principal)->postJson("/api/v1/incidents/{$incident['id']}/review", ['review_note' => 'Steps checked'])
        ->assertOk()->assertJsonPath('data.status', 'REVIEWED');
    expect($this->actingAsUser($this->principal)->getJson("/api/v1/incidents/{$incident['id']}")->json('data.parent_acknowledged_at'))->not->toBeNull();
    $this->actingAsUser($this->s->teacherUser)->patchJson("/api/v1/incidents/{$incident['id']}", ['location' => 'Hall'])->assertStatus(422);
});

it('logs safety checks, repairs and equipment due for service', function () {
    $check = $this->actingAsUser($this->s->teacherUser)->postJson('/api/v1/safety-checks', [
        'school_id' => $this->school->id, 'kind' => 'OPENING', 'title' => 'Opening check', 'check_date' => now()->toDateString(),
        'items' => [['label' => 'Gates locked', 'done' => true], ['label' => 'Sockets covered', 'done' => false]],
    ])->assertCreated()->json('data');
    $this->actingAsUser($this->s->teacherUser)->patchJson("/api/v1/safety-checks/{$check['id']}", [
        'items' => [['label' => 'Gates locked', 'done' => true], ['label' => 'Sockets covered', 'done' => true]], 'completed' => true,
    ])->assertOk();
    $this->actingAsUser($this->principal)->postJson('/api/v1/safety-checks', [
        'school_id' => $this->school->id, 'kind' => 'DRILL', 'drill_type' => 'FIRE', 'title' => 'Fire drill', 'check_date' => now()->toDateString(), 'duration_seconds' => 190, 'people_count' => 48,
    ])->assertCreated();

    $repair = $this->actingAsUser($this->s->teacherUser)->postJson('/api/v1/maintenance-requests', ['school_id' => $this->school->id, 'room_id' => $this->roomA->id, 'title' => 'Loose cupboard hinge', 'priority' => 'HIGH'])
        ->assertCreated()->assertJsonPath('data.status', 'REPORTED')->json('data');
    $this->actingAsUser($this->principal)->patchJson("/api/v1/maintenance-requests/{$repair['id']}", ['status' => 'FIXED', 'resolution' => 'Hinge replaced'])
        ->assertOk()->assertJsonPath('data.status', 'FIXED');

    $this->actingAsUser($this->principal)->postJson('/api/v1/equipment', ['school_id' => $this->school->id, 'name' => 'Fire extinguisher', 'next_service_on' => now()->addDays(10)->toDateString()])->assertCreated();
    $this->actingAsUser($this->principal)->postJson('/api/v1/equipment', ['school_id' => $this->school->id, 'name' => 'Cots', 'quantity' => 8, 'next_service_on' => now()->addDays(200)->toDateString()])->assertCreated();
    $this->actingAsUser($this->s->teacherUser)->postJson('/api/v1/equipment', ['school_id' => $this->school->id, 'name' => 'X'])->assertForbidden();

    $this->actingAsUser($this->principal)->getJson('/api/v1/equipment?due=1')->assertJsonCount(1, 'data');
    $this->actingAsUser($this->principal)->getJson('/api/v1/facility/summary')
        ->assertJsonPath('data.opening_done', true)->assertJsonPath('data.repairs_open', 0)->assertJsonPath('data.equipment_due', 1);
});

it('keeps rooms and incidents inside their own school group', function () {
    [$otherTenant, $otherSchool] = $this->tenantWithSchool();
    $outsider = $this->userWithRole($otherTenant, 'principal', $otherSchool->id);
    $this->actingAsUser($outsider)->getJson('/api/v1/facility/rooms')->assertOk()->assertJsonCount(0, 'data');
    $this->actingAsUser($outsider)->patchJson("/api/v1/facility/rooms/{$this->roomA->id}", ['name_en' => 'Hacked'])->assertNotFound();
    $this->actingAsUser($outsider)->postJson('/api/v1/care-entries', ['student_id' => $this->s->childA->id, 'kind' => 'POTTY'])->assertStatus(422);
    $staff = Staff::factory()->create(['tenant_id' => $otherTenant->id, 'school_id' => $otherSchool->id]);
    $this->actingAsUser($this->principal)->postJson("/api/v1/facility/rooms/{$this->roomA->id}/staff", ['staff_id' => $staff->id, 'action' => 'IN'])->assertStatus(422);
});
