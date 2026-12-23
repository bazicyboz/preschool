<?php

require_once __DIR__.'/../SchoolSetup.php';
require_once __DIR__.'/PortalTestHelpers.php';

use App\Modules\Staff\Models\Staff;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->s = schoolSetup($this, $this->tenant, $this->school);
    $this->admin = $this->userWithRole($this->tenant, 'school_admin');
    $this->driverUser = $this->userWithRole($this->tenant, 'driver', $this->school->id);
    $this->driver = Staff::factory()->create(['tenant_id' => $this->tenant->id, 'school_id' => $this->school->id, 'user_id' => $this->driverUser->id]);
    $as = fn () => $this->actingAsUser($this->admin);

    $vehicle = $as()->postJson('/api/v1/vehicles', ['school_id' => $this->school->id, 'plate_no' => 'DXB A 12345', 'capacity' => 1])->assertCreated()->json('data.id');
    $this->route = $as()->postJson('/api/v1/routes', [
        'school_id' => $this->school->id, 'code' => 'R1', 'name' => 'Jumeirah', 'vehicle_id' => $vehicle, 'driver_id' => $this->driver->id,
        'stops' => [['name' => 'Villa 12', 'pickup_time' => '07:10', 'drop_time' => '13:40'], ['name' => 'Park gate', 'pickup_time' => '07:25']],
    ])->assertCreated()->json('data');
});

it('assigns a child to a stop and keeps to the vehicle capacity', function () {
    $as = fn () => $this->actingAsUser($this->admin);
    $assign = fn ($child) => $as()->putJson("/api/v1/students/{$child->id}/transport", [
        'route_id' => $this->route['id'], 'stop_id' => $this->route['stops'][0]['id'], 'direction' => 'BOTH', 'academic_year_id' => $this->s->year->id, 'start_date' => '2026-09-01',
    ]);

    $assign($this->s->childA)->assertCreated();
    $assign($this->s->childB)->assertStatus(422);

    $manifest = $as()->getJson("/api/v1/routes/{$this->route['id']}/students")->assertOk()->json('data');
    expect($manifest)->toHaveCount(1)->and($manifest[0]['stop']['name'])->toBe('Villa 12')->and($manifest[0]['guardian_phone'])->toBe('+971501110000');
});

it('runs a driver trip and tells parents when their child boards', function () {
    $parent = giveMotherPortalAccess($this, $this->s, $this->admin);
    $this->actingAsUser($this->admin)->putJson("/api/v1/students/{$this->s->childA->id}/transport", [
        'route_id' => $this->route['id'], 'stop_id' => $this->route['stops'][0]['id'], 'direction' => 'BOTH', 'academic_year_id' => $this->s->year->id, 'start_date' => '2026-09-01',
    ])->assertCreated();

    $trips = $this->actingAsUser($this->driverUser)->getJson('/api/v1/driver/trips/today')->assertOk()->json('data');
    expect($trips)->toHaveCount(2)->and($trips[0]['riders'])->toHaveCount(1);
    $this->actingAsUser($this->driverUser)->getJson('/api/v1/driver/trips/today')->assertOk();
    $this->assertDatabaseCount('trips', 2);

    $pickup = collect($trips)->firstWhere('direction', 'PICKUP')['id'];
    $as = fn () => $this->actingAsUser($this->driverUser);
    $as()->postJson("/api/v1/trips/$pickup/events", ['type' => 'BOARDED', 'student_id' => $this->s->childA->id])->assertStatus(422);
    $as()->postJson("/api/v1/trips/$pickup/start")->assertOk()->assertJsonPath('data.status', 'IN_PROGRESS');
    $as()->postJson("/api/v1/trips/$pickup/events", ['type' => 'BOARDED', 'student_id' => $this->s->childA->id])->assertCreated();
    $as()->postJson("/api/v1/trips/$pickup/events", ['type' => 'BOARDED', 'student_id' => $this->s->childA->id])->assertStatus(422);
    $as()->postJson("/api/v1/trips/$pickup/events", ['type' => 'BOARDED', 'student_id' => $this->s->childB->id])->assertStatus(422);
    $as()->postJson("/api/v1/trips/$pickup/end")->assertOk()->assertJsonPath('data.status', 'COMPLETED');

    $this->assertDatabaseHas('notifications', ['user_id' => $parent->id, 'event' => 'transport.boarded']);
});

it('keeps drivers to their own trips', function () {
    $trips = $this->actingAsUser($this->driverUser)->getJson('/api/v1/driver/trips/today')->assertOk()->json('data');

    $otherUser = $this->userWithRole($this->tenant, 'driver', $this->school->id);
    Staff::factory()->create(['tenant_id' => $this->tenant->id, 'school_id' => $this->school->id, 'user_id' => $otherUser->id]);
    $this->actingAsUser($otherUser)->postJson("/api/v1/trips/{$trips[0]['id']}/start")->assertNotFound();
    $this->actingAsUser($this->s->teacherUser)->getJson('/api/v1/driver/trips/today')->assertForbidden();
});

it('gives the teacher a today screen for their own class', function () {
    $today = $this->actingAsUser($this->s->teacherUser)->getJson('/api/v1/teacher/today')->assertOk()->json('data');

    expect($today['classes'])->toHaveCount(1)
        ->and($today['classes'][0]['class']['name'])->toBe('FS1 A')
        ->and($today['classes'][0]['attendance']['not_marked'])->toBe(1);
});
