<?php

namespace App\Modules\Crm\Models;

use App\Modules\Tenancy\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnquiryForm extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'enquiry_forms';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'allowed_origins' => 'array',
            'fields' => 'array',
            'is_active' => 'boolean',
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
