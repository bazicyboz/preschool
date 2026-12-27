<?php

namespace App\Modules\Facility\Models;

use App\Modules\Iam\Models\User;
use App\Modules\Students\Models\Student;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Incident extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'incidents';

    protected $guarded = ['id', 'tenant_id'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = ['kind' => ['ACCIDENT', 'INCIDENT', 'ILLNESS'], 'status' => ['OPEN', 'REVIEWED']];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'parent_notified_at' => 'datetime', 'parent_acknowledged_at' => 'datetime', 'reviewed_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_id');
    }
}
