<?php

namespace App\Modules\Iam\Models;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Role extends Model
{
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    protected $table = 'roles';

    /** Rows with tenant_id NULL belong to the platform. */
    protected static bool $tenantNullable = true;

    protected $guarded = ['id', 'tenant_id', 'tenant_key'];

    protected $hidden = ['tenant_key'];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permissions', 'role_id', 'permission_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(UserRole::class, 'role_id');
    }
}
