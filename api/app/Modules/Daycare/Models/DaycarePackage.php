<?php

namespace App\Modules\Daycare\Models;

use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class DaycarePackage extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'daycare_packages';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['days_per_week' => 'integer', 'min_hours' => 'integer', 'is_active' => 'boolean', 'sequence' => 'integer'];
    }
}
