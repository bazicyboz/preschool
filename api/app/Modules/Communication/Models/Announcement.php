<?php

namespace App\Modules\Communication\Models;

use App\Modules\Iam\Models\User;
use App\Modules\Tenancy\Models\School;
use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Announcement extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    protected $table = 'announcements';

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'channels' => 'array',
            'publish_at' => 'datetime',
            'expires_at' => 'datetime',
            'is_pinned' => 'boolean',
        ];
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class, 'school_id');
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function audiences(): HasMany
    {
        return $this->hasMany(AnnouncementAudience::class, 'announcement_id');
    }
}
