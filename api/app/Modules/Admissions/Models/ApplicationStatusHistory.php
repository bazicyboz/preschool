<?php

namespace App\Modules\Admissions\Models;

use App\Modules\Iam\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApplicationStatusHistory extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'application_status_history';

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'tenant_id', 'created_at'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'from_status' => ['DRAFT', 'SUBMITTED', 'UNDER_REVIEW', 'ASSESSMENT_SCHEDULED', 'OFFERED', 'ACCEPTED', 'WAITLISTED', 'REJECTED', 'WITHDRAWN', 'ENROLLED'],
        'to_status' => ['DRAFT', 'SUBMITTED', 'UNDER_REVIEW', 'ASSESSMENT_SCHEDULED', 'OFFERED', 'ACCEPTED', 'WAITLISTED', 'REJECTED', 'WITHDRAWN', 'ENROLLED'],
    ];

    public function application(): BelongsTo
    {
        return $this->belongsTo(AdmissionApplication::class, 'application_id');
    }

    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
