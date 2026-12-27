<?php

namespace App\Modules\Facility\Models;

use App\Modules\Academics\Models\ClassSection;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Room extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'rooms';

    protected $guarded = ['id', 'tenant_id'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'children_per_staff' => 'integer', 'capacity' => 'integer'];
    }

    public function classSection(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class, 'class_section_id');
    }

    public function staffSessions(): HasMany
    {
        return $this->hasMany(RoomStaffSession::class, 'room_id');
    }
}
