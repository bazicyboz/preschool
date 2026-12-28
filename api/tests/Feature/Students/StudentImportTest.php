<?php

require_once __DIR__.'/../SchoolSetup.php';

use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function () {
    [$this->tenant, $this->school] = $this->tenantWithSchool();
    $this->s = schoolSetup($this, $this->tenant, $this->school);
    $this->admin = $this->userWithRole($this->tenant, 'school_admin', $this->school->id);
});

function importFile(object $test, array $rows): UploadedFile
{
    $tmp = tempnam(sys_get_temp_dir(), 'tpl');
    file_put_contents($tmp, $test->actingAsUser($test->admin)->get("/api/v1/students/import/template?academic_year_id={$test->s->year->id}")->streamedContent());
    $book = IOFactory::load($tmp);
    $sheet = $book->getSheet(0);
    $sheet->removeRow(3);
    $sheet->fromArray($rows, null, 'A3');
    $out = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
    (new Xlsx($book))->save($out);

    return new UploadedFile($out, 'students.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

it('checks every row first, then imports the ready ones with families', function () {
    $dob = now()->subYears(3)->toDateString();
    $file = importFile($this, [
        ['Ali', 'Hassan', 'علي', '', $dob, 'Boy', 'AE', '784-2023-1234567-1', 'FS1 A', '', 'Hassan Ali', '0501112233', '', 'Sara Ali', '0504445566', '', 'Mona', 'Aunt', '0502223344', 'Peanuts, Eggs', 'Asthma'],
        ['Yara', 'Hassan', '', '', now()->subYears(4)->toDateString(), 'Girl', 'AE', '', 'fs1 b', '', '', '', '', 'Sara Ali', '0504445566', '', '', '', '', '', ''],
        ['Maitha', '', '', '', '2022-04-01', 'Girl', '', '', 'FS1 A', '', 'X', '0507770000', '', '', '', '', '', '', '', '', ''],
        ['Zed', '', '', '', $dob, 'Robot', 'UAE', '', 'FS3', '', '', '', '', '', '', '', '', '', '', '', ''],
    ]);

    $check = $this->actingAsUser($this->admin)->post('/api/v1/students/import/check', ['academic_year_id' => $this->s->year->id, 'file' => $file], ['Accept' => 'application/json'])->assertOk()->json('data');
    expect($check['summary'])->toBe(['total' => 4, 'ready' => 2, 'duplicate' => 1, 'error' => 1])
        ->and(collect($check['rows'])->pluck('status')->all())->toBe(['READY', 'JOINS_FAMILY', 'DUPLICATE', 'ERROR'])
        ->and($check['rows'][3]['errors'])->toContain('gender', 'nationality', 'class', 'parent');
    $this->assertDatabaseMissing('students', ['first_name_en' => 'Ali']);

    $done = $this->actingAsUser($this->admin)->postJson('/api/v1/students/import/run', ['token' => $check['token']])->assertOk()->json('data');
    expect($done)->toBe(['students' => 2, 'families' => 1]);
    $ali = DB::table('students')->where('first_name_en', 'Ali')->first();
    $yara = DB::table('students')->where('first_name_en', 'Yara')->first();
    expect($ali->family_id)->toBe($yara->family_id)->and($ali->emirates_id_last_4)->toBe('5671');
    $this->assertDatabaseHas('student_guardians', ['student_id' => $ali->id, 'relation' => 'FATHER', 'is_primary' => true]);
    $this->assertDatabaseHas('allergies', ['student_id' => $ali->id, 'allergen' => 'Eggs']);
    $this->assertDatabaseHas('emergency_contacts', ['student_id' => $ali->id, 'phone' => '+971502223344']);
    $this->assertDatabaseHas('enrollments', ['student_id' => $yara->id, 'class_section_id' => $this->s->classB->id]);
    $this->assertDatabaseHas('audit_logs', ['entity_type' => 'StudentImport', 'action' => 'CREATE']);

    $this->actingAsUser($this->admin)->postJson('/api/v1/students/import/run', ['token' => $check['token']])->assertStatus(422); // used once
});

it('keeps the import to staff who may add students', function () {
    $this->actingAsUser($this->s->teacherUser)->get("/api/v1/students/import/template?academic_year_id={$this->s->year->id}")->assertForbidden();
    $this->actingAsUser($this->admin)->post('/api/v1/students/import/check', ['academic_year_id' => $this->s->year->id, 'file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])->assertStatus(422);
});
