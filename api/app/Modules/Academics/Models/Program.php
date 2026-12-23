<?php

namespace App\Modules\Academics\Models;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Program extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'programs';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'min_age_months' => 'integer',
            'max_age_months' => 'integer',
            'sequence' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
