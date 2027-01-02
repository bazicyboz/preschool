<?php

namespace App\Modules\Reports\Reports;

use Illuminate\Support\Facades\DB;

/** Applications made in the period by program and where they stand now. */
class AdmissionsByProgram extends Report
{
    public static function key(): string
    {
        return 'admissions.by_program';
    }

    public static function permission(): string
    {
        return 'admissions.application.read';
    }

    public static function title(): array
    {
        return ['en' => 'Admissions by program', 'ar' => 'طلبات القبول حسب البرنامج'];
    }

    public function columns(): array
    {
        return [
            'program' => ['en' => 'Program', 'ar' => 'البرنامج', 'type' => 'text'],
            'applications' => ['en' => 'Applications', 'ar' => 'الطلبات', 'type' => 'int', 'total' => true],
            'in_review' => ['en' => 'In review', 'ar' => 'قيد المراجعة', 'type' => 'int', 'total' => true],
            'offered' => ['en' => 'Offered or accepted', 'ar' => 'عُرض أو قُبل', 'type' => 'int', 'total' => true],
            'enrolled' => ['en' => 'Enrolled', 'ar' => 'مسجّل', 'type' => 'int', 'total' => true],
            'waitlisted' => ['en' => 'Waitlisted', 'ar' => 'قائمة الانتظار', 'type' => 'int', 'total' => true],
            'closed' => ['en' => 'Rejected or withdrawn', 'ar' => 'مرفوض أو منسحب', 'type' => 'int', 'total' => true],
            'enrolment_rate' => ['en' => 'Enrolled %', 'ar' => 'نسبة التسجيل %', 'type' => 'percent'],
        ];
    }

    public function rows(): array
    {
        [$start, $end] = $this->periodUtc();
        $ar = app()->getLocale() === 'ar';

        return $this->schools(DB::table('admission_applications as a')->leftJoin('programs as p', 'p.id', '=', 'a.program_id')
            ->where('a.tenant_id', $this->tenantId)->whereNull('a.deleted_at')->where('a.status', '!=', 'DRAFT')
            ->whereBetween('a.created_at', [$start, $end]), 'a.school_id')
            ->groupBy('p.id', 'p.name_en', 'p.name_ar', 'p.sequence')
            ->selectRaw("p.name_en, p.name_ar, COUNT(*) as applications,
                SUM(a.status IN ('SUBMITTED','UNDER_REVIEW','ASSESSMENT_SCHEDULED')) as in_review,
                SUM(a.status IN ('OFFERED','ACCEPTED')) as offered, SUM(a.status = 'ENROLLED') as enrolled,
                SUM(a.status = 'WAITLISTED') as waitlisted, SUM(a.status IN ('REJECTED','WITHDRAWN')) as closed")
            ->orderBy('p.sequence')->orderBy('p.name_en')->get()
            ->map(fn ($r) => [
                'program' => ($ar ? ($r->name_ar ?: $r->name_en) : $r->name_en) ?? '-',
                'applications' => (int) $r->applications,
                'in_review' => (int) $r->in_review,
                'offered' => (int) $r->offered,
                'enrolled' => (int) $r->enrolled,
                'waitlisted' => (int) $r->waitlisted,
                'closed' => (int) $r->closed,
                'enrolment_rate' => self::pct((int) $r->enrolled, (int) $r->applications),
            ])->all();
    }
}
