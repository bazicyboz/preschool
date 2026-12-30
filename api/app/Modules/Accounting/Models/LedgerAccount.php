<?php

namespace App\Modules\Accounting\Models;

use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class LedgerAccount extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'ledger_accounts';

    protected $guarded = ['id', 'tenant_id'];

    public const ENUMS = ['type' => ['ASSET', 'LIABILITY', 'EQUITY', 'INCOME', 'EXPENSE']];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
