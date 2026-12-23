<?php

namespace App\Modules\Students\Models;

use App\Modules\Academics\Models\ClassSection;
use App\Modules\Tenancy\Models\AcademicYear;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Enrollment extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'enrollments';

    protected $guarded = ['id', 'tenant_id', 'active_flag'];

    protected $hidden = ['active_flag'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'status' => ['ACTIVE', 'COMPLETED', 'TRANSFERRED', 'WITHDRAWN'],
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

    public function classSection(): BelongsTo
    {
        return $this->belongsTo(ClassSection::class, 'class_section_id');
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
