<?php

namespace App\Modules\Admissions\Models;

use App\Modules\Academics\Models\Program;
use App\Modules\Crm\Models\Lead;
use App\Modules\Crm\Models\LeadChild;
use App\Modules\Iam\Models\User;
use App\Modules\Students\Models\Family;
use App\Modules\Students\Models\Student;
use App\Modules\Tenancy\Models\AcademicYear;
use App\Modules\Tenancy\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AdmissionApplication extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    protected $table = 'admission_applications';

    protected $guarded = ['id', 'tenant_id'];

    protected $hidden = ['emirates_id_encrypted', 'passport_encrypted'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'gender' => ['MALE', 'FEMALE'],
        'enrol_route' => ['CLASS', 'DAYCARE'],
        'enrol_services' => ['CLASS', 'DAYCARE', 'TRANSPORT'],
        'status' => ['DRAFT', 'SUBMITTED', 'UNDER_REVIEW', 'ASSESSMENT_SCHEDULED', 'OFFERED', 'ACCEPTED', 'WAITLISTED', 'REJECTED', 'WITHDRAWN', 'ENROLLED'],
    ];

    protected function casts(): array
    {
        return [
            'enrol_services' => 'array',
            'enrol_plans' => 'array',
            'date_of_birth' => 'date:Y-m-d',
            'preferred_start_date' => 'date:Y-m-d',
            'submitted_at' => 'datetime',
            'decision_at' => 'datetime',
            'offer_expires_at' => 'datetime',
            'form_data' => 'array',
            'emirates_id_encrypted' => 'encrypted',
            'passport_encrypted' => 'encrypted',
        ];
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    public function decisionBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decision_by_id');
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class, 'family_id');
    }

    public function leadChild(): BelongsTo
    {
        return $this->belongsTo(LeadChild::class, 'lead_child_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'program_id');
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class, 'school_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    /** Allowed status moves; ENROLLED is reached only through the enroll endpoint. */
    public const TRANSITIONS = [
        'DRAFT' => ['SUBMITTED', 'WITHDRAWN'],
        'SUBMITTED' => ['UNDER_REVIEW', 'ASSESSMENT_SCHEDULED', 'OFFERED', 'WAITLISTED', 'REJECTED', 'WITHDRAWN'],
        'UNDER_REVIEW' => ['ASSESSMENT_SCHEDULED', 'OFFERED', 'WAITLISTED', 'REJECTED', 'WITHDRAWN'],
        'ASSESSMENT_SCHEDULED' => ['UNDER_REVIEW', 'OFFERED', 'WAITLISTED', 'REJECTED', 'WITHDRAWN'],
        'WAITLISTED' => ['OFFERED', 'REJECTED', 'WITHDRAWN'],
        'OFFERED' => ['ACCEPTED', 'REJECTED', 'WITHDRAWN'],
        'ACCEPTED' => ['WITHDRAWN'],
        'REJECTED' => [],
        'WITHDRAWN' => [],
        'ENROLLED' => [],
    ];

    /** Decisions that need the admissions.application.approve permission. */
    public const DECISIONS = ['OFFERED', 'WAITLISTED', 'REJECTED'];

    public function canMoveTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(ApplicationStatusHistory::class, 'application_id')->orderBy('created_at');
    }

    public function assessments(): HasMany
    {
        return $this->hasMany(AdmissionAssessment::class, 'application_id')->orderBy('scheduled_at');
    }
}
