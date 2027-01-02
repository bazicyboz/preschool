<?php

namespace App\Modules\Students\Models;

use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentVacation extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'student_vacations';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['from_date' => 'date:Y-m-d', 'return_date' => 'date:Y-m-d'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'student_id');
    }

    /** Vacations that cover a day: away from from_date, back on return_date. */
    public function scopeCovering(Builder $query, string $date): Builder
    {
        return $query->whereDate('from_date', '<=', $date)->whereDate('return_date', '>', $date);
    }
}
