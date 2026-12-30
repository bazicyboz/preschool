<?php

namespace App\Modules\Accounting\Models;

use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class BankStatementLine extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'bank_statement_lines';

    protected $guarded = ['id', 'tenant_id'];

    public const ENUMS = ['status' => ['UNMATCHED', 'MATCHED', 'IGNORED']];

    protected function casts(): array
    {
        return ['date' => 'date:Y-m-d', 'amount' => 'decimal:2'];
    }
}
