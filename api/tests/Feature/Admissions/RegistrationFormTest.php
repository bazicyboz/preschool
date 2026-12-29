<?php

require_once __DIR__.'/../Crm/CrmTestHelpers.php';

use App\Modules\Admissions\Models\AdmissionApplication;
use App\Modules\Admissions\Services\ServiceFees;
use App\Modules\Facility\Models\Room;
use App\Modules\Finance\Models\FeeHead;
use App\Modules\Finance\Models\FeeStructure;
use App\Modules\Finance\Models\FeeStructureItem;
use App\Modules\Transport\Models\RouteStop;
use App\Modules\Transport\Models\TransportRoute;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->crm = crmSetup($this->tenant, $this->school);
    $this->admin = $this->userWithRole($this->tenant, 'school_admin', $this->school->id);
    $this->principal = $this->userWithRole($this->tenant, 'principal', $this->school->id);
    $this->form = $this->actingAsUser($this->admin)->postJson('/api/v1/registration-forms', [
        'school_id' => $this->school->id, 'academic_year_id' => $this->crm['year']->id,
    ])->assertCreated()->json('data');
});

function registration(object $test, array $over = []): array
{
    return array_replace_recursive([
        'child' => [
            'full_name_en' => 'Maitha Ahmed Al Nuaimi', 'full_name_ar' => 'ميثاء أحمد النعيمي', 'date_of_birth' => now()->subYears(3)->toDateString(),
            'gender' => 'FEMALE', 'nationality' => 'AE', 'religion' => 'ISLAM', 'mother_tongue' => 'Arabic', 'other_languages' => 'English',
            'emirates_id' => '784-2023-1234567-1', 'passport_no' => 'N1234567', 'position' => 'YOUNGEST',
        ],
        'program_id' => $test->crm['program']->id, 'preferred_start_date' => now()->addMonths(6)->toDateString(),
        'father' => ['name' => 'Ahmed Al Nuaimi', 'nationality' => 'AE', 'occupation' => 'Engineer', 'phone' => '0501112233', 'email' => 'ahmed@example.com'],
        'mother' => ['name' => 'Amna Al Nuaimi', 'nationality' => 'AE', 'phone' => '0504445566', 'email' => 'amna@example.com'],
        'home_address' => 'Al Barsha 2, Dubai',
        'emergency' => [['name' => 'Mariam Al Nuaimi', 'phone' => '0502223344', 'relation' => 'Aunt']],
        'allergies' => 'Peanuts', 'health' => 'FIT', 'confirm' => true, 'signed_name' => 'Amna Al Nuaimi', 'consent_version' => 'registration-v1', 'locale' => 'ar',
    ], $over);
}

it('shows the public form and saves each registration as a submitted application', function () {
    $key = $this->form['public_key'];
    $this->getJson("/api/v1/public/registration/{$key}")->assertOk()->assertJsonPath('data.school.id', $this->school->id)->assertJsonCount(1, 'data.programs');

    Storage::fake('local');
    $body = registration($this) + ['photo' => UploadedFile::fake()->image('maitha.jpg', 300, 300)];
    $ref = $this->post("/api/v1/public/registration/{$key}", $body, ['Accept' => 'application/json'])->assertCreated()->json('reference');
    expect($ref)->toStartWith('ADM-');

    $app = AdmissionApplication::query()->withoutGlobalScopes()->where('application_no', $ref)->firstOrFail();
    expect($app->status)->toBe('SUBMITTED')->and($app->source)->toBe('ONLINE_FORM')->and($app->child_first_name_en)->toBe('Maitha')
        ->and($app->child_last_name_en)->toBe('Ahmed Al Nuaimi')->and($app->emirates_id_encrypted)->toBe('784202312345671')
        ->and($app->emirates_id_last_4)->toBe('5671')->and($app->form_data['father']['phone'])->toBe('+971501112233')
        ->and($app->form_data['child']['passport_last_4'])->toBe('4567');
    $this->assertDatabaseMissing('admission_applications', ['emirates_id_encrypted' => '784202312345671']);

    $list = $this->actingAsUser($this->admin)->getJson('/api/v1/applications?filter[source]=ONLINE_FORM')->assertOk()->json('data');
    expect($list)->toHaveCount(1)->and($list[0])->not->toHaveKey('emirates_id_encrypted');
    $this->actingAsUser($this->admin)->get("/api/v1/applications/{$app->id}/photo")->assertOk();
    $this->actingAsUser($this->admin)->getJson('/api/v1/registration-forms')->assertJsonPath('data.0.submissions', 1);
});

it('checks the answers and blocks bots and closed forms', function () {
    $key = $this->form['public_key'];
    $this->postJson("/api/v1/public/registration/{$key}", registration($this, ['child' => ['full_name_en' => '']]))->assertStatus(422)->assertJsonValidationErrors('child.full_name_en');
    $this->postJson("/api/v1/public/registration/{$key}", registration($this, ['child' => ['emirates_id' => '123']]))->assertStatus(422)->assertJsonValidationErrors('child.emirates_id');
    $this->postJson("/api/v1/public/registration/{$key}", registration($this, ['website' => 'spam']))->assertStatus(422);

    $this->actingAsUser($this->admin)->patchJson("/api/v1/registration-forms/{$this->form['id']}", ['is_active' => false])->assertOk();
    $this->postJson("/api/v1/public/registration/{$key}", registration($this))->assertNotFound();
    $this->getJson('/api/v1/public/registration/nope')->assertNotFound();
});

it('enrols an online registration with both parents, emergency contact and identity', function () {
    $ref = $this->postJson("/api/v1/public/registration/{$this->form['public_key']}", registration($this))->assertCreated()->json('reference');
    $app = AdmissionApplication::query()->withoutGlobalScopes()->where('application_no', $ref)->firstOrFail();
    $this->actingAsUser($this->principal)->postJson("/api/v1/applications/{$app->id}/status", ['status' => 'OFFERED'])->assertOk();

    $student = $this->actingAsUser($this->principal)->postJson("/api/v1/applications/{$app->id}/enroll", [
        'class_section_id' => $this->crm['section']->id, 'start_date' => now()->addMonths(6)->toDateString(),
    ])->assertCreated()->json('data.student');

    expect(collect($student['guardians'])->pluck('relation')->all())->toBe(['FATHER', 'MOTHER']);
    $this->assertDatabaseHas('emergency_contacts', ['student_id' => $student['id'], 'name' => 'Mariam Al Nuaimi', 'phone' => '+971502223344']);
    $this->assertDatabaseHas('students', ['id' => $student['id'], 'emirates_id_last_4' => '5671', 'religion' => 'ISLAM', 'home_language' => 'Arabic']);
    $this->assertDatabaseHas('guardians', ['first_name_en' => 'Amna', 'last_name_en' => 'Al Nuaimi', 'phone' => '+971504445566', 'preferred_locale' => 'ar']);
});

it('keeps registration forms to staff who may manage them', function () {
    $teacher = $this->userWithRole($this->tenant, 'teacher', $this->school->id);
    $this->actingAsUser($teacher)->getJson('/api/v1/registration-forms')->assertForbidden();
    [$otherTenant, $otherSchool] = $this->tenantWithSchool();
    $outsider = $this->userWithRole($otherTenant, 'school_admin', $otherSchool->id);
    $this->actingAsUser($outsider)->getJson('/api/v1/registration-forms')->assertJsonCount(0, 'data');
    $this->actingAsUser($outsider)->patchJson("/api/v1/registration-forms/{$this->form['id']}", ['is_active' => false])->assertNotFound();
});

it('lets staff send an online registration to daycare instead of a class', function () {
    $ref = $this->postJson("/api/v1/public/registration/{$this->form['public_key']}", registration($this))->assertCreated()->json('reference');
    $app = AdmissionApplication::query()->withoutGlobalScopes()->where('application_no', $ref)->firstOrFail();
    $this->actingAsUser($this->admin)->postJson("/api/v1/applications/{$app->id}/route", ['route' => 'DAYCARE'])->assertOk()->assertJsonPath('data.enrol_route', 'DAYCARE');
    $this->actingAsUser($this->principal)->postJson("/api/v1/applications/{$app->id}/status", ['status' => 'OFFERED'])->assertOk();

    $room = Room::query()->forceCreate(['tenant_id' => $this->tenant->id, 'school_id' => $this->school->id, 'class_section_id' => $this->crm['section']->id, 'name_en' => 'Toddlers', 'children_per_staff' => 4, 'capacity' => 6]);
    $package = $this->actingAsUser($this->admin)->postJson('/api/v1/daycare/packages', ['school_id' => $this->school->id, 'name_en' => 'Full day', 'billing' => 'MONTHLY', 'days_per_week' => 5, 'start_time' => '07:30', 'end_time' => '17:30', 'price' => '3200'])->json('data.id');
    $this->actingAsUser($this->admin)->postJson('/api/v1/daycare/enrolments', ['source' => 'APPLICATION', 'application_id' => $app->id, 'package_id' => $package, 'room_id' => $room->id, 'start_date' => now()->addMonth()->toDateString()])->assertCreated();

    $shown = $this->actingAsUser($this->admin)->getJson("/api/v1/applications/{$app->id}")->assertOk()->json('data');
    expect($shown['status'])->toBe('ENROLLED')->and($shown['enrol_route'])->toBe('DAYCARE')->and($shown['daycare_enrolment']['package']['name_en'])->toBe('Full day');
    $this->actingAsUser($this->admin)->postJson("/api/v1/applications/{$app->id}/route", ['route' => 'CLASS'])->assertStatus(422);
});

it('prints the registration form and downloads it as a PDF, masking identity for staff without access', function () {
    $ref = $this->postJson("/api/v1/public/registration/{$this->form['public_key']}", registration($this))->assertCreated()->json('reference');
    $app = AdmissionApplication::query()->withoutGlobalScopes()->where('application_no', $ref)->firstOrFail();

    $officer = $this->userWithRole($this->tenant, 'admission_officer', $this->school->id);
    $masked = $this->actingAsUser($officer)->get("/api/v1/applications/{$app->id}/form")->assertOk()->getContent();
    expect($masked)->toContain('REGISTRATION FORM')->toContain('Maitha Ahmed Al Nuaimi')->toContain('Amna Al Nuaimi')->toContain('•••• 5671')
        ->not->toContain('784-2023-1234567-1')->not->toContain('N1234567');

    $full = $this->actingAsUser($this->admin)->get("/api/v1/applications/{$app->id}/form?lang=ar")->assertOk()->getContent();
    expect($full)->toContain('استمارة التسجيل')->toContain('784-2023-1234567-1')->toContain('N1234567');
    $this->assertDatabaseHas('audit_logs', ['action' => 'VIEW_SENSITIVE', 'entity_type' => 'AdmissionApplication', 'entity_id' => $app->id]);

    $pdf = $this->actingAsUser($this->admin)->get("/api/v1/applications/{$app->id}/form?format=pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(substr($pdf->getContent(), 0, 4))->toBe('%PDF');
    $this->assertDatabaseHas('audit_logs', ['action' => 'EXPORT', 'entity_type' => 'AdmissionApplication', 'entity_id' => $app->id]);

    $teacher = $this->userWithRole($this->tenant, 'teacher', $this->school->id);
    $this->actingAsUser($teacher)->get("/api/v1/applications/{$app->id}/form")->assertForbidden();
});

it('lets staff add and edit an application with every field of the registration form', function () {
    $body = registration($this, ['school_id' => $this->school->id, 'academic_year_id' => $this->crm['year']->id, 'days_needed' => [1, 3, 4], 'acknowledgement_name' => 'Amna Al Nuaimi']);
    unset($body['confirm'], $body['signed_name'], $body['consent_version'], $body['locale']);

    // Only the child's name, birth date, gender and class are needed, draft or not.
    $draft = ['school_id' => $this->school->id, 'academic_year_id' => $this->crm['year']->id, 'program_id' => $this->crm['program']->id, 'status' => 'DRAFT', 'child' => ['full_name_en' => 'Hessa Al Nuaimi', 'date_of_birth' => now()->subYears(2)->toDateString(), 'gender' => 'FEMALE']];
    $this->actingAsUser($this->admin)->postJson('/api/v1/applications/full', $draft)->assertCreated()->assertJsonPath('data.status', 'DRAFT');
    $this->actingAsUser($this->admin)->postJson('/api/v1/applications/full', ['status' => 'SUBMITTED'] + $draft)->assertCreated()->assertJsonPath('data.status', 'SUBMITTED');
    $this->actingAsUser($this->admin)->postJson('/api/v1/applications/full', ['status' => 'SUBMITTED', 'program_id' => null] + $draft)->assertStatus(422)->assertJsonValidationErrors('program_id');

    $app = $this->actingAsUser($this->admin)->postJson('/api/v1/applications/full', $body)->assertCreated()->json('data');
    expect($app['source'])->toBe('STAFF')->and($app['status'])->toBe('SUBMITTED')->and($app['child_first_name_en'])->toBe('Maitha')
        ->and($app['form_data']['father']['occupation'])->toBe('Engineer')->and($app['form_data']['days_needed'])->toBe([1, 3, 4])
        ->and($app['form_data']['emergency_contacts'][0]['phone'])->toBe('+971502223344');

    // A blank Emirates ID or passport keeps the saved one; the rest of the required answers stay required.
    $edit = $body;
    $edit['child']['full_name_en'] = 'Maitha Al Nuaimi';
    $edit['child']['emirates_id'] = '';
    $edit['child']['passport_no'] = '';
    $edit['mother']['occupation'] = 'Doctor';
    $edit['days_needed'] = [2];
    $edit['acknowledgement_name'] = 'Amna Al Nuaimi';
    unset($edit['school_id'], $edit['academic_year_id']);
    $this->actingAsUser($this->admin)->postJson("/api/v1/applications/{$app['id']}/full", $edit)->assertOk()
        ->assertJsonPath('data.child_last_name_en', 'Al Nuaimi')->assertJsonPath('data.form_data.mother.occupation', 'Doctor')->assertJsonPath('data.form_data.days_needed', [2]);
    $edit['mother']['email'] = 'not an email';
    $this->actingAsUser($this->admin)->postJson("/api/v1/applications/{$app['id']}/full", $edit)->assertStatus(422)->assertJsonValidationErrors('mother.email');
    $this->assertDatabaseHas('admission_applications', ['id' => $app['id'], 'emirates_id_last_4' => '5671']);

    $html = $this->actingAsUser($this->admin)->get("/api/v1/applications/{$app['id']}/form")->assertOk()->getContent();
    expect($html)->toContain('✓ Tuesday')->toContain('Doctor');

    $teacher = $this->userWithRole($this->tenant, 'teacher', $this->school->id);
    $this->actingAsUser($teacher)->postJson('/api/v1/applications/full', $body)->assertForbidden();
});

it('takes an online form with only the child, the class and the parent\'s consent', function () {
    $key = $this->form['public_key'];
    $minimal = ['child' => ['full_name_en' => 'Saif Al Hammadi', 'date_of_birth' => now()->subYears(2)->toDateString(), 'gender' => 'MALE'], 'program_id' => $this->crm['program']->id, 'confirm' => true, 'consent_version' => 'registration-v1'];
    $this->postJson("/api/v1/public/registration/{$key}", $minimal)->assertCreated();
    $this->postJson("/api/v1/public/registration/{$key}", ['confirm' => false] + $minimal)->assertStatus(422)->assertJsonValidationErrors('confirm');
    $this->postJson("/api/v1/public/registration/{$key}", registration($this, ['child' => ['position' => 'OTHER', 'position_other' => 'Twin']]))->assertCreated();
});

it('enrols one child in a class, daycare and transport, showing the fee for each', function () {
    $ref = $this->postJson("/api/v1/public/registration/{$this->form['public_key']}", registration($this))->assertCreated()->json('reference');
    $app = AdmissionApplication::query()->withoutGlobalScopes()->where('application_no', $ref)->firstOrFail();
    $t = ['tenant_id' => $this->tenant->id];
    $tuition = FeeHead::query()->forceCreate($t + ['code' => 'TUITION', 'name_en' => 'Tuition']);
    $bus = FeeHead::query()->forceCreate($t + ['code' => 'TRANSPORT', 'name_en' => 'Transport']);
    $structure = FeeStructure::query()->forceCreate($t + ['school_id' => $this->school->id, 'academic_year_id' => $this->crm['year']->id, 'program_id' => $this->crm['program']->id, 'name' => 'FS1 fees']);
    FeeStructureItem::query()->forceCreate($t + ['fee_structure_id' => $structure->id, 'fee_head_id' => $tuition->id, 'amount' => '24000', 'frequency' => 'ANNUAL']);
    FeeStructureItem::query()->forceCreate($t + ['fee_structure_id' => $structure->id, 'fee_head_id' => $bus->id, 'amount' => '600', 'frequency' => 'MONTHLY']);
    $room = Room::query()->forceCreate($t + ['school_id' => $this->school->id, 'class_section_id' => $this->crm['section']->id, 'name_en' => 'Toddlers', 'children_per_staff' => 4, 'capacity' => 6]);
    $package = $this->actingAsUser($this->admin)->postJson('/api/v1/daycare/packages', ['school_id' => $this->school->id, 'name_en' => 'After school', 'billing' => 'MONTHLY', 'days_per_week' => 5, 'start_time' => '13:00', 'end_time' => '17:30', 'price' => '1500'])->json('data.id');

    $this->actingAsUser($this->admin)->postJson("/api/v1/applications/{$app->id}/route", ['services' => ['TRANSPORT']])->assertStatus(422);
    $this->actingAsUser($this->admin)->postJson("/api/v1/applications/{$app->id}/route", ['services' => ['TRANSPORT', 'CLASS', 'DAYCARE']])->assertOk()
        ->assertJsonPath('data.enrol_services', ['CLASS', 'DAYCARE', 'TRANSPORT'])->assertJsonPath('data.enrol_route', 'CLASS');
    $fees = $this->actingAsUser($this->admin)->getJson("/api/v1/applications/{$app->id}/fees")->assertOk()->json('data');
    expect($fees['CLASS']['lines'][0])->toMatchArray(['name_en' => 'Tuition', 'amount' => '24000.00', 'frequency' => 'ANNUAL'])
        ->and($fees['TRANSPORT']['lines'][0])->toMatchArray(['amount' => '600.00', 'frequency' => 'MONTHLY'])
        ->and($fees['DAYCARE']['choices'][0])->toMatchArray(['name_en' => 'After school', 'options' => ['MONTHLY' => '1500.00']]);
    expect(ServiceFees::totals($fees, ['CLASS', 'DAYCARE', 'TRANSPORT']))->toBe(['ANNUAL' => '24000.00', 'MONTHLY' => '2100.00']);
    $printed = $this->actingAsUser($this->admin)->get("/api/v1/applications/{$app->id}/form")->assertOk()->getContent();
    expect($printed)->toContain('SERVICES AND FEES')->toContain('Transportation')->toContain('2100.00');

    $this->actingAsUser($this->principal)->postJson("/api/v1/applications/{$app->id}/status", ['status' => 'OFFERED'])->assertOk();
    $student = $this->actingAsUser($this->principal)->postJson("/api/v1/applications/{$app->id}/enroll", ['class_section_id' => $this->crm['section']->id, 'start_date' => now()->addMonth()->toDateString()])
        ->assertCreated()->json('data.student');
    $this->actingAsUser($this->admin)->postJson('/api/v1/daycare/enrolments', ['source' => 'STUDENT', 'student_id' => $student['id'], 'application_id' => $app->id, 'package_id' => $package, 'room_id' => $room->id, 'start_date' => now()->addMonth()->toDateString()])->assertCreated();

    $route = TransportRoute::query()->forceCreate($t + ['school_id' => $this->school->id, 'code' => 'R1', 'name' => 'Muroor loop']);
    $stop = RouteStop::query()->forceCreate($t + ['route_id' => $route->id, 'sequence' => 1, 'name' => 'Muroor Road', 'pickup_time' => '07:10']);
    $this->actingAsUser($this->admin)->putJson("/api/v1/students/{$student['id']}/transport", ['route_id' => $route->id, 'stop_id' => $stop->id, 'direction' => 'BOTH', 'academic_year_id' => $this->crm['year']->id, 'start_date' => now()->addMonth()->toDateString()])->assertCreated();

    $shown = $this->actingAsUser($this->admin)->getJson("/api/v1/applications/{$app->id}")->assertOk()->json('data');
    expect($shown['status'])->toBe('ENROLLED')->and($shown['enrol_services'])->toBe(['CLASS', 'DAYCARE', 'TRANSPORT'])
        ->and($shown['daycare_enrolment']['package']['name_en'])->toBe('After school')->and($shown['transport']['stop']['name'])->toBe('Muroor Road');
});
