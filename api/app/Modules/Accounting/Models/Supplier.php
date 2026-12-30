<?php

namespace App\Modules\Accounting\Models;

use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

class Supplier extends Model
{
    use Auditable, BelongsToTenant, HasUuids;

    protected $table = 'suppliers';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'payment_terms_days' => 'integer'];
    }
}
