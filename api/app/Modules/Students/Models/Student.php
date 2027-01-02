<?php

namespace App\Modules\Students\Models;

use App\Modules\Daycare\Models\DaycareEnrolment;
use App\Modules\Finance\Models\StudentService;
use App\Modules\Tenancy\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Student extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    protected $table = 'students';

    protected $guarded = ['id', 'tenant_id'];

    protected $hidden = ['emirates_id_encrypted', 'passport_encrypted'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'gender' => ['MALE', 'FEMALE'],
        'status' => ['ACTIVE', 'ON_HOLD', 'TRANSFERRED', 'WITHDRAWN', 'GRADUATED'],
    ];

    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date:Y-m-d',
            'emirates_id_encrypted' => 'encrypted',
            'passport_encrypted' => 'encrypted',
            'admission_date' => 'date:Y-m-d',
            'left_date' => 'date:Y-m-d',
        ];
    }

    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class, 'family_id');
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class, 'school_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function guardians(): HasMany
    {
        return $this->hasMany(StudentGuardian::class, 'student_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'student_id');
    }

    public function allergies(): HasMany
    {
        return $this->hasMany(Allergy::class, 'student_id');
    }

    public function emergencyContacts(): HasMany
    {
        return $this->hasMany(EmergencyContact::class, 'student_id')->orderBy('priority');
    }

    public function medicalProfile(): HasOne
    {
        return $this->hasOne(MedicalProfile::class, 'student_id');
    }

    public function statusChanges(): HasMany
    {
        return $this->hasMany(StudentStatusChange::class, 'student_id')->orderByDesc('effective_date');
    }

    public function activeEnrollment(): HasOne
    {
        return $this->hasOne(Enrollment::class, 'student_id')->where('status', 'ACTIVE')->latestOfMany('start_date');
    }

    /** The child's current daycare place, when they stay for daycare. */
    public function daycarePlace(): HasOne
    {
        // Constraints go inside ofMany so the latest row is picked among current places only.
        return $this->hasOne(DaycareEnrolment::class, 'student_id')->ofMany(['start_date' => 'max', 'id' => 'max'], fn ($q) => $q->where('status', 'ACTIVE')
            ->where(fn ($w) => $w->whereNull('end_date')->orWhereDate('end_date', '>=', now('Asia/Dubai')->toDateString())));
    }

    /** The child's current daycare fee, set on their Fees tab. */
    public function daycareFee(): HasOne
    {
        return $this->hasOne(StudentService::class, 'student_id')->ofMany(['start_date' => 'max', 'id' => 'max'], fn ($q) => $q->where('service', 'DAYCARE')
            ->where(fn ($w) => $w->whereNull('end_date')->orWhereDate('end_date', '>=', now('Asia/Dubai')->toDateString())));
    }

    /** The vacation the child is on today, if any. */
    public function currentVacation(): HasOne
    {
        return $this->hasOne(StudentVacation::class, 'student_id')->ofMany(['from_date' => 'max', 'id' => 'max'], fn ($q) => $q->covering(now('Asia/Dubai')->toDateString()));
    }

    public function vacations(): HasMany
    {
        return $this->hasMany(StudentVacation::class, 'student_id');
    }
}
