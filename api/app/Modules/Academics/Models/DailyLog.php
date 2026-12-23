<?php

namespace App\Modules\Academics\Models;

use App\Modules\Iam\Models\User;
use App\Modules\Students\Models\Student;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyLog extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'daily_logs';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'log_date' => 'date:Y-m-d',
            'meals' => 'array',
            'nap_start' => 'datetime',
            'nap_end' => 'datetime',
            'toileting' => 'array',
            'photo_document_ids' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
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
