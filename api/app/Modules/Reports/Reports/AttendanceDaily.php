<?php

namespace App\Modules\Reports\Reports;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Every attendance mark in the period, one line per child per day, with sign-in and sign-out. */
class AttendanceDaily extends Report
{
    private const STATUS = [
        'PRESENT' => ['Present', 'حاضر'], 'LATE' => ['Late', 'متأخر'], 'ABSENT' => ['Absent', 'غائب'], 'EXCUSED' => ['Excused', 'بعذر'],
        'HALF_DAY' => ['Half day', 'نصف يوم'], 'ON_LEAVE' => ['On leave', 'في إجازة'],
    ];

    public static function key(): string
    {
        return 'attendance.daily';
    }

    public static function permission(): string
    {
        return 'attendance.student.read';
    }

    public static function title(): array
    {
        return ['en' => 'Attendance by day', 'ar' => 'الحضور اليومي'];
    }

    public static function rules(): array
    {
        return [
            'class_section_id' => ['nullable', 'uuid', Rule::exists('class_sections', 'id')],
            'program_id' => ['nullable', 'uuid', Rule::exists('programs', 'id')],
            'student_id' => ['nullable', 'uuid', Rule::exists('students', 'id')],
            'status' => ['nullable', Rule::in([...array_keys(self::STATUS), 'VACATION'])],
        ];
    }

    public function columns(): array
    {
        return [
            'date' => ['en' => 'Date', 'ar' => 'التاريخ', 'type' => 'date'],
            'student_no' => ['en' => 'Student no.', 'ar' => 'رقم الطالب', 'type' => 'text'],
            'name' => ['en' => 'Name', 'ar' => 'الاسم', 'type' => 'text'],
            'class' => ['en' => 'Class', 'ar' => 'الصف', 'type' => 'text'],
            'status' => ['en' => 'Status', 'ar' => 'الحالة', 'type' => 'text'],
            'vacation' => ['en' => 'On vacation', 'ar' => 'في عطلة', 'type' => 'text'],
            'in' => ['en' => 'In', 'ar' => 'الدخول', 'type' => 'text'],
            'out' => ['en' => 'Out', 'ar' => 'الخروج', 'type' => 'text'],
            'collected_by' => ['en' => 'Collected by', 'ar' => 'استلمه', 'type' => 'text'],
            'reason' => ['en' => 'Reason', 'ar' => 'السبب', 'type' => 'text'],
        ];
    }

    public function rows(): array
    {
        $ar = app()->getLocale() === 'ar';
        $f = $this->filters;
        $rows = $this->schools(DB::table('student_attendance as a')
            ->join('students as s', 's.id', '=', 'a.student_id')
            ->join('class_sections as c', 'c.id', '=', 'a.class_section_id')
            ->leftJoin('student_vacations as v', fn ($j) => $j->on('v.student_id', '=', 'a.student_id')->on('v.from_date', '<=', 'a.date')->on('v.return_date', '>', 'a.date'))
            ->where('a.tenant_id', $this->tenantId)->whereBetween('a.date', [$this->from, $this->to])
            ->when($f['class_section_id'] ?? null, fn ($q, $id) => $q->where('a.class_section_id', $id))
            ->when($f['program_id'] ?? null, fn ($q, $id) => $q->where('c.program_id', $id))
            ->when($f['student_id'] ?? null, fn ($q, $id) => $q->where('a.student_id', $id))
            ->when(($f['status'] ?? null) === 'VACATION', fn ($q) => $q->whereNotNull('v.id'))
            ->when(($f['status'] ?? null) && $f['status'] !== 'VACATION', fn ($q) => $q->where('a.status', $f['status'])), 'c.school_id')
            ->orderBy('a.date')->orderBy('c.name')->orderBy('s.first_name_en')
            ->get(['a.date', 'a.status', 'a.check_in_at', 'a.check_out_at', 'a.picked_up_by', 'a.absence_reason', 's.student_no', 's.first_name_en', 's.last_name_en', 's.first_name_ar', 's.last_name_ar', 'c.name as class_name', 'v.id as vacation_id', 'v.note as vacation_note']);
        $time = fn ($v) => $v ? CarbonImmutable::parse($v, 'UTC')->setTimezone('Asia/Dubai')->format('H:i') : null;

        return $rows->map(fn ($r) => [
            'date' => substr((string) $r->date, 0, 10),
            'student_no' => $r->student_no,
            'name' => trim($ar && $r->first_name_ar ? "$r->first_name_ar $r->last_name_ar" : "$r->first_name_en $r->last_name_en"),
            'class' => $r->class_name,
            'status' => self::STATUS[$r->status][$ar ? 1 : 0] ?? $r->status,
            'status_code' => $r->status, // for the screen's totals; not a column, so not exported
            'vacation' => $r->vacation_id ? ($ar ? 'نعم' : 'Yes') : null,
            'in' => $time($r->check_in_at),
            'out' => $time($r->check_out_at),
            'collected_by' => $r->picked_up_by,
            'reason' => $r->absence_reason ?: $r->vacation_note,
        ])->all();
    }
}
