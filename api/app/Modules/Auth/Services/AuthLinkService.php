<?php

namespace App\Modules\Auth\Services;

use App\Modules\Iam\Models\AuthToken;
use App\Modules\Iam\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Str;

/** Single-use invite and password-reset links, stored hashed, valid 30 minutes. */
class AuthLinkService
{
    public function __construct(private TenantContext $context) {}

    public function create(User $user, string $type): string
    {
        $plain = Str::random(64);

        AuthToken::query()->where('user_id', $user->getKey())->where('type', $type)->whereNull('consumed_at')
            ->update(['consumed_at' => now()]);

        AuthToken::query()->create([
            'user_id' => $user->getKey(),
            'type' => $type,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addMinutes((int) config('preschool.auth.link_ttl_minutes')),
        ]);

        return $plain;
    }

    /** Consumes the token and returns its user, or null when it is invalid. */
    public function consume(string $plain, string $type): ?User
    {
        $token = AuthToken::query()
            ->where('token_hash', hash('sha256', $plain))->where('type', $type)
            ->whereNull('consumed_at')->where('expires_at', '>', now())
            ->first();

        if (! $token) {
            return null;
        }

        $token->forceFill(['consumed_at' => now()])->save();

        return $this->context->withoutTenancy(fn () => User::query()->find($token->user_id));
    }

    public function url(string $path, string $plain): string
    {
        return rtrim((string) config('preschool.frontend_url'), '/').'/'.ltrim($path, '/').'?token='.$plain;
    }
}
