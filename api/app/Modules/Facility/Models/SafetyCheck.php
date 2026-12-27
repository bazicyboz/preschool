<?php

namespace App\Modules\Facility\Models;

use App\Modules\Iam\Models\User;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SafetyCheck extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'safety_checks';

    protected $guarded = ['id', 'tenant_id'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = ['kind' => ['OPENING', 'DRILL', 'CLEANING', 'INSPECTION'], 'drill_type' => ['FIRE', 'EVACUATION', 'LOCKDOWN', 'OTHER']];

    protected function casts(): array
    {
        return ['check_date' => 'date:Y-m-d', 'items' => 'array', 'completed_at' => 'datetime', 'duration_seconds' => 'integer', 'people_count' => 'integer'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by_id');
    }
}
