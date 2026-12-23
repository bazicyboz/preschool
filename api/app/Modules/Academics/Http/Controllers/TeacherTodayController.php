<?php

namespace App\Modules\Academics\Http\Controllers;

use App\Modules\Academics\Models\Activity;
use App\Modules\Academics\Models\ClassSection;
use App\Modules\Academics\Models\DailyLog;
use App\Modules\Attendance\Models\StudentAttendance;
use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Allergy;
use App\Modules\Students\Models\Enrollment;
use App\Modules\Students\Models\Student;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** GET /teacher/today: the teacher's classes with attendance, allergy alerts, logs still to write and today's activities. */
class TeacherTodayController
{
    public function __invoke(Request $request): JsonResponse
    {
        $staff = Staff::query()->where('user_id', $request->user()->id)->first() ?? abort(403, 'Your login is not linked to a staff record.');
        $today = now('Asia/Dubai')->toDateString();
        $sections = ClassSection::query()->whereHas('teachers', fn ($q) => $q->where('staff_id', $staff->id))->get(['id', 'name', 'school_id', 'program_id']);

        $classes = $sections->map(function (ClassSection $section) use ($today, $request) {
            $studentIds = Enrollment::query()->where('class_section_id', $section->id)->where('status', 'ACTIVE')->pluck('student_id');
            $attendance = StudentAttendance::query()->whereIn('student_id', $studentIds)->whereDate('date', $today)->pluck('status');
            $logs = DailyLog::query()->whereIn('student_id', $studentIds)->whereDate('log_date', $today)->count();
            $alerts = $request->user()->hasPermission('students.medical.read', $section->school_id)
                ? Allergy::query()->whereIn('student_id', $studentIds)->whereIn('severity', ['SEVERE', 'LIFE_THREATENING'])->get(['student_id', 'allergen', 'severity', 'action_plan'])
                    ->map(fn ($a) => $a->toArray() + ['student_name' => Student::query()->whereKey($a->student_id)->value('first_name_en')])
                : collect();

            return [
                'class' => $section,
                'children' => $studentIds->count(),
                'attendance' => [
                    'present' => $attendance->filter(fn ($s) => in_array($s, ['PRESENT', 'LATE', 'HALF_DAY'], true))->count(),
                    'absent' => $attendance->filter(fn ($s) => in_array($s, ['ABSENT', 'EXCUSED', 'ON_LEAVE'], true))->count(),
                    'not_marked' => $studentIds->count() - $attendance->count(),
                ],
                'daily_logs_to_write' => $studentIds->count() - $logs,
                'allergy_alerts' => $alerts->values(),
            ];
        });

        $activities = Activity::query()->whereIn('school_id', $sections->pluck('school_id')->unique())
            ->where(fn ($q) => $q->whereNull('class_section_id')->orWhereIn('class_section_id', $sections->pluck('id')))
            ->whereDate('starts_at', $today)->orderBy('starts_at')->get(['id', 'title', 'starts_at', 'ends_at', 'location', 'class_section_id']);

        return response()->json(['data' => ['date' => $today, 'classes' => $classes, 'activities' => $activities]]);
    }
}
