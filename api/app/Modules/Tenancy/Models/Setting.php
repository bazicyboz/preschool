<?php

namespace App\Modules\Tenancy\Models;

use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Setting extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'settings';

    protected $guarded = ['id', 'tenant_id', 'school_key'];

    protected $hidden = ['school_key'];

    protected function casts(): array
    {
        return [
            'value' => 'array',
        ];
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class, 'school_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
