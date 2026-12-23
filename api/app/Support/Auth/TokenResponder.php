<?php

namespace App\Support\Auth;

use App\Modules\Iam\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * Builds the login / refresh response: access token in the body, refresh
 * token in an httpOnly cookie scoped to the auth routes (and in the body for
 * native apps that cannot hold cookies).
 */
class TokenResponder
{
    public function __construct(private JwtService $jwt, private RefreshTokenService $refreshTokens) {}

    public function respond(User $user, Request $request, ?string $refreshToken = null, int $status = 200): JsonResponse
    {
        $refreshToken ??= $this->refreshTokens->issue($user, $request);
        $access = $this->jwt->issue($user, $user->allowedSchoolIds());

        return response()
            ->json($access + ['refresh_token' => $refreshToken], $status)
            ->withCookie($this->cookie($refreshToken, (int) config('preschool.jwt.refresh_ttl_days') * 1440));
    }

    public function forget(): Cookie
    {
        return $this->cookie('', -1);
    }

    private function cookie(string $value, int $minutes): Cookie
    {
        return cookie(
            name: config('preschool.jwt.refresh_cookie'),
            value: $value,
            minutes: $minutes,
            path: '/api/v1/auth',
            secure: app()->isProduction(),
            httpOnly: true,
            sameSite: 'lax',
        );
    }
}
