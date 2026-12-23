<?php

namespace App\Modules\Finance\Models;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Discount extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'discounts';

    protected $guarded = ['id', 'tenant_id'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'category' => ['SIBLING', 'SCHOLARSHIP', 'STAFF', 'EARLY_PAYMENT', 'PROMOTIONAL', 'OTHER'],
        'type' => ['PERCENT', 'FIXED'],
    ];

    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'sibling_order' => 'integer',
            'requires_approval' => 'boolean',
            'valid_from' => 'date:Y-m-d',
            'valid_to' => 'date:Y-m-d',
            'is_active' => 'boolean',
        ];
    }

    public function feeHead(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class, 'fee_head_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
