<?php

namespace App\Modules\Students\Services;

use App\Modules\Academics\Models\ClassTeacher;
use App\Modules\Iam\Models\Role;
use App\Modules\Iam\Models\User;
use App\Modules\Staff\Models\Staff;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;

/**
 * Row scope for students: branch-limited users see their branches, and
 * class-scoped roles (teachers by default) see only children enrolled in
 * classes they teach.
 */
class StudentAccess
{
    public const CLASS_SCOPED_ROLES = ['teacher'];

    public function apply(Builder $students): Builder
    {
        $students->forAllowedSchools();
        $sections = $this->classSectionIds();

        if ($sections !== null) {
            $students->whereHas('enrollments', fn ($q) => $q->where('status', 'ACTIVE')->whereIn('class_section_id', $sections));
        }

        return $students;
    }

    /**
     * Class sections the current user is limited to, or null when they may
     * see every student in their branches.
     *
     * @return list<string>|null
     */
    public function classSectionIds(): ?array
    {
        $user = TenantContext::current()->user();
        if (! $user || ! $this->isClassScoped($user)) {
            return null;
        }

        $staffIds = Staff::query()->where('user_id', $user->id)->pluck('id');

        return ClassTeacher::query()->whereIn('staff_id', $staffIds)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>=', now()->toDateString()))
            ->pluck('class_section_id')->unique()->values()->all();
    }

    /** True when every role giving this user student access is a class-scoped role. */
    private function isClassScoped(User $user): bool
    {
        $roles = TenantContext::current()->withoutTenancy(fn () => Role::query()
            ->join('user_roles', 'user_roles.role_id', '=', 'roles.id')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('user_roles.user_id', $user->id)
            ->where('permissions.key', 'students.student.read')
            ->distinct()->pluck('roles.key'));

        return $roles->isNotEmpty() && $roles->every(fn ($key) => in_array($key, self::CLASS_SCOPED_ROLES, true));
    }
}
