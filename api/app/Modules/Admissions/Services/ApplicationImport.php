<?php

namespace App\Modules\Admissions\Services;

use App\Modules\Academics\Models\Program;
use App\Modules\Admissions\Models\AdmissionApplication;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use ResourceBundle;
use Throwable;

/**
 * Applications from a registration export (CSV or Excel): every row is read
 * and checked first, nothing is saved, then the rows that passed become
 * applications. A row with every required answer is SUBMITTED; a row that
 * has the child's name, birth date, gender and class but misses other
 * required answers is saved as a DRAFT; anything less, and duplicates, are
 * skipped with the reason.
 */
class ApplicationImport
{
    public const MAX_ROWS = 2000;

    /** The columns of the nursery's registration export, in its order. */
    public const COLUMNS = [
        'id', 'full_name', 'profile_image', 'dob', 'nationality', 'religion', 'age', 'gender', 'emirates_id', 'passport_no',
        'mother_tongue', 'languages_known', 'position_in_family', 'other_position', 'allergy', 'health_declarion',
        'acknowledgement_name', 'admission_to', 'created_at', 'updated_at', 'father_name', 'mother_name',
        'father_nationality', 'mother_nationality', 'father_occupation', 'mother_occupation', 'father_phone', 'mother_phone',
        'father_email', 'mother_email', 'home_tel', 'home_address', 'primary_emergency_contact', 'primary_emergency_phone',
        'primary_emergency_relation', 'secondary_emergency_contact', 'secondary_emergency_phone', 'secondary_emergency_relation',
    ];

    /** Other spellings of a column that mean the same answer. */
    private const ALIASES = ['health_declaration' => 'health_declarion', 'date_of_birth' => 'dob', 'name' => 'full_name', 'class' => 'admission_to', 'program' => 'admission_to'];

    /** Field of the form => what the row shows it as, for the reasons a row is a draft. */
    private const FIELD_COLUMNS = [
        'child.nationality' => 'nationality', 'child.religion' => 'religion', 'child.mother_tongue' => 'mother_tongue',
        'child.emirates_id' => 'emirates_id', 'child.passport_no' => 'passport_no', 'child.position' => 'position_in_family',
        'child.position_other' => 'other_position', 'acknowledgement_name' => 'acknowledgement_name', 'health' => 'health_declarion',
        'father.name' => 'father_name', 'father.nationality' => 'father_nationality', 'father.phone' => 'father_phone', 'father.email' => 'father_email',
        'mother.name' => 'mother_name', 'mother.nationality' => 'mother_nationality', 'mother.phone' => 'mother_phone', 'mother.email' => 'mother_email',
        'emergency.0.phone' => 'primary_emergency_phone', 'emergency.1.phone' => 'secondary_emergency_phone',
        'child.date_of_birth' => 'dob', 'child.full_name_en' => 'full_name', 'child.gender' => 'gender', 'program_id' => 'admission_to',
    ];

    private const DEMONYMS = [
        'emirati' => 'AE', 'uae' => 'AE', 'indian' => 'IN', 'pakistani' => 'PK', 'filipino' => 'PH', 'filipina' => 'PH', 'philippine' => 'PH',
        'egyptian' => 'EG', 'jordanian' => 'JO', 'lebanese' => 'LB', 'syrian' => 'SY', 'palestinian' => 'PS', 'iraqi' => 'IQ', 'saudi' => 'SA',
        'omani' => 'OM', 'kuwaiti' => 'KW', 'bahraini' => 'BH', 'qatari' => 'QA', 'yemeni' => 'YE', 'sudanese' => 'SD', 'moroccan' => 'MA',
        'algerian' => 'DZ', 'tunisian' => 'TN', 'libyan' => 'LY', 'iranian' => 'IR', 'afghan' => 'AF', 'bangladeshi' => 'BD', 'sri lankan' => 'LK',
        'nepali' => 'NP', 'nepalese' => 'NP', 'chinese' => 'CN', 'japanese' => 'JP', 'korean' => 'KR', 'indonesian' => 'ID', 'malaysian' => 'MY',
        'british' => 'GB', 'uk' => 'GB', 'english' => 'GB', 'american' => 'US', 'usa' => 'US', 'canadian' => 'CA', 'australian' => 'AU',
        'french' => 'FR', 'german' => 'DE', 'italian' => 'IT', 'spanish' => 'ES', 'dutch' => 'NL', 'irish' => 'IE', 'russian' => 'RU',
        'ukrainian' => 'UA', 'turkish' => 'TR', 'south african' => 'ZA', 'nigerian' => 'NG', 'kenyan' => 'KE', 'ethiopian' => 'ET',
        'somali' => 'SO', 'ghanaian' => 'GH', 'ugandan' => 'UG', 'brazilian' => 'BR', 'mexican' => 'MX', 'new zealander' => 'NZ',
        'romanian' => 'RO', 'polish' => 'PL', 'greek' => 'GR', 'portuguese' => 'PT', 'swedish' => 'SE', 'swiss' => 'CH', 'belgian' => 'BE',
        'thai' => 'TH', 'vietnamese' => 'VN', 'singaporean' => 'SG', 'uzbek' => 'UZ', 'kazakh' => 'KZ', 'azerbaijani' => 'AZ', 'armenian' => 'AM',
    ];

    private const RELIGIONS = ['islam' => 'ISLAM', 'muslim' => 'ISLAM', 'christian' => 'CHRISTIANITY', 'christianity' => 'CHRISTIANITY', 'catholic' => 'CHRISTIANITY',
        'hindu' => 'HINDUISM', 'hinduism' => 'HINDUISM', 'buddhist' => 'BUDDHISM', 'buddhism' => 'BUDDHISM', 'sikh' => 'SIKHISM', 'sikhism' => 'SIKHISM',
        'jewish' => 'JUDAISM', 'judaism' => 'JUDAISM', 'other' => 'OTHER', 'others' => 'OTHER', 'none' => 'NONE', 'prefer not to say' => 'NONE'];

    private const POSITIONS = ['only' => 'ONLY', 'only child' => 'ONLY', 'oldest' => 'OLDEST', 'eldest' => 'OLDEST', 'first' => 'OLDEST', 'elder' => 'OLDEST',
        'middle' => 'MIDDLE', 'youngest' => 'YOUNGEST', 'last' => 'YOUNGEST', 'younger' => 'YOUNGEST', 'other' => 'OTHER', 'others' => 'OTHER'];

    private ?array $countries = null;

    /** A blank file in the export's layout, with a made-up example on its own sheet. */
    public function template(): Spreadsheet
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Applications');
        $sheet->fromArray([self::COLUMNS], null, 'A1');
        $sheet->getStyle('A1:AL1')->getFont()->setBold(true);
        $sheet->freezePane('A2');
        foreach (range(1, count(self::COLUMNS)) as $c) {
            $sheet->getColumnDimensionByColumn($c)->setWidth(20);
        }
        $example = $book->createSheet()->setTitle('Example');
        $example->fromArray([self::COLUMNS, [
            '1001', 'Maitha Ahmed Al Nuaimi', '', '2023-03-14', 'United Arab Emirates', 'Islam', '3', 'Female', '784-2023-1234567-1', 'N1234567',
            'Arabic', 'English', 'Youngest', '', 'Peanuts', 'My child has no medical condition', 'Amna Al Nuaimi',
            $this->programs()->first()?->name_en ?? 'Foundation Stage 1', '2026-11-02 09:15:00', '2026-11-02 09:15:00', 'Ahmed Al Nuaimi', 'Amna Al Nuaimi',
            'United Arab Emirates', 'United Arab Emirates', 'Engineer', 'Teacher', '0501112233', '0504445566',
            'ahmed@example.com', 'amna@example.com', '043334444', 'Villa 5, Street 12, Al Muroor, Abu Dhabi', 'Mariam Al Nuaimi', '0502223344', 'Aunt', '', '', '',
        ]], null, 'A1');
        $example->getStyle('A1:AL1')->getFont()->setBold(true);
        $help = $book->createSheet()->setTitle('Help');
        $notes = [
            'Put one child on each row of the Applications sheet, from row 2. Row 1 keeps the column names.',
            'The Example sheet shows a made-up row. It is never imported.',
            'Required: full_name, dob, gender and admission_to. Rows without these are skipped.',
            'Rows missing religion, mother tongue, Emirates ID, passport, position in family, the acknowledgement name or either parent\'s name, nationality, phone or email are saved as drafts.',
            'Dates: YYYY-MM-DD, DD/MM/YYYY or an Excel date. Gender: Male or Female (Boy or Girl works too).',
            'Nationality: the country name (United Arab Emirates), the nationality (Emirati) or the 2-letter code (AE).',
            'admission_to: the class name as it shows in Settings. You can match other names on the preview.',
            'A child already in Admissions with the same name and date of birth is skipped. So is the same id imported before.',
            'profile_image, age and updated_at are not imported. Photos can be added on each application.',
            'Classes you can use: '.$this->programs()->pluck('name_en')->implode(', '),
        ];
        foreach ($notes as $i => $note) {
            $help->setCellValue([1, $i + 1], $note);
        }
        $help->getColumnDimension('A')->setWidth(120);
        $book->setActiveSheetIndex(0);

        return $book;
    }

    /**
     * Read and check every row. Nothing is saved.
     *
     * @param  array<string,string>  $classMap  admission_to value (lower case) => program id
     * @return array{rows: list<array>, classes: list<array>, summary: array<string,int>, error?: string}
     */
    public function check(string $path, array $classMap = []): array
    {
        $empty = ['rows' => [], 'classes' => [], 'summary' => ['total' => 0, 'submitted' => 0, 'draft' => 0, 'skipped' => 0]];
        try {
            $raw = IOFactory::load($path)->getSheet(0)->toArray(null, true, false, false);
        } catch (Throwable) {
            return $empty + ['error' => 'unreadable'];
        }
        $head = [];
        foreach ($raw[0] ?? [] as $i => $label) {
            $key = preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(trim((string) $label)));
            $key = trim((string) $key, '_');
            $head[$i] = self::ALIASES[$key] ?? $key;
        }
        if (! in_array('full_name', $head, true) || ! in_array('dob', $head, true)) {
            return $empty + ['error' => 'columns'];
        }
        if (count($raw) - 1 > self::MAX_ROWS) {
            return $empty + ['error' => 'too_many'];
        }

        $tenant = TenantContext::current()->id();
        $programs = $this->programs();
        $byName = [];
        foreach ($programs as $p) {
            foreach ([$p->name_en, $p->name_ar] as $n) {
                if ($n) {
                    $byName[mb_strtolower(trim($n))] = $p->id;
                }
            }
        }
        $existing = AdmissionApplication::query()->where('status', '!=', 'WITHDRAWN')
            ->get(['id', 'application_no', 'child_first_name_en', 'child_last_name_en', 'date_of_birth', 'form_data']);
        $byChild = $existing->keyBy(fn ($a) => $this->childKey(trim($a->child_first_name_en.' '.$a->child_last_name_en), $a->date_of_birth?->toDateString()));
        $bySource = $existing->filter(fn ($a) => isset($a->form_data['imported']['source_id']))->keyBy(fn ($a) => (string) $a->form_data['imported']['source_id']);

        $rows = [];
        $classes = [];
        $seen = [];
        $seenIds = [];
        foreach (array_slice($raw, 1) as $n => $cells) {
            $v = [];
            foreach ($head as $i => $key) {
                $v[$key] = $this->cell($cells[$i] ?? null);
            }
            if (implode('', $v) === '') {
                continue;
            }
            $rowNo = $n + 2;
            $classValue = $v['admission_to'] ?? '';
            $classKey = mb_strtolower($classValue);
            if ($classValue !== '') {
                $classes[$classKey] ??= ['value' => $classValue, 'rows' => 0, 'program_id' => $byName[$classKey] ?? null];
                $classes[$classKey]['rows']++;
            }
            $programId = $classMap[$classKey] ?? ($byName[$classKey] ?? null);
            if ($programId && ! $programs->contains('id', $programId)) {
                $programId = null;
            }
            $data = $this->answers($v, $programId);
            $dob = $data['child']['date_of_birth'] ?? null;
            $row = ['row' => $rowNo, 'child' => $v['full_name'] ?? '', 'dob' => $dob, 'class' => $classValue, 'parent' => $v['father_name'] ?: ($v['mother_name'] ?? ''), 'status' => 'SUBMITTED', 'missing' => [], 'left_out' => [], 'note' => null];

            $key = $this->childKey($v['full_name'] ?? '', $dob);
            $sourceId = $v['id'] ?? '';
            if ($sourceId !== '' && isset($bySource[$sourceId])) {
                $rows[] = ['status' => 'SKIPPED', 'note' => 'imported:'.$bySource[$sourceId]->application_no] + $row;

                continue;
            }
            if ($dob && isset($byChild[$key])) {
                $rows[] = ['status' => 'SKIPPED', 'note' => 'exists:'.$byChild[$key]->application_no] + $row;

                continue;
            }
            if (($dob && isset($seen[$key])) || ($sourceId !== '' && isset($seenIds[$sourceId]))) {
                $rows[] = ['status' => 'SKIPPED', 'note' => 'row:'.($seen[$key] ?? $seenIds[$sourceId])] + $row;

                continue;
            }

            // The least an application needs; without it the row is skipped.
            $basic = Validator::make($data, RegistrationAnswers::rules($tenant, false, false));
            $left = [];
            foreach (array_keys($basic->errors()->toArray()) as $field) {
                if (in_array($field, ['child.full_name_en', 'child.date_of_birth', 'child.gender', 'program_id', 'child'], true)) {
                    continue;
                }
                data_set($data, $field, null);
                $left[] = $field;
            }
            $hard = array_values(array_intersect(array_keys($basic->errors()->toArray()), ['child.full_name_en', 'child.date_of_birth', 'child.gender', 'program_id']));
            if ($hard) {
                $rows[] = ['status' => 'SKIPPED', 'note' => 'missing', 'missing' => $this->columnsFor($hard)] + $row;

                continue;
            }
            if ($left && Validator::make($data, RegistrationAnswers::rules($tenant, false, false))->fails()) {
                $rows[] = ['status' => 'SKIPPED', 'note' => 'unreadable'] + $row;

                continue;
            }
            $strict = Validator::make($data, RegistrationAnswers::rules($tenant, false, true));
            $missing = $strict->fails() ? $this->columnsFor(array_keys($strict->errors()->toArray())) : [];
            if ($dob) {
                $seen[$key] = $rowNo;
            }
            if ($sourceId !== '') {
                $seenIds[$sourceId] = $rowNo;
            }
            $rows[] = ['status' => $missing ? 'DRAFT' : 'SUBMITTED', 'missing' => $missing, 'left_out' => $this->columnsFor($left), 'data' => $data,
                'source' => ['source_id' => $sourceId !== '' ? $sourceId : null, 'submitted_at' => $this->dateTime($v['created_at'] ?? '')]] + $row;
        }

        $count = fn (string $s) => count(array_filter($rows, fn ($r) => $r['status'] === $s));

        return [
            'rows' => $rows,
            'classes' => array_values($classes),
            'summary' => ['total' => count($rows), 'submitted' => $count('SUBMITTED'), 'draft' => $count('DRAFT'), 'skipped' => $count('SKIPPED')],
        ];
    }

    /**
     * Save the rows that passed the check.
     *
     * @return array{submitted: int, draft: int, skipped: int}
     */
    public function run(array $checked, string $schoolId, string $yearId, string $fileName, AdmissionService $admissions): array
    {
        $saved = ['submitted' => 0, 'draft' => 0];
        $nos = [];
        DB::transaction(function () use ($checked, $schoolId, $yearId, $fileName, $admissions, &$saved, &$nos) {
            foreach ($checked['rows'] as $row) {
                if ($row['status'] === 'SKIPPED') {
                    continue;
                }
                $attributes = RegistrationAnswers::attributes($row['data'], null);
                $attributes['form_data']['imported'] = array_filter(['source_id' => $row['source']['source_id'], 'submitted_at' => $row['source']['submitted_at'], 'file' => $fileName, 'row' => $row['row']]);
                $application = $admissions->create($attributes + ['school_id' => $schoolId, 'academic_year_id' => $yearId, 'status' => $row['status'], 'source' => 'IMPORT']);
                if ($row['status'] === 'SUBMITTED' && $row['source']['submitted_at']) {
                    $application->forceFill(['submitted_at' => $row['source']['submitted_at']])->save();
                }
                $nos[] = $application->application_no;
                $saved[$row['status'] === 'SUBMITTED' ? 'submitted' : 'draft']++;
            }
        });
        $result = $saved + ['skipped' => $checked['summary']['skipped']];
        AuditLogger::write('CREATE', 'admission_import', null, TenantContext::current()->id(), after: $result + ['file' => $fileName, 'first' => $nos[0] ?? null, 'last' => end($nos) ?: null]);

        return $result;
    }

    /** The row's answers in the shape of the registration form. */
    private function answers(array $v, ?string $programId): array
    {
        $g = mb_strtolower($v['gender'] ?? '');
        $position = self::POSITIONS[mb_strtolower($v['position_in_family'] ?? '')] ?? (($v['position_in_family'] ?? '') !== '' ? 'OTHER' : null);
        $positionOther = $v['other_position'] ?? '';
        if ($position === 'OTHER' && $positionOther === '' && ! isset(self::POSITIONS[mb_strtolower($v['position_in_family'] ?? '')])) {
            $positionOther = $v['position_in_family'];
        }
        $religionRaw = $v['religion'] ?? '';
        $health = mb_strtolower($v['health_declarion'] ?? '');
        $fit = $health === '' ? null : (preg_match('/\b(no|none|nil|fit|healthy|n\/a|na|not)\b/', $health) && ! preg_match('/\b(has a|have a|yes)\b/', $health) ? 'FIT' : 'CONDITION');
        $nationality = $this->country($v['nationality'] ?? '');
        $person = fn (string $who) => [
            'name' => $v["{$who}_name"] ?? null, 'nationality' => $this->country($v["{$who}_nationality"] ?? ''),
            'occupation' => $v["{$who}_occupation"] ?? null, 'phone' => $v["{$who}_phone"] ?? null, 'email' => isset($v["{$who}_email"]) ? mb_strtolower($v["{$who}_email"]) : null,
        ];
        $contact = fn (string $p) => ['name' => $v["{$p}_emergency_contact"] ?? null, 'phone' => $v["{$p}_emergency_phone"] ?? null, 'relation' => $v["{$p}_emergency_relation"] ?? null];
        $emergency = array_values(array_filter([$contact('primary'), $contact('secondary')], fn ($c) => ($c['name'] ?? '') !== '' || ($c['phone'] ?? '') !== ''));

        $data = [
            'child' => [
                'full_name_en' => $v['full_name'] ?? null,
                'date_of_birth' => $this->date($v['dob'] ?? ''),
                'gender' => in_array($g, ['male', 'm', 'boy'], true) ? 'MALE' : (in_array($g, ['female', 'f', 'girl'], true) ? 'FEMALE' : ($g ?: null)),
                'nationality' => $nationality ?? (($v['nationality'] ?? '') !== '' ? 'OT' : null),
                'religion' => self::RELIGIONS[mb_strtolower($religionRaw)] ?? ($religionRaw !== '' ? mb_substr($religionRaw, 0, 40) : null),
                'mother_tongue' => $v['mother_tongue'] ?? null,
                'other_languages' => $v['languages_known'] ?? null,
                'emirates_id' => $v['emirates_id'] ?? null,
                'passport_no' => $v['passport_no'] ?? null,
                'position' => $position,
                'position_other' => $position === 'OTHER' ? ($positionOther ?: null) : null,
            ],
            'program_id' => $programId,
            'father' => $person('father'),
            'mother' => $person('mother'),
            'home_phone' => $v['home_tel'] ?? null,
            'home_address' => $v['home_address'] ?? null,
            'emergency' => $emergency,
            'allergies' => $v['allergy'] ?? null,
            'health' => $fit,
            'health_details' => $fit === 'CONDITION' ? $v['health_declarion'] : null,
            'acknowledgement_name' => $v['acknowledgement_name'] ?? null,
        ];
        array_walk_recursive($data, function (&$x) {
            $x = $x === '' ? null : $x;
        });

        return $data;
    }

    /** @param  list<string>  $fields @return list<string> */
    private function columnsFor(array $fields): array
    {
        return array_values(array_unique(array_map(fn ($f) => self::FIELD_COLUMNS[$f] ?? (str_starts_with($f, 'emergency') ? 'primary_emergency_contact' : (str_starts_with($f, 'father') ? 'father_name' : (str_starts_with($f, 'mother') ? 'mother_name' : $f))), $fields)));
    }

    private function childKey(string $name, ?string $dob): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($name))).'|'.$dob;
    }

    private function cell(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d H:i:s');
        }
        if (is_float($value) && floor($value) === $value) {
            $value = (int) $value;
        }

        return trim(preg_replace('/\s+/u', ' ', (string) $value));
    }

    private function date(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (is_numeric($value) && (float) $value > 20000 && (float) $value < 80000) {
            return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
        }
        foreach (['Y-m-d', 'Y-m-d H:i:s', 'Y-m-d H:i', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y/m/d', 'd/m/y', 'd M Y', 'j M Y', 'd F Y', 'j F Y', 'M j, Y', 'F j, Y'] as $format) {
            $d = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($d && $d->format($format) === $value) {
                return $d->format('Y-m-d');
            }
        }
        if (preg_match('/^(\d{4}-\d{2}-\d{2})[ T]/', $value, $m)) {
            return $m[1];
        }

        return $value; // the check reports it as not a date
    }

    private function dateTime(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        try {
            if (is_numeric($value)) {
                return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateTimeString();
            }
            $d = CarbonImmutable::parse(str_replace('/', '-', $value));

            return $d->isFuture() || $d->year < 2000 ? null : $d->toDateTimeString();
        } catch (Throwable) {
            return null;
        }
    }

    /** A country name, a nationality or a 2-letter code => the 2-letter code. */
    public function country(string $value): ?string
    {
        $v = mb_strtolower(trim($value));
        if ($v === '') {
            return null;
        }
        if (preg_match('/^[a-z]{2}$/', $v) && $v !== 'uk') {
            return strtoupper($v);
        }
        if (isset(self::DEMONYMS[$v])) {
            return self::DEMONYMS[$v];
        }
        if ($this->countries === null) {
            $this->countries = ['united arab emirates' => 'AE', 'the united arab emirates' => 'AE', 'united states of america' => 'US', 'great britain' => 'GB', 'korea' => 'KR', 'syria' => 'SY', 'palestine' => 'PS', 'russia' => 'RU'];
            foreach (['en', 'ar'] as $locale) {
                $bundle = class_exists(ResourceBundle::class) ? ResourceBundle::create($locale, 'ICUDATA-region') : null;
                foreach ($bundle?->get('Countries') ?? [] as $code => $name) {
                    if (preg_match('/^[A-Z]{2}$/', (string) $code) && ! in_array($code, ['ZZ', 'EU', 'UN', 'EZ', 'QO'], true)) {
                        $this->countries[mb_strtolower((string) $name)] ??= $code;
                    }
                }
            }
        }

        return $this->countries[$v] ?? $this->countries[preg_replace('/^the /', '', $v)] ?? null;
    }

    private function programs()
    {
        return Program::query()->where('is_active', true)->orderBy('name_en')->get(['id', 'name_en', 'name_ar']);
    }
}
