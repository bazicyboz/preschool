<?php

require_once __DIR__.'/../SchoolSetup.php';
require_once __DIR__.'/../Portal/PortalTestHelpers.php';

use App\Modules\Crm\Models\PipelineStage;
use App\Modules\Staff\Models\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->s = schoolSetup($this, $this->tenant, $this->school);
    $this->admin = $this->userWithRole($this->tenant, 'school_admin');
    $this->today = now('Asia/Dubai')->toDateString();
    $this->mark = function ($child, $class, string $status, array $extra = []) {
        DB::table('student_attendance')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id, 'student_id' => $child->id,
            'class_section_id' => $class->id, 'date' => $this->today, 'status' => $status] + $extra);
    };
    $this->lead = function (array $extra = []) {
        $id = (string) Str::uuid();
        $this->stage ??= PipelineStage::factory()->create(['tenant_id' => $this->tenant->id, 'key' => 'new', 'name_en' => 'New', 'sequence' => 1]);
        DB::table('leads')->insert(array_merge(['id' => $id, 'tenant_id' => $this->tenant->id, 'school_id' => $this->school->id, 'lead_no' => 'L-'.Str::random(6), 'stage_id' => $this->stage->id,
            'parent_first_name' => 'Reem', 'parent_last_name' => 'Al Suwaidi', 'phone' => '+971500000001', 'status' => 'OPEN', 'created_at' => now(), 'updated_at' => now()], $extra));

        return $id;
    };
});

$board = fn (object $test, $user) => $test->actingAsUser($user)->getJson('/api/v1/dashboard')->assertOk()->json('data');
$tile = fn (array $data, string $key) => collect($data['tiles'])->firstWhere('key', $key);

it('opens each role on its own dashboard', function () use ($board) {
    $views = [];
    foreach (['principal' => 'principal', 'admission_officer' => 'admissions', 'receptionist' => 'reception', 'driver' => 'driver'] as $role => $view) {
        $views[$role] = $board($this, $this->userWithRole($this->tenant, $role, $this->school->id))['view'];
    }
    expect($views)->toBe(['principal' => 'principal', 'admission_officer' => 'admissions', 'receptionist' => 'reception', 'driver' => 'driver'])
        ->and($board($this, $this->s->teacherUser)['view'])->toBe('teacher');
});

it('shows a teacher only their own class, with logs to write and allergies', function () use ($board, $tile) {
    ($this->mark)($this->s->childA, $this->s->classA, 'PRESENT', ['check_out_at' => now()]);
    ($this->mark)($this->s->childB, $this->s->classB, 'PRESENT');
    DB::table('allergies')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id, 'student_id' => $this->s->childA->id, 'allergen' => 'Peanuts', 'severity' => 'SEVERE']);
    DB::table('allergies')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id, 'student_id' => $this->s->childB->id, 'allergen' => 'Milk', 'severity' => 'MILD']);

    $data = $board($this, $this->s->teacherUser);
    expect($tile($data, 'class_present'))->toMatchArray(['value' => 1, 'of' => 1])
        ->and($tile($data, 'daily_logs_to_write'))->toMatchArray(['value' => 1, 'of' => 1])
        ->and($tile($data, 'class_allergies'))->toMatchArray(['value' => 1, 'severe' => 1])
        ->and($tile($data, 'class_picked_up')['value'])->toBe(1)
        ->and(collect($data['tiles'])->pluck('key'))->not->toContain('children_present', 'fees_overdue')
        ->and((array) $data['trends'])->toBe([]);

    $allergies = collect($data['lists'])->firstWhere('type', 'allergies');
    expect($allergies['count'])->toBe(1)->and($allergies['items'][0]['detail'])->toBe('Peanuts');

    // Writing Maitha's log clears the tile.
    DB::table('daily_logs')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id, 'student_id' => $this->s->childA->id, 'log_date' => $this->today, 'photo_document_ids' => '[]', 'author_id' => $this->s->teacherUser->id]);
    expect($tile($board($this, $this->s->teacherUser), 'daily_logs_to_write')['value'])->toBe(0);
});

it('shows a parent their own children, fees and logs only', function () use ($board, $tile) {
    $parent = giveMotherPortalAccess($this, $this->s, $this->admin);
    ($this->mark)($this->s->childA, $this->s->classA, 'PRESENT', ['check_in_at' => now()->setTime(3, 52)]);
    issuedInvoice($this, $this->s, '4200.00');
    DB::table('daily_logs')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id, 'student_id' => $this->s->childA->id, 'log_date' => $this->today,
        'teacher_note' => 'Painted a big sun', 'published_at' => now(), 'photo_document_ids' => '[]', 'author_id' => $this->s->teacherUser->id]);

    $data = $board($this, $parent);
    $children = collect($tile($data, 'children_today')['children']);
    expect($data['view'])->toBe('parent')
        ->and($tile($data, 'children_today'))->toMatchArray(['value' => 1, 'of' => 2])
        ->and($children->firstWhere('id', $this->s->childA->id))->toMatchArray(['status' => 'PRESENT', 'check_in_at' => now()->setTime(3, 52)->setTimezone('Asia/Dubai')->format('H:i')])
        ->and($children->firstWhere('id', $this->s->childB->id)['status'])->toBeNull()
        ->and($tile($data, 'fees_due'))->toMatchArray(['value' => 1, 'amount' => '4200.00'])
        ->and($tile($data, 'daily_logs_week')['value'])->toBe(1)
        ->and($tile($data, 'attendance_term')['value'])->toBe(100)
        ->and(collect($data['lists'])->firstWhere('type', 'daily_logs')['items'][0]['detail'])->toBe('Painted a big sun')
        ->and($data['approvals'])->toBe([]);
});

it('shows a driver the trip, children on board and the next stop', function () use ($board, $tile) {
    $driverUser = $this->userWithRole($this->tenant, 'driver', $this->school->id);
    $driver = Staff::factory()->create(['tenant_id' => $this->tenant->id, 'school_id' => $this->school->id, 'user_id' => $driverUser->id]);
    $as = fn () => $this->actingAsUser($this->admin);
    $vehicle = $as()->postJson('/api/v1/vehicles', ['school_id' => $this->school->id, 'plate_no' => 'DXB A 1', 'capacity' => 10])->assertCreated()->json('data.id');
    $route = $as()->postJson('/api/v1/routes', ['school_id' => $this->school->id, 'code' => 'R1', 'name' => 'Jumeirah', 'vehicle_id' => $vehicle, 'driver_id' => $driver->id,
        'stops' => [['name' => 'Villa 12', 'pickup_time' => '07:10', 'drop_time' => '13:40'], ['name' => 'Park gate', 'pickup_time' => '07:25', 'drop_time' => '13:50']]])->assertCreated()->json('data');
    foreach ([[$this->s->childA, 0], [$this->s->childB, 1]] as [$child, $stop]) {
        $as()->putJson("/api/v1/students/{$child->id}/transport", ['route_id' => $route['id'], 'stop_id' => $route['stops'][$stop]['id'], 'direction' => 'BOTH',
            'academic_year_id' => $this->s->year->id, 'start_date' => '2026-09-01'])->assertCreated();
    }

    $trips = $this->actingAsUser($driverUser)->getJson('/api/v1/driver/trips/today')->assertOk()->json('data');
    $pickup = collect($trips)->firstWhere('direction', 'PICKUP');
    $this->actingAsUser($driverUser)->postJson("/api/v1/trips/{$pickup['id']}/start")->assertOk();
    $this->actingAsUser($driverUser)->postJson("/api/v1/trips/{$pickup['id']}/events", ['student_id' => $this->s->childA->id, 'type' => 'BOARDED'])->assertSuccessful();

    $data = $board($this, $driverUser);
    expect($data['view'])->toBe('driver')
        ->and($tile($data, 'trips_today'))->toMatchArray(['value' => 0, 'of' => 2])
        ->and($tile($data, 'children_on_board'))->toMatchArray(['value' => 1, 'of' => 2])
        ->and($tile($data, 'next_stop'))->toMatchArray(['name' => 'Park gate', 'time' => '07:25', 'children' => 1]);
    $stops = collect($data['lists'])->firstWhere('type', 'stops');
    expect($stops['items'])->toHaveCount(1)->and($stops['items'][0]['detail'])->toBe('Hessa');
});

it('shows admissions conversion, offers and today\'s follow-ups', function () use ($board, $tile) {
    $officer = $this->userWithRole($this->tenant, 'admission_officer', $this->school->id);
    $leadId = ($this->lead)();
    ($this->lead)(['status' => 'CONVERTED', 'converted_at' => now()]);
    DB::table('follow_ups')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id, 'lead_id' => $leadId, 'type' => 'CALL', 'status' => 'PENDING', 'due_at' => now()->subHour(), 'assigned_to_id' => $officer->id]);

    $data = $board($this, $officer);
    expect($tile($data, 'converted_month'))->toMatchArray(['value' => 1, 'of' => 2])
        ->and($tile($data, 'new_enquiries')['value'])->toBe(2);
    $followUps = collect($data['lists'])->firstWhere('type', 'follow_ups');
    expect($followUps['count'])->toBe(1)->and($followUps['items'][0])->toMatchArray(['title' => 'Reem Al Suwaidi', 'kind' => 'CALL', 'late' => true])
        ->and($followUps['items'][0]['at'])->toEndWith('Z');
});

it('shows reception check-ins, pickups and late arrivals', function () use ($board, $tile) {
    $reception = $this->userWithRole($this->tenant, 'receptionist', $this->school->id);
    ($this->mark)($this->s->childA, $this->s->classA, 'PRESENT', ['check_in_at' => now(), 'check_out_at' => now()]);
    ($this->mark)($this->s->childB, $this->s->classB, 'LATE', ['check_in_at' => now()]);

    $data = $board($this, $reception);
    expect($tile($data, 'children_present'))->toMatchArray(['value' => 2, 'of' => 2])
        ->and($tile($data, 'picked_up')['value'])->toBe(1)
        ->and($tile($data, 'late_arrivals')['value'])->toBe(1)
        ->and(collect($data['lists'])->firstWhere('type', 'late')['items'][0]['title'])->toStartWith('Hessa');
});

it('keeps a layout for each dashboard and checks keys against the view', function () use ($board) {
    $this->actingAsUser($this->s->teacherUser)->putJson('/api/v1/dashboard/layout', ['tiles' => [
        ['key' => 'unread_messages', 'visible' => true], ['key' => 'fees_overdue', 'visible' => true],
    ]])->assertOk();

    $keys = collect($board($this, $this->s->teacherUser)['tiles'])->pluck('key');
    expect($keys->first())->toBe('unread_messages')->and($keys)->not->toContain('fees_overdue');
    $this->assertDatabaseHas('user_preferences', ['user_id' => $this->s->teacherUser->id, 'key' => 'dashboard.layout.teacher']);
});
