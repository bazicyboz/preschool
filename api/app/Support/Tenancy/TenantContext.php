<?php

namespace App\Support\Tenancy;

use App\Modules\Iam\Models\User;
use Closure;

/**
 * Request-scoped tenant context: which tenant the current request acts for,
 * which schools the user may see (null = every school in the tenant), and who
 * the acting user is. Filled by the JWT guard, by the public enquiry endpoint,
 * or explicitly with run() in console commands, seeders and jobs.
 */
class TenantContext
{
    private ?string $tenantId = null;

    /** @var list<string>|null */
    private ?array $schoolIds = null;

    private ?User $user = null;

    private int $bypassDepth = 0;

    /**
     * The context of the current request. Always resolve it at the point of
     * use, never inject it into a constructor: controllers and services can
     * outlive a request (route controller cache, Octane), the context cannot.
     */
    public static function current(): self
    {
        return app(self::class);
    }

    public function set(?string $tenantId, ?array $schoolIds = null, ?User $user = null): void
    {
        $this->tenantId = $tenantId;
        $this->schoolIds = $schoolIds === null ? null : array_values($schoolIds);
        $this->user = $user;
    }

    public function forget(): void
    {
        $this->set(null);
    }

    public function id(): ?string
    {
        return $this->tenantId;
    }

    public function check(): bool
    {
        return $this->tenantId !== null;
    }

    /** @return list<string>|null */
    public function schoolIds(): ?array
    {
        return $this->schoolIds;
    }

    public function canAccessSchool(?string $schoolId): bool
    {
        return $schoolId === null || $this->schoolIds === null || in_array($schoolId, $this->schoolIds, true);
    }

    public function user(): ?User
    {
        return $this->user;
    }

    public function isBypassed(): bool
    {
        return $this->bypassDepth > 0;
    }

    /**
     * Run a callback inside a tenant, restoring the previous context afterwards.
     */
    public function run(string $tenantId, Closure $callback, ?User $user = null): mixed
    {
        $previous = [$this->tenantId, $this->schoolIds, $this->user];
        $this->set($tenantId, null, $user);

        try {
            return $callback();
        } finally {
            [$this->tenantId, $this->schoolIds, $this->user] = $previous;
        }
    }

    /**
     * Run a callback with the tenant filter switched off. Only for platform
     * code paths that are reviewed and audited (login lookup, super admin).
     */
    public function withoutTenancy(Closure $callback): mixed
    {
        $this->bypassDepth++;

        try {
            return $callback();
        } finally {
            $this->bypassDepth--;
        }
    }
}
