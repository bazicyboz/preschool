<?php

namespace App\Modules\Accounting\Models;

use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class StaffSalary extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'staff_salaries';

    protected $guarded = ['id', 'tenant_id'];

    public const ENUMS = ['pay_method' => ['BANK', 'CASH']];

    protected function casts(): array
    {
        return ['basic' => 'decimal:2', 'housing' => 'decimal:2', 'transport' => 'decimal:2', 'other_allowance' => 'decimal:2'];
    }
}
