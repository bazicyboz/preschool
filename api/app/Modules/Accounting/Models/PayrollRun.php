<?php

namespace App\Modules\Accounting\Models;

use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'payroll_runs';

    protected $guarded = ['id', 'tenant_id'];

    public const ENUMS = ['status' => ['DRAFT', 'APPROVED', 'PAID']];

    protected function casts(): array
    {
        return ['gross_total' => 'decimal:2', 'deduction_total' => 'decimal:2', 'net_total' => 'decimal:2', 'approved_at' => 'datetime', 'paid_on' => 'date:Y-m-d'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollLine::class, 'payroll_run_id');
    }
}
