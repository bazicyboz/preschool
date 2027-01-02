<?php

namespace App\Modules\Reports\Reports;

use Illuminate\Support\Facades\DB;

/** Children enrolled in each class today against its capacity. */
class Enrolment extends Report
{
    public static function key(): string
    {
        return 'students.enrolment';
    }

    public static function permission(): string
    {
        return 'students.student.read';
    }

    public static function title(): array
    {
        return ['en' => 'Enrolment and capacity', 'ar' => 'التسجيل والطاقة الاستيعابية'];
    }

    public static function usesPeriod(): bool
    {
        return false;
    }

    public static function rules(): array
    {
        return ['academic_year_id' => ['nullable', 'uuid']];
    }

    public function columns(): array
    {
        return [
            'branch' => ['en' => 'Branch', 'ar' => 'الفرع', 'type' => 'text'],
            'program' => ['en' => 'Program', 'ar' => 'البرنامج', 'type' => 'text'],
            'class' => ['en' => 'Class', 'ar' => 'الصف', 'type' => 'text'],
            'capacity' => ['en' => 'Capacity', 'ar' => 'الطاقة', 'type' => 'int', 'total' => true],
            'enrolled' => ['en' => 'Enrolled', 'ar' => 'المسجّلون', 'type' => 'int', 'total' => true],
            'free' => ['en' => 'Free places', 'ar' => 'الأماكن الشاغرة', 'type' => 'int', 'total' => true],
            'occupancy' => ['en' => 'Occupancy %', 'ar' => 'نسبة الإشغال %', 'type' => 'percent'],
        ];
    }

    public function rows(): array
    {
        $ar = app()->getLocale() === 'ar';
        $year = $this->filters['academic_year_id']
            ?? DB::table('academic_years')->where('tenant_id', $this->tenantId)->where('is_current', true)->value('id');

        $enrolled = DB::table('enrollments')->where('tenant_id', $this->tenantId)->where('status', 'ACTIVE')
            ->groupBy('class_section_id')->selectRaw('class_section_id, COUNT(*) as n')->pluck('n', 'class_section_id');

        return $this->schools(DB::table('class_sections')
            ->join('programs', 'programs.id', '=', 'class_sections.program_id')
            ->join('schools', 'schools.id', '=', 'class_sections.school_id')
            ->where('class_sections.tenant_id', $this->tenantId)
            ->when($year, fn ($q) => $q->where('class_sections.academic_year_id', $year)), 'class_sections.school_id')
            ->orderBy('schools.name_en')->orderBy('programs.sequence')->orderBy('programs.name_en')->orderBy('class_sections.name')
            ->get(['class_sections.id', 'class_sections.name', 'class_sections.capacity', 'programs.name_en as p_en', 'programs.name_ar as p_ar', 'schools.name_en as s_en', 'schools.name_ar as s_ar'])
            ->map(function ($c) use ($enrolled, $ar) {
                $n = (int) ($enrolled[$c->id] ?? 0);

                return [
                    'branch' => $ar ? ($c->s_ar ?: $c->s_en) : $c->s_en,
                    'program' => $ar ? ($c->p_ar ?: $c->p_en) : $c->p_en,
                    'class' => $c->name,
                    'capacity' => (int) $c->capacity,
                    'enrolled' => $n,
                    'free' => max(0, (int) $c->capacity - $n),
                    'occupancy' => self::pct($n, (int) $c->capacity),
                ];
            })->all();
    }
}
