<?php

namespace App\Modules\Iam\Models;

use App\Modules\Crm\Models\Lead;
use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Consent extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'consents';

    protected $guarded = ['id', 'tenant_id', 'granted_at'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'type' => ['DATA_PROCESSING', 'MARKETING', 'PHOTO_MEDIA', 'MEDICAL_EMERGENCY', 'TRANSPORT'],
    ];

    protected function casts(): array
    {
        return [
            'granted' => 'boolean',
            'withdrawn_at' => 'datetime',
        ];
    }

    public function guardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class, 'guardian_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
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
