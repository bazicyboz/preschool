<?php

require_once __DIR__.'/../SchoolSetup.php';

use App\Modules\Attendance\Models\StudentAttendance;
use App\Modules\Facility\Models\Room;
use App\Modules\Finance\Models\TaxRate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->s = schoolSetup($this, $this->tenant, $this->school);
    $this->s->year->forceFill(['is_current' => true])->save();
    $this->admin = $this->userWithRole($this->tenant, 'school_admin', $this->school->id);
    TaxRate::query()->forceCreate(['tenant_id' => $this->tenant->id, 'code' => 'SR', 'name' => 'VAT 5%', 'rate' => '5.00']);
    $this->room = Room::query()->forceCreate(['tenant_id' => $this->tenant->id, 'school_id' => $this->school->id, 'class_section_id' => $this->s->classB->id, 'name_en' => 'Toddlers', 'children_per_staff' => 4, 'capacity' => 3]);
    $this->as = fn () => $this->actingAsUser($this->admin);
    ($this->as)()->patchJson('/api/v1/daycare/settings', ['school_id' => $this->school->id, 'registration_fee' => '500', 'deposit' => '1000', 'late_pickup_fee' => '50', 'extra_day_fee' => '180'])->assertOk();
    $this->full = ($this->as)()->postJson('/api/v1/daycare/packages', ['school_id' => $this->school->id, 'name_en' => 'Full day', 'billing' => 'MONTHLY', 'days_per_week' => 5, 'start_time' => '07:30', 'end_time' => '17:30', 'price' => '3200'])->assertCreated()->json('data.id');
    $this->part = ($this->as)()->postJson('/api/v1/daycare/packages', ['school_id' => $this->school->id, 'name_en' => '3 days', 'billing' => 'MONTHLY', 'days_per_week' => 3, 'start_time' => '07:30', 'end_time' => '17:30', 'price' => '2200'])->assertCreated()->json('data.id');
    $this->dropIn = ($this->as)()->postJson('/api/v1/daycare/packages', ['school_id' => $this->school->id, 'name_en' => 'Drop-in day', 'billing' => 'PER_DAY', 'start_time' => '07:30', 'end_time' => '17:30', 'price' => '180'])->assertCreated()->json('data.id');
});

function newChild(array $extra = []): array
{
    return ['source' => 'NEW', 'child' => ['first_name_en' => 'Leo', 'last_name_en' => 'Fernandes', 'date_of_birth' => '2025-04-02', 'gender' => 'MALE', 'parent_name' => 'Maria Fernandes', 'parent_phone' => '0521119090', 'parent_relation' => 'MOTHER']] + $extra;
}

it('enrols a new child, bills the first month pro rata and takes the payment', function () {
    $quote = ($this->as)()->postJson('/api/v1/daycare/quote', ['package_id' => $this->full, 'start_date' => '2027-01-06'])->assertOk()->json('data');
    expect($quote['total'])->toBe('4405.00')->and($quote['lines'][2]['description'])->toBe('Full day, January 2027 (18 of 21 days)');

    $res = ($this->as)()->postJson('/api/v1/daycare/enrolments', newChild(['package_id' => $this->full, 'room_id' => $this->room->id, 'start_date' => '2027-01-06', 'payment' => ['method' => 'CASH', 'amount' => '4405.00']]))->assertCreated()->json('data');
    expect($res['invoice']['total'])->toBe('4405.00')->and($res['invoice']['status'])->toBe('PAID')->and($res['payment']['receipt_no'])->not->toBeNull();
    $student = DB::table('students')->where('first_name_en', 'Leo')->first();
    $this->assertDatabaseHas('enrollments', ['student_id' => $student->id, 'class_section_id' => $this->s->classB->id]);
    $this->assertDatabaseHas('student_guardians', ['student_id' => $student->id, 'relation' => 'MOTHER', 'is_billing_contact' => true]);

    // January was billed at enrolment, so the run for January skips it; February bills the full month plus January's late pick-ups.
    expect(($this->as)()->postJson('/api/v1/daycare/billing-run', ['period' => '2027-01'])->json('data.created'))->toBe(0);
    StudentAttendance::query()->forceCreate(['tenant_id' => $this->tenant->id, 'student_id' => $student->id, 'class_section_id' => $this->s->classB->id, 'date' => '2027-01-12', 'status' => 'PRESENT', 'check_in_at' => '2027-01-12 03:30:00', 'check_out_at' => '2027-01-12 14:02:00']); // 18:02 Dubai, 32 min late
    $feb = ($this->as)()->postJson('/api/v1/daycare/billing-run', ['period' => '2027-02'])->assertOk()->json('data');
    expect($feb['created'])->toBe(1)->and($feb['total'])->toBe('3517.50'); // 3,200 + 3 x 50 late, plus 5% VAT
    expect(($this->as)()->postJson('/api/v1/daycare/billing-run', ['period' => '2027-02'])->json('data.created'))->toBe(0);

    $list = ($this->as)()->getJson('/api/v1/daycare/enrolments')->assertOk()->json('data');
    expect($list)->toHaveCount(1)->and($list[0]['balance_due'])->toBe('3517.50');
});

it('keeps a room within its capacity on each chosen day', function () {
    // Class B already has Hessa all week; capacity 3.
    ($this->as)()->postJson('/api/v1/daycare/enrolments', newChild(['package_id' => $this->part, 'weekdays' => [1, 3, 4], 'room_id' => $this->room->id, 'start_date' => '2027-01-04']))->assertCreated();
    ($this->as)()->postJson('/api/v1/daycare/enrolments', ['source' => 'STUDENT', 'student_id' => $this->s->childA->id, 'package_id' => $this->part, 'weekdays' => [1, 2], 'room_id' => $this->room->id, 'start_date' => '2027-01-04'])
        ->assertStatus(422)->assertJsonValidationErrors('weekdays');
    ($this->as)()->postJson('/api/v1/daycare/enrolments', ['source' => 'STUDENT', 'student_id' => $this->s->childA->id, 'package_id' => $this->part, 'weekdays' => [1, 2, 5], 'room_id' => $this->room->id, 'start_date' => '2027-01-04'])->assertCreated();

    $places = collect(($this->as)()->getJson("/api/v1/daycare/rooms?school_id={$this->school->id}")->json('data'))->firstWhere('id', $this->room->id)['places'];
    expect($places)->toBe(['1' => 0, '2' => 1, '3' => 1, '4' => 1, '5' => 1]);

    $third = newChild(['package_id' => $this->full, 'room_id' => $this->room->id, 'start_date' => '2027-01-04']);
    $third['child']['first_name_en'] = 'Zara';
    $third['child']['parent_phone'] = '0507770000';
    ($this->as)()->postJson('/api/v1/daycare/enrolments', $third)->assertStatus(422)->assertJsonValidationErrors('room_id');
});

it('invoices drop-in visits when they are booked', function () {
    $id = ($this->as)()->postJson('/api/v1/daycare/enrolments', newChild(['package_id' => $this->dropIn, 'room_id' => $this->room->id, 'start_date' => '2027-01-04', 'charge_deposit' => false]))->assertCreated()->json('data.enrolment.id');
    ($this->as)()->postJson("/api/v1/daycare/enrolments/{$id}/visits", ['date' => '2027-01-07'])->assertCreated();
    ($this->as)()->postJson("/api/v1/daycare/enrolments/{$id}/visits", ['date' => '2027-01-07'])->assertStatus(422);
    ($this->as)()->postJson("/api/v1/daycare/enrolments/{$id}/visits", ['date' => '2027-01-09'])->assertStatus(422); // Saturday
    $show = ($this->as)()->getJson("/api/v1/daycare/enrolments/{$id}")->assertOk()->json('data');
    expect($show['invoices'])->toHaveCount(2)->and(collect($show['invoices'])->pluck('total')->sort()->values()->all())->toBe(['189.00', '525.00']);

    ($this->as)()->patchJson("/api/v1/daycare/enrolments/{$id}", ['end_date' => '2027-01-31'])->assertOk();
    expect(DB::table('daycare_enrolments')->where('id', $id)->value('status'))->toBe('ENDED');
});

it('keeps daycare to staff allowed to enrol', function () {
    $this->actingAsUser($this->s->teacherUser)->getJson('/api/v1/daycare/enrolments')->assertForbidden();
    $this->actingAsUser($this->s->teacherUser)->postJson('/api/v1/daycare/enrolments', [])->assertForbidden();
});

it('gives a child in a class a daycare place that keeps their own daycare fee', function () {
    $child = $this->s->childA; // in class A, a class of their own
    $fee = (string) Str::uuid();
    DB::table('student_services')->insert(['id' => $fee, 'tenant_id' => $this->tenant->id, 'student_id' => $child->id, 'academic_year_id' => $this->s->year->id, 'service' => 'DAYCARE', 'plan' => 'MONTHLY', 'amount' => '350.00', 'start_date' => '2027-01-01', 'exemption' => 'NONE']);
    // Another fee from the same day, with a higher id, must not hide the daycare fee.
    DB::table('student_services')->insert(['id' => 'ffffffff-ffff-4fff-8fff-ffffffffffff', 'tenant_id' => $this->tenant->id, 'student_id' => $child->id, 'academic_year_id' => $this->s->year->id, 'service' => 'TRANSPORT', 'plan' => 'MONTHLY', 'amount' => '300.00', 'start_date' => '2027-01-01', 'exemption' => 'NONE']);

    $waiting = ($this->as)()->getJson("/api/v1/daycare/unplaced?school_id={$this->school->id}")->assertOk()->json('data');
    expect($waiting)->toHaveCount(1)->and($waiting[0]['amount'])->toBe('350.00')->and($waiting[0]['student']['id'])->toBe($child->id);
    ($this->as)()->getJson('/api/v1/students?care=both')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $child->id);

    ($this->as)()->postJson('/api/v1/daycare/places', ['items' => [['student_service_id' => $fee, 'package_id' => $this->part, 'room_id' => $this->room->id, 'weekdays' => [1, 3, 5], 'start_date' => '2027-01-04']]])
        ->assertCreated()->assertJsonPath('data.placed', 1);
    $place = DB::table('daycare_enrolments')->where('student_id', $child->id)->first();
    expect($place->student_service_id)->toBe($fee)->and((bool) $place->with_class)->toBeTrue();
    expect(DB::table('student_services')->where('id', $fee)->value('ref_id'))->toBe($this->part);
    expect(DB::table('daycare_invoices')->where('enrolment_id', $place->id)->count())->toBe(0);
    expect(($this->as)()->getJson("/api/v1/daycare/unplaced?school_id={$this->school->id}")->json('data'))->toBe([]);

    // The package price is not billed on top of the child's own fee, and class days are not extra daycare days.
    StudentAttendance::query()->forceCreate(['tenant_id' => $this->tenant->id, 'student_id' => $child->id, 'class_section_id' => $this->s->classA->id, 'date' => '2027-01-12', 'status' => 'PRESENT', 'check_in_at' => '2027-01-12 03:30:00', 'check_out_at' => '2027-01-12 09:00:00']);
    expect(($this->as)()->postJson('/api/v1/daycare/billing-run', ['period' => '2027-02'])->json('data.created'))->toBe(0);

    $students = ($this->as)()->getJson('/api/v1/students?care=both')->assertOk()->json('data');
    expect($students[0]['daycare_place']['package']['name_en'])->toBe('3 days');
    expect(collect(($this->as)()->getJson('/api/v1/students?care=class')->json('data'))->pluck('id'))->not->toContain($child->id);

    // Wednesday 6 Jan 2027: on the register, coming from class A.
    $today = ($this->as)()->getJson("/api/v1/daycare/today?school_id={$this->school->id}&date=2027-01-06")->assertOk()->json('data');
    expect($today)->toHaveCount(1)->and($today[0]['class'])->toBe($this->s->classA->name);
    expect(($this->as)()->getJson("/api/v1/daycare/today?school_id={$this->school->id}&date=2027-01-05")->json('data'))->toBe([]);

    ($this->as)()->postJson('/api/v1/daycare/places', ['items' => [['student_service_id' => $fee, 'package_id' => $this->part, 'room_id' => $this->room->id, 'weekdays' => [1, 3, 5]]]])->assertStatus(422);
});
