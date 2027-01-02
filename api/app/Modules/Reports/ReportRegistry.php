<?php

namespace App\Modules\Reports;

use App\Modules\Iam\Models\User;
use App\Modules\Reports\Reports\Report;

class ReportRegistry
{
    /** @var list<class-string<Report>> */
    public const REPORTS = [
        Reports\EnquiriesBySource::class,
        Reports\AdmissionsByProgram::class,
        Reports\Enrolment::class,
        Reports\StudentAttendance::class,
        Reports\AttendanceDaily::class,
        Reports\AgedReceivables::class,
        Reports\Collections::class,
        Reports\StaffLeave::class,
    ];

    /** @return class-string<Report>|null */
    public static function find(string $key): ?string
    {
        foreach (self::REPORTS as $class) {
            if ($class::key() === $key) {
                return $class;
            }
        }

        return null;
    }

    /** @return list<class-string<Report>> */
    public static function forUser(User $user): array
    {
        return array_values(array_filter(self::REPORTS, fn ($class) => $user->hasPermission($class::permission())));
    }
}
