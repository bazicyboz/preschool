<?php

namespace App\Modules\Academics\Models;

use App\Modules\Students\Models\Enrollment;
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
use Illuminate\Validation\ValidationException;

class ClassSection extends Model
{
    /** Children a new class takes unless set otherwise. */
    public const DEFAULT_CAPACITY = 30;

    /** Stop a child going into a class that has no free place. Call inside a transaction. */
    public static function assertHasPlace(string $sectionId, string $field = 'class_section_id'): void
    {
        $section = static::query()->whereKey($sectionId)->lockForUpdate()->firstOrFail();
        $taken = Enrollment::query()->where('class_section_id', $section->id)->where('status', 'ACTIVE')->count();
        if ($taken >= $section->capacity) {
            throw ValidationException::withMessages([$field => [__('messages.class_full_named', ['class' => $section->name, 'n' => $section->capacity])]]);
        }
    }

    use Auditable, BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    protected $table = 'class_sections';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'capacity' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class, 'academic_year_id');
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class, 'program_id');
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class, 'school_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class, 'class_section_id');
    }

    public function teachers(): HasMany
    {
        return $this->hasMany(ClassTeacher::class, 'class_section_id');
    }
}
