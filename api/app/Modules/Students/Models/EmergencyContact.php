<?php

namespace App\Modules\Students\Models;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmergencyContact extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'emergency_contacts';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'can_pickup' => 'boolean',
            'priority' => 'integer',
        ];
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
