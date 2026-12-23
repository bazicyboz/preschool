<?php

namespace App\Modules\Transport\Models;

use App\Modules\Students\Models\Student;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripEvent extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'trip_events';

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'tenant_id', 'occurred_at', 'created_at'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'type' => ['BOARDED', 'DROPPED', 'ABSENT', 'INCIDENT'],
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
        ];
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(RouteStop::class, 'stop_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class, 'trip_id');
    }
}
