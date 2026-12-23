<?php

namespace App\Support\Auth;

use App\Modules\Iam\Models\RefreshToken;
use App\Modules\Iam\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Opaque refresh tokens, stored as SHA-256 hashes, rotated on every use.
 * Presenting a token that was already rotated revokes its whole family.
 */
class RefreshTokenService
{
    public function __construct(private TenantContext $context) {}

    public function issue(User $user, Request $request, ?string $familyId = null): string
    {
        $plain = Str::random(64);

        RefreshToken::query()->create([
            'user_id' => $user->getKey(),
            'family_id' => $familyId ?? (string) Str::uuid(),
            'token_hash' => hash('sha256', $plain),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 1000),
            'ip_address' => $request->ip(),
            'expires_at' => now()->addDays((int) config('preschool.jwt.refresh_ttl_days')),
        ]);

        return $plain;
    }

    /**
     * @return array{0: User, 1: string}|null the user and the new refresh token
     */
    public function rotate(string $plain, Request $request): ?array
    {
        return DB::transaction(function () use ($plain, $request) {
            $token = RefreshToken::query()->where('token_hash', hash('sha256', $plain))->lockForUpdate()->first();

            if (! $token) {
                return null;
            }

            if ($token->revoked_at !== null) {
                $this->revokeFamily($token->family_id);

                return null;
            }

            if ($token->expires_at->isPast()) {
                return null;
            }

            /** @var User|null $user */
            $user = $this->context->withoutTenancy(fn () => User::query()->find($token->user_id));

            if (! $user || ! $user->isActive()) {
                $this->revokeFamily($token->family_id);

                return null;
            }

            $next = $this->issue($user, $request, $token->family_id);
            $nextId = RefreshToken::query()->where('token_hash', hash('sha256', $next))->value('id');
            $token->forceFill(['revoked_at' => now(), 'replaced_by' => $nextId])->save();

            return [$user, $next];
        });
    }

    public function revoke(string $plain): void
    {
        $token = RefreshToken::query()->where('token_hash', hash('sha256', $plain))->first();

        if ($token) {
            $this->revokeFamily($token->family_id);
        }
    }

    public function revokeFamily(string $familyId): void
    {
        RefreshToken::query()->where('family_id', $familyId)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }

    public function revokeAllFor(User $user): void
    {
        RefreshToken::query()->where('user_id', $user->getKey())->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }
}
