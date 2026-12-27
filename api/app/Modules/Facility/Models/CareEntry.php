<?php

namespace App\Modules\Facility\Models;

use App\Modules\Iam\Models\User;
use App\Modules\Students\Models\Student;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CareEntry extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'care_entries';

    protected $guarded = ['id', 'tenant_id'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = ['kind' => ['NAPPY_WET', 'NAPPY_DIRTY', 'NAPPY_DRY', 'POTTY', 'SLEEP_START', 'SLEEP_END', 'SLEEP_CHECK', 'MEDICINE', 'OTHER']];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_id');
    }
}
