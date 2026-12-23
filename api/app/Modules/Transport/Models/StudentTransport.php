<?php

namespace App\Modules\Transport\Models;

use App\Modules\Students\Models\Student;
use App\Modules\Tenancy\Models\AcademicYear;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentTransport extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'student_transport';

    protected $guarded = ['id', 'tenant_id'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'direction' => ['PICKUP', 'DROP', 'BOTH'],
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
        ];
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function route(): BelongsTo
    {
        return $this->belongsTo(TransportRoute::class, 'route_id');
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
}
