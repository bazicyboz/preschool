<?php

namespace App\Modules\Communication\Models;

use App\Modules\Iam\Models\User;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notification extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'notifications';

    /** Rows with tenant_id NULL belong to the platform. */
    protected static bool $tenantNullable = true;

    protected $guarded = ['id', 'tenant_id'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'channel' => ['EMAIL', 'SMS', 'WHATSAPP', 'IN_APP', 'PUSH'],
        'status' => ['QUEUED', 'SENT', 'DELIVERED', 'READ', 'FAILED'],
    ];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'template_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
