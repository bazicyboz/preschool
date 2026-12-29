@php
    $rtl = $lang === 'ar';
    $L = fn (string $en, string $ar) => $rtl ? $ar : $en;
    $d = $app->form_data ?? [];
    $c = $d['child'] ?? [];
    $f = $d['father'] ?? [];
    $m = $d['mother'] ?? [];
    $e = array_values($d['emergency_contacts'] ?? []);
    $h = $d['health'] ?? [];
    $v = fn ($x) => ($x === null || $x === '') ? '' : e($x);
    $religions = ['ISLAM' => ['Islam', 'الإسلام'], 'CHRISTIANITY' => ['Christianity', 'المسيحية'], 'HINDUISM' => ['Hinduism', 'الهندوسية'], 'BUDDHISM' => ['Buddhism', 'البوذية'], 'SIKHISM' => ['Sikhism', 'السيخية'], 'JUDAISM' => ['Judaism', 'اليهودية'], 'OTHER' => ['Other', 'أخرى'], 'NONE' => ['Prefer not to say', 'أفضّل عدم الإجابة']];
    $positions = ['ONLY' => ['Only child', 'طفل وحيد'], 'OLDEST' => ['Oldest', 'الأكبر'], 'MIDDLE' => ['Middle', 'الأوسط'], 'YOUNGEST' => ['Youngest', 'الأصغر'], 'OTHER' => ['Other', 'غير ذلك']];
    $pick = fn (array $list, ?string $key) => $key ? ($list[$key][$rtl ? 1 : 0] ?? $key) : '';
    $name = $rtl && ! empty($c['full_name_ar']) ? $c['full_name_ar'] : ($c['full_name_en'] ?? trim($app->child_first_name_en.' '.$app->child_last_name_en));
    $program = $app->program ? ($rtl && $app->program->name_ar ? $app->program->name_ar : $app->program->name_en) : '';
    $age = $app->date_of_birth ? (int) floor($app->date_of_birth->diffInYears(now())) : null;
    $health = ($h['declaration'] ?? null) === 'CONDITION' ? $L('Has a condition or takes medicine', 'لديه حالة صحية أو يتناول دواء').(! empty($h['details']) ? ': '.$h['details'] : '') : (($h['declaration'] ?? null) === 'FIT' ? $L('No medical condition', 'لا توجد حالة صحية') : '');
    $days = [1 => ['Monday', 'الاثنين'], 2 => ['Tuesday', 'الثلاثاء'], 3 => ['Wednesday', 'الأربعاء'], 4 => ['Thursday', 'الخميس'], 5 => ['Friday', 'الجمعة'], 6 => ['Saturday', 'السبت'], 7 => ['Sunday', 'الأحد']];
    $booked = $daysNeeded ?: ($daycare?->weekdays ?? []);
    // Keeps numbers, dates and emails left to right inside Arabic text (works in the PDF too).
    $ltr = "\u{202A}";
    $end = "\u{202C}";
@endphp
<!doctype html>
<html lang="{{ $lang }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
<meta charset="utf-8">
<title>{{ $L('Registration form', 'استمارة التسجيل') }} {{ $app->application_no }}</title>
<style>
    body { font-family: dejavusans, 'DejaVu Sans', {{ $rtl ? "'Noto Sans Arabic', " : '' }}Arial, sans-serif; color: #222; font-size: 10pt; margin: 0; }
    .page { max-width: 760px; margin: 0 auto; padding: 18px; }
    .logo { height: 64px; margin-bottom: 8px; }
    .brand { font-size: 16pt; font-weight: bold; color: #2a9d8f; margin-bottom: 8px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
    td, th { border: 1px solid #b9b9b9; padding: 6px 8px; vertical-align: middle; text-align: {{ $rtl ? 'right' : 'left' }}; }
    .title { text-align: center; font-size: 15pt; padding: 10px; }
    .band { background: #fff9a6; text-align: center; font-weight: bold; font-size: 9.5pt; letter-spacing: .5px; }
    .k { font-weight: bold; }
    .photo { width: 150px; text-align: center; }
    .photo img { max-width: 130px; max-height: 150px; }
    .day { text-align: center; font-size: 9pt; }
    .on { background: #eaf7ef; font-weight: bold; }
    .sign td { border: 0; padding: 18px 4px 0; }
    .muted { color: #777; font-size: 8.5pt; }
    @media print { .page { padding: 0; } }
</style>
</head>
<body>
<div class="page">
    @if ($logo)
        <img class="logo" src="{{ $logo }}" alt="">
    @else
        <div class="brand">{{ $school }}</div>
    @endif

    <table>
        <tr><td class="title" colspan="3">{{ $L('REGISTRATION FORM', 'استمارة التسجيل') }}</td></tr>
        <tr><td class="band" colspan="3">{{ $L('CHILD DATA', 'بيانات الطفل') }}</td></tr>
        <tr>
            <td colspan="2"><span class="k">{{ $L('Full Name', 'الاسم الكامل') }}:</span> {{ $name }}</td>
            <td class="photo" rowspan="5">@if ($photo)<img src="{{ $photo }}" alt="">@endif</td>
        </tr>
        <tr><td colspan="2"><span class="k">{{ $L('Admission To', 'التسجيل في') }}:</span> {{ $program }}</td></tr>
        <tr>
            <td><span class="k">{{ $L('Date of Birth', 'تاريخ الميلاد') }}:</span> {!! $ltr !!}{{ $app->date_of_birth?->toDateString() }}{!! $end !!}</td>
            <td><span class="k">{{ $L('Age', 'العمر') }}:</span> {{ $age }}</td>
        </tr>
        <tr>
            <td><span class="k">{{ $L('Nationality', 'الجنسية') }}:</span> {{ $nationality }}</td>
            <td><span class="k">{{ $L('Gender', 'الجنس') }}:</span> {{ $app->gender === 'MALE' ? $L('Male', 'ذكر') : ($app->gender === 'FEMALE' ? $L('Female', 'أنثى') : '') }}</td>
        </tr>
        <tr>
            <td><span class="k">{{ $L('Emirates ID', 'الهوية الإماراتية') }}:</span> {!! $ltr !!}{{ $emiratesId }}{!! $end !!}</td>
            <td><span class="k">{{ $L('Passport No', 'رقم الجواز') }}:</span> {!! $ltr !!}{{ $passport }}{!! $end !!}</td>
        </tr>
        <tr>
            <td><span class="k">{{ $L('Mother Tongue', 'اللغة الأم') }}:</span> {{ $c['mother_tongue'] ?? '' }}</td>
            <td colspan="2"><span class="k">{{ $L('Other Languages Known', 'لغات أخرى') }}:</span> {{ $c['other_languages'] ?? '' }}</td>
        </tr>
        <tr>
            <td><span class="k">{{ $L('Religion', 'الديانة') }}:</span> {{ $pick($religions, $c['religion'] ?? null) }}</td>
            <td colspan="2"><span class="k">{{ $L('Position of Child in Family', 'ترتيب الطفل بين إخوته') }}:</span> {{ $pick($positions, $c['position_in_family'] ?? null) }}{{ ! empty($c['position_other']) ? ' ('.$c['position_other'].')' : '' }}</td>
        </tr>
        <tr><td colspan="3"><span class="k">{{ $L('Any allergies?', 'أي حساسية؟') }}:</span> {{ ($h['allergies'] ?? '') !== '' ? $h['allergies'] : $L('No', 'لا') }}</td></tr>
        <tr><td colspan="3"><span class="k">{{ $L('Health Declaration', 'الإقرار الصحي') }}:</span> {{ $health }}</td></tr>
    </table>

    <table>
        <tr><td class="band" colspan="2">{{ $L('FAMILY DATA', 'بيانات العائلة') }}</td></tr>
        @foreach ([[$L("Father's Name", 'اسم الأب'), $L("Mother's Name", 'اسم الأم'), 'name'], [$L('Nationality', 'الجنسية'), $L('Nationality', 'الجنسية'), 'nationality'], [$L('Occupation', 'المهنة'), $L('Occupation', 'المهنة'), 'occupation'], [$L('Phone No', 'رقم الهاتف'), $L('Phone No', 'رقم الهاتف'), 'phone'], [$L('Email ID', 'البريد الإلكتروني'), $L('Email ID', 'البريد الإلكتروني'), 'email']] as [$fl, $ml, $key])
            <tr>
                <td style="width:50%"><span class="k">{{ $fl }}:</span> @if (in_array($key, ['phone', 'email'])){!! $ltr !!}{{ $f[$key] ?? '' }}{!! $end !!}@else{{ $key === 'nationality' ? $country($f[$key] ?? null) : ($f[$key] ?? '') }}@endif</td>
                <td><span class="k">{{ $ml }}:</span> @if (in_array($key, ['phone', 'email'])){!! $ltr !!}{{ $m[$key] ?? '' }}{!! $end !!}@else{{ $key === 'nationality' ? $country($m[$key] ?? null) : ($m[$key] ?? '') }}@endif</td>
            </tr>
        @endforeach
        <tr><td colspan="2"><span class="k">{{ $L('Home Address', 'عنوان السكن') }}:</span> {{ $d['home_address'] ?? '' }}@if (! empty($d['home_phone'])) &nbsp; <span class="k">{{ $L('Home Tel', 'هاتف المنزل') }}:</span> <span dir="ltr">{{ $d['home_phone'] }}</span>@endif</td></tr>
    </table>

    <table>
        <tr><td class="band" colspan="8">{{ $L('EMERGENCY CONTACT PERSON', 'جهة الاتصال في حالات الطوارئ') }}</td></tr>
        <tr>
            <td colspan="4"><span class="k">{{ $L('Contact Name 1', 'اسم جهة الاتصال 1') }}:</span> {{ $e[0]['name'] ?? '' }}</td>
            <td colspan="4"><span class="k">{{ $L('Contact Name 2', 'اسم جهة الاتصال 2') }}:</span> {{ $e[1]['name'] ?? '' }}</td>
        </tr>
        <tr>
            <td colspan="4"><span class="k">{{ $L('Contact No 1', 'رقم الاتصال 1') }}:</span> {!! $ltr !!}{{ $e[0]['phone'] ?? '' }}{!! $end !!}</td>
            <td colspan="4"><span class="k">{{ $L('Contact No 2', 'رقم الاتصال 2') }}:</span> {!! $ltr !!}{{ $e[1]['phone'] ?? '' }}{!! $end !!}</td>
        </tr>
        <tr>
            <td colspan="4"><span class="k">{{ $L('Relation', 'صلة القرابة') }}:</span> {{ $e[0]['relation'] ?? '' }}</td>
            <td colspan="4"><span class="k">{{ $L('Relation', 'صلة القرابة') }}:</span> {{ $e[1]['relation'] ?? '' }}</td>
        </tr>
        <tr>
            <td class="k">{{ $L('Days Needed', 'الأيام المطلوبة') }}:</td>
            @foreach ([1, 2, 3, 4, 5, 6, 7] as $n)
                <td class="day {{ in_array($n, $booked, true) ? 'on' : '' }}">{{ in_array($n, $booked, true) ? '✓ ' : '' }}{{ $days[$n][$rtl ? 1 : 0] }}</td>
            @endforeach
        </tr>
    </table>

    @if ($services && $fees)
        @php
            $per = ['ONE_TIME' => ['one time', 'مرة واحدة'], 'ANNUAL' => ['a year', 'سنويًا'], 'TERM' => ['a term', 'لكل فصل'], 'MONTHLY' => ['a month', 'شهريًا'], 'PER_DAY' => ['a day', 'لليوم'], 'PER_HOUR' => ['an hour', 'للساعة']];
            $money = fn ($amount, $freq) => $ltr.e($amount).' '.e($fees['currency']).$end.' '.($per[$freq][$rtl ? 1 : 0] ?? '');
            $nm = fn ($row) => e($rtl && ! empty($row['name_ar']) ? $row['name_ar'] : $row['name_en']);
            $labels = ['CLASS' => ['School fee (class)', 'الرسوم الدراسية (الصف)'], 'DAYCARE' => ['Daycare', 'الرعاية النهارية'], 'TRANSPORT' => ['Transportation', 'المواصلات']];
            $totals = \App\Modules\Admissions\Services\ServiceFees::totals($fees, $services, $plans);
            $opt = fn ($o) => implode(' '.$L('or', 'أو').' ', array_map(fn ($k, $a) => $money($a, $k === 'MONTHLY' ? 'MONTHLY' : 'ANNUAL'), array_keys($o), $o));
        @endphp
        <table>
            <tr><td class="band" colspan="2">{{ $L('SERVICES AND FEES', 'الخدمات والرسوم') }}</td></tr>
            @foreach (['CLASS', 'DAYCARE', 'TRANSPORT'] as $s)
                @if (in_array($s, $services, true))
                    @php
                        $rows = match ($s) {
                            'CLASS' => $fees['CLASS']['options'] ? [$opt($fees['CLASS']['options'])] : array_map(fn ($l) => $nm($l).': '.$money($l['amount'], $l['frequency']), $fees['CLASS']['lines']),
                            'DAYCARE' => [...array_map(fn ($p) => $nm($p).': '.($p['options'] ? $opt($p['options']) : $money($p['price'], $p['billing'])), $fees['DAYCARE']['choices']), ...array_map(fn ($l) => $nm($l).': '.$money($l['amount'], $l['frequency']), $fees['DAYCARE']['one_off'])],
                            'TRANSPORT' => $fees['TRANSPORT']['choices'] ? array_map(fn ($r) => $nm($r).': '.$opt($r['options']), $fees['TRANSPORT']['choices']) : array_map(fn ($l) => $nm($l).': '.$money($l['amount'], $l['frequency']), $fees['TRANSPORT']['lines']),
                        };
                    @endphp
                    <tr><td class="k" style="width: 30%">✓ {{ $labels[$s][$rtl ? 1 : 0] }}</td><td>{!! $rows ? implode(' · ', array_map(fn ($r) => $r, $rows)) : e($L('No fee set yet', 'لم تُحدَّد رسوم بعد')) !!}</td></tr>
                @endif
            @endforeach
            @if ($totals)
                <tr><td class="k">{{ $L('Total', 'المجموع') }}</td><td><strong>{!! implode(' + ', array_map(fn ($f, $a) => $money($a, $f), array_keys($totals), $totals)) !!}</strong>@if (in_array('DAYCARE', $services, true) && count($fees['DAYCARE']['choices']) > 1) {{ $L('plus the daycare package chosen', 'إضافة إلى باقة الرعاية المختارة') }}@endif</td></tr>
            @endif
        </table>
    @endif

    <table class="sign">
        <tr>
            <td>{{ $L('Name', 'الاسم') }}: {{ $d['confirmation']['name'] ?? ($d['acknowledgement']['name'] ?? '............................................') }}</td>
            <td>{{ $L('Date', 'التاريخ') }}: ............................</td>
            <td>{{ $L('Signature', 'التوقيع') }}: ...........................</td>
        </tr>
    </table>
    <p class="muted">{!! $ltr !!}{{ $app->application_no }}{!! $end !!} · {{ $school }}@if (! empty($d['confirmation']['name'])) · {{ $L('Confirmed online by', 'أُكّد إلكترونيًا من') }} {{ $d['confirmation']['name'] }} {!! $ltr !!}{{ \Illuminate\Support\Carbon::parse($d['confirmation']['at'])->timezone('Asia/Dubai')->format('Y-m-d H:i') }}{!! $end !!}@endif</p>
</div>
</body>
</html>
