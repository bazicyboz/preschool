<?php

require_once __DIR__.'/../Crm/CrmTestHelpers.php';

use App\Modules\Admissions\Models\AdmissionApplication;
use App\Modules\Admissions\Services\ApplicationImport;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->crm = crmSetup($this->tenant, $this->school);
    $this->admin = $this->userWithRole($this->tenant, 'school_admin', $this->school->id);
    $this->teacher = $this->userWithRole($this->tenant, 'teacher', $this->school->id);
});

/** A CSV in the export's layout, with made-up children. */
function exportCsv(array $rows): UploadedFile
{
    $cols = ApplicationImport::COLUMNS;
    $lines = [implode(',', $cols)];
    foreach ($rows as $row) {
        $lines[] = implode(',', array_map(fn ($c) => '"'.str_replace('"', '""', (string) ($row[$c] ?? '')).'"', $cols));
    }
    $path = tempnam(sys_get_temp_dir(), 'imp').'.csv';
    file_put_contents($path, "\u{FEFF}".implode("\n", $lines));

    return new UploadedFile($path, 'export.csv', 'text/csv', null, true);
}

function exportRow(object $test, array $over = []): array
{
    return $over + [
        'id' => '501', 'full_name' => 'Hessa Khalid Al Mansoori', 'profile_image' => 'uploads/p501.jpg', 'dob' => now()->subYears(3)->format('d/m/Y'),
        'nationality' => 'United Arab Emirates', 'religion' => 'Muslim', 'age' => '3', 'gender' => 'Female', 'emirates_id' => '784-2023-7654321-2',
        'passport_no' => 'P7654321', 'mother_tongue' => 'Arabic', 'languages_known' => 'English', 'position_in_family' => 'Eldest', 'other_position' => '',
        'allergy' => 'Dust', 'health_declarion' => 'My child has no medical condition', 'acknowledgement_name' => 'Noura Al Mansoori',
        'admission_to' => $test->crm['program']->name_en, 'created_at' => '2026-10-05 08:30:00', 'updated_at' => '2026-10-05 08:30:00',
        'father_name' => 'Khalid Al Mansoori', 'mother_name' => 'Noura Al Mansoori', 'father_nationality' => 'Emirati', 'mother_nationality' => 'AE',
        'father_occupation' => 'Pilot', 'mother_occupation' => '', 'father_phone' => '0507778899', 'mother_phone' => '0506665544',
        'father_email' => 'khalid@example.com', 'mother_email' => 'noura@example.com', 'home_tel' => '026667777', 'home_address' => 'Villa 3, Al Muroor, Abu Dhabi',
        'primary_emergency_contact' => 'Fatima Al Mansoori', 'primary_emergency_phone' => '0501231234', 'primary_emergency_relation' => 'Grandmother',
    ];
}

it('checks an export, then saves complete rows as submitted and the rest as drafts, skipping duplicates', function () {
    $existing = $this->actingAsUser($this->admin)->postJson('/api/v1/applications', [
        'school_id' => $this->school->id, 'academic_year_id' => $this->crm['year']->id, 'program_id' => $this->crm['program']->id,
        'child_first_name_en' => 'Salem', 'child_last_name_en' => 'Al Ketbi', 'date_of_birth' => now()->subYears(2)->toDateString(), 'gender' => 'MALE',
    ])->assertCreated()->json('data');

    $file = exportCsv([
        exportRow($this),
        exportRow($this, ['id' => '502', 'full_name' => 'Rashid Al Mansoori', 'gender' => 'Boy', 'dob' => now()->subYears(2)->toDateString(), 'religion' => '', 'mother_email' => '', 'position_in_family' => 'Twin', 'emirates_id' => '12345']),
        exportRow($this, ['id' => '503', 'full_name' => 'Salem Al Ketbi', 'dob' => now()->subYears(2)->toDateString(), 'gender' => 'Male']),
        exportRow($this, ['id' => '504']),
        exportRow($this, ['id' => '505', 'full_name' => 'Ali Hassan', 'dob' => '']),
        exportRow($this, ['id' => '506', 'full_name' => 'Mona Saeed', 'admission_to' => 'KG Blue']),
    ]);
    $base = ['school_id' => $this->school->id, 'academic_year_id' => $this->crm['year']->id];

    $this->actingAsUser($this->teacher)->post('/api/v1/applications/import/check', $base + ['file' => $file], ['Accept' => 'application/json'])->assertForbidden();
    $check = $this->actingAsUser($this->admin)->post('/api/v1/applications/import/check', $base + ['file' => $file], ['Accept' => 'application/json'])->assertOk()->json('data');
    expect($check['summary'])->toBe(['total' => 6, 'submitted' => 1, 'draft' => 1, 'skipped' => 4]);
    expect(collect($check['classes'])->firstWhere('value', 'KG Blue')['program_id'])->toBeNull();
    $rows = collect($check['rows'])->keyBy('row');
    expect($rows[3]['status'])->toBe('DRAFT')->and($rows[3]['missing'])->toContain('religion', 'mother_email', 'emirates_id')->and($rows[3]['left_out'])->toBe(['emirates_id']);
    expect($rows[4]['note'])->toBe('exists:'.$existing['application_no']);
    expect($rows[5]['note'])->toBe('row:2');
    expect($rows[6]['missing'])->toBe(['dob']);
    expect($rows[7]['missing'])->toBe(['admission_to']);

    // Matching the unknown class on the preview brings that row in.
    $check = $this->actingAsUser($this->admin)->post('/api/v1/applications/import/check', $base + ['file' => $file, 'classes' => ['KG Blue' => $this->crm['program']->id]], ['Accept' => 'application/json'])->json('data');
    expect($check['summary'])->toBe(['total' => 6, 'submitted' => 2, 'draft' => 1, 'skipped' => 3]);

    $this->actingAsUser($this->admin)->postJson('/api/v1/applications/import/run', ['token' => $check['token']])->assertOk()
        ->assertJsonPath('data', ['submitted' => 2, 'draft' => 1, 'skipped' => 3]);
    $this->actingAsUser($this->admin)->postJson('/api/v1/applications/import/run', ['token' => $check['token']])->assertStatus(422);

    $hessa = AdmissionApplication::query()->withoutGlobalScopes()->where('child_first_name_en', 'Hessa')->firstOrFail();
    expect($hessa->status)->toBe('SUBMITTED')->and($hessa->source)->toBe('IMPORT')->and($hessa->nationality)->toBe('AE')
        ->and($hessa->submitted_at->toDateTimeString())->toBe('2026-10-05 08:30:00')->and($hessa->emirates_id_last_4)->toBe('3212');
    expect($hessa->form_data['child'])->toMatchArray(['religion' => 'ISLAM', 'position_in_family' => 'OLDEST', 'other_languages' => 'English'])
        ->and($hessa->form_data['father']['nationality'])->toBe('AE')->and($hessa->form_data['home_phone'])->toBe('+97126667777')
        ->and($hessa->form_data['health'])->toBe(['allergies' => 'Dust', 'declaration' => 'FIT'])->and($hessa->form_data['acknowledgement'])->toBe(['name' => 'Noura Al Mansoori'])
        ->and($hessa->form_data['imported'])->toMatchArray(['source_id' => '501', 'file' => 'export.csv']);
    $rashid = AdmissionApplication::query()->withoutGlobalScopes()->where('child_first_name_en', 'Rashid')->firstOrFail();
    expect($rashid->status)->toBe('DRAFT')->and($rashid->gender)->toBe('MALE')->and($rashid->form_data['child'])->toMatchArray(['position_in_family' => 'OTHER', 'position_other' => 'Twin']);
    expect(DB::table('audit_logs')->where('entity_type', 'admission_import')->count())->toBe(1);

    // The same file again adds nothing.
    $again = $this->actingAsUser($this->admin)->post('/api/v1/applications/import/check', $base + ['file' => $file], ['Accept' => 'application/json'])->json('data');
    expect($again['summary']['skipped'])->toBe(6)->and(collect($again['rows'])->firstWhere('row', 2)['note'])->toBe('imported:'.$hessa->application_no);

    // An uploaded application enrols with both parents from its answers.
    $principal = $this->userWithRole($this->tenant, 'principal', $this->school->id);
    $this->actingAsUser($principal)->postJson("/api/v1/applications/{$hessa->id}/status", ['status' => 'OFFERED'])->assertOk();
    $this->actingAsUser($principal)->postJson("/api/v1/applications/{$hessa->id}/enroll", ['class_section_id' => $this->crm['section']->id, 'start_date' => now()->addMonth()->toDateString()])->assertCreated();
    expect(DB::table('guardians')->whereIn('phone', ['+971507778899', '+971506665544'])->count())->toBe(2);
})->skip(fn () => ! class_exists(ResourceBundle::class), 'intl');

it('says when a file is not an export and gives a template', function () {
    $this->actingAsUser($this->admin)->get('/api/v1/applications/import/template')->assertOk()->assertDownload('applications-upload-template.xlsx');
    $path = tempnam(sys_get_temp_dir(), 'imp').'.csv';
    file_put_contents($path, "name_of_pet,colour\nRex,brown\n");
    $this->actingAsUser($this->admin)->post('/api/v1/applications/import/check', ['school_id' => $this->school->id, 'academic_year_id' => $this->crm['year']->id, 'file' => new UploadedFile($path, 'pets.csv', 'text/csv', null, true)], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('data.error', 'columns');
});
