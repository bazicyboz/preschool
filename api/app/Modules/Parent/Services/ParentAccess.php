<?php

namespace App\Modules\Parent\Services;

use App\Modules\Iam\Models\User;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\StudentGuardian;
use Illuminate\Support\Collection;

/** Which children and families a parent's login is linked to (through guardians.user_id). */
class ParentAccess
{
    /** @return Collection<int, string> */
    public function guardianIds(User $user): Collection
    {
        return Guardian::query()->where('user_id', $user->id)->pluck('id');
    }

    /** @return Collection<int, string> */
    public function childIds(User $user): Collection
    {
        return StudentGuardian::query()->whereIn('guardian_id', $this->guardianIds($user))->pluck('student_id')->unique()->values();
    }

    /** @return Collection<int, string> */
    public function familyIds(User $user): Collection
    {
        return Guardian::query()->where('user_id', $user->id)->whereNotNull('family_id')->pluck('family_id')->unique()->values();
    }

    public function ensureChild(User $user, string $studentId): void
    {
        abort_unless($this->childIds($user)->contains($studentId), 404);
    }
}
