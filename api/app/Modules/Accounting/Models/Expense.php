<?php

namespace App\Modules\Accounting\Models;

use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'expenses';

    protected $guarded = ['id', 'tenant_id'];

    public const ENUMS = ['status' => ['UNPAID', 'PAID', 'VOID']];

    protected $hidden = ['receipt_path'];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'due_date' => 'date:Y-m-d', 'paid_on' => 'date:Y-m-d', 'amount' => 'decimal:2', 'tax_amount' => 'decimal:2', 'total' => 'decimal:2', 'has_tax_invoice' => 'boolean', 'reverse_charge' => 'boolean'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'supplier_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'category_id');
    }

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class, 'bank_account_id');
    }
}
