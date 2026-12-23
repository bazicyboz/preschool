<?php

namespace App\Modules\Communication\Services;

use App\Modules\Academics\Models\ClassSection;
use App\Modules\Academics\Models\ClassTeacher;
use App\Modules\Iam\Models\Role;
use App\Modules\Iam\Models\User;
use App\Modules\Iam\Models\UserRole;
use App\Modules\Staff\Models\Staff;
use App\Modules\Students\Models\Enrollment;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentGuardian;
use Illuminate\Support\Collection;

/** Turns announcement audiences into user ids, and finds the people around a child. */
class Audience
{
    /** @param  list<array{audience_type: string, target_id?: ?string}>  $audiences */
    public function resolve(array $audiences, ?string $schoolId = null): Collection
    {
        $ids = collect();

        foreach ($audiences as $a) {
            $target = $a['target_id'] ?? null;
            $ids = $ids->merge(match ($a['audience_type']) {
                'ALL' => $this->staff($schoolId)->merge($this->parentsOfStudents($this->studentsIn($schoolId))),
                'SCHOOL' => $this->staff($target)->merge($this->parentsOfStudents($this->studentsIn($target))),
                'STAFF' => $this->staff($schoolId),
                'PARENTS' => $this->parentsOfStudents($this->studentsIn($schoolId)),
                'PROGRAM' => $this->parentsOfStudents($this->studentsInSections(ClassSection::query()->where('program_id', $target)->pluck('id'))),
                'SECTION' => $this->parentsOfStudents($this->studentsInSections(collect([$target])))->merge($this->teachersOf(collect([$target]))),
                'ROLE' => UserRole::query()->where('role_id', $target)->pluck('user_id'),
                default => collect(),
            });
        }

        return $ids->filter()->unique()->values();
    }

    /** Parent users who receive notices for a child. */
    public function parentsOf(string $studentId): Collection
    {
        return $this->parentsOfStudents(collect([$studentId]));
    }

    /** Users who teach the child's current class. */
    public function teachersOfStudent(string $studentId): Collection
    {
        return $this->teachersOf(Enrollment::query()->where('student_id', $studentId)->where('status', 'ACTIVE')->pluck('class_section_id'));
    }

    private function staff(?string $schoolId): Collection
    {
        $parentRole = Role::query()->where('key', 'parent')->whereNull('tenant_id')->value('id');

        return UserRole::query()->where('role_id', '!=', $parentRole)
            ->when($schoolId, fn ($q) => $q->where(fn ($w) => $w->whereNull('school_id')->orWhere('school_id', $schoolId)))
            ->pluck('user_id');
    }

    private function studentsIn(?string $schoolId): Collection
    {
        return Student::query()->where('status', 'ACTIVE')->when($schoolId, fn ($q) => $q->where('school_id', $schoolId))->pluck('id');
    }

    private function studentsInSections(Collection $sectionIds): Collection
    {
        return Enrollment::query()->whereIn('class_section_id', $sectionIds)->where('status', 'ACTIVE')->pluck('student_id');
    }

    private function parentsOfStudents(Collection $studentIds): Collection
    {
        $guardianIds = StudentGuardian::query()->whereIn('student_id', $studentIds)->where('receives_notices', true)->pluck('guardian_id');

        return Guardian::query()->whereIn('id', $guardianIds)->whereNotNull('user_id')->pluck('user_id');
    }

    private function teachersOf(Collection $sectionIds): Collection
    {
        $staffIds = ClassTeacher::query()->whereIn('class_section_id', $sectionIds)->pluck('staff_id');

        return Staff::query()->whereIn('id', $staffIds)->whereNotNull('user_id')->pluck('user_id');
    }
}
