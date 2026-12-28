<?php

namespace App\Modules\Iam\Models;

use App\Modules\Tenancy\Models\Tenant;
use App\Support\Audit\Auditable;
use App\Support\Eloquent\Model;
use App\Support\Tenancy\BelongsToTenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;

class User extends Model implements AuthenticatableContract
{
    use Auditable, Authenticatable, BelongsToTenant, HasFactory, HasUuids, Notifiable, SoftDeletes;

    /** Permissions resolved for this request, keyed by school id ('*' = tenant-wide). */
    private array $permissionCache = [];

    protected $table = 'users';

    protected $guarded = ['id', 'tenant_id', 'tenant_key', 'active_flag'];

    protected $hidden = ['password_hash', 'tenant_key', 'active_flag'];

    /** Allowed values of each ENUM column, mirrored from the schema. */
    public const ENUMS = [
        'preferred_locale' => ['en', 'ar'],
        'status' => ['INVITED', 'ACTIVE', 'SUSPENDED', 'DISABLED'],
    ];

    protected function casts(): array
    {
        return [
            'is_platform_admin' => 'boolean',
            'two_factor_enabled' => 'boolean',
            'must_change_password' => 'boolean',
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'failed_login_count' => 'integer',
            'locked_until' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function getRememberTokenName(): ?string
    {
        return null;
    }

    public function routeNotificationForMail(): ?string
    {
        return $this->email;
    }

    public function roleAssignments(): HasMany
    {
        return $this->hasMany(UserRole::class, 'user_id');
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles', 'user_id', 'role_id')->withPivot('school_id', 'id');
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function isActive(): bool
    {
        return $this->status === 'ACTIVE';
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    /**
     * School ids this user is limited to, or null when at least one role
     * assignment covers the whole tenant.
     *
     * @return list<string>|null
     */
    public function allowedSchoolIds(): ?array
    {
        $assignments = app(TenantContext::class)->withoutTenancy(
            fn () => UserRole::query()->where('user_id', $this->getKey())->get(['school_id'])
        );

        if ($assignments->contains(fn ($a) => $a->school_id === null)) {
            return null;
        }

        return $assignments->pluck('school_id')->unique()->values()->all();
    }

    /** @return Collection<int, string> */
    public function roleKeys(): Collection
    {
        return app(TenantContext::class)->withoutTenancy(fn () => Role::query()
            ->join('user_roles', 'user_roles.role_id', '=', 'roles.id')
            ->where('user_roles.user_id', $this->getKey())
            ->pluck('roles.key')->unique()->values());
    }

    /**
     * Permission keys granted to this user, for one school or across all of
     * their assignments.
     *
     * @return Collection<int, string>
     */
    public function permissionKeys(?string $schoolId = null): Collection
    {
        $cacheKey = $schoolId ?? '*';

        return $this->permissionCache[$cacheKey] ??= collect(
            app(TenantContext::class)->withoutTenancy(fn () => Permission::query()
                ->join('role_permissions', 'role_permissions.permission_id', '=', 'permissions.id')
                ->join('user_roles', 'user_roles.role_id', '=', 'role_permissions.role_id')
                ->where('user_roles.user_id', $this->getKey())
                ->when($schoolId !== null, fn ($q) => $q->where(
                    fn ($w) => $w->whereNull('user_roles.school_id')->orWhere('user_roles.school_id', $schoolId)
                ))
                ->distinct()
                ->pluck('permissions.key'))
        )->values();
    }

    public function hasPermission(string $key, ?string $schoolId = null): bool
    {
        return $this->permissionKeys($schoolId)->contains($key);
    }

    public function flushPermissionCache(): void
    {
        $this->permissionCache = [];
    }
}
