<?php

namespace App\Support\Auth;

use App\Modules\Iam\Models\User;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Support\Str;
use RuntimeException;
use stdClass;

/**
 * Short-lived HS256 access tokens. Claims: sub (user id), tid (tenant id or
 * null for platform admins), sids (school ids or null for all), iat, exp,
 * jti, iss.
 */
class JwtService
{
    public function issue(User $user, ?array $schoolIds): array
    {
        $now = time();
        $ttl = (int) config('preschool.jwt.access_ttl');

        $claims = [
            'iss' => config('preschool.jwt.issuer'),
            'sub' => $user->getKey(),
            'tid' => $user->tenant_id,
            'sids' => $schoolIds,
            'iat' => $now,
            'exp' => $now + $ttl,
            'jti' => (string) Str::uuid(),
        ];

        return [
            'access_token' => JWT::encode($claims, $this->secret(), 'HS256'),
            'token_type' => 'Bearer',
            'expires_in' => $ttl,
        ];
    }

    public function decode(string $token): stdClass
    {
        JWT::$leeway = 5;

        $claims = JWT::decode($token, new Key($this->secret(), 'HS256'));

        if (($claims->iss ?? null) !== config('preschool.jwt.issuer')) {
            throw new RuntimeException('Invalid token issuer.');
        }

        return $claims;
    }

    private function secret(): string
    {
        $secret = (string) config('preschool.jwt.secret');

        if (strlen($secret) < 32) {
            throw new RuntimeException('JWT_SECRET must be set to at least 32 characters.');
        }

        return $secret;
    }
}
