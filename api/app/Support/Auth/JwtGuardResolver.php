<?php

namespace App\Support\Auth;

use App\Modules\Iam\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Throwable;

/**
 * Resolves the user for the `jwt` guard from the Bearer token and fills the
 * tenant context from the token's claims.
 */
class JwtGuardResolver
{
    public function __construct(private JwtService $jwt, private TenantContext $context) {}

    public function __invoke(Request $request): ?User
    {
        $token = $request->bearerToken();

        if (! $token) {
            return null;
        }

        try {
            $claims = $this->jwt->decode($token);
        } catch (Throwable) {
            return null;
        }

        /** @var User|null $user */
        $user = $this->context->withoutTenancy(fn () => User::query()->find($claims->sub ?? null));

        if (! $user || ! $user->isActive() || $user->tenant_id !== ($claims->tid ?? null)) {
            return null;
        }

        $schoolIds = isset($claims->sids) && is_array($claims->sids) ? $claims->sids : null;
        $this->context->set($user->tenant_id, $schoolIds, $user);

        return $user;
    }
}
