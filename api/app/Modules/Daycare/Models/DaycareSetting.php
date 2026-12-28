<?php

namespace App\Modules\Daycare\Models;

use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class DaycareSetting extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'daycare_settings';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['late_pickup_block_minutes' => 'integer', 'late_pickup_grace_minutes' => 'integer', 'invoice_due_days' => 'integer'];
    }
}
