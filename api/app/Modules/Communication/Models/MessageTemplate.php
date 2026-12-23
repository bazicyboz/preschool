<?php

namespace App\Modules\Communication\Models;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessageTemplate extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'message_templates';

    /** Rows with tenant_id NULL belong to the platform. */
    protected static bool $tenantNullable = true;

    protected $guarded = ['id', 'tenant_id', 'tenant_key'];

    protected $hidden = ['tenant_key'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'channel' => ['EMAIL', 'SMS', 'WHATSAPP', 'IN_APP', 'PUSH'],
        'locale' => ['en', 'ar'],
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
