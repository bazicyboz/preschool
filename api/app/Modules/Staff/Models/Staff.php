<?php

namespace App\Modules\Staff\Models;

use App\Modules\Iam\Models\User;
use App\Modules\Tenancy\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Staff extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    protected $table = 'staff';

    protected $guarded = ['id', 'tenant_id'];

    protected $hidden = ['emirates_id_encrypted'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'gender' => ['MALE', 'FEMALE'],
        'employment_type' => ['FULL_TIME', 'PART_TIME', 'CONTRACT'],
        'status' => ['ACTIVE', 'ON_LEAVE', 'RESIGNED', 'TERMINATED'],
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date:Y-m-d',
            'emirates_id_encrypted' => 'encrypted',
            'visa_expiry' => 'date:Y-m-d',
            'license_expiry' => 'date:Y-m-d',
            'driving_license_expiry' => 'date:Y-m-d',
            'join_date' => 'date:Y-m-d',
            'leave_date' => 'date:Y-m-d',
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class, 'school_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
