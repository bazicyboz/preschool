<?php

namespace App\Modules\Communication\Models;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnnouncementAudience extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'announcement_audiences';

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'tenant_id', 'created_at'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'audience_type' => ['ALL', 'SCHOOL', 'PROGRAM', 'SECTION', 'STAFF', 'PARENTS', 'ROLE'],
    ];

    public function announcement(): BelongsTo
    {
        return $this->belongsTo(Announcement::class, 'announcement_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
