<?php

namespace App\Modules\Crm\Models;

use App\Modules\Iam\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LeadActivity extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'lead_activities';

    protected $guarded = ['id', 'tenant_id', 'occurred_at'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'type' => ['CALL', 'EMAIL', 'SMS', 'WHATSAPP', 'VISIT', 'MEETING', 'NOTE', 'STAGE_CHANGE', 'ASSIGNMENT'],
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'lead_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
