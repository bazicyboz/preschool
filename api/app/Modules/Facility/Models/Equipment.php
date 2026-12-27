<?php

namespace App\Modules\Facility\Models;

use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Equipment extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'equipment';

    protected $guarded = ['id', 'tenant_id'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = ['status' => ['OK', 'NEEDS_SERVICE', 'OUT_OF_ORDER']];

    protected function casts(): array
    {
        return ['last_service_on' => 'date:Y-m-d', 'next_service_on' => 'date:Y-m-d', 'quantity' => 'integer'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class, 'room_id');
    }
}
