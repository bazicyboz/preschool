<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Academics\Models\ClassSection;
use App\Modules\Attendance\Models\StaffAttendance;
use App\Modules\Attendance\Models\StudentAttendance;
use App\Modules\Attendance\Notifications\AbsenceAlert;
use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\EmergencyContact;
use App\Modules\Students\Models\Enrollment;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentGuardian;
use App\Modules\Students\Models\StudentVacation;
use App\Modules\Students\Services\StudentAccess;
use App\Modules\Tenancy\Models\Setting;
use App\Support\Http\ModelResource;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Daily class attendance, morning check-in and afternoon check-out with an
 * authorised pickup check, staff attendance, and absence emails to parents.
 * Dates are school days in the UAE (Asia/Dubai).
 */
class AttendanceController
{
    private const TZ = 'Asia/Dubai';

    public function __construct(private StudentAccess $access) {}

    /** GET /attendance/students?class_section_id=&date= */
    public function classDay(Request $request): JsonResponse
    {
        $data = $request->validate(['class_section_id' => ['required', 'uuid'], 'date' => ['required', 'date']]);
        $this->ensureClass($data['class_section_id']);

        $studentIds = $this->roster($data['class_section_id']);
        $records = StudentAttendance::query()->whereIn('student_id', $studentIds)->whereDate('date', $data['date'])->get()->keyBy('student_id');
        $students = Student::query()->whereIn('id', $studentIds)->orderBy('first_name_en')
            ->get(['id', 'student_no', 'first_name_en', 'last_name_en', 'first_name_ar', 'last_name_ar']);

        $away = StudentVacation::query()->whereIn('student_id', $studentIds)->covering(CarbonImmutable::parse($data['date'])->toDateString())->get(['student_id', 'from_date', 'return_date', 'note'])->keyBy('student_id');

        return response()->json(['data' => $students->map(fn ($s) => ['student' => $s, 'attendance' => $records->get($s->id), 'vacation' => $away->get($s->id)])->values()]);
    }

    /** PUT /attendance/students: mark the whole class for a day. */
    public function markClass(Request $request): JsonResponse
    {
        $data = $request->validate([
            'class_section_id' => ['required', 'uuid'],
            'date' => ['required', 'date', 'before_or_equal:'.$this->today()],
            'records' => ['required', 'array', 'min:1'],
            'records.*.student_id' => ['required', 'uuid', 'distinct'],
            'records.*.status' => ['required', Rule::in(StudentAttendance::ENUMS['status'])],
            'records.*.absence_reason' => ['nullable', 'string', 'max:255'],
        ]);
        $section = $this->ensureClass($data['class_section_id']);
        $roster = $this->roster($section->id)->all();

        foreach ($data['records'] as $i => $record) {
            if (! in_array($record['student_id'], $roster, true)) {
                throw ValidationException::withMessages(["records.$i.student_id" => ['This child is not in the class.']]);
            }
        }

        $alerts = [];
        DB::transaction(function () use ($data, $section, $request, &$alerts) {
            foreach ($data['records'] as $record) {
                $row = $this->row($record['student_id'], $data['date'], $section->id);
                $row->fill([
                    'status' => $record['status'],
                    'absence_reason' => $record['absence_reason'] ?? ($record['status'] === 'ABSENT' ? $row->absence_reason : null),
                    'marked_by_id' => $request->user()->id,
                ])->save();

                if ($row->status === 'ABSENT' && ! $row->absence_reason && ! $row->notified_parent_at) {
                    $alerts[] = $row;
                }
            }
        });

        foreach ($alerts as $row) {
            $this->notifyAbsence($row);
        }

        return $this->classDay(new Request(['class_section_id' => $section->id, 'date' => $data['date']]));
    }

    /** POST /attendance/check-in {student_id, dropped_off_by?} */
    public function checkIn(Request $request): ModelResource
    {
        $data = $request->validate(['student_id' => ['required', 'uuid'], 'dropped_off_by' => ['nullable', 'string', 'max:150']]);
        $enrollment = $this->activeEnrollment($data['student_id']);
        $now = now();
        $row = $this->row($data['student_id'], $this->today(), $enrollment->class_section_id);

        $row->fill([
            'status' => $this->isLate($now, $enrollment) ? 'LATE' : 'PRESENT',
            'check_in_at' => $row->check_in_at ?? $now,
            'dropped_off_by' => $data['dropped_off_by'] ?? $row->dropped_off_by,
            'marked_by_id' => $request->user()->id,
        ])->save();

        return new ModelResource($row);
    }

    /**
     * POST /attendance/check-out: the child goes home only with a guardian
     * who may collect them, or an emergency contact marked as allowed.
     */
    public function checkOut(Request $request): ModelResource
    {
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'guardian_id' => ['nullable', 'uuid', 'required_without:emergency_contact_id'],
            'emergency_contact_id' => ['nullable', 'uuid'],
        ]);
        $enrollment = $this->activeEnrollment($data['student_id']);

        if (! empty($data['guardian_id'])) {
            $allowed = StudentGuardian::query()->where('student_id', $data['student_id'])->where('guardian_id', $data['guardian_id'])->where('can_pickup', true)->exists();
            $person = Guardian::query()->find($data['guardian_id']);
            $name = $person ? trim($person->first_name_en.' '.$person->last_name_en) : null;
        } else {
            $contact = EmergencyContact::query()->where('student_id', $data['student_id'])->find($data['emergency_contact_id']);
            $allowed = (bool) $contact?->can_pickup;
            $name = $contact?->name;
        }
        if (! $allowed) {
            throw ValidationException::withMessages(['guardian_id' => ['This person is not authorised to collect the child.']]);
        }

        $row = $this->row($data['student_id'], $this->today(), $enrollment->class_section_id);
        abort_unless($row->exists && $row->check_in_at, 422, 'The child has not been checked in today.');
        abort_if($row->check_out_at !== null, 422, 'The child has already been checked out.');

        $row->fill([
            'check_out_at' => now(),
            'picked_up_by' => $name,
            'picked_up_by_guardian_id' => $data['guardian_id'] ?? null,
        ])->save();

        return new ModelResource($row);
    }

    /** GET /attendance/staff?school_id=&date= */
    public function staffDay(Request $request): JsonResponse
    {
        $data = $request->validate(['school_id' => ['required', 'uuid'], 'date' => ['required', 'date']]);
        abort_unless(TenantContext::current()->canAccessSchool($data['school_id']), 404);
        $staff = Staff::query()->where('school_id', $data['school_id'])->whereIn('status', ['ACTIVE', 'ON_LEAVE'])->orderBy('first_name_en')
            ->get(['id', 'employee_no', 'first_name_en', 'last_name_en', 'designation']);
        $records = StaffAttendance::query()->whereIn('staff_id', $staff->pluck('id'))->whereDate('date', $data['date'])->get()->keyBy('staff_id');

        return response()->json(['data' => $staff->map(fn ($s) => ['staff' => $s, 'attendance' => $records->get($s->id)])->values()]);
    }

    /** PUT /attendance/staff */
    public function markStaff(Request $request): JsonResponse
    {
        $data = $request->validate([
            'school_id' => ['required', 'uuid'],
            'date' => ['required', 'date', 'before_or_equal:'.$this->today()],
            'records' => ['required', 'array', 'min:1'],
            'records.*.staff_id' => ['required', 'uuid', 'distinct'],
            'records.*.status' => ['required', Rule::in(StaffAttendance::ENUMS['status'])],
            'records.*.check_in_at' => ['nullable', 'date'],
            'records.*.check_out_at' => ['nullable', 'date'],
            'records.*.note' => ['nullable', 'string', 'max:500'],
        ]);
        abort_unless(TenantContext::current()->canAccessSchool($data['school_id']), 404);
        $staffIds = Staff::query()->where('school_id', $data['school_id'])->pluck('id')->all();

        DB::transaction(function () use ($data, $staffIds) {
            foreach ($data['records'] as $i => $record) {
                if (! in_array($record['staff_id'], $staffIds, true)) {
                    throw ValidationException::withMessages(["records.$i.staff_id" => ['This person does not work at the branch.']]);
                }
                $row = StaffAttendance::query()->where('staff_id', $record['staff_id'])->whereDate('date', $data['date'])->first()
                    ?? new StaffAttendance(['staff_id' => $record['staff_id'], 'date' => $data['date']]);
                $row->fill(collect($record)->except('staff_id')->all())->save();
            }
        });

        return $this->staffDay(new Request(['school_id' => $data['school_id'], 'date' => $data['date']]));
    }

    private function notifyAbsence(StudentAttendance $row): void
    {
        $student = Student::query()->find($row->student_id);
        $guardians = Guardian::query()->whereIn('id', StudentGuardian::query()->where('student_id', $row->student_id)->where('receives_notices', true)->select('guardian_id'))
            ->whereNotNull('email')->get();

        foreach ($guardians as $guardian) {
            Notification::route('mail', $guardian->email)->notify(new AbsenceAlert(
                $guardian->preferred_locale === 'ar' ? ($student->first_name_ar ?: $student->first_name_en) : $student->first_name_en,
                Carbon::parse($row->date)->toDateString(),
                $guardian->preferred_locale ?? 'en',
            ));
        }

        if ($guardians->isNotEmpty()) {
            $row->forceFill(['notified_parent_at' => now()])->save();
        }
    }

    private function row(string $studentId, string $date, string $sectionId): StudentAttendance
    {
        return StudentAttendance::query()->where('student_id', $studentId)->whereDate('date', $date)->lockForUpdate()->first()
            ?? new StudentAttendance(['student_id' => $studentId, 'date' => $date, 'class_section_id' => $sectionId]);
    }

    private function activeEnrollment(string $studentId): Enrollment
    {
        abort_unless($this->access->apply(Student::query()->whereKey($studentId))->exists(), 404);

        return Enrollment::query()->where('student_id', $studentId)->where('status', 'ACTIVE')->first()
            ?? throw ValidationException::withMessages(['student_id' => ['The child has no active enrolment.']]);
    }

    /** Late when checked in after the branch's attendance.late_after setting (HH:MM, UAE time). */
    private function isLate(Carbon $at, Enrollment $enrollment): bool
    {
        $schoolId = ClassSection::query()->whereKey($enrollment->class_section_id)->value('school_id');
        $setting = Setting::query()->where('key', 'attendance.late_after')
            ->where(fn ($q) => $q->whereNull('school_id')->orWhere('school_id', $schoolId))
            ->orderByRaw('school_id is null')->first()?->value;

        if (! is_string($setting) || ! preg_match('/^\d{2}:\d{2}$/', $setting)) {
            return false;
        }

        return $at->copy()->setTimezone(self::TZ)->format('H:i') > $setting;
    }

    /** @return Collection<int, string> */
    private function roster(string $sectionId)
    {
        return Enrollment::query()->where('class_section_id', $sectionId)->where('status', 'ACTIVE')->pluck('student_id');
    }

    private function ensureClass(string $sectionId): ClassSection
    {
        $section = ClassSection::query()->find($sectionId);
        $sections = $this->access->classSectionIds();
        abort_unless($section && TenantContext::current()->canAccessSchool($section->school_id) && ($sections === null || in_array($section->id, $sections, true)), 404);

        return $section;
    }

    private function today(): string
    {
        return now(self::TZ)->toDateString();
    }
}
