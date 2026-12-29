<?php

require_once __DIR__.'/../Crm/CrmTestHelpers.php';

use App\Modules\Admissions\Models\AdmissionApplication;
use App\Modules\Admissions\Services\ServiceFees;
use App\Modules\Students\Models\Student;
use App\Modules\Transport\Models\TransportRoute;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->crm = crmSetup($this->tenant, $this->school);
    $this->admin = $this->userWithRole($this->tenant, 'school_admin', $this->school->id);
    $this->teacher = $this->userWithRole($this->tenant, 'teacher', $this->school->id);
    $this->place = ['school_id' => $this->school->id, 'academic_year_id' => $this->crm['year']->id];
    $this->route = TransportRoute::query()->forceCreate(['tenant_id' => $this->tenant->id, 'school_id' => $this->school->id, 'code' => 'R1', 'name' => 'Muroor loop']);
});

function serviceStudent(object $test): Student
{
    $app = $test->actingAsUser($test->admin)->postJson('/api/v1/applications/full', $test->place + [
        'program_id' => $test->crm['program']->id, 'child' => ['full_name_en' => 'Reem Al Mazrouei', 'date_of_birth' => now()->subYears(3)->toDateString(), 'gender' => 'FEMALE'],
        'father' => ['name' => 'Saeed Al Mazrouei', 'phone' => '0501230000'], 'enrol_services' => ['CLASS', 'TRANSPORT'],
    ])->assertCreated()->json('data');
    $test->actingAsUser($test->admin)->postJson("/api/v1/applications/{$app['id']}/route", ['services' => ['CLASS', 'TRANSPORT'], 'plans' => ['CLASS' => 'YEARLY']])->assertOk()
        ->assertJsonPath('data.enrol_plans', ['CLASS' => 'YEARLY']);
    $principal = test()->userWithRole($test->tenant, 'principal', $test->school->id);
    $test->actingAsUser($principal)->postJson("/api/v1/applications/{$app['id']}/status", ['status' => 'OFFERED'])->assertOk();
    $id = $test->actingAsUser($principal)->postJson("/api/v1/applications/{$app['id']}/enroll", ['class_section_id' => $test->crm['section']->id, 'start_date' => '2027-01-01'])->assertCreated()->json('data.student.id');

    return Student::query()->withoutGlobalScopes()->findOrFail($id);
}

it('sets a monthly and yearly fee for each service and shows it on the application', function () {
    $this->actingAsUser($this->teacher)->getJson('/api/v1/service-fees?'.http_build_query($this->place))->assertForbidden();
    $rows = $this->actingAsUser($this->admin)->putJson('/api/v1/service-fees', $this->place + ['fees' => [
        ['service' => 'CLASS', 'ref_id' => $this->crm['program']->id, 'monthly' => '800', 'yearly' => '8500'],
        ['service' => 'TRANSPORT', 'ref_id' => $this->route->id, 'monthly' => '250', 'yearly' => ''],
    ]])->assertOk()->json('data');
    expect(collect($rows['CLASS'])->firstWhere('ref_id', $this->crm['program']->id))->toMatchArray(['monthly' => '800.00', 'yearly' => '8500.00'])
        ->and($rows['TRANSPORT'][0])->toMatchArray(['monthly' => '250.00', 'yearly' => null]);

    $app = AdmissionApplication::query()->withoutGlobalScopes()->forceCreate(['tenant_id' => $this->tenant->id, 'school_id' => $this->school->id, 'academic_year_id' => $this->crm['year']->id, 'program_id' => $this->crm['program']->id,
        'application_no' => 'ADM-T1', 'child_first_name_en' => 'Test', 'date_of_birth' => now()->subYears(3)->toDateString(), 'gender' => 'MALE', 'status' => 'SUBMITTED', 'enrol_services' => ['CLASS', 'TRANSPORT'], 'enrol_route' => 'CLASS']);
    $fees = $this->actingAsUser($this->admin)->getJson("/api/v1/applications/{$app->id}/fees")->assertOk()->json('data');
    expect($fees['CLASS']['options'])->toBe(['MONTHLY' => '800.00', 'YEARLY' => '8500.00'])->and($fees['TRANSPORT']['choices'][0]['options'])->toBe(['MONTHLY' => '250.00']);
    expect(ServiceFees::totals($fees, ['CLASS', 'TRANSPORT'], ['CLASS' => 'YEARLY']))->toBe(['ANNUAL' => '8500.00', 'MONTHLY' => '250.00']);

    // Clearing both amounts removes the fee.
    $this->actingAsUser($this->admin)->putJson('/api/v1/service-fees', $this->place + ['fees' => [['service' => 'TRANSPORT', 'ref_id' => $this->route->id, 'monthly' => null, 'yearly' => null]]])->assertOk();
    expect(DB::table('service_fees')->where('service', 'TRANSPORT')->count())->toBe(0);
});

it('gives each child services with an exemption and bills a month', function () {
    $this->actingAsUser($this->admin)->putJson('/api/v1/service-fees', $this->place + ['fees' => [
        ['service' => 'CLASS', 'ref_id' => $this->crm['program']->id, 'monthly' => '800', 'yearly' => '8500'],
        ['service' => 'TRANSPORT', 'ref_id' => $this->route->id, 'monthly' => '250'],
    ]])->assertOk();
    $student = serviceStudent($this);
    $services = $this->actingAsUser($this->admin)->getJson("/api/v1/students/{$student->id}/services")->assertOk()->json('data');
    expect($services)->toHaveCount(1)->and($services[0])->toMatchArray(['service' => 'CLASS', 'plan' => 'YEARLY', 'amount' => '8500.00']);

    $bus = $this->actingAsUser($this->admin)->postJson("/api/v1/students/{$student->id}/services", ['service' => 'TRANSPORT', 'ref_id' => $this->route->id, 'academic_year_id' => $this->crm['year']->id, 'plan' => 'MONTHLY', 'start_date' => '2027-01-01'])
        ->assertCreated()->json('data');
    expect(collect($bus)->firstWhere('service', 'TRANSPORT'))->toMatchArray(['amount' => '250.00', 'ref_name_en' => 'R1 Muroor loop']);
    $this->actingAsUser($this->admin)->postJson("/api/v1/students/{$student->id}/services", ['service' => 'DAYCARE', 'academic_year_id' => $this->crm['year']->id, 'plan' => 'MONTHLY', 'start_date' => '2027-01-01'])
        ->assertStatus(422)->assertJsonValidationErrors('amount');
    $daycare = collect($this->actingAsUser($this->admin)->postJson("/api/v1/students/{$student->id}/services", ['service' => 'DAYCARE', 'academic_year_id' => $this->crm['year']->id, 'plan' => 'MONTHLY', 'amount' => '600', 'start_date' => '2027-01-01'])
        ->assertCreated()->json('data'))->firstWhere('service', 'DAYCARE');

    // Half off transport, the daycare fully exempt; a teacher can't set either.
    $busId = collect($bus)->firstWhere('service', 'TRANSPORT')['id'];
    $this->actingAsUser($this->admin)->patchJson("/api/v1/student-services/{$busId}", ['exemption' => 'PERCENT', 'exemption_value' => 50])->assertStatus(422)->assertJsonValidationErrors('exemption_reason');
    $this->actingAsUser($this->admin)->patchJson("/api/v1/student-services/{$busId}", ['exemption' => 'PERCENT', 'exemption_value' => 50, 'exemption_reason' => 'Sibling'])->assertOk();
    $this->actingAsUser($this->admin)->patchJson("/api/v1/student-services/{$daycare['id']}", ['exemption' => 'FULL', 'exemption_reason' => 'Staff child'])->assertOk();
    $this->actingAsUser($this->teacher)->patchJson("/api/v1/student-services/{$busId}", ['exemption' => 'NONE'])->assertForbidden();
    expect(DB::table('audit_logs')->where('entity_type', 'StudentService')->where('action', 'UPDATE')->count())->toBeGreaterThanOrEqual(2);

    $preview = $this->actingAsUser($this->admin)->getJson('/api/v1/service-billing?school_id='.$this->school->id.'&month=2027-01')->assertOk()->json('data');
    expect($preview)->toMatchArray(['students' => 1, 'invoices' => 1, 'lines' => 3, 'exempt' => 1, 'total' => '8625.00']);
    $this->actingAsUser($this->admin)->postJson('/api/v1/service-billing', ['school_id' => $this->school->id, 'month' => '2027-01'])->assertOk()->assertJsonPath('data.invoices', 1);
    $invoice = DB::table('invoices')->where('student_id', $student->id)->first();
    expect($invoice->subtotal)->toBe('8750.00')->and($invoice->discount_total)->toBe('125.00');
    expect(DB::table('invoice_lines')->where('invoice_id', $invoice->id)->pluck('description')->all())->toContain('Transportation, January 2027 (exemption)');

    // February bills the monthly bus again but not the yearly school fee.
    $feb = $this->actingAsUser($this->admin)->getJson('/api/v1/service-billing?school_id='.$this->school->id.'&month=2027-01')->json('data');
    expect($feb['invoices'])->toBe(0)->and($feb['already'])->toBe(3);
    $next = $this->actingAsUser($this->admin)->getJson('/api/v1/service-billing?school_id='.$this->school->id.'&month=2027-02')->json('data');
    expect($next)->toMatchArray(['invoices' => 1, 'total' => '125.00']);

    $this->actingAsUser($this->admin)->deleteJson("/api/v1/student-services/{$busId}")->assertStatus(422);
});

it('edits a class and deletes it only when nothing is linked to it', function () {
    $empty = $this->actingAsUser($this->admin)->postJson('/api/v1/class-sections', $this->place + ['program_id' => $this->crm['program']->id, 'name' => 'FS1 Spare', 'capacity' => 12])->assertCreated()->json('data');
    $this->actingAsUser($this->admin)->patchJson("/api/v1/class-sections/{$empty['id']}", ['name' => 'FS1 Lilies', 'room' => 'Garden', 'capacity' => 14])->assertOk()->assertJsonPath('data.name', 'FS1 Lilies');
    $this->actingAsUser($this->admin)->deleteJson("/api/v1/class-sections/{$empty['id']}")->assertNoContent();
    expect(DB::table('audit_logs')->where('entity_type', 'ClassSection')->where('entity_id', $empty['id'])->where('action', 'DELETE')->exists())->toBeTrue();

    serviceStudent($this);
    $this->actingAsUser($this->admin)->deleteJson("/api/v1/class-sections/{$this->crm['section']->id}")->assertStatus(422);
});
