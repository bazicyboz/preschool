<?php

namespace App\Modules\Accounting\Models;

use App\Modules\Staff\Models\Staff;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PayrollLine extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'payroll_lines';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['basic' => 'decimal:2', 'housing' => 'decimal:2', 'transport' => 'decimal:2', 'other_allowance' => 'decimal:2', 'gross' => 'decimal:2', 'days_worked' => 'decimal:1', 'unpaid_days' => 'decimal:1', 'unpaid_deduction' => 'decimal:2', 'advance_deduction' => 'decimal:2', 'other_deduction' => 'decimal:2', 'addition' => 'decimal:2', 'net' => 'decimal:2'];
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'staff_id');
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }
}
