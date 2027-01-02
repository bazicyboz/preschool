<?php

namespace App\Modules\Students\Services;

use App\Modules\Academics\Models\ClassSection;
use App\Modules\Students\Models\Allergy;
use App\Modules\Students\Models\EmergencyContact;
use App\Modules\Students\Models\Enrollment;
use App\Modules\Students\Models\Family;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\MedicalProfile;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentGuardian;
use App\Support\Audit\AuditLogger;
use App\Support\Numbering\NumberSequence;
use App\Support\Phone\PhoneNumber;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Throwable;

/**
 * Students from an Excel file: a template, a check of every row before
 * anything is saved, then the import of the rows that are ready.
 */
class StudentImport
{
    public const MAX_ROWS = 2000;

    /** Column key => [English heading, Arabic heading]. Order is the template's. */
    public const COLUMNS = [
        'first_name_en' => ['Child first name *', 'الاسم الأول للطفل'],
        'last_name_en' => ['Child last name', 'اسم العائلة للطفل'],
        'first_name_ar' => ['First name in Arabic', 'الاسم الأول بالعربية'],
        'last_name_ar' => ['Last name in Arabic', 'اسم العائلة بالعربية'],
        'date_of_birth' => ['Date of birth * (YYYY-MM-DD)', 'تاريخ الميلاد'],
        'gender' => ['Gender * (Boy or Girl)', 'الجنس (ولد أو بنت)'],
        'nationality' => ['Nationality (2 letters, e.g. AE)', 'الجنسية (حرفان، مثل AE)'],
        'emirates_id' => ['Emirates ID', 'الهوية الإماراتية'],
        'class' => ['Class *', 'الصف'],
        'start_date' => ['Start date (YYYY-MM-DD)', 'تاريخ البدء'],
        'father_name' => ['Father name', 'اسم الأب'],
        'father_mobile' => ['Father mobile', 'هاتف الأب'],
        'father_email' => ['Father email', 'بريد الأب'],
        'mother_name' => ['Mother name', 'اسم الأم'],
        'mother_mobile' => ['Mother mobile', 'هاتف الأم'],
        'mother_email' => ['Mother email', 'بريد الأم'],
        'emergency_name' => ['Emergency contact name', 'اسم جهة الطوارئ'],
        'emergency_relation' => ['Emergency contact relation', 'صلة القرابة'],
        'emergency_mobile' => ['Emergency contact mobile', 'هاتف الطوارئ'],
        'allergies' => ['Allergies (comma separated)', 'الحساسية'],
        'medical_notes' => ['Medical notes', 'ملاحظات طبية'],
    ];

    public function __construct(private NumberSequence $numbers) {}

    /** The Excel template, with a Help sheet listing this year's classes. */
    public function template(string $yearId): Spreadsheet
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Students');
        $col = 1;
        foreach (self::COLUMNS as [$en, $ar]) {
            $sheet->setCellValue([$col, 1], $en);
            $sheet->setCellValue([$col, 2], $ar);
            $sheet->getColumnDimensionByColumn($col)->setWidth(22);
            $col++;
        }
        $sheet->getStyle('A1:U2')->getFont()->setBold(true);
        $sheet->getStyle('A2:U2')->getFont()->setItalic(true)->getColor()->setRGB('6B6985');
        $sheet->freezePane('A3');
        $sheet->fromArray(['Maitha', 'Al Nuaimi', 'ميثاء', 'النعيمي', '2023-03-14', 'Girl', 'AE', '784-2023-1234567-1', $this->classes($yearId)->first()?->name ?? 'FS1 A', now()->toDateString(), 'Ahmed Al Nuaimi', '0501112233', 'ahmed@example.com', 'Amna Al Nuaimi', '0504445566', '', 'Mariam Al Nuaimi', 'Aunt', '0502223344', 'Peanuts', ''], null, 'A3');
        $sheet->getStyle('A3:U3')->getFont()->getColor()->setRGB('8A88A6');
        $classes = $this->classes($yearId)->pluck('name')->all();
        if ($classes) {
            $v = $sheet->getCell('I3')->getDataValidation();
            $v->setType(DataValidation::TYPE_LIST)->setAllowBlank(false)->setShowDropDown(true)->setFormula1('Help!$A$3:$A$'.(count($classes) + 2));
            $sheet->setDataValidation('I3:I'.(self::MAX_ROWS + 2), clone $v);
        }

        $help = $book->createSheet()->setTitle('Help');
        $help->fromArray([['Classes you can use', 'الصفوف المتاحة'], ['', '']], null, 'A1');
        foreach ($classes as $i => $name) {
            $help->setCellValue([1, $i + 3], $name);
        }
        $notes = [
            'Row 3 is an example. Replace it with your first child.',
            'One row for each child. Children whose father or mother mobile is the same go into one family.',
            'A parent name and mobile are needed (father, mother or both).',
            'Gender: Boy or Girl. Dates: YYYY-MM-DD, or an Excel date.',
            'A child with the same first name and date of birth as a current student is skipped.',
        ];
        foreach ($notes as $i => $note) {
            $help->setCellValue([3, $i + 1], $note);
        }
        $help->getColumnDimension('A')->setWidth(24);
        $help->getColumnDimension('C')->setWidth(90);
        $book->setActiveSheetIndex(0);

        return $book;
    }

    /**
     * Read and check every row. Nothing is saved.
     *
     * @return array{rows: list<array>, summary: array<string,int>}
     */
    public function check(string $path, string $yearId): array
    {
        try {
            $sheet = IOFactory::load($path)->getSheet(0);
        } catch (Throwable) {
            return ['rows' => [], 'summary' => ['total' => 0, 'ready' => 0, 'duplicate' => 0, 'error' => 0], 'error' => 'unreadable'];
        }
        $raw = $sheet->toArray(null, true, false, false);
        $keys = array_keys(self::COLUMNS);
        $classes = $this->classes($yearId)->keyBy(fn ($c) => mb_strtolower(trim($c->name)));
        $existingGuardians = Guardian::query()->whereNotNull('phone')->pluck('family_id', 'phone');
        $students = Student::query()->where('status', '!=', 'WITHDRAWN')->get(['id', 'student_no', 'first_name_en', 'date_of_birth'])
            ->keyBy(fn ($s) => mb_strtolower(trim($s->first_name_en)).'|'.$s->date_of_birth?->toDateString());
        $familyKeys = [];
        $seen = [];
        $rows = [];
        $free = []; // places left in each class, so a file can't overfill one

        foreach ($raw as $i => $cells) {
            if ($i < 2) {
                continue; // the two heading rows
            }
            $v = [];
            foreach ($keys as $c => $key) {
                $v[$key] = $this->cell($cells[$c] ?? null);
            }
            if (implode('', $v) === '') {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                break;
            }
            $line = $i + 1;
            $errors = [];
            $dob = $this->date($cells[4] ?? null);
            $start = $v['start_date'] === '' ? CarbonImmutable::today()->toDateString() : $this->date($cells[9] ?? null);
            $gender = $this->gender($v['gender']);
            $class = $classes->get(mb_strtolower($v['class']));
            $fatherPhone = PhoneNumber::normalize($v['father_mobile'] ?: null);
            $motherPhone = PhoneNumber::normalize($v['mother_mobile'] ?: null);
            $eid = preg_replace('/\D+/', '', $v['emirates_id']);

            if ($v['first_name_en'] === '') {
                $errors[] = 'first_name';
            }
            if (! $dob || $dob >= CarbonImmutable::today()->toDateString() || $dob < CarbonImmutable::today()->subYears(10)->toDateString()) {
                $errors[] = 'date_of_birth';
            }
            if (! $gender) {
                $errors[] = 'gender';
            }
            if ($v['nationality'] !== '' && ! preg_match('/^[A-Za-z]{2}$/', $v['nationality'])) {
                $errors[] = 'nationality';
            }
            if ($eid !== '' && ! preg_match('/^784\d{12}$/', $eid)) {
                $errors[] = 'emirates_id';
            }
            if (! $class) {
                $errors[] = 'class';
            } elseif (! TenantContext::current()->canAccessSchool($class->school_id)) {
                $errors[] = 'class_branch';
            } else {
                $free[$class->id] ??= max(0, (int) $class->capacity - Enrollment::query()->where('class_section_id', $class->id)->where('status', 'ACTIVE')->count());
                if ($free[$class->id] <= 0) {
                    $errors[] = 'class_full';
                }
            }
            if (! $start) {
                $errors[] = 'start_date';
            }
            if (! (($v['father_name'] !== '' && $fatherPhone) || ($v['mother_name'] !== '' && $motherPhone))) {
                $errors[] = 'parent';
            }
            if (($v['father_mobile'] !== '' && ! $fatherPhone) || ($v['mother_mobile'] !== '' && ! $motherPhone)) {
                $errors[] = 'mobile';
            }
            foreach (['father_email', 'mother_email'] as $e) {
                if ($v[$e] !== '' && ! filter_var($v[$e], FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'email';
                }
            }
            if ($v['emergency_name'] !== '' && ! PhoneNumber::normalize($v['emergency_mobile'] ?: null)) {
                $errors[] = 'emergency';
            }

            $status = $errors ? 'ERROR' : 'READY';
            $note = null;
            $dupKey = mb_strtolower($v['first_name_en']).'|'.$dob;
            if (! $errors && ($existing = $students->get($dupKey))) {
                $status = 'DUPLICATE';
                $note = $existing->student_no;
            } elseif (! $errors && isset($seen[$dupKey])) {
                $status = 'DUPLICATE';
                $note = 'row '.$seen[$dupKey];
            }
            if ($status === 'READY') {
                $free[$class->id]--;
                $seen[$dupKey] = $line;
                $phones = array_values(array_filter([$fatherPhone, $motherPhone]));
                $existingFamily = collect($phones)->map(fn ($p) => $existingGuardians->get($p))->filter()->first();
                $inFile = collect($phones)->map(fn ($p) => $familyKeys[$p] ?? null)->filter()->first();
                if ($existingFamily) {
                    $status = 'JOINS_FAMILY';
                    $note = 'existing';
                } elseif ($inFile) {
                    $status = 'JOINS_FAMILY';
                    $note = 'row '.$inFile;
                }
                foreach ($phones as $p) {
                    $familyKeys[$p] ??= $line;
                }
            }

            $rows[] = [
                'row' => $line, 'status' => $status, 'errors' => array_values(array_unique($errors)), 'note' => $note,
                'child' => trim($v['first_name_en'].' '.$v['last_name_en']), 'child_ar' => trim($v['first_name_ar'].' '.$v['last_name_ar']) ?: null,
                'class' => $class?->name ?? $v['class'], 'parent' => $v['mother_name'] ?: $v['father_name'], 'parent_mobile' => $motherPhone ?? $fatherPhone ?? ($v['mother_mobile'] ?: $v['father_mobile']),
                'data' => $status === 'ERROR' || $status === 'DUPLICATE' ? null : array_merge($v, [
                    'date_of_birth' => $dob, 'start_date' => $start, 'gender' => $gender, 'class_section_id' => $class->id, 'school_id' => $class->school_id,
                    'father_mobile' => $fatherPhone, 'mother_mobile' => $motherPhone, 'emirates_id' => $eid,
                ]),
            ];
        }

        $count = fn ($s) => collect($rows)->whereIn('status', (array) $s)->count();

        return ['rows' => $rows, 'summary' => ['total' => count($rows), 'ready' => $count(['READY', 'JOINS_FAMILY']), 'duplicate' => $count('DUPLICATE'), 'error' => $count('ERROR')]];
    }

    /**
     * Import the rows that passed the check.
     *
     * @param  list<array>  $rows  rows from check()
     * @return array{students: int, families: int}
     */
    public function run(array $rows, string $yearId, bool $withMedical, bool $withIdentity): array
    {
        $ready = collect($rows)->whereIn('status', ['READY', 'JOINS_FAMILY'])->pluck('data')->filter()->values();

        return DB::transaction(function () use ($ready, $yearId, $withMedical, $withIdentity) {
            $families = [];
            $newFamilies = 0;
            $created = 0;
            foreach ($ready as $d) {
                $phones = array_values(array_filter([$d['father_mobile'], $d['mother_mobile']]));
                $familyId = collect($phones)->map(fn ($p) => $families[$p] ?? Guardian::query()->where('phone', $p)->value('family_id'))->filter()->first();
                if (! $familyId) {
                    $familyId = Family::query()->create(['family_no' => $this->numbers->next('family'), 'name' => trim(($d['last_name_en'] ?: $d['first_name_en']).' family')])->id;
                    $newFamilies++;
                }
                $guardians = [];
                foreach (['FATHER' => 'father', 'MOTHER' => 'mother'] as $relation => $who) {
                    if ($d[$who.'_name'] === '' || ! $d[$who.'_mobile']) {
                        continue;
                    }
                    $g = Guardian::query()->where('family_id', $familyId)->where('phone', $d[$who.'_mobile'])->first();
                    if (! $g) {
                        $parts = preg_split('/\s+/u', trim($d[$who.'_name']), 2);
                        $g = Guardian::query()->create(['family_id' => $familyId, 'first_name_en' => $parts[0], 'last_name_en' => $parts[1] ?? null, 'phone' => $d[$who.'_mobile'], 'email' => $d[$who.'_email'] ?: null, 'preferred_locale' => 'en']);
                    }
                    $guardians[$relation] = $g;
                }
                foreach ($phones as $p) {
                    $families[$p] = $familyId;
                }

                $student = Student::query()->create(array_filter([
                    'school_id' => $d['school_id'], 'family_id' => $familyId, 'student_no' => $this->numbers->next('student'),
                    'first_name_en' => $d['first_name_en'], 'last_name_en' => $d['last_name_en'] ?: null, 'first_name_ar' => $d['first_name_ar'] ?: null, 'last_name_ar' => $d['last_name_ar'] ?: null,
                    'date_of_birth' => $d['date_of_birth'], 'gender' => $d['gender'], 'nationality' => $d['nationality'] ? strtoupper($d['nationality']) : null,
                    'emirates_id_encrypted' => $withIdentity && $d['emirates_id'] ? $d['emirates_id'] : null, 'emirates_id_last_4' => $withIdentity && $d['emirates_id'] ? substr($d['emirates_id'], -4) : null,
                    'admission_date' => $d['start_date'], 'status' => 'ACTIVE',
                ], fn ($x) => $x !== null));
                $first = true;
                foreach ($guardians as $relation => $g) {
                    StudentGuardian::query()->create(['student_id' => $student->id, 'guardian_id' => $g->id, 'relation' => $relation, 'is_primary' => $first, 'is_billing_contact' => $first, 'can_pickup' => true, 'has_custody' => true, 'receives_notices' => true]);
                    $first = false;
                }
                ClassSection::assertHasPlace($d['class_section_id']);
                Enrollment::query()->create(['student_id' => $student->id, 'academic_year_id' => $yearId, 'class_section_id' => $d['class_section_id'], 'start_date' => $d['start_date'], 'status' => 'ACTIVE']);
                if ($d['emergency_name'] !== '') {
                    EmergencyContact::query()->create(['student_id' => $student->id, 'name' => $d['emergency_name'], 'relation' => $d['emergency_relation'] ?: 'Other', 'phone' => PhoneNumber::normalize($d['emergency_mobile']), 'can_pickup' => false, 'priority' => 1]);
                }
                if ($withMedical) {
                    foreach (array_filter(array_map('trim', explode(',', $d['allergies']))) as $allergen) {
                        Allergy::query()->create(['student_id' => $student->id, 'allergen' => mb_substr($allergen, 0, 190), 'severity' => 'MODERATE']);
                    }
                    if ($d['medical_notes'] !== '') {
                        MedicalProfile::query()->create(['student_id' => $student->id, 'conditions' => $d['medical_notes']]);
                    }
                }
                $created++;
            }
            AuditLogger::write('CREATE', 'StudentImport', null, after: ['students' => $created, 'new_families' => $newFamilies, 'academic_year_id' => $yearId]);

            return ['students' => $created, 'families' => $newFamilies];
        });
    }

    /** @return Collection<int, ClassSection> */
    private function classes(string $yearId): Collection
    {
        return ClassSection::query()->forAllowedSchools()->where('academic_year_id', $yearId)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'school_id', 'capacity']);
    }

    private function cell(mixed $v): string
    {
        return is_string($v) ? trim($v) : (is_null($v) ? '' : trim((string) $v));
    }

    private function date(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        try {
            if (is_numeric($v)) {
                return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $v))->toDateString();
            }
            $s = trim((string) $v);
            foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y'] as $format) {
                $d = CarbonImmutable::createFromFormat('!'.$format, $s);
                if ($d && $d->format($format) === $s) {
                    return $d->toDateString();
                }
            }
        } catch (Throwable) {
        }

        return null;
    }

    private function gender(string $v): ?string
    {
        return match (mb_strtolower($v)) {
            'boy', 'male', 'm', 'ولد', 'ذكر' => 'MALE',
            'girl', 'female', 'f', 'بنت', 'أنثى', 'انثى' => 'FEMALE',
            default => null,
        };
    }
}
