<?php

namespace App\Modules\Reports\Reports;

use Illuminate\Support\Facades\DB;

/** Approved leave days per staff member and leave type, for leave starting in the period. */
class StaffLeave extends Report
{
    public static function key(): string
    {
        return 'staff.leave';
    }

    public static function permission(): string
    {
        return 'staff.leave.approve';
    }

    public static function title(): array
    {
        return ['en' => 'Staff leave', 'ar' => 'إجازات الموظفين'];
    }

    public function columns(): array
    {
        return [
            'employee_no' => ['en' => 'Employee no.', 'ar' => 'الرقم الوظيفي', 'type' => 'text'],
            'name' => ['en' => 'Name', 'ar' => 'الاسم', 'type' => 'text'],
            'leave_type' => ['en' => 'Leave type', 'ar' => 'نوع الإجازة', 'type' => 'text'],
            'requests' => ['en' => 'Requests', 'ar' => 'الطلبات', 'type' => 'int', 'total' => true],
            'days' => ['en' => 'Days', 'ar' => 'الأيام', 'type' => 'int', 'total' => true],
        ];
    }

    public function rows(): array
    {
        return $this->schools(DB::table('leave_requests as l')
            ->join('staff as s', 's.id', '=', 'l.staff_id')
            ->join('leave_types as t', 't.id', '=', 'l.leave_type_id')
            ->where('l.tenant_id', $this->tenantId)->where('l.status', 'APPROVED')
            ->whereBetween('l.start_date', [$this->from, $this->to]), 's.school_id')
            ->groupBy('s.id', 's.employee_no', 's.first_name_en', 's.last_name_en', 't.name')
            ->selectRaw('s.employee_no, s.first_name_en, s.last_name_en, t.name as type_name, COUNT(*) as requests, SUM(l.days) as days')
            ->orderBy('s.first_name_en')->get()
            ->map(fn ($r) => [
                'employee_no' => $r->employee_no,
                'name' => trim("$r->first_name_en $r->last_name_en"),
                'leave_type' => $r->type_name,
                'requests' => (int) $r->requests,
                'days' => (int) round((float) $r->days),
            ])->all();
    }
}
