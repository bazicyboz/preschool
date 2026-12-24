<?php

namespace App\Modules\Reports\Reports;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Each child's attendance over the period. */
class StudentAttendance extends Report
{
    public static function key(): string
    {
        return 'attendance.students';
    }

    public static function permission(): string
    {
        return 'attendance.student.read';
    }

    public static function title(): array
    {
        return ['en' => 'Student attendance', 'ar' => 'حضور الطلاب'];
    }

    public static function rules(): array
    {
        return ['class_section_id' => ['nullable', 'uuid', Rule::exists('class_sections', 'id')]];
    }

    public function columns(): array
    {
        return [
            'student_no' => ['en' => 'Student no.', 'ar' => 'رقم الطالب', 'type' => 'text'],
            'name' => ['en' => 'Name', 'ar' => 'الاسم', 'type' => 'text'],
            'class' => ['en' => 'Class', 'ar' => 'الصف', 'type' => 'text'],
            'days' => ['en' => 'Days marked', 'ar' => 'الأيام المسجلة', 'type' => 'int', 'total' => true],
            'present' => ['en' => 'Present', 'ar' => 'حاضر', 'type' => 'int', 'total' => true],
            'late' => ['en' => 'Late', 'ar' => 'متأخر', 'type' => 'int', 'total' => true],
            'absent' => ['en' => 'Absent', 'ar' => 'غائب', 'type' => 'int', 'total' => true],
            'excused' => ['en' => 'Excused or leave', 'ar' => 'بعذر أو إجازة', 'type' => 'int', 'total' => true],
            'rate' => ['en' => 'Attendance %', 'ar' => 'نسبة الحضور %', 'type' => 'percent'],
        ];
    }

    public function rows(): array
    {
        $ar = app()->getLocale() === 'ar';

        return $this->schools(DB::table('student_attendance as a')
            ->join('students as s', 's.id', '=', 'a.student_id')
            ->join('class_sections as c', 'c.id', '=', 'a.class_section_id')
            ->where('a.tenant_id', $this->tenantId)->whereBetween('a.date', [$this->from, $this->to])
            ->when($this->filters['class_section_id'] ?? null, fn ($q, $id) => $q->where('a.class_section_id', $id)), 'c.school_id')
            ->groupBy('s.id', 's.student_no', 's.first_name_en', 's.last_name_en', 's.first_name_ar', 's.last_name_ar', 'c.name')
            ->selectRaw("s.student_no, s.first_name_en, s.last_name_en, s.first_name_ar, s.last_name_ar, c.name as class_name, COUNT(*) as days,
                SUM(a.status IN ('PRESENT','HALF_DAY')) as present, SUM(a.status = 'LATE') as late, SUM(a.status = 'ABSENT') as absent,
                SUM(a.status IN ('EXCUSED','ON_LEAVE')) as excused")
            ->orderBy('c.name')->orderBy('s.first_name_en')->get()
            ->map(fn ($r) => [
                'student_no' => $r->student_no,
                'name' => trim($ar && $r->first_name_ar ? "$r->first_name_ar $r->last_name_ar" : "$r->first_name_en $r->last_name_en"),
                'class' => $r->class_name,
                'days' => (int) $r->days,
                'present' => (int) $r->present,
                'late' => (int) $r->late,
                'absent' => (int) $r->absent,
                'excused' => (int) $r->excused,
                'rate' => self::pct((int) $r->present + (int) $r->late, (int) $r->days),
            ])->all();
    }
}
