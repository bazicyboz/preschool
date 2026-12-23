<?php

namespace App\Modules\Transport\Models;

use App\Modules\Staff\Models\Staff;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Trip extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'trips';

    protected $guarded = ['id', 'tenant_id'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'direction' => ['PICKUP', 'DROP', 'BOTH'],
        'status' => ['SCHEDULED', 'IN_PROGRESS', 'COMPLETED', 'CANCELLED'],
    ];

    protected function casts(): array
    {
        return [
            'trip_date' => 'date:Y-m-d',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'driver_id');
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(TransportRoute::class, 'route_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(TripEvent::class, 'trip_id')->orderBy('occurred_at');
    }
}
