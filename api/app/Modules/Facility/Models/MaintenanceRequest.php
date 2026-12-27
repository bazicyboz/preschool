<?php

namespace App\Modules\Facility\Models;

use App\Modules\Iam\Models\User;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaintenanceRequest extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'maintenance_requests';

    protected $guarded = ['id', 'tenant_id'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = ['priority' => ['LOW', 'MEDIUM', 'HIGH', 'URGENT'], 'status' => ['REPORTED', 'IN_PROGRESS', 'FIXED']];

    protected function casts(): array
    {
        return ['fixed_at' => 'datetime'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }

    public function reportedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_id');
    }
}
