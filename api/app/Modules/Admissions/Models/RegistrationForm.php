<?php

namespace App\Modules\Admissions\Models;

use App\Modules\Tenancy\Models\AcademicYear;
use App\Modules\Tenancy\Models\School;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A public registration form for one branch and school year. */
class RegistrationForm extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'registration_forms';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class, 'school_id');
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }
}
