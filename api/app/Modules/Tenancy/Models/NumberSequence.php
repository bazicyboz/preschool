<?php

namespace App\Modules\Tenancy\Models;

use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NumberSequence extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'number_sequences';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'next_value' => 'integer',
            'padding' => 'integer',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
