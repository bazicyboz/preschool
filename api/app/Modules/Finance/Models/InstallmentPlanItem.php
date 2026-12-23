<?php

namespace App\Modules\Finance\Models;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstallmentPlanItem extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'installment_plan_items';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'percentage' => 'decimal:2',
            'due_date' => 'date:Y-m-d',
        ];
    }

    public function installmentPlan(): BelongsTo
    {
        return $this->belongsTo(InstallmentPlan::class, 'installment_plan_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
