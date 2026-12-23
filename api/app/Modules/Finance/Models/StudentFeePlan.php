<?php

namespace App\Modules\Finance\Models;

use App\Modules\Students\Models\Guardian;
use App\Modules\Students\Models\Student;
use App\Modules\Tenancy\Models\AcademicYear;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentFeePlan extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'student_fee_plans';

    protected $guarded = ['id', 'tenant_id'];

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function billToGuardian(): BelongsTo
    {
        return $this->belongsTo(Guardian::class, 'bill_to_guardian_id');
    }

    public function feeStructure(): BelongsTo
    {
        return $this->belongsTo(FeeStructure::class, 'fee_structure_id');
    }

    public function installmentPlan(): BelongsTo
    {
        return $this->belongsTo(InstallmentPlan::class, 'installment_plan_id');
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
